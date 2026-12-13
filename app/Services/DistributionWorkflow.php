<?php

namespace App\Services;

use App\Services\Media\StoredAssetIntegrity;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/** Persistent local simulation. There is deliberately no external delivery adapter. */
final class DistributionWorkflow
{
    public static function receipt(?string $at, int $releaseId): array
    {
        return self::receipts([$releaseId => $at])[$releaseId];
    }

    /** @param array<int, string|null> $dates Release IDs and legacy simulation dates. */
    public static function receipts(array $dates): array
    {
        if (!$dates) return [];
        $ids = array_keys($dates);
        $destinations = DB::table('distribution_destinations as d')
            ->join('distribution_revisions as r', 'r.id', '=', 'd.revision_id')
            ->whereIn('d.release_id', $ids)
            ->get(['d.release_id', 'd.platform', 'd.status', 'd.correction_note', 'r.revision'])
            ->groupBy('release_id');
        $revisions = DB::table('distribution_revisions')->whereIn('release_id', $ids)
            ->selectRaw('release_id, max(revision) as latest')->groupBy('release_id')->pluck('latest', 'release_id');
        $receipts = [];
        foreach ($dates as $id => $at) {
            $rows = $destinations->get($id, collect())->keyBy('platform');
            $receipts[$id] = self::formatReceipt($at, $rows, $revisions->get($id));
        }
        return $receipts;
    }

    private static function formatReceipt(?string $at, \Illuminate\Support\Collection $rows, ?int $revision): array
    {
        $legacy = $rows->isEmpty() && $at !== null;
        $statuses = $rows->pluck('status');
        $status = $legacy ? 'distributed' : ($statuses->isEmpty() ? 'draft' :
            ($statuses->contains('needs_correction') ? 'needs_correction' :
            ($statuses->every(fn ($s) => $s === 'live') ? 'distributed' : 'queued')));

        return [
            'mode' => 'simulated', 'status' => $status, 'distributed_at' => $at,
            'revision' => $revision,
            'platforms' => array_map(static function (array $platform) use ($rows, $legacy) {
                $row = $rows->get($platform['platform']);
                return $platform + [
                    'status' => $row?->status ?? ($legacy ? 'distributed' : 'draft'),
                    'revision' => $row?->revision,
                    'correction_note' => $row?->correction_note,
                ];
            }, SimulatedDistribution::catalog()),
        ];
    }

