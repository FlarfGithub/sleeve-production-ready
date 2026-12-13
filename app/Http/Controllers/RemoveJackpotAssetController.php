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
            abort_unless($artist && DB::table('releases')->where('artist_id', $artist->id)
                ->where('id', $releaseId)->lockForUpdate()->first(), 404);
            $asset = DB::table('media_assets')->where('artist_id', $artist->id)->where('release_id', $releaseId)
                ->where('id', $assetId)->where('rights_consent', true)->lockForUpdate()->first();
            abort_unless($asset, 404);
            abort_unless(in_array($asset->role, ['phone_clip', 'bts', 'music_video', 'voice_note', 'early_demo', 'stem', 'instrumental', 'mockup'], true), 409,
                'Only supplementary Jackpot files can be removed.');

            foreach (JackpotDraftController::revisions($releaseId) as $revision) {
                $this->checkReferences($revision['draft'], $assetId);
            }
            $timelines = DB::table('jackpot_timelines as t')->join('jackpot_projects as p', 'p.id', '=', 't.project_id')
                ->where('p.release_id', $releaseId)->select('t.timeline_data')->cursor();
            foreach ($timelines as $timeline) {
                $this->checkReferences(json_decode($timeline->timeline_data, true, flags: JSON_THROW_ON_ERROR), $assetId);
            }

            DB::table('media_assets')->where('id', $assetId)->delete();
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
            if ($key === 'assetId' && (int) $value === $id) $used = true;
        });
        abort_if($used, 409, 'This file belongs to a saved Jackpot edit or export.');
    }
}
