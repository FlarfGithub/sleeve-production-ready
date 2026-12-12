<?php

namespace App\Services\Media;

use Illuminate\Filesystem\FilesystemAdapter;

final class StoredAssetIntegrity
{
    public static function matches(object $asset, FilesystemAdapter $disk): bool
    {
        if (!$disk->fileExists($asset->object_key)) return false;

        $digest = @hash_file('sha256', $disk->path($asset->object_key));

        return $digest !== false && hash_equals($asset->sha256, $digest);
    }
}
