<?php

namespace App\Http\Controllers;

use App\Services\Media\AssetIngestService;
use App\Services\Media\PrivateMediaUrl;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DemoAssetController extends Controller
{
    /**
     * Upload a media asset for a release
     */
    public function upload(Request $request, int $releaseId)
    {
        $data = $request->validate([
            'file' => 'required|file|max:512000', // 500MB
            'role' => 'required|string|in:master,cover,voice_note,early_demo,music_video,bts,phone_clip,original',
            'rights_consent' => 'required|accepted',
        ]);

        $release = DB::table('releases')->where('id', $releaseId)->first();

        if (!$release) {
            abort(404, 'Release not found');
        }

        $ingestService = new AssetIngestService();

        try {
            $result = DB::transaction(function () use ($request, $release, $releaseId, $data, $ingestService) {
                DB::table('artists')->where('id', $release->artist_id)->lockForUpdate()->first();
                return $ingestService->ingest($request->file('file'), $release->artist_id, $releaseId, $data['role'], true);
            });

            // Generate proxy for video assets
            if ($data['role'] === 'music_video' || in_array($data['role'], ['phone_clip', 'bts'])) {
                try {
                    $proxyKey = $ingestService->generateProxy($result['asset_id']);
                    $result['proxy_url'] = $proxyKey ? PrivateMediaUrl::forPath($proxyKey) : null;
                } catch (\Exception $e) {
                    // Proxy generation failed, but asset is uploaded
                    report($e);
                }
            }

            return response()->json([
                'asset_id' => $result['asset_id'],
                'existed' => $result['existed'],
                'url' => PrivateMediaUrl::forPath($result['object_key']),
                'metadata' => $result['metadata'] ?? [],
                'proxy_url' => $result['proxy_url'] ?? null,
            ], $result['existed'] ? 200 : 201);

        } catch (\Illuminate\Validation\ValidationException $e) {
            throw $e;
        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Asset upload failed',
                'message' => get_class($e) === \RuntimeException::class ? $e->getMessage() : 'Unable to process this file.',
            ], 422);
        }
    }

    /**
     * List assets for a release
     */
    public function index(int $releaseId)
    {
        $assets = DB::table('media_assets')
            ->where('release_id', $releaseId)
            ->orderByDesc('created_at')
            ->get()
            ->map(function ($asset) {
                return [
                    'id' => $asset->id,
                    'role' => $asset->role,
                    'mime_type' => $asset->mime_type,
                    'duration_ms' => $asset->duration_ms,
                    'width' => $asset->width,
                    'height' => $asset->height,
                    'orientation' => $asset->orientation,
                    'url' => PrivateMediaUrl::forPath($asset->object_key),
                    'created_at' => $asset->created_at,
                ];
            });

        return response()->json(['assets' => $assets]);
    }
}
