<?php

namespace App\Http\Controllers;

use App\Services\Media\AssetIngestService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AssetController extends Controller
{
    public function upload(Request $request, int $releaseId)
    {
        $data = $request->validate([
            'file' => 'required|file|max:102400',
            'role' => 'required|in:master,cover,phone_clip',
            'rights_consent' => 'required|accepted',
        ]);
        $release = DB::table('releases')->where('id', $releaseId)->first();
        abort_unless($release, 404);
        try {
            $result = DB::transaction(function () use ($request, $release, $releaseId, $data) {
                DB::table('artists')->where('id', $release->artist_id)->lockForUpdate()->first();
                if (DB::table('media_assets')->where('artist_id', $release->artist_id)->count() >= 100) {
                    throw new \RuntimeException('Asset limit');
                }
                return app(AssetIngestService::class)->ingest($request->file('file'), $release->artist_id, $releaseId, $data['role'], true);
            });
            return response()->json(['asset_id' => $result['asset_id'], 'existed' => $result['existed']], $result['existed'] ? 200 : 201);
        } catch (\Throwable $e) {
            report($e);
            return response()->json(['message' => 'Upload rejected. Use a valid MP3/WAV master, PNG/JPEG cover, or MP4/MOV video within the size limits.'], 422);
        }
    }

    public function index(int $releaseId)
    {
        return ['assets' => DB::table('media_assets')->where('release_id', $releaseId)->where('rights_consent', true)
            ->orderByDesc('id')->get(['id', 'role', 'mime_type', 'duration_ms', 'width', 'height', 'created_at'])];
    }
}