    public static function package(int $releaseId, object $release, array $metadata): array
    {
        $allSources = DB::table('media_assets')->where('release_id', $releaseId)
            ->where('artist_id', $release->artist_id)->where('role', 'master')
            ->get(['id', 'object_key', 'sha256', 'rights_consent']);
        $sources = $allSources->where('rights_consent', true);
        $disk = Storage::disk('local');
        $approved = DB::table('mastering_approvals as a')
            ->join('media_assets as m', 'm.id', '=', 'a.asset_id')
            ->where('a.release_id', $releaseId)->whereIn('a.source_asset_id', $sources->pluck('id'))
            ->where('m.release_id', $releaseId)->where('m.artist_id', $release->artist_id)
            ->where('m.role', 'mastered')->where('m.rights_consent', true)->orderBy('a.source_asset_id')
            ->get(['a.source_asset_id', 'a.candidate_id', 'a.asset_id', 'm.sha256', 'm.object_key'])
            ->filter(fn ($master) => StoredAssetIntegrity::matches($master, $disk))->values();
        $cover = DB::table('media_assets')->where('release_id', $releaseId)
            ->where('artist_id', $release->artist_id)->where('role', 'cover')->where('rights_consent', true)
            ->when(isset($metadata['cover_asset_id']), fn ($query) => $query->where('id', $metadata['cover_asset_id']))
            ->orderByDesc('id')->first();
        $tracklist = DB::table('release_tracklist')->where('release_id', $releaseId)
            ->orderBy('position')->get()->keyBy('source_asset_id');
        $issues = [];
        if ($sources->isEmpty()) $issues[] = 'Adaugă fișierul audio al lansării.';
        if ($allSources->contains(fn ($source) => !$source->rights_consent)) {
            $issues[] = 'Un fișier audio original are drepturile retrase. Rezolvă aprobarea înainte de distribuție.';
        }
        if ($sources->contains(fn ($source) => !StoredAssetIntegrity::matches($source, $disk))) {
            $issues[] = 'Un fișier audio original lipsește sau nu corespunde amprentei salvate. Reîncarcă fișierul original.';
        }
        if ($sources->pluck('id')->diff($approved->pluck('source_asset_id'))->isNotEmpty()) {
            $issues[] = 'Aprobă un master disponibil, cu drepturi active, pentru fiecare piesă.';
        }
        if (!$cover || !StoredAssetIntegrity::matches($cover, $disk)) $issues[] = 'Selectează o copertă disponibilă pentru această lansare.';
        if ($tracklist->isNotEmpty() && $sources->pluck('id')->sort()->values()->all()
            !== $tracklist->keys()->sort()->values()->all()) {
            $issues[] = 'Actualizează tracklistul: piesele și fișierele audio originale trebuie să corespundă.';
        }
        if ($issues) throw ValidationException::withMessages(['release' => $issues]);

        $ordered = $tracklist->isEmpty() ? $approved : $approved->sortBy(fn ($item) => $tracklist->get($item->source_asset_id)->position)->values();

        return [
            'title' => $metadata['title'] ?? $release->title,
            'release_type' => $release->release_type,
            'release_date' => $metadata['release_date'] ?? $release->release_date,
            'cover' => ['asset_id' => $cover->id, 'sha256' => $cover->sha256, 'artist_approved' => true],
            'tracks' => $ordered->map(fn ($item) => [
                'source_asset_id' => $item->source_asset_id, 'candidate_id' => $item->candidate_id,
                'master_asset_id' => $item->asset_id, 'sha256' => $item->sha256,
                'position' => $tracklist->get($item->source_asset_id)?->position,
                'title' => $tracklist->get($item->source_asset_id)?->title,
                'primary_artist' => $tracklist->get($item->source_asset_id)?->primary_artist,
                'featuring' => $tracklist->get($item->source_asset_id)?->featuring,
                'credits' => $tracklist->get($item->source_asset_id)?->credits,
                'explicit' => (bool) ($tracklist->get($item->source_asset_id)?->explicit ?? false),
                'language' => $tracklist->get($item->source_asset_id)?->language,
                'territories' => $tracklist->get($item->source_asset_id)?->territories,
                'isrc' => $tracklist->get($item->source_asset_id)?->isrc,
            ])->all(),
            'simulated' => true,
        ];
    }

    public static function submit(int $releaseId, array $data, int $userId): void
    {
        DB::transaction(function () use ($releaseId, $data, $userId) {
            $release = DB::table('releases')->where('id', $releaseId)->lockForUpdate()->first();
            abort_unless($release, 404);
            $initial = DB::table('distribution_revisions')->where('release_id', $releaseId)
                ->orderBy('revision')->value('package');
            if ($initial !== null) {
                $snapshot = json_decode($initial, true, flags: JSON_THROW_ON_ERROR);
                $platforms = $data['platforms'];
                sort($platforms);
                $submitted = DB::table('distribution_destinations')->where('release_id', $releaseId)
                    ->orderBy('platform')->pluck('platform')->all();
                abort_unless($submitted === $platforms
                    && ($data['title'] ?? $snapshot['title']) === $snapshot['title']
                    && ($data['release_date'] ?? $snapshot['release_date']) === $snapshot['release_date']
                    && (int) $data['cover_asset_id'] === $snapshot['cover']['asset_id'],
                    409, 'Lansarea a fost trimisă deja. Folosește fluxul de corecții.');
                return;
            }
            Validator::make($data, ['release_date' => 'nullable|after_or_equal:today'])->validate();
            $package = self::package($releaseId, $release, $data);
            app(DistributionAllowance::class)->reserve($userId, $release->source_album_id, $releaseId);
            $revisionId = DB::table('distribution_revisions')->insertGetId([
                'release_id' => $releaseId, 'revision' => 1,
                'package' => json_encode($package, JSON_THROW_ON_ERROR), 'created_at' => now(),
            ]);
            foreach ($data['platforms'] as $platform) {
                $status = $platform === 'spotify' ? 'scheduled' : ($platform === 'apple_music' ? 'needs_correction' : 'queued');
                $note = $status === 'needs_correction' ? 'Demo: confirmă metadatele pentru Apple Music.' : null;
                DB::table('distribution_destinations')->insert([
                    'release_id' => $releaseId, 'revision_id' => $revisionId, 'platform' => $platform,
                    'status' => $status, 'correction_note' => $note, 'submitted_at' => now(),
                    'created_at' => now(), 'updated_at' => now(),
                ]);
                self::event($releaseId, $revisionId, $platform, null, $status, $note);
            }
            DB::table('releases')->where('id', $releaseId)->update([
                'title' => $package['title'], 'release_date' => $package['release_date'],
                'draft_version' => DB::raw('draft_version + 1'), 'updated_at' => now(),
            ]);
        });
    }

