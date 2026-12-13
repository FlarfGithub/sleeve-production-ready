<?php

namespace App\Jobs;

use App\Services\Ai\WorkspaceAi;
use App\Services\Jackpot\AutoCaptions;
use App\Services\Jackpot\MovingSleeveInput;
use App\Services\Jackpot\PairDirector;
use App\Services\Jackpot\ReleasePair;
use App\Services\Jackpot\StudioSequence;
use App\Services\Jackpot\TimelineCompilerService;
use App\Services\Jackpot\VideoRenderService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Throwable;

final class BuildJackpotPair implements ShouldQueue
{
    use Queueable;

    public int $timeout = 2100;

    public int $tries = 3;

    public int $maxExceptions = 3;

    public int $backoff = 30;

    public bool $failOnTimeout = true;

    public function __construct(public int $id)
    {
        if (in_array(config('queue.default'), ['sync', 'null'], true)) {
            $this->onConnection('database');
        }
    }

    public function middleware(): array
    {
        return [(new WithoutOverlapping('jackpot-pair:'.$this->id))->releaseAfter(30)->expireAfter(2150)];
    }

    private function save(string $state, array $result, array $extra = []): void
    {
        DB::table('jackpot_requests')->where('id', $this->id)->update($extra + [
            'state' => $state, 'result' => json_encode($result, JSON_THROW_ON_ERROR), 'updated_at' => now(),
        ]);
    }

    public function handle(PairDirector $director, VideoRenderService $renderer): void
    {
        $row = DB::table('jackpot_requests')->find($this->id);
        if (! $row || ! in_array($row->operation, ['pair_assisted', 'pair_video'], true) || in_array($row->state, ['ready', 'stale', 'uncertain', 'failed'])) {
            return;
        }
        $params = json_decode($row->inputs, true, flags: JSON_THROW_ON_ERROR);
        $result = json_decode($row->result ?? '[]', true, flags: JSON_THROW_ON_ERROR);
        $release = $row->release_id;
        if (! ReleasePair::current($row, $params)) {
            $this->save('stale', []);

            return;
        }
        // Never replay an external call following a crash. Resume only local renders.
        if (! isset($result['draft'])) {
            if ($row->state !== 'queued') {
                $this->save('uncertain', []);

                return;
            }
            $options = app(WorkspaceAi::class)->options();
            if ($options['mode'] !== 'live' || ! $options['actions']['brief'] || $row->model !== config('services.gemini.model')) {
                $this->save('failed', []);

                return;
            }
            try {
                // Atomically claim this authorization even if two workers receive the job.
                if (! DB::table('jackpot_requests')->where('id', $this->id)->where('state', 'queued')
                    ->update(['state' => 'briefing', 'updated_at' => now()])) {
                    return;
                }
                $result = $director->direct($release, $params, function (string $state) use ($row, $params) {
                    if (! ReleasePair::current($row, $params)) {
                        throw new \RuntimeException('Sources changed.');
                    }
                    $this->save($state, []);
                });
            } catch (Throwable) {
                $this->save(ReleasePair::current($row, $params) ? 'failed' : 'stale', []);

                return;
            }
            if ($params['transcribe'] ?? false) {
                if (! ReleasePair::current($row, $params)) {
                    $this->save('stale', []);

                    return;
                }
                $this->save('transcribing', $result);
                $result['transcription'] = 'unavailable';
                if ($options['actions']['transcribe'] && $params['speechModel'] === config('services.groq.stt_model')) {
                    try {
                        $result['draft'] = app(AutoCaptions::class)->apply($release, $params['artist'], $result['draft']);
                        $result['transcription'] = 'review';
                    } catch (Throwable) {
                        // A silent instrumental or unavailable transcript must not discard the visual edit.
                    }
                }
            }
            $this->save('rendering', $result);
        } elseif ($row->state === 'transcribing') {
            $result['transcription'] = 'unavailable';
        }
        if (! ReleasePair::current($row, $params)) {
            $this->save('stale', []);

            return;
        }
        $draft = $result['draft'];
        Validator::make($draft, MovingSleeveInput::rules() + StudioSequence::rules())->validate();
        $verified = StudioSequence::validate($release, $params['artist'], $draft);
        $selected = MovingSleeveInput::selections($release, $params['artist'], $draft);
        $timeline = app(TimelineCompilerService::class)->forRelease($release, $row->fingerprint, 'moving_sleeve',
            $selected, $draft['music_cues'], $draft['design']);
        $timeline = StudioSequence::apply($timeline, $draft, $verified);
        $result['sources'] = $verified['sources'];
        $remaining = array_diff(['A', 'B'], array_keys($result['files'] ?? []));
        $progress = function (string $variant, int $percent) use (&$result) {
            $result['progress'][$variant] = $percent;
            $this->save('rendering', $result);
        };
        foreach ($renderer->previews($release, $this->id, $timeline, $remaining, $progress) as $variant => $file) {
            $result['files'][$variant] = $file;
            $result['progress'][$variant] = 100;
            $this->save('rendering', $result);
        }
        $this->save('ready', $result);
    }

    public function failed(?Throwable $error): void
    {
        $query = DB::table('jackpot_requests')->where('id', $this->id);
        $state = $query->value('state');
        if (in_array($state, ['queued', 'briefing', 'directing', 'transcribing', 'rendering'])) {
            $query->where('state', $state)->update(['state' => in_array($state, ['briefing', 'directing']) ? 'uncertain' : 'failed', 'updated_at' => now()]);
        }
    }
}
