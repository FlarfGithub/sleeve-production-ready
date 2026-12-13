<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

final class RemoveJackpotAssetController
{
    public function __invoke(Request $request, int $releaseId, int $assetId): Response
    {
        return DB::transaction(function () use ($request, $releaseId, $assetId) {
            $artist = DB::table('artists')->where('user_id', $request->user()->id)->lockForUpdate()->first();
            $release = $artist ? DB::table('releases')->where('artist_id', $artist->id)
                ->where('id', $releaseId)->lockForUpdate()->first() : null;
            abort_unless($release, 404);
            $asset = DB::table('media_assets')->where('artist_id', $artist->id)->where('release_id', $releaseId)
                ->where('id', $assetId)->where('rights_consent', true)->lockForUpdate()->first();
            abort_unless($asset, 404);
            $primary = in_array($asset->role, ['master', 'cover'], true);
            if ($primary) {
                abort_unless($request->integer('draft_version') === (int) $release->draft_version,
                    409, 'Reload the release before deleting this file.');
                abort_if(DB::table('mastering_runs')->where('source_asset_id', $assetId)->exists(),
                    409, 'This file belongs to a mastering run.');
                foreach (DB::table('distribution_revisions')->where('release_id', $releaseId)->cursor() as $revision) {
                    $package = json_decode($revision->package, true, flags: JSON_THROW_ON_ERROR);
                    abort_if((int) ($package['cover']['asset_id'] ?? 0) === $assetId
                        || collect($package['tracks'] ?? [])->contains('source_asset_id', $assetId),
                        409, 'This file belongs to a distribution revision.');
                }
            } else {
                abort_unless(in_array($asset->role, ['phone_clip', 'bts', 'music_video', 'voice_note', 'early_demo', 'stem', 'instrumental', 'mockup'], true), 409,
                    'Generated files are managed by the studio.');
            }

            foreach (JackpotDraftController::revisions($releaseId) as $revision) {
                $this->checkReferences($revision['draft'], $assetId);
            }
            $timelines = DB::table('jackpot_timelines as t')->join('jackpot_projects as p', 'p.id', '=', 't.project_id')
                ->where('p.release_id', $releaseId)->select('t.timeline_data')->cursor();
            foreach ($timelines as $timeline) {
                $this->checkReferences(json_decode($timeline->timeline_data, true, flags: JSON_THROW_ON_ERROR), $assetId);
            }

            DB::table('media_assets')->where('id', $assetId)->delete();
            if ($primary) {
                // A removed original also drops its draft track through the foreign key.
                DB::table('releases')->where('id', $releaseId)->increment('draft_version', 1, ['updated_at' => now()]);
            }
            // Reuploads reuse the digest path. Recheck under the same lock after commit.
            DB::afterCommit(function () use ($asset) {
                DB::transaction(function () use ($asset) {
                    DB::table('artists')->where('id', $asset->artist_id)->lockForUpdate()->first();
                    if (!DB::table('media_assets')->where('object_key', $asset->object_key)->exists()) {
                        Storage::disk('local')->delete($asset->object_key);
                    }
                });
            });
            return response()->noContent();
        });
    }

    private function checkReferences(array $document, int $id): void
    {
        $used = isset($document['sources'][$id])
            || collect($document['asset_selections'] ?? [])->contains(fn ($item) => (int) ($item['id'] ?? 0) === $id);
        array_walk_recursive($document, function ($value, $key) use ($id, &$used) {
            if (in_array($key, ['assetId', 'master', 'cover'], true) && (int) $value === $id) $used = true;
        });
        abort_if($used, 409, 'This file belongs to a saved Jackpot edit or export.');
    }
}
