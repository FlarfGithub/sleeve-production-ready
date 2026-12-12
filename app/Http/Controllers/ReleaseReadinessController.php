<?php

namespace App\Http\Controllers;

use App\Services\DistributionWorkflow;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class ReleaseReadinessController extends Controller
{
    public function __invoke(Request $request, int $releaseId): array
    {
        $data = $request->validate(['cover_asset_id' => 'sometimes|integer|min:1']);
        $release = DB::table('releases')->where('id', $releaseId)->first();
        abort_unless($release, 404);

        try {
            $package = DistributionWorkflow::package($releaseId, $release, $data);
            return ['ready' => true, 'issues' => [],
                'tracks' => count($package['tracks']), 'cover_asset_id' => $package['cover']['asset_id']];
        } catch (ValidationException $exception) {
            return ['ready' => false, 'issues' => collect($exception->errors())->flatten()->values()->all(),
                'tracks' => 0, 'cover_asset_id' => $data['cover_asset_id'] ?? null];
        }
    }
}
