<?php

namespace App\Http\Controllers;

use App\Services\DistributionWorkflow;
use App\Services\Jackpot\ReleasePair;
use App\Services\DistributionAllowance;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

final class DistributionController extends Controller
{
    public function show(int $releaseId): array
    {
        $release = DB::table('releases')->where('id', $releaseId)->firstOrFail();
        return [
            'terms' => app(DistributionAllowance::class)->terms(auth()->id(), $release->source_album_id, $releaseId),
            'distribution' => DistributionWorkflow::receipt($release->demo_distributed_at, $releaseId),
            'revisions' => DB::table('distribution_revisions')->where('release_id', $releaseId)
                ->orderByDesc('revision')->limit(20)->get(['id', 'revision', 'package', 'created_at'])
                ->map(fn ($row) => [
                    'revision' => $row->revision,
                    'package' => json_decode($row->package, true, flags: JSON_THROW_ON_ERROR),
                    'created_at' => $row->created_at,
                ]),
            'events' => DB::table('distribution_events')->where('release_id', $releaseId)
                ->orderByDesc('id')->limit(40)
                ->get(['platform', 'previous_status', 'status', 'note', 'created_at']),
        ];
    }

    public function submit(Request $request, int $releaseId): array
    {
        $catalog = array_column(\App\Services\SimulatedDistribution::catalog(), 'platform');
        $data = $request->validate([
            'title' => 'sometimes|required|string|max:180',
            'release_date' => 'nullable|date',
            'cover_asset_id' => 'required|integer|min:1',
            'artwork_approved' => 'required|accepted',
            'platforms' => 'required|array|min:1|max:40',
            'platforms.*' => ['required', 'string', 'distinct', Rule::in($catalog)],
        ] + ReleasePair::rules());
        DB::transaction(function () use ($releaseId, $data, $request) {
            DistributionWorkflow::submit($releaseId, $data, $request->user()->id);
            if (isset($data['jackpot'])) {
                app(ReleasePair::class)->start($releaseId, $request->user()->id, $data['jackpot']);
            }
        });
        return $this->show($releaseId);
    }

    public function advance(int $releaseId, string $platform): array
    {
        DistributionWorkflow::change($releaseId, $platform, 'advance');
        return $this->show($releaseId);
    }

    public function correction(Request $request, int $releaseId, string $platform): array
    {
        $data = $request->validate(['note' => 'required|string|min:3|max:500']);
        DistributionWorkflow::change($releaseId, $platform, 'correction', $data);
        return $this->show($releaseId);
    }

    public function resubmit(Request $request, int $releaseId, string $platform): array
    {
        $data = $request->validate([
            'title' => 'required|string|max:180',
            'release_date' => 'nullable|date',
            'cover_asset_id' => 'sometimes|required|integer|min:1',
            'artwork_approved' => 'required_with:cover_asset_id|accepted',
        ]);
        DistributionWorkflow::change($releaseId, $platform, 'resubmit', $data);
        return $this->show($releaseId);
    }
}
