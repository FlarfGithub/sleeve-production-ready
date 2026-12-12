<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class ReleaseTracklistController extends Controller
{
    public function show(int $releaseId): array
    {
        return ['tracks' => DB::table('release_tracklist')->where('release_id', $releaseId)
            ->orderBy('position')->get(['source_asset_id', 'position', 'title', 'primary_artist',
                'featuring', 'credits', 'explicit', 'language', 'territories', 'isrc'])];
    }

    public function save(Request $request, int $releaseId): array
    {
        $data = $request->validate([
            'draft_version' => 'required|integer|min:1',
            'tracks' => 'required|array|min:1|max:50',
            'tracks.*.source_asset_id' => 'required|integer|min:1|distinct',
            'tracks.*.title' => 'required|string|max:180',
            'tracks.*.primary_artist' => 'required|string|max:180',
            'tracks.*.featuring' => 'nullable|string|max:500',
            'tracks.*.credits' => 'nullable|string|max:1000',
            'tracks.*.explicit' => 'required|boolean',
            'tracks.*.language' => 'nullable|string|regex:/^[a-z]{2,3}(-[A-Z]{2})?$/',
            'tracks.*.territories' => 'nullable|string|max:500',
            'tracks.*.isrc' => 'nullable|string|regex:/^[A-Z]{2}[A-Z0-9]{3}[0-9]{7}$/',
        ]);

        $version = DB::transaction(function () use ($releaseId, $data) {
            $release = DB::table('releases')->where('id', $releaseId)->lockForUpdate()->first();
            abort_unless($release, 404);
            abort_if((int) $release->draft_version !== $data['draft_version'], 409,
                'Tracklistul a fost modificat în altă filă. Reîncarcă lansarea.');
            $sources = DB::table('media_assets')->where('release_id', $releaseId)
                ->where('artist_id', $release->artist_id)->where('role', 'master')
                ->where('rights_consent', true)->pluck('id')->map(fn ($id) => (int) $id)->sort()->values()->all();
            $received = collect($data['tracks'])->pluck('source_asset_id')->map(fn ($id) => (int) $id)->sort()->values()->all();
            if ($sources !== $received) {
                throw ValidationException::withMessages(['tracks' => 'Include exact toate fișierele audio originale cu drepturi active.']);
            }
            // Replace the draft list under the release lock. Approved distribution snapshots remain immutable.
            DB::table('release_tracklist')->where('release_id', $releaseId)->delete();
            foreach ($data['tracks'] as $index => $track) {
                DB::table('release_tracklist')->insert([
                    'release_id' => $releaseId, 'source_asset_id' => $track['source_asset_id'],
                    'position' => $index + 1, 'title' => $track['title'],
                    'primary_artist' => $track['primary_artist'],
                    'featuring' => $track['featuring'] ?? null, 'credits' => $track['credits'] ?? null,
                    'explicit' => $track['explicit'], 'language' => $track['language'] ?? null,
                    'territories' => $track['territories'] ?? null, 'isrc' => $track['isrc'] ?? null,
                    'created_at' => now(), 'updated_at' => now(),
                ]);
            }
            DB::table('releases')->where('id', $releaseId)->update([
                'draft_version' => $release->draft_version + 1, 'updated_at' => now(),
            ]);
            return $release->draft_version + 1;
        });
        return ['draft_version' => $version] + $this->show($releaseId);
    }
}
