<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

final class OwnsWorkspaceResource
{
    public function handle(Request $request, Closure $next): Response
    {
        $query = DB::table('releases as r')->join('artists as a', 'a.id', '=', 'r.artist_id')
            ->where('a.user_id', $request->user()->id);
        if ($id = $request->route('releaseId')) {
            $query->where('r.id', $id);
        } elseif ($id = $request->route('projectId')) {
            $query->join('jackpot_projects as p', 'p.release_id', '=', 'r.id')->where('p.id', $id);
        } elseif ($id = $request->route('jobId')) {
            $query->join('jackpot_projects as p', 'p.release_id', '=', 'r.id')
                ->join('jackpot_timelines as t', 't.project_id', '=', 'p.id')
                ->join('render_jobs as j', 'j.timeline_id', '=', 't.id')->where('j.id', $id);
        } else {
            abort(404);
        }
        abort_unless($query->exists(), 404);
        return $next($request);
    }
}
