<?php

namespace App\Services\Media;

use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\File\File;
use Symfony\Component\Process\Process;
use Symfony\Component\Process\Exception\ProcessTimedOutException;

class AlbumMedia
{
    public const MAX_AUDIO_BYTES = 200 * 1024 * 1024;

    public function duration(File $audio): int
    {
        // Never let a disguised playlist make network requests or follow other files.
        $probe = new Process([
            config('media.ffprobe'), '-v', 'error', '-protocol_whitelist', 'file', '-format_whitelist', 'mp3,wav,flac',
            '-select_streams', 'a:0', '-show_entries', 'stream=codec_type:format=duration',
            '-of', 'json', $audio->getRealPath(),
        ]);
        $probe->setTimeout(15);
        try {
            $probe->run();
        } catch (ProcessTimedOutException) {
            throw ValidationException::withMessages(['audio' => 'Audio analysis timed out.']);
        }
        abort_if($probe->getExitCode() === 127, 503, 'FFprobe is required.');
        $info = json_decode($probe->getOutput(), true);
        $ms = (int) round((float) ($info['format']['duration'] ?? 0) * 1000);
        if (! $probe->isSuccessful() || ($info['streams'][0]['codec_type'] ?? null) !== 'audio' || $ms < 1 || $ms > 3600000) {
            throw ValidationException::withMessages(['audio' => 'Choose a valid audio track up to one hour long.']);
        }

        return $ms;
    }

    /** @return list<float> */
    public function peaks(string $path, int $durationMs): array
    {
        $disk = Storage::disk('local');
        abort_unless($disk->exists($path), 404);

        // Keep PCM inside FFmpeg. At 24 kHz each window spans roughly 1/240 of the track.
        $windows = 240;
        $samples = (int) ceil(24 * $durationMs / $windows);
        $process = new Process([
            config('media.ffmpeg'), '-nostdin', '-v', 'quiet', '-threads', '1', '-filter_threads', '1',
            '-protocol_whitelist', 'file', '-format_whitelist', 'mp3,wav,flac', '-i', $disk->path($path),
            '-map', '0:a:0', '-af', "aresample=24000,asetnsamples=n=$samples:p=0,"
                .'astats=metadata=1:reset=1:measure_perchannel=none:measure_overall=Peak_level,'
                .'ametadata=mode=print:key=lavfi.astats.Overall.Peak_level:file=-',
            '-frames:a', (string) $windows, '-f', 'null', '-',
        ]);
        $process->setTimeout(10);
        try {
            $process->run();
        } catch (ProcessTimedOutException) {
            return [];
        }
        if (! $process->isSuccessful()) {
            return [];
        }

        preg_match_all('/lavfi\.astats\.Overall\.Peak_level=(\S+)/', $process->getOutput(), $matches);

        return array_map(static fn (string $db): float => is_numeric($db)
            ? round(min(1, 10 ** ((float) $db / 20)), 4) : 0.0, array_slice($matches[1], 0, $windows));
    }

    public function send(?string $path): BinaryFileResponse
    {
        $disk = Storage::disk('local');
        abort_unless($path && $disk->exists($path), 404);

        return response()->file($disk->path($path), [
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Type' => mime_content_type($disk->path($path)),
        ])->setPrivate();
    }
}
