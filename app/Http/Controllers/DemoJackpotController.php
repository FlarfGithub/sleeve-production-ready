<?php

namespace App\Http\Controllers;

use App\Jobs\RenderVariantJob;
use App\Services\Jackpot\RecipeRegistry;
use App\Services\Jackpot\TimelineCompilerService;
use App\Services\Media\PrivateMediaUrl;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Bus;

class DemoJackpotController extends Controller
{
    /**
     * Generate Jackpot project for a release
     */
    public function generate(Request $request, int $releaseId)
    {
        $data = $request->validate([
            'recipe_type' => 'required|string',
            'asset_selections' => 'required|array',
            'asset_selections.*.id' => 'required|integer|min:1',
            'music_cues' => 'array',
            'music_cues.chorus_start_ms' => 'integer|min:0',
            'captions' => 'array',
        ]);

        // Verify recipe is available for this release
        $availableRecipes = RecipeRegistry::getAvailableRecipes($releaseId);
        $recipeTypes = array_column($availableRecipes, 'type');

        if (!in_array($data['recipe_type'], $recipeTypes)) {
            return response()->json([
                'error' => 'Recipe not available for this release',
                'available_recipes' => $availableRecipes,
            ], 422);
        }

        $selections = array_map(fn ($asset) => ['id' => (int) $asset['id']], $data['asset_selections']);
        ksort($selections);
        $recipe = $data['recipe_type'];
        $cues = $data['music_cues'] ?? [];
        $captions = $data['captions'] ?? [];
        $revision = 'rel_'.$releaseId.'_v2_'.hash('sha256', json_encode([$recipe, $selections, $cues, $captions], JSON_THROW_ON_ERROR));

        [$projectId, $timelineId, $dispatch] = DB::transaction(function () use ($releaseId, $revision, $recipe, $selections, $cues, $captions) {
            // Serialize identical generation requests without holding the lock during encoding.
            DB::table('releases')->where('id', $releaseId)->lockForUpdate()->first();
            $projectId = DB::table('jackpot_projects')->where('revision_id', $revision)->value('id');
            if ($projectId) {
                $timelineId = DB::table('jackpot_timelines')->where('project_id', $projectId)->latest('revision')->value('id');
                return [$projectId, $timelineId, []];
            }
            $projectId = DB::table('jackpot_projects')->insertGetId([
                'release_id' => $releaseId, 'revision_id' => $revision, 'status' => 'analyzing',
                'created_at' => now(), 'updated_at' => now(),
            ]);
            $compiler = new TimelineCompilerService();
            $timeline = $compiler->compile($projectId, $recipe, $selections, $cues, $captions);
            $timelineId = $compiler->saveTimeline($projectId, $timeline, $recipe);
            $dispatch = [];
            foreach ($timeline['variants'] as $variant) {
                $id = DB::table('render_jobs')->insertGetId([
                    'timeline_id' => $timelineId, 'variant_id' => $variant['id'], 'status' => 'queued',
                    'created_at' => now(), 'updated_at' => now(),
                ]);
                $dispatch[] = new RenderVariantJob($id, $timelineId, $variant['id']);
            }
            return [$projectId, $timelineId, $dispatch];
        });

        foreach ($dispatch as $job) {
            $this->dispatchRender($job);
        }
        return response()->json([
            'project_id' => $projectId,
            'timeline_id' => $timelineId,
            'render_jobs' => DB::table('render_jobs')->where('timeline_id', $timelineId)->orderBy('variant_id')
                ->get(['id as job_id', 'variant_id', 'status']),
        ], 202);
    }

    private function dispatchRender(RenderVariantJob $job): void
    {
        try {
            Bus::dispatch($job);
        } catch (\Throwable $e) {
            // A sync failure or unavailable queue must not strand the sibling variant.
            $job->failed($e);
            report($e);
        }
    }

    /**
     * Get Jackpot project status and results
     */
    public function show(int $projectId)
    {
        $project = DB::table('jackpot_projects')->where('id', $projectId)->first();

        if (!$project) {
            abort(404, 'Project not found');
        }

        // Get timelines
        $timelines = DB::table('jackpot_timelines')
            ->where('project_id', $projectId)
            ->orderByDesc('revision')
            ->get();

        $latestTimeline = $timelines->first();
        $variants = [];

        if ($latestTimeline) {
            // Get render jobs and exports
            $jobs = DB::table('render_jobs')
                ->where('timeline_id', $latestTimeline->id)
                ->orderBy('variant_id')->get();

            foreach ($jobs as $job) {
                $export = DB::table('media_exports')
                    ->where('render_job_id', $job->id)
                    ->first();

                $variants[] = [
                    'job_id' => $job->id,
                    'variant_id' => $job->variant_id,
                    'status' => $job->status,
                    'progress_percent' => $job->progress_percent,
                    'export_url' => $export ? PrivateMediaUrl::forPath($export->export_url) : null,
                    'poster_url' => $export && $export->poster_url ? PrivateMediaUrl::forPath($export->poster_url) : null,
                    'duration_ms' => $export->duration_ms ?? null,
                ];
            }
        }

        return response()->json([
            'project_id' => $project->id,
            'release_id' => $project->release_id,
            'revision_id' => $project->revision_id,
            'status' => $project->status,
            'timeline_id' => $latestTimeline->id ?? null,
            'recipe_type' => $latestTimeline->recipe_type ?? null,
            'variants' => $variants,
        ]);
    }

    /**
     * Re-render a specific variant
     */
    public function render(Request $request, int $projectId, string $variantId)
    {
        [$job, $retry] = DB::transaction(function () use ($projectId, $variantId) {
            $project = DB::table('jackpot_projects')->where('id', $projectId)->lockForUpdate()->first();
            abort_unless($project, 404, 'Project not found');
            $timelineId = DB::table('jackpot_timelines')->where('project_id', $projectId)->latest('revision')->value('id');
            $job = DB::table('render_jobs')->where('timeline_id', $timelineId)->where('variant_id', $variantId)->first();
            abort_unless($job, 404, 'Variant not found');
            if ($job->status !== 'failed') {
                return [$job, false];
            }
            DB::table('render_jobs')->where('id', $job->id)->update([
                'status' => 'queued', 'progress_percent' => 0, 'error_message' => null,
                'started_at' => null, 'completed_at' => null, 'updated_at' => now(),
            ]);
            DB::table('jackpot_projects')->where('id', $projectId)->update([
                'status' => 'analyzing', 'updated_at' => now(),
            ]);
            return [$job, true];
        });
        if ($retry) {
            $this->dispatchRender(new RenderVariantJob($job->id, $job->timeline_id, $variantId));
            $job = DB::table('render_jobs')->find($job->id);
        }
        $response = ['job_id' => $job->id, 'variant_id' => $variantId, 'status' => $job->status];
        if ($job->status === 'completed') {
            $key = DB::table('media_exports')->where('render_job_id', $job->id)->value('export_url');
            $response['export_url'] = $key ? PrivateMediaUrl::forPath($key) : null;
        }
        return response()->json($response, !$retry && $job->status === 'completed' ? 200 : 202);
    }
}
