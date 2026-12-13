<?php

namespace App\Services\Jackpot;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class ProjectStatusService
{
    /** Project records must have already been authorized by the caller. */
    public function summarize(Collection $projects): Collection
    {
        if ($projects->isEmpty()) return collect();
        $timelines = DB::table('jackpot_timelines as t')
            ->whereIn('t.project_id', $projects->pluck('id'))
            ->whereNotExists(function ($query) {
                $query->selectRaw('1')->from('jackpot_timelines as newer')
                    ->whereColumn('newer.project_id', 't.project_id')
                    ->where(function ($query) {
                        $query->whereColumn('newer.revision', '>', 't.revision')
                            ->orWhere(function ($query) {
                                $query->whereColumn('newer.revision', 't.revision')->whereColumn('newer.id', '>', 't.id');
                            });
                    });
            })->get(['t.id', 't.project_id', 't.recipe_type','t.timeline_data'])->keyBy('project_id');
        $jobs = DB::table('render_jobs as j')->leftJoin('media_exports as e', 'j.id', '=', 'e.render_job_id')
            ->whereIn('j.timeline_id', $timelines->pluck('id'))->orderBy('j.variant_id')
            ->get(['j.timeline_id', 'j.id as job_id', 'j.variant_id', 'j.status', 'j.progress_percent', 'e.duration_ms', 'e.export_url', 'e.poster_url'])
            ->groupBy('timeline_id');
        return $projects->map(function ($project) use ($timelines, $jobs) {
            $timeline = $timelines->get($project->id);
            $variants = $jobs->get($timeline?->id, collect())->map(function ($job) {
                return [
                    'poster' => (bool)$job->poster_url,
                    'job_id' => $job->job_id, 'variant_id' => $job->variant_id, 'status' => $job->status,
                    'progress_percent' => $job->progress_percent, 'duration_ms' => $job->duration_ms,
                    'export_url' => $job->status === 'completed' && $job->export_url ? '/api/v1/jobs/'.$job->job_id.'/export' : null,
                ];
            });
            $status = $variants->contains(fn ($v) => in_array($v['status'], ['queued', 'running'], true)) ? 'analyzing' :
                ($variants->isNotEmpty() && $variants->every(fn ($v) => $v['status'] === 'completed') ? 'completed' : 'failed');
            $data = json_decode($timeline?->timeline_data ?? '{}', true);
            return ['edit'=>$data['edit'] ?? null, 'draftVersion'=>$data['draftVersion'] ?? null,
                'project_id' => $project->id, 'release_id' => $project->release_id, 'status' => $status,
                'recipe_type' => $timeline?->recipe_type, 'variants' => $variants];
        });
    }
}
