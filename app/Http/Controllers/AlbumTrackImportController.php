<?php

namespace App\Http\Controllers;

use App\Models\Album;
use App\Services\Media\AssetIngestService;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use RuntimeException;

final class AlbumTrackImportController
{
    public function __invoke(Request $request, int $releaseId, AssetIngestService $ingest): array
    {
        $data = $request->validate([
            'album_id' => 'required|integer|min:1',
            'track_id' => 'required|integer|min:1',
            'rights_consent' => 'required|accepted',
        ]);
        $userId = $request->user()->getAuthIdentifier();

        return DB::transaction(function () use ($userId, $data, $releaseId, $ingest) {
            $artist = DB::table('artists')->where('user_id', $userId)->lockForUpdate()->first();
            abort_unless($artist && DB::table('releases')->where('artist_id', $artist->id)->where('id', $releaseId)->exists(), 404);
            $album = Album::where('user_id', $userId)->lockForUpdate()->findOrFail($data['album_id']);
            $track = $album->tracks()->findOrFail($data['track_id']);
            if ($album->preview()['status'] !== 'ready' || $track->duration_ms < 15000) {
                throw ValidationException::withMessages(['track_id' => 'Choose an approved album and at least 15 seconds of audio.']);
            }

            $disk = Storage::disk('local');
            $files = [];
            foreach (['master' => $track->audio_path, 'cover' => $album->cover_path] as $role => $path) {
                // Album paths are private server-side records, never client-supplied file names.
                if (!$disk->fileExists($path)) {
                    throw ValidationException::withMessages(['track_id' => 'The album audio or artwork is unavailable. Reupload it before importing.']);
                }
                $files[$role] = new UploadedFile($disk->path($path), basename($path), test: true);
                if ($files[$role]->getSize() > 100 * 1024 * 1024) {
                    throw ValidationException::withMessages(['track_id' => 'Release files must be at most 100 MiB each.']);
                }
            }
            if (!in_array($files['master']->getMimeType(), ['audio/mpeg', 'audio/wav', 'audio/x-wav', 'audio/wave'], true)) {
                throw ValidationException::withMessages(['track_id' => 'Jackpot accepts MP3 and WAV masters.']);
            }

            $ids = $created = [];
            try {
                foreach ($files as $role => $file) {
                    $asset = $ingest->ingest($file, $artist->id, $releaseId, $role, true, artistAssetLimit: 100);
                    if (!$asset['existed']) {
                        $created[] = $asset['object_key'];
                    }
                    $ids[$role.'_id'] = $asset['asset_id'];
                }
            } catch (\Throwable $error) {
                // Clean up new copies before releasing the artist lock. Never remove a reused asset.
                if ($created) {
                    $disk->delete($created);
                }
                if ($error instanceof RuntimeException && !$error instanceof \PDOException) {
                    throw ValidationException::withMessages(['track_id' => 'Could not import the master and cover. Check their media formats.']);
                }
                throw $error;
            }

            return $ids;
        });
    }
}
