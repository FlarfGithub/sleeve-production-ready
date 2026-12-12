<?php

namespace App\Services\Media;

use Illuminate\Filesystem\LocalFilesystemAdapter;
use Illuminate\Support\Facades\Storage;
use LogicException;

final class PrivateMediaUrl
{
    public static function forPath(string $path): string
    {
        $disk = Storage::disk('local');
        if (! $disk instanceof LocalFilesystemAdapter) {
            throw new LogicException('Jackpot requires the private local filesystem adapter.');
        }

        return $disk->temporaryUrl($path, now()->addMinutes(15));
    }
}
