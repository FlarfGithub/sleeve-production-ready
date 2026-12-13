<?php

namespace App\Http\Controllers;

use App\Services\Media\AssetIngestService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AssetController extends Controller
{
    public const MAX_UPLOAD_KIB = 200 * 1024;

    public function upload(Request $request, int $releaseId)
    {
        $data = $request->validate([
            'file' => 'required|file|max:'.self::MAX_UPLOAD_KIB,
            'role' => 'required|in:master,cover,phone_clip,bts,music_video,early_demo,voice_note,stem,instrumental,mockup',
            'rights_consent' => 'required|accepted',
        ]);
        $release = DB::table('releases')->where('id', $releaseId)->first();
        abort_unless($release, 404);
        try {
            $result = DB::transaction(function () use ($request, $release, $releaseId, $data) {
                DB::table('artists')->where('id', $release->artist_id)->lockForUpdate()->first();
                return app(AssetIngestService::class)->ingest($request->file('file'), $release->artist_id, $releaseId, $data['role'], true, artistAssetLimit: 100);
            });
            return response()->json(['asset_id' => $result['asset_id'], 'existed' => $result['existed']], $result['existed'] ? 200 : 201);
        } catch (ValidationException $error) {
            throw $error;
        } catch (\Throwable $e) {
            report($e);
            return response()->json(['message' => 'Upload rejected. Use a valid MP3/WAV master, PNG/JPEG cover, or MP4/MOV video within the size limits.'], 422);
        }
    }

    public function index(int $releaseId)
    {
        $assets = DB::table('media_assets as m')
            ->join('releases as r', 'r.id', '=', 'm.release_id')
            ->where('m.release_id', $releaseId)->whereColumn('m.artist_id', 'r.artist_id')
            ->where('m.rights_consent', true)
            ->orderByDesc('m.id')->get(['m.id', 'm.role', 'm.mime_type', 'm.duration_ms', 'm.width', 'm.height', 'm.created_at']);

        // Mastering creates several candidates. Only an artist's choice can start a new ad.
        $approved = DB::table('mastering_approvals')->where('release_id', $releaseId)
            ->whereIn('asset_id', $assets->where('role', 'mastered')->pluck('id'))
            ->orderByDesc('approved_at')->orderByDesc('asset_id')->value('asset_id');

        return response()->json(['assets' => $assets] + ($approved ? ['approvedMasterId' => $approved] : []))
            ->header('Cache-Control', 'private, no-store');
    }
}
