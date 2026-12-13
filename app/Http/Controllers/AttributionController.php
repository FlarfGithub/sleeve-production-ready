<?php

namespace App\Http\Controllers;

use App\Services\ReleaseCampaign;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class AttributionController extends Controller
{
    public function createLink(Request $request, int $releaseId)
    {
        $data = $request->validate(['job_id' => 'required|integer']);
        $path = DB::transaction(function () use ($releaseId, $data) {
            DB::table('releases')->where('id', $releaseId)->lockForUpdate()->first();
            $hub = DB::table('release_hubs')->where('release_id', $releaseId)->first();
            abort_unless($hub, 422, 'Publish the Hub before creating links.');
            $job = DB::table('render_jobs as j')->join('jackpot_timelines as t', 't.id', '=', 'j.timeline_id')
                ->join('jackpot_projects as p', 'p.id', '=', 't.project_id')->join('media_exports as e', 'e.render_job_id', '=', 'j.id')
                ->where('p.release_id', $releaseId)->where('j.id', $data['job_id'])->where('j.status', 'completed')
                ->where('e.duration_ms', 15000)->first(['p.id as project_id', 'j.variant_id']);
            abort_unless($job, 422, 'Choose a completed variant from this release.');
            $identity = ['project_id' => $job->project_id, 'variant_id' => $job->variant_id,
                'destination_type' => 'release_hub', 'destination_id' => $releaseId, 'publication_token' => $hub->public_token];
            $link = DB::table('campaign_links')->where($identity)->first();
            if ($link) return '/r/'.$link->opaque_id;
            $token = Str::random(32);
            DB::table('campaign_links')->insert([...$identity, 'opaque_id' => $token, 'created_at' => now(), 'updated_at' => now()]);
            return '/r/'.$token;
        });
        return ['url' => $path];
    }

    public function visit(Request $request, string $token)
    {
        $link = ReleaseCampaign::activeLink($token)->where('l.destination_type', 'release_hub')->first(['l.id', 'h.public_token']);
        abort_unless($link, 404);
        if ($request->isMethod('GET')) DB::table('campaign_events')->insert([
            'campaign_link_id' => $link->id, 'event_type' => 'visit', 'event_id' => (string) Str::uuid(),
            'event_time' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        return redirect('/hub/'.$link->public_token.'?via='.$token)->header('Cache-Control', 'private, no-store');
    }
}
