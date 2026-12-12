<?php

namespace App\Services\Ai;

use Illuminate\Validation\ValidationException;
use Symfony\Component\Process\Process;

final class MediaDuration
{
    public static function check(string $field, string $path, int $maxSeconds): int
    {
        $probe = new Process([config('media.ffprobe'), '-v', 'error', '-protocol_whitelist', 'file,pipe',
            '-show_entries', 'format=duration', '-of', 'default=noprint_wrappers=1:nokey=1',
            $path]);
        $probe->setTimeout(8);
        try {
            $probe->run();
        } catch (\RuntimeException) {
            throw ValidationException::withMessages([$field => 'Media probe failed; provide a valid short local proxy.']);
        }
        $duration = trim($probe->getOutput());
        if (! $probe->isSuccessful() || ! is_numeric($duration) || (float) $duration <= 0 || (float) $duration > $maxSeconds) {
            throw ValidationException::withMessages([$field => 'Media must be a valid clip of at most '.$maxSeconds.' seconds.']);
        }

        return (int) round((float) $duration * 1000);
    }
}
