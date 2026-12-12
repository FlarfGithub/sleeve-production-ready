<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

final class OnlyDemoMedia
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless(app()->environment(['local', 'testing']), 404);
        $release = DB::table('releases as r')->join('artists as a', 'a.id', '=', 'r.artist_id')
            ->whereNull('a.user_id')->where('a.slug', 'mira-vale')->orderBy('r.id')->value('r.id');
        abort_unless($release, 404);
        $projects = DB::table('jackpot_projects')->where('release_id', $release)->select('id');
        if ($request->route('releaseId') !== null) {
            abort_unless((string) $release === $request->route('releaseId'), 404);
        } elseif ($job = $request->route('jobId')) {
            abort_unless(DB::table('render_jobs as j')->join('jackpot_timelines as t', 't.id', '=', 'j.timeline_id')
                ->whereIn('t.project_id', $projects)->where('j.id', $job)->exists(), 404);
        } elseif ($request->route('opaqueId') !== null || $request->is('api/demo/v1/campaign/track')) {
            $opaque = $request->route('opaqueId') ?? $request->input('opaque_id');
            abort_unless(is_string($opaque) && strlen($opaque) === 16 && DB::table('campaign_links')
                ->whereIn('project_id', $projects)->where('opaque_id', $opaque)->exists(), 404);
        } else {
            $id = $request->route('projectId') ?? $request->input('project_id');
            abort_unless((is_int($id) || is_string($id)) && preg_match('/^[1-9][0-9]{0,17}$/D', (string) $id) && $projects->where('id', $id)->exists(), 404);
        }
        return $next($request);
    }
}