    public static function change(int $releaseId, string $platform, string $action, array $data = []): void
    {
        DB::transaction(function () use ($releaseId, $platform, $action, $data) {
            $release = DB::table('releases')->where('id', $releaseId)->lockForUpdate()->first();
            abort_unless($release, 404);
            $destination = DB::table('distribution_destinations')
                ->where('release_id', $releaseId)->where('platform', $platform)->lockForUpdate()->first();
            abort_unless($destination, 404);
            $from = $destination->status;
            $revisionId = $destination->revision_id;
            if ($action === 'advance') {
                $to = match ($from) {
                    'queued' => 'review', 'review' => 'scheduled', 'scheduled' => 'live',
                    default => null,
                };
                abort_if($to === null, 422, 'Destinația nu poate avansa acum.');
                $note = null;
            } elseif ($action === 'correction') {
                abort_unless(in_array($from, ['queued', 'review', 'scheduled'], true), 422,
                    'Corecția nu este disponibilă în această stare.');
                $to = 'needs_correction';
                $note = $data['note'];
            } elseif ($action === 'resubmit') {
                abort_unless($from === 'needs_correction', 422, 'Destinația nu cere corecții.');
                $latest = DB::table('distribution_revisions')->where('release_id', $releaseId)
                    ->orderByDesc('revision')->first();
                abort_unless($latest, 404);
                abort_if($latest->revision >= 100, 422, 'Limita reviziilor a fost atinsă.');
                $base = json_decode($latest->package, true, flags: JSON_THROW_ON_ERROR);
                $package = self::package($releaseId, $release, [
                    'title' => $data['title'] ?? $base['title'],
                    'release_date' => $data['release_date'] ?? $base['release_date'],
                    'cover_asset_id' => $data['cover_asset_id'] ?? $base['cover']['asset_id'],
                ]);
                $package['correction_for'] = $platform;
                $revisionId = DB::table('distribution_revisions')->insertGetId([
                    'release_id' => $releaseId, 'revision' => $latest->revision + 1,
                    'package' => json_encode($package, JSON_THROW_ON_ERROR), 'created_at' => now(),
                ]);
                DB::table('releases')->where('id', $releaseId)->update([
                    'title' => $package['title'], 'release_date' => $package['release_date'],
                    'draft_version' => DB::raw('draft_version + 1'), 'updated_at' => now(),
                ]);
                $to = 'queued';
                $note = 'Corecție retransmisă în demo (revizia '.($latest->revision + 1).').';
            } else {
                abort(404);
            }
            DB::table('distribution_destinations')->where('id', $destination->id)->update([
                'status' => $to, 'revision_id' => $revisionId,
                'correction_note' => $to === 'needs_correction' ? $note : null,
                'submitted_at' => $action === 'resubmit' ? now() : $destination->submitted_at,
                'updated_at' => now(),
            ]);
            self::event($releaseId, $revisionId, $platform, $from, $to, $note);
            if ($to === 'live' && !DB::table('distribution_destinations')->where('release_id', $releaseId)
                ->where('status', '!=', 'live')->exists()) {
                DB::table('releases')->where('id', $releaseId)->update([
                    'demo_distributed_at' => now(), 'updated_at' => now(),
                ]);
            }
        });
    }

    private static function event(int $releaseId, int $revisionId, string $platform, ?string $from, string $to, ?string $note): void
    {
        DB::table('distribution_events')->insert([
            'release_id' => $releaseId, 'revision_id' => $revisionId, 'platform' => $platform,
            'previous_status' => $from, 'status' => $to, 'note' => $note, 'created_at' => now(),
        ]);
    }
}
