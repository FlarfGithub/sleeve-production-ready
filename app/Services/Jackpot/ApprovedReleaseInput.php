<?php

namespace App\Services\Jackpot;

use App\Services\Media\StoredAssetIntegrity;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

final class ApprovedReleaseInput
{
    public static function latest(int $releaseId, int $artistId): ?array
    {
        $revision = DB::table('distribution_revisions')->where('release_id', $releaseId)
            ->orderByDesc('revision')->first(['id', 'revision', 'package']);
        if (!$revision) return null;

        $package = json_decode($revision->package, true, flags: JSON_THROW_ON_ERROR);
        $assets = [
            'master' => [
                'id' => $package['tracks'][0]['master_asset_id'] ?? null,
                'sha256' => $package['tracks'][0]['sha256'] ?? null,
            ],
            'cover' => [
                'id' => $package['cover']['asset_id'] ?? null,
                'sha256' => $package['cover']['sha256'] ?? null,
            ],
        ];
        $media = DB::table('media_assets')->where('release_id', $releaseId)->where('artist_id', $artistId)
            ->where('rights_consent', true)->whereIn('id', array_column($assets, 'id'))->get()->keyBy('id');
        $disk = Storage::disk('local');
        foreach (['master' => 'mastered', 'cover' => 'cover'] as $role => $expectedRole) {
            $reference = $assets[$role];
            $asset = $media->get($reference['id']);
            if (!$asset || $asset->role !== $expectedRole || $asset->sha256 !== $reference['sha256']
                || !StoredAssetIntegrity::matches($asset, $disk)) {
                throw ValidationException::withMessages([
                    'asset_selections' => 'The approved release master or artwork is no longer available.',
                ]);
            }
        }

        return ['id' => $revision->id, 'number' => $revision->revision, 'assets' => $assets];
    }
}
