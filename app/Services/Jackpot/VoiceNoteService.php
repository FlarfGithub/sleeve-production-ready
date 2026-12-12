<?php

namespace App\Services\Jackpot;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\Process\Process;

final class VoiceNoteService
{
    public static function ingest(int $releaseId, string $filePath, string $type = 'demo'): array
    {
        abort_unless(in_array($type, ['demo', 'rehearsal', 'commentary']), 422, 'Unknown voice type');
        DB::table('releases')->where('id', $releaseId)->firstOrFail();
        $duration = self::getDuration($filePath);
        $path = 'voice_notes/'.uniqid().'.'.\File::extension($filePath);
        $disk = Storage::disk(config('media.disk'));
        abort_unless($disk->put($path, \File::get($filePath), 'private'), 500, 'Unable to save voice note.');

        try {
            $id = DB::table('voice_notes')->insertGetId([
                'release_id' => $releaseId,
                'type' => $type,
                'audio_path' => $path,
                'duration_ms' => (int) ($duration * 1000),
                'transcript' => null,
                'cue_points' => json_encode([]),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        } catch (\Throwable $exception) {
            $disk->delete($path);
            throw $exception;
        }

        return ['id' => $id, 'duration' => $duration];
    }

    private static function getDuration(string $filePath): float
    {
        $proc = new Process([config('media.ffprobe'), '-v', 'error', '-show_entries', 'format=duration:stream=codec_type', '-of', 'json', $filePath]);
        $proc->setTimeout(30);
        $proc->run();
        $probe = json_decode($proc->getOutput(), true);
        $duration = $probe['format']['duration'] ?? null;
        $hasAudio = collect($probe['streams'] ?? [])->contains(fn ($stream) => ($stream['codec_type'] ?? null) === 'audio');
        abort_unless($proc->isSuccessful() && $hasAudio && is_numeric($duration)
            && is_finite((float) $duration) && (float) $duration > 0, 422, 'Unable to read voice note audio duration.');
        return (float) $duration;
    }

    public static function demo2final(int $demoNoteId, int $finalTrackId): int
    {
        return DB::transaction(function () use ($demoNoteId, $finalTrackId) {
            $demo = DB::table('voice_notes')->where('id', $demoNoteId)->where('type', 'demo')->firstOrFail();
            DB::table('releases')->where('id', $demo->release_id)->lockForUpdate()->firstOrFail();
            $track = DB::table('tracks')->where('id', $finalTrackId)->where('release_id', $demo->release_id)->firstOrFail();

            $recipe = DB::table('jackpot_videos')->where('release_id', $demo->release_id)
                ->where('voice_note_id', $demoNoteId)->where('master_track_id', $finalTrackId)
                ->where('creation_mode', 'voice_note')->where('preset_type', 'demo_to_final')->value('id');
            if ($recipe !== null) return (int) $recipe;
            return DB::table('jackpot_videos')->insertGetId([
                'release_id' => $track->release_id,
                'preset_type' => 'demo_to_final',
                'creation_mode' => 'voice_note',
                'ab_test_group' => 'demo2final_v1',
                'hook_description' => $demo->transcript ?? 'Demo to Final',
                'voice_note_id' => $demoNoteId,
                'master_track_id' => $finalTrackId,
                'retained_3s' => 0,
                'chorus_retained' => 0,
                'release_page_clicks' => 0,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });
    }
}
