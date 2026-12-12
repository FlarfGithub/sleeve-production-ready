<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Persistent local simulation. There is deliberately no external delivery adapter. */
final class DistributionWorkflow
{
    public static function receipt(?string $at, int $releaseId): array
    {
        $rows = DB::table('distribution_destinations as d')
            ->join('distribution_revisions as r', 'r.id', '=', 'd.revision_id')
            ->where('d.release_id', $releaseId)
            ->get(['d.platform', 'd.status', 'd.correction_note', 'r.revision'])
            ->keyBy('platform');
        $legacy = $rows->isEmpty() && $at !== null;
        $statuses = $rows->pluck('status');
        $status = $legacy ? 'distributed' : ($statuses->isEmpty() ? 'draft' :
            ($statuses->contains('needs_correction') ? 'needs_correction' :
            ($statuses->every(fn ($s) => $s === 'live') ? 'distributed' : 'queued')));

        return [
            'mode' => 'simulated', 'status' => $status, 'distributed_at' => $at,
            'revision' => DB::table('distribution_revisions')->where('release_id', $releaseId)->max('revision'),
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
        $approved = DB::table('mastering_approvals as a')
            ->join('media_assets as m', 'm.id', '=', 'a.asset_id')
            ->where('a.release_id', $releaseId)->orderBy('a.source_asset_id')
            ->get(['a.source_asset_id', 'a.candidate_id', 'a.asset_id', 'm.sha256']);
        $sources = DB::table('media_assets')->where('release_id', $releaseId)
            ->where('role', 'master')->where('rights_consent', true)->pluck('id');
        $cover = DB::table('media_assets')->where('release_id', $releaseId)
            ->where('role', 'cover')->where('rights_consent', true)
            ->when(isset($metadata['cover_asset_id']), fn ($query) => $query->where('id', $metadata['cover_asset_id']))
            ->orderByDesc('id')->first();
        $issues = [];
        if ($sources->isEmpty()) $issues[] = 'Adaugă fișierul audio al lansării.';
        if ($sources->diff($approved->pluck('source_asset_id'))->isNotEmpty()) {
            $issues[] = 'Aprobă o variantă de mastering pentru fiecare fișier audio.';
        }
        if (!$cover) $issues[] = 'Selectează o copertă validă a lansării.';
        if ($issues) throw ValidationException::withMessages(['release' => $issues]);

        return [
            'title' => $metadata['title'] ?? $release->title,
            'release_type' => $release->release_type,
            'release_date' => $metadata['release_date'] ?? $release->release_date,
            'cover' => ['asset_id' => $cover->id, 'sha256' => $cover->sha256, 'artist_approved' => true],
            'tracks' => $approved->map(fn ($item) => [
                'source_asset_id' => $item->source_asset_id, 'candidate_id' => $item->candidate_id,
                'master_asset_id' => $item->asset_id, 'sha256' => $item->sha256,
            ])->all(),
            'simulated' => true,
        ];
    }

    public static function submit(int $releaseId, array $data): void
    {
        DB::transaction(function () use ($releaseId, $data) {
            $release = DB::table('releases')->where('id', $releaseId)->lockForUpdate()->first();
            abort_unless($release, 404);
            abort_if(DB::table('distribution_revisions')->where('release_id', $releaseId)->exists(),
                409, 'Lansarea a fost trimisă deja. Folosește fluxul de corecții.');
            $package = self::package($releaseId, $release, $data);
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
                'title' => $package['title'], 'release_date' => $package['release_date'], 'updated_at' => now(),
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
                    'title' => $package['title'], 'release_date' => $package['release_date'], 'updated_at' => now(),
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
