<?php

namespace App\Services\Jackpot;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class MovingSleeveInput
{
    public static function rules(): array
    {
        return [
            'asset_selections' => 'required|array:master,cover,phone_clip',
            'asset_selections.master' => 'required|array:id',
            'asset_selections.master.id' => 'required|integer|min:1',
            'asset_selections.cover' => 'required|array:id',
            'asset_selections.cover.id' => 'required|integer|min:1',
            'asset_selections.phone_clip' => 'sometimes|required|array:id',
            'asset_selections.phone_clip.id' => 'required_with:asset_selections.phone_clip|integer|min:1',
            'design' => 'sometimes|required|array:layout,zoom,palette',
            'design.layout' => 'required_with:design|string|in:inset,fit,fill',
            'design.zoom' => 'required_with:design|integer:strict|between:100,140',
            'design.palette' => 'required_with:design|string|in:ink,mint,ice,rose',
            'music_cues' => 'sometimes|array:chorus_start_ms',
            'music_cues.chorus_start_ms' => 'sometimes|integer|min:0|max:3600000',
        ];
    }

    public static function selections(int $releaseId, int $artistId, array $data): array
    {
        $selected = [];
        foreach (['master' => 'audio/', 'cover' => 'image/', 'phone_clip' => 'video/'] as $role => $mime) {
            if ($role === 'phone_clip' && !isset($data['asset_selections'][$role])) continue;
            $asset = DB::table('media_assets')->where('id', $data['asset_selections'][$role]['id'])
                ->where('release_id', $releaseId)->where('artist_id', $artistId)
                ->whereIn('role', $role === 'master' ? ['master', 'mastered'] : [$role])
                ->where('rights_consent', true)->first();
            if (!$asset || !str_starts_with($asset->mime_type, $mime)) {
                throw ValidationException::withMessages(['asset_selections' => 'Choose media belonging to this release.']);
            }
            if ($role === 'phone_clip' && ($asset->duration_ms ?? 0) < 3000) {
                throw ValidationException::withMessages(['asset_selections' => 'Choose a clip at least three seconds long.']);
            }
            $selected[$role] = ['id' => $asset->id];
            if ($role === 'master' && ($asset->duration_ms ?? 0) < ($data['music_cues']['chorus_start_ms'] ?? 0) + 15000) {
                throw ValidationException::withMessages(['music_cues' => 'Choose an audio segment at least 15 seconds long.']);
            }
        }

        return $selected;
    }

    public static function draftAssets(int $releaseId, int $artistId): array
    {
        $assets = DB::table('media_assets')->where('release_id', $releaseId)->where('artist_id', $artistId)
            ->where('rights_consent', true)->whereIn('role', ['master', 'cover', 'phone_clip'])->orderByDesc('id')->get();
        $selections = [];
        foreach (['master' => 15000, 'cover' => 0, 'phone_clip' => 3000] as $role => $minimum) {
            $asset = $assets->first(fn ($asset) => $asset->role === $role && ($asset->duration_ms ?? 0) >= $minimum);
            if ($asset) $selections[$role] = ['id' => $asset->id];
        }
        $approved = DB::table('mastering_approvals')->where('release_id', $releaseId)
            ->orderByDesc('approved_at')->orderByDesc('asset_id')->first();
        if ($approved) $selections['master'] = ['id' => $approved->asset_id];
        if (!isset($selections['master'], $selections['cover'])) {
            throw ValidationException::withMessages(['asset_selections' => 'Add a master of at least 15 seconds and artwork.']);
        }

        return $selections;
    }
}
