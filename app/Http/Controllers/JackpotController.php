<?php

namespace App\Http\Controllers;

use App\Jobs\RenderVariantJob;
use App\Services\Jackpot\ApprovedReleaseInput;
use App\Services\Jackpot\MovingSleeveInput;
use App\Services\Jackpot\TimelineCompilerService;
use App\Services\Jackpot\ProjectStatusService;
use App\Services\Jackpot\StudioSequence;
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
        foreach (StudioSequence::VIDEO as $role) $types[$role] = $types['phone_clip'];
        foreach (StudioSequence::INTRO as $role) $types[$role] = $types['master'];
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
            'sequence' => 'missing', 'asset_selections' => 'missing', 'design' => 'missing', 'music_cues' => 'missing',
        ] : MovingSleeveInput::rules() + StudioSequence::rules()));
        $release = DB::table('releases')->where('id', $releaseId)->first();
        abort_unless($release, 404);
        $result = DB::transaction(function () use ($releaseId, $release, $automatic, $data) {
            DB::table('artists')->where('id', $release->artist_id)->lockForUpdate()->first();
            $existing = DB::table('jackpot_projects')->where('release_id', $releaseId);
            $design = $data['design'] ?? [];
            $snapshot = null;
            $revision = (string) Str::uuid();
            if ($automatic) {
                $snapshot = ApprovedReleaseInput::latest($releaseId, $release->artist_id);
                $data['asset_selections'] = $snapshot['assets'] ?? MovingSleeveInput::draftAssets($releaseId, $release->artist_id);
                $design = ['layout' => 'inset', 'zoom' => 100, 'palette' => 'ink'];
            }
            $selected = MovingSleeveInput::selections($releaseId, $release->artist_id, $data);
            $verified = StudioSequence::validate($releaseId, $release->artist_id, $data);
            if ($verified) $snapshot = $verified['snapshot'];
            if ($automatic || $verified) {
                $cacheInput = $snapshot ? ['approved_revision' => $snapshot['id'], 'assets' => $selected] : $data['asset_selections'];
                if ($verified) $cacheInput = ['studio_v1', $data, $verified];
                $revision = (string) \Ramsey\Uuid\Uuid::uuid5(\Ramsey\Uuid\Uuid::NAMESPACE_URL,
                    'sleeve:jackpot:auto:v1:'.$releaseId.':'.json_encode($cacheInput, JSON_THROW_ON_ERROR));
                $prior = (clone $existing)->where('revision_id', $revision)->first();
                if ($prior) {
                    $timelineId = DB::table('jackpot_timelines')->where('project_id', $prior->id)->value('id');
                    return ['project_id' => $prior->id, 'timeline_id' => $timelineId, 'render_jobs' => DB::table('render_jobs')
                        ->where('timeline_id', $timelineId)->orderBy('variant_id')->get(['id as job_id', 'variant_id', 'status'])];
                }
            }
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
            if ($verified) $timeline = StudioSequence::apply($timeline, $data, $verified);
            if ($snapshot) {
                $timeline['approvedRelease'] = $snapshot;
            }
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
