<?php

namespace App\Services\Jackpot;

use App\Jobs\BuildJackpotPair;
use App\Services\Ai\WorkspaceAi;
use App\Services\MockSubscription;
use App\Services\SubscriptionPlans;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class ReleasePair
{
    private const COVER = ['mode' => 'cover', 'estimate' => 0, 'credits' => 0, 'available' => true, 'speech' => false, 'speechMills' => 0];

    private const MODES = ['assisted' => StudioGeneration::COST['ideas'], 'video' => StudioGeneration::COST['director']];

    private const BRIEF_MILLS = 10;

    private const SPEECH_MILLS = 1;

    public function __construct(private StudioGeneration $generation, private MockSubscription $credits) {}

    public static function rules(bool $required = false): array
    {
        return [
            'jackpot' => ($required ? '' : 'sometimes|').'required|array:mode,consent,estimate,language,videos,intro,master,cover,transcribe,direction',
            'jackpot.direction' => 'sometimes|string|max:320',
            'jackpot.mode' => 'required_with:jackpot|in:cover,assisted,video',
            'jackpot.consent' => 'exclude_without:jackpot|required|accepted',
            'jackpot.estimate' => 'required_with:jackpot|integer:strict',
            'jackpot.language' => 'required_with:jackpot|in:ro,en,es,fr',
            'jackpot.videos' => 'sometimes|array|list|max:4',
            'jackpot.videos.*' => 'integer:strict|min:1|distinct',
            'jackpot.transcribe' => 'sometimes|boolean:strict',
            'jackpot.intro' => 'sometimes|integer:strict|min:1',
            'jackpot.master' => 'sometimes|integer:strict|min:1',
            'jackpot.cover' => 'sometimes|integer:strict|min:1',
        ];
    }

    public function modes(int $release, int $user): array
    {
        $options = app(WorkspaceAi::class)->options();
        $modes = [self::COVER];
        if ($options['mode'] !== 'live' || ! $options['actions']['brief']) {
            return $modes;
        }
        $account = $this->credits->summary($user);
        $balance = min($account['remaining'], $account['liveLimit'] - $account['liveUsed']);
        $budget = StudioGeneration::LIMIT - $this->generation->reserved($release);
        foreach (self::MODES as $mode => $cost) {
            $estimate = $cost + self::BRIEF_MILLS;
            $credits = SubscriptionPlans::cost('ideas') + SubscriptionPlans::cost('brief');
            $modes[] = compact('mode', 'estimate', 'credits') + [
                'available' => $credits <= $balance && $estimate <= $budget,
                'speech' => $options['actions']['transcribe'] && $credits + 1 <= $balance && $estimate + self::SPEECH_MILLS <= $budget,
                'speechMills' => self::SPEECH_MILLS,
            ];
        }

        return $modes;
    }

    public static function attempts(int $release)
    {
        return DB::table('jackpot_requests')->where('release_id', $release)
            ->whereIn('operation', array_map(fn ($mode) => 'pair_'.$mode, ['cover', ...array_keys(self::MODES)]));
    }

    public function start(int $release, int $user, array $input): int
    {
        return DB::transaction(function () use ($release, $user, $input) {
            $artist = DB::table('releases')->where('id', $release)->lockForUpdate()->firstOrFail()->artist_id;
            $mode = $input['mode'];
            $transcribe = $input['transcribe'] ?? false;
            $local = $mode === 'cover';
            if ($local && ($transcribe || ! empty($input['videos']) || isset($input['intro']) || filled($input['direction'] ?? null))) {
                throw ValidationException::withMessages(['jackpot' => 'Cover animation uses only the master and artwork.']);
            }
            $estimate = $local ? 0 : self::MODES[$mode] + self::BRIEF_MILLS + ($transcribe ? self::SPEECH_MILLS : 0);
            abort_unless($input['estimate'] === $estimate, 409, 'Check the current estimate.');
            $snapshot = ApprovedReleaseInput::latest($release, $artist);
            $refs = $snapshot['assets'] ?? MovingSleeveInput::draftAssets($release, $artist);
            $selected = [];
            foreach (['master', 'cover'] as $role) {
                abort_if($snapshot && isset($input[$role]) && $input[$role] !== $refs[$role]['id'], 409, 'Review the approved sources.');
                $selected[$role] = ['id' => $input[$role] ?? $refs[$role]['id']];
            }
            MovingSleeveInput::selections($release, $artist, ['asset_selections' => $selected]);
            $sequence = [];
            if (isset($input['intro'])) {
                $sequence['intro'] = ['assetId' => $input['intro'], 'sourceInMs' => 0, 'level' => 100];
            }
            if ($snapshot) {
                $sequence['revision'] = $snapshot['number'];
            }
            $draft = ['asset_selections' => $selected, 'design' => ['zoom' => 100, 'layout' => 'inset', 'palette' => 'ink'], 'sequence' => $sequence];
            $sources = StudioSequence::validate($release, $artist, $draft)['sources'];
            $videos = $input['videos'] ?? [];
            abort_if($mode === 'video' && count($videos) !== 1, 422);
            foreach ($videos as $id) {
                $clip = StudioSequence::asset($release, $artist, $id, ['phone_clip', 'music_video', 'bts']);
                abort_if($clip->duration_ms < 3000, 422);
                abort_if($mode === 'video' && ($clip->role !== 'music_video' || $clip->duration_ms < 12000 || $clip->duration_ms > 600000), 422);
                $sources[$id] = ['role' => $clip->role, 'sha256' => $clip->sha256];
            }
            $params = compact('user', 'artist', 'draft', 'sources', 'videos', 'mode', 'transcribe') + ['speechModel' => $transcribe ? config('services.groq.stt_model') : null, 'language' => $local ? null : $input['language']];
            if (filled($input['direction'] ?? null)) {
                $params['direction'] = trim($input['direction']);
            }
            $fingerprint = hash('sha256', 'pair-v2:'.$release.':'.json_encode($params, JSON_THROW_ON_ERROR));
            $attempts = self::attempts($release);
            $prior = (clone $attempts)->where('fingerprint', $fingerprint)->first();
            if ($prior && (! $local || $prior->state !== 'failed')) {
                return $prior->id;
            }
            abort_if((clone $attempts)->whereNotIn('state', ['ready', 'failed', 'stale', 'uncertain'])->exists(), 409, 'A pair is already in progress.');
            if ($prior) {
                $attempts->where('id', $prior->id)->update(['state' => 'queued', 'updated_at' => now()]);
                BuildJackpotPair::dispatch($prior->id)->afterCommit();

                return $prior->id;
            }
            if (! $local) {
                $option = collect($this->modes($release, $user))->firstWhere('mode', $mode);
                abort_unless($option, 503);
                if (! $option['available'] || ($transcribe && ! $option['speech'])) {
                    throw ValidationException::withMessages(['credits' => 'Check the AI credit and daily release limits.'])->status(429);
                }
                $this->credits->reserve($user, 'brief', true);
                $this->credits->reserve($user, 'ideas', true);
                if ($transcribe) {
                    $this->credits->reserve($user, 'speech', true);
                }
            }
            $id = DB::table('jackpot_requests')->insertGetId([
                'release_id' => $release, 'draft_version' => $snapshot['number'] ?? 0, 'operation' => 'pair_'.$mode,
                'model' => $local ? CoverAnimation::VERSION : config('services.gemini.model'),
                'fingerprint' => $fingerprint, 'estimate_mills' => $estimate, 'inputs' => json_encode($params, JSON_THROW_ON_ERROR),
                'state' => 'queued', 'created_at' => now(), 'updated_at' => now(),
            ]);
            BuildJackpotPair::dispatch($id)->afterCommit();

            return $id;
        });
    }

    public static function current(object $row, array $params): bool
    {
        $owner = DB::table('artists')->where('id', $params['artist'])->where('user_id', $params['user'])->exists();
        $revision = DB::table('distribution_revisions')->where('release_id', $row->release_id)->max('revision');

        return $owner && (int) $revision === (int) $row->draft_version && StudioSequence::canPublish($row->release_id, $row->inputs);
    }
}
