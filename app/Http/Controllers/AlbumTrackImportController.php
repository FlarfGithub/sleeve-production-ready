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
            $release = $artist ? DB::table('releases')->where('artist_id', $artist->id)
                ->where('id', $releaseId)->lockForUpdate()->first() : null;
            abort_unless($release, 404);
            $album = Album::where('user_id', $userId)->lockForUpdate()->findOrFail($data['album_id']);
            $track = $album->tracks()->findOrFail($data['track_id']);
            if ($album->preview()['status'] !== 'ready' || $track->duration_ms < 15000) {
                throw ValidationException::withMessages(['track_id' => 'Choose an approved album and at least 15 seconds of audio.']);
            }

            $disk = Storage::disk('local');
            $files = [];
            foreach (['master' => $track->audioPath(), 'cover' => $album->cover_path] as $role => $path) {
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
                if ($track->use_master) {
                    // Keep the two release roles independent, using identical approved audio.
                    $files['mastered'] = $files['master'];
                }
                foreach ($files as $role => $file) {
                    $asset = $ingest->ingest($file, $artist->id, $releaseId, $role, true, artistAssetLimit: 100);
                    if (!$asset['existed']) {
                        $created[] = $asset['object_key'];
                    }
                    $ids[$role.'_id'] = $asset['asset_id'];
                }
                if ($track->use_master) {
                    $this->registerMaster($releaseId, $ids['master_id'], $ids['mastered_id'], $track->master_metrics);
                    unset($ids['mastered_id']);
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

            // Importing the same approved track twice is idempotent. Preserve any
            // ordering and edits already saved in the release tracklist.
            $existing = DB::table('release_tracklist')->where('release_id', $releaseId)
                ->where('source_asset_id', $ids['master_id'])->exists();
            if (!$existing) {
                $positions = DB::table('release_tracklist')->where('release_id', $releaseId)
                    ->pluck('position')->map(fn ($position) => (int) $position)->all();
                $position = (int) $track->position;
                if ($position < 1 || in_array($position, $positions, true)) {
                    $position = $positions ? max($positions) + 1 : 1;
                }
                DB::table('release_tracklist')->insert([
                    'release_id' => $releaseId, 'source_asset_id' => $ids['master_id'],
                    'position' => $position, 'title' => $track->title,
                    'primary_artist' => $album->artist,
                    'credits' => $album->artist,
                    'explicit' => false, 'created_at' => now(), 'updated_at' => now(),
                ]);
                DB::table('releases')->where('id', $releaseId)->update([
                    'draft_version' => $release->draft_version + 1, 'updated_at' => now(),
                ]);
            }

            return $ids + ['draft_version' => (int) $release->draft_version + ($existing ? 0 : 1)];
        });
    }

    private function registerMaster(int $releaseId, int $source, int $asset, array $metrics): void
    {
        $identity = ['release_id' => $releaseId, 'source_asset_id' => $source];
        if (DB::table('mastering_candidates')->where($identity)->where('profile', 'automatic')->exists()) {
            return;
        }
        $record = $identity + ['created_at' => now(), 'updated_at' => now()];
        $run = DB::table('mastering_runs')->insertGetId($record + ['status' => 'completed']);
        DB::table('mastering_candidates')->insert($record + [
            'run_id' => $run, 'asset_id' => $asset, 'profile' => 'automatic',
            'measurements' => json_encode($metrics, JSON_THROW_ON_ERROR),
        ]);
    }
}
