<?php

namespace App\Http\Controllers;

use App\Services\Jackpot\MovingSleeveInput;
use App\Services\Jackpot\StudioSequence;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class JackpotDraftController extends Controller
{
    public static function revisions(int $releaseId): array
    {
        $raw = DB::table('jackpot_drafts')->where('release_id', $releaseId)->value('settings');
        if (!$raw) return [];
        $value = json_decode($raw, true, flags: JSON_THROW_ON_ERROR);
        // Keep one bounded private edit history per release. Legacy settings are revision 1.
        return $value['history'] ?? [['version'=>1,'parent'=>null,'draft'=>$value]];
    }

    private function responseFor(Request $request, array $history): JsonResponse
    {
        $head = $history[0] ?? null;
        $payload = ['draft'=>$head['draft'] ?? null];
        if ($request->boolean('studio')) {
            $payload += ['version'=>$head['version'] ?? 0, 'history'=>$history];
        }
        return response()->json($payload)->header('Cache-Control', 'private, no-store');
    }

    public function show(Request $request, int $releaseId): JsonResponse
    {
        $history = $this->revisions($releaseId);
        if ($history) $this->checkAssets($releaseId, $history[0]['draft']);
        return $this->responseFor($request, $history);
    }

    public function update(Request $request, int $releaseId): JsonResponse
    {
        $draft = $request->validate([
            'variant' => $request->input('sequence.batch') === true ? 'required|string|in:A,B,C' : 'required|string|in:A,B',
            'design' => 'required|array:layout,zoom,palette',
            'music_cues' => 'required|array:chorus_start_ms',
            'music_cues.chorus_start_ms' => 'required|integer:strict|min:0|max:3600000',
        ] + MovingSleeveInput::rules() + StudioSequence::rules());
        $version = $request->validate([
            'version' => 'required_with:sequence|integer:strict|min:0',
            'parent' => 'sometimes|integer:strict|min:1',
        ]);
        return DB::transaction(function () use ($request, $releaseId, $draft, $version) {
            DB::table('releases')->where('id', $releaseId)->lockForUpdate()->first();
            $draft['asset_selections'] = $this->checkAssets($releaseId, $draft);
            $history = $this->revisions($releaseId);
            $last = $history[0]['version'] ?? 0;
            abort_if(($version['version'] ?? $last) !== $last || (!isset($version['version']) && isset($history[0]['draft']['sequence'])),
                409, 'Draft changed in another tab. Reload before saving.');
            $parent = $version['parent'] ?? $last;
            abort_if($parent && !in_array($parent, array_column($history, 'version'), true), 409, 'Revision no longer available.');
            $base = collect($history)->firstWhere('version', $parent);
            StudioSequence::checkPins($base['draft']['sequence'] ?? [], $draft['sequence'] ?? []);
            if (($history[0]['draft'] ?? null) != $draft) {
                array_unshift($history, ['version'=>$last+1,'parent'=>$parent ?: null,'draft'=>$draft]);
                $history = array_slice($history, 0, 15);
                DB::table('jackpot_drafts')->upsert([[
                    'release_id' => $releaseId, 'settings' => json_encode(['history'=>$history], JSON_THROW_ON_ERROR),
                    'created_at' => now(), 'updated_at' => now(),
                ]], ['release_id'], ['settings', 'updated_at']);
            }
            return $this->responseFor($request, $history);
        });
    }

    private function checkAssets(int $releaseId, array $draft): array
    {
        $artistId = DB::table('releases')->where('id', $releaseId)->value('artist_id');
        abort_unless($artistId, 404);
        $selected = MovingSleeveInput::selections($releaseId, $artistId, $draft);
        StudioSequence::validate($releaseId, $artistId, $draft);
        return $selected;
    }
}
