<?php

namespace App\Http\Controllers;

use App\Services\Jackpot\MovingSleeveInput;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class JackpotDraftController extends Controller
{
    public function show(int $releaseId): JsonResponse
    {
        $settings = DB::table('jackpot_drafts')->where('release_id', $releaseId)->value('settings');
        $draft = $settings === null ? null : json_decode($settings, true, flags: JSON_THROW_ON_ERROR);
        if ($draft !== null) {
            // Consent and asset availability can change after the last save.
            $this->checkAssets($releaseId, $draft);
        }

        return response()->json(['draft' => $draft])->header('Cache-Control', 'private, no-store');
    }

    public function update(Request $request, int $releaseId): JsonResponse
    {
        $draft = $request->validate([
            'variant' => 'required|string|in:A,B',
            'design' => 'required|array:layout,zoom,palette',
            'music_cues' => 'required|array:chorus_start_ms',
            'music_cues.chorus_start_ms' => 'required|integer:strict|min:0|max:3600000',
        ] + MovingSleeveInput::rules());
        $draft['asset_selections'] = $this->checkAssets($releaseId, $draft);
        DB::table('jackpot_drafts')->upsert([[
            'release_id' => $releaseId,
            'settings' => json_encode($draft, JSON_THROW_ON_ERROR),
            'created_at' => now(), 'updated_at' => now(),
        ]], ['release_id'], ['settings', 'updated_at']);

        return response()->json(['draft' => $draft])->header('Cache-Control', 'private, no-store');
    }

    private function checkAssets(int $releaseId, array $draft): array
    {
        $artistId = DB::table('releases')->where('id', $releaseId)->value('artist_id');
        abort_unless($artistId, 404);

        return MovingSleeveInput::selections($releaseId, $artistId, $draft);
    }
}
