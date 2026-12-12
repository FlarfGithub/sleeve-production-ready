<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class Distribution
{
    public const PLATFORMS = ['spotify', 'apple_music', 'bandcamp', 'youtube_music'];

    public static function submit(int $releaseId, array $platforms, array $package): array
    {
        $platforms = array_values(array_unique($platforms));
        sort($platforms);
        abort_if($platforms === [] || array_diff($platforms, self::PLATFORMS), 422, 'Choose supported platforms.');
        return DB::transaction(function () use ($releaseId, $platforms, $package) {
            $release = DB::table('releases')->where('id', $releaseId)->lockForUpdate()->firstOrFail();
            $existing = DB::table('distribution_submissions')->where('release_id', $releaseId)
                ->where('revision', $release->current_revision ?? 0)->orderBy('platform')->get();
            if ($existing->isNotEmpty() && $existing->pluck('platform')->all() === $platforms
                && $existing->every(fn ($sub) => in_array($sub->status, ['queued', 'submitted', 'scheduled', 'live'], true)
                    && json_decode($sub->approved_package ?? 'null', true) === $package)) {
                return ['revision' => $release->current_revision, 'submissions' => $existing->map(fn ($sub) => [
                    'id' => $sub->id, 'platform' => $sub->platform, 'status' => $sub->status,
                ])->all()];
            }
            $revision = ($release->current_revision ?? 0) + 1;

            DB::table('releases')->where('id', $releaseId)->update([
                'submission_status' => 'submitted',
                'submitted_at' => now(),
                'current_revision' => $revision,
            ]);

            $submissions = [];
            foreach ($platforms as $platform) {
                abort_unless(in_array($platform, self::PLATFORMS), 422, "Unknown platform: $platform");
                $id = DB::table('distribution_submissions')->insertGetId([
                    'release_id' => $releaseId,
                    'revision' => $revision,
                    'platform' => $platform,
                    'status' => 'queued',
                    'approved_package' => json_encode($package),
                    'submitted_at' => now(),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
                $submissions[] = ['id' => $id, 'platform' => $platform, 'status' => 'queued'];
            }

            DB::table('releases')->where('id', $releaseId)->update([
                'submission_history' => json_encode(array_merge(
                    json_decode($release->submission_history ?? '[]', true) ?? [],
                    [['revision' => $revision, 'platforms' => $platforms, 'submitted_at' => now()]]
                )),
            ]);

            return ['revision' => $revision, 'submissions' => $submissions];
        });
    }

    public static function simulateProgress(int $submissionId): void
    {
        DB::transaction(function () use ($submissionId) {
            $sub = DB::table('distribution_submissions')->where('id', $submissionId)->lockForUpdate()->first();
            if (!$sub) return;

            $statuses = match ($sub->status) {
                'queued' => 'submitted',
                'submitted' => 'scheduled',
                'scheduled' => 'live',
                default => null,
            };

            if ($statuses) {
                DB::table('distribution_submissions')->where('id', $submissionId)->update([
                    'status' => $statuses,
                    'live_at' => $statuses === 'live' ? now() : null,
                    'platform_reference_id' => $statuses === 'live' ? 'demo_'.Str::random(16) : null,
                    'metadata' => json_encode(['store_url' => url('/demo/release/'.$sub->release_id.'/'.$sub->platform)]),
                    'updated_at' => now(),
                ]);
            }
        });
    }

    public static function requestCorrection(int $submissionId, array $corrections): void
    {
        DB::transaction(function () use ($submissionId, $corrections) {
            $sub = DB::table('distribution_submissions')->where('id', $submissionId)->lockForUpdate()->firstOrFail();
            DB::table('distribution_submissions')->where('id', $submissionId)->update(['status' => 'correction_needed', 'updated_at' => now()]);

            foreach ($corrections as $field => $data) {
                DB::table('distribution_corrections')->insert([
                    'submission_id' => $submissionId,
                    'field' => $field,
                    'original_value' => $data['original'] ?? '',
                    'corrected_value' => $data['corrected'] ?? '',
                    'reason' => $data['reason'] ?? null,
                    'corrected_at' => now(),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        });
    }

    public static function summary(object $release): array
    {
        $submissions = DB::table('distribution_submissions')->where('release_id', $release->id)
            ->orderByDesc('revision')->orderByDesc('id')->get();
        return [
            'status' => $release->submission_status,
            'revision' => $release->current_revision ?? 0,
            'platforms' => $submissions->groupBy('platform')->map(fn ($group) => [
                'platform' => $group->first()->platform,
                'status' => $group->first()->status,
                'live_at' => $group->first()?->live_at,
            ])->values(),
            'history' => json_decode($release->submission_history ?? '[]', true),
        ];
    }
}
