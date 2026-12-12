<?php

namespace App\Http\Controllers;

use App\Jobs\GenerateMasteringCandidates;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

final class MasteringController extends Controller
{
    public function show(int $releaseId): array
    {
        return [
            'runs' => DB::table('mastering_runs')->where('release_id', $releaseId)
                ->orderByDesc('id')->limit(30)
                ->get(['id', 'source_asset_id', 'status', 'error_message', 'created_at']),
            'candidates' => DB::table('mastering_candidates')->where('release_id', $releaseId)
                ->orderByDesc('id')->limit(100)
                ->get(['id', 'run_id', 'source_asset_id', 'asset_id', 'profile', 'measurements'])
                ->map(fn ($candidate) => [
                    ...((array) $candidate),
                    'measurements' => json_decode($candidate->measurements, true, flags: JSON_THROW_ON_ERROR),
                ]),
            'approvals' => DB::table('mastering_approvals')->where('release_id', $releaseId)
                ->get(['source_asset_id', 'candidate_id', 'asset_id', 'approved_at']),
        ];
    }

    public function start(Request $request, int $releaseId)
    {
        $data = $request->validate(['source_asset_id' => 'required|integer|min:1']);
        $runId = DB::transaction(function () use ($releaseId, $data) {
            $release = DB::table('releases')->where('id', $releaseId)->lockForUpdate()->first();
            abort_unless($release, 404);
            $source = DB::table('media_assets')->where('id', $data['source_asset_id'])
                ->where('release_id', $releaseId)->where('artist_id', $release->artist_id)
                ->where('role', 'master')->where('rights_consent', true)->first();
            abort_unless($source && ($source->duration_ms ?? 0) >= 15000, 422, 'Selectează un fișier audio valid.');
            $active = DB::table('mastering_runs')->where('release_id', $releaseId)
                ->whereIn('status', ['queued', 'running'])->exists();
            abort_if($active, 409, 'Există deja o procesare în curs pentru această lansare.');
            abort_if(DB::table('media_assets')->where('artist_id', $release->artist_id)->count() > 96,
                422, 'Spațiul pentru fișiere este plin.');
            abort_if(DB::table('mastering_runs')->where('release_id', $releaseId)->count() >= 30,
                422, 'Limita procesărilor a fost atinsă.');
            $id = DB::table('mastering_runs')->insertGetId([
                'release_id' => $releaseId, 'source_asset_id' => $source->id,
                'status' => 'queued', 'created_at' => now(), 'updated_at' => now(),
            ]);
            GenerateMasteringCandidates::dispatch($id)->afterCommit();
            return $id;
        });
        return response()->json(['run_id' => $runId, ...$this->show($releaseId)], 202);
    }

    public function approve(Request $request, int $releaseId): array
    {
        $data = $request->validate(['candidate_id' => 'required|integer|min:1']);
        DB::transaction(function () use ($releaseId, $data) {
            $release = DB::table('releases')->where('id', $releaseId)->lockForUpdate()->first();
            abort_unless($release, 404);
            $candidate = DB::table('mastering_candidates as c')
                ->join('mastering_runs as r', 'r.id', '=', 'c.run_id')
                ->join('media_assets as a', 'a.id', '=', 'c.asset_id')
                ->where('c.id', $data['candidate_id'])->where('c.release_id', $releaseId)
                ->where('r.status', 'completed')->whereIn('c.profile', ['warm', 'clear'])
                ->where('a.artist_id', $release->artist_id)->where('a.rights_consent', true)
                ->first(['c.id', 'c.source_asset_id', 'c.asset_id', 'a.object_key']);
            abort_unless($candidate && Storage::disk('local')->exists($candidate->object_key), 422,
                'Varianta procesată nu este disponibilă.');
            DB::table('mastering_approvals')->updateOrInsert([
                'release_id' => $releaseId, 'source_asset_id' => $candidate->source_asset_id,
            ], [
                'candidate_id' => $candidate->id, 'asset_id' => $candidate->asset_id,
                'approved_at' => now(),
            ]);
        });
        return $this->show($releaseId);
    }
}
