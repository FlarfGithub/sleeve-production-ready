<?php

namespace App\Http\Controllers;

use App\Jobs\RenderVariantJob;
use App\Services\Jackpot\MovingSleeveInput;
use App\Services\Jackpot\TimelineCompilerService;
use App\Services\Jackpot\ProjectStatusService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class JackpotController extends Controller
{
    public function preview(Request $request, int $releaseId, int $assetId)
    {
        $asset = DB::table('media_assets as m')
            ->join('releases as r', 'r.id', '=', 'm.release_id')
            ->join('artists as a', 'a.id', '=', 'r.artist_id')
            ->whereColumn('m.artist_id', 'a.id')->where('a.user_id', $request->user()->id)
            ->where('m.release_id', $releaseId)->where('m.id', $assetId)->where('m.rights_consent', true)
            ->first(['m.role', 'm.mime_type', 'm.object_key']);
        $types = [
            'master' => ['audio/mpeg', 'audio/wav', 'audio/x-wav', 'audio/wave'],
            'mastered' => ['audio/wav'],
            'cover' => ['image/png', 'image/jpeg', 'image/jpg'],
            'phone_clip' => ['video/mp4', 'video/quicktime'],
        ];
        $disk = Storage::disk('local');
        abort_unless($asset && in_array($asset->mime_type, $types[$asset->role] ?? [], true)
            && str_starts_with($asset->object_key, 'assets/') && $disk->exists($asset->object_key), 404);

        return response()->file($disk->path($asset->object_key), [
            'Content-Type' => $asset->mime_type, 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff',
        ])->setPrivate();
    }

    public function generate(Request $request, int $releaseId)
    {
        $automatic = $request->input('mode') === 'automatic';
        $data = $request->validate([
            'recipe_type' => 'required|in:moving_sleeve',
            'mode' => 'sometimes|in:automatic,manual',
        ] + ($automatic ? [
            'asset_selections' => 'missing', 'design' => 'missing', 'music_cues' => 'missing',
        ] : MovingSleeveInput::rules()));
        $release = DB::table('releases')->where('id', $releaseId)->first();
        abort_unless($release, 404);
        $result = DB::transaction(function () use ($releaseId, $release, $automatic, $data) {
            DB::table('artists')->where('id', $release->artist_id)->lockForUpdate()->first();
            $existing = DB::table('jackpot_projects')->where('release_id', $releaseId);
            $design = $data['design'] ?? [];
            $revision = (string) Str::uuid();
            if ($automatic) {
                $assets = DB::table('media_assets')->where('release_id', $releaseId)->where('artist_id', $release->artist_id)
                    ->where('rights_consent', true)->whereIn('role', ['master', 'cover', 'phone_clip'])->orderByDesc('id')->get();
                foreach (['master' => 15000, 'cover' => 0, 'phone_clip' => 3000] as $role => $minimum) {
                    $asset = $assets->first(fn ($a) => $a->role === $role && ($a->duration_ms ?? 0) >= $minimum);
                    if ($asset) $data['asset_selections'][$role] = ['id' => $asset->id];
                }
                $approved = DB::table('mastering_approvals')->where('release_id', $releaseId)
                    ->orderByDesc('approved_at')->first();
                if ($approved) $data['asset_selections']['master'] = ['id' => $approved->asset_id];
                if (!isset($data['asset_selections']['master'], $data['asset_selections']['cover'])) {
                    throw \Illuminate\Validation\ValidationException::withMessages(['asset_selections' => 'Add a master of at least 15 seconds and artwork.']);
                }
                $design = ['layout' => 'inset', 'zoom' => 100, 'palette' => 'ink'];
                $revision = (string) \Ramsey\Uuid\Uuid::uuid5(\Ramsey\Uuid\Uuid::NAMESPACE_URL,
                    'sleeve:jackpot:auto:v1:'.$releaseId.':'.json_encode($data['asset_selections'], JSON_THROW_ON_ERROR));
                $prior = (clone $existing)->where('revision_id', $revision)->first();
                if ($prior) {
                    $timelineId = DB::table('jackpot_timelines')->where('project_id', $prior->id)->value('id');
                    return ['project_id' => $prior->id, 'timeline_id' => $timelineId, 'render_jobs' => DB::table('render_jobs')
                        ->where('timeline_id', $timelineId)->orderBy('variant_id')->get(['id as job_id', 'variant_id', 'status'])];
                }
            }
            $selected = MovingSleeveInput::selections($releaseId, $release->artist_id, $data);
            abort_if((clone $existing)->count() >= 30, 422, 'Project limit reached.');
            $active = DB::table('render_jobs as j')->join('jackpot_timelines as t', 'j.timeline_id', '=', 't.id')
                ->join('jackpot_projects as p', 't.project_id', '=', 'p.id')->join('releases as r', 'p.release_id', '=', 'r.id')
                ->where('r.artist_id', $release->artist_id)->whereIn('j.status', ['queued', 'running'])->exists();
            abort_if($active, 409, 'Wait for the current render to finish.');
            $projectId = DB::table('jackpot_projects')->insertGetId([
                'release_id' => $releaseId, 'revision_id' => $revision, 'status' => 'analyzing',
                'created_at' => now(), 'updated_at' => now(),
            ]);
            $compiler = app(TimelineCompilerService::class);
            $timeline = $compiler->compile($projectId, 'moving_sleeve', $selected, $data['music_cues'] ?? [], design: $design, automatic: $automatic);
            $timelineId = $compiler->saveTimeline($projectId, $timeline, 'moving_sleeve');
            $jobs = [];
            foreach ($timeline['variants'] as $variant) {
                $id = DB::table('render_jobs')->insertGetId([
                    'timeline_id' => $timelineId, 'variant_id' => $variant['id'], 'status' => 'queued',
                    'progress_percent' => 0, 'created_at' => now(), 'updated_at' => now(),
                ]);
                RenderVariantJob::dispatch($id, $timelineId, $variant['id'])->afterCommit();
                $jobs[] = ['job_id' => $id, 'variant_id' => $variant['id'], 'status' => 'queued'];
            }
            return ['project_id' => $projectId, 'timeline_id' => $timelineId, 'render_jobs' => $jobs];
        });
        return response()->json($result, 202);
    }

    public function show(int $projectId)
    {
        $project = DB::table('jackpot_projects')->where('id', $projectId)->first();
        abort_unless($project, 404);
        return app(ProjectStatusService::class)->summarize(collect([$project]))->first();
    }
}
