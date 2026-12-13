<?php

namespace App\Http\Controllers;

use App\Jobs\RenderVariantJob;
use App\Services\Jackpot\ApprovedReleaseInput;
use App\Services\Jackpot\CoverAnimation;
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
        $types['mockup'] = $types['cover'];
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
        $approved = $request->input('mode') === 'approved';
        $data = $request->validate([
            'recipe_type' => 'required|in:moving_sleeve',
            'mode' => 'sometimes|in:automatic,manual,approved',
            'draftVersion' => $approved ? 'required|integer:strict|min:1' : 'missing',
            'output' => $approved ? 'required|string|in:A,B,C,AB,ABC' : 'missing',
        ] + ($automatic || $approved ? [
            'sequence' => 'missing', 'asset_selections' => 'missing', 'design' => 'missing', 'music_cues' => 'missing',
        ] : MovingSleeveInput::rules() + StudioSequence::rules()));
        $release = DB::table('releases')->where('id', $releaseId)->first();
        abort_unless($release, 404);
        $result = DB::transaction(function () use ($releaseId, $release, $automatic, $approved, $data) {
            DB::table('artists')->where('id', $release->artist_id)->lockForUpdate()->first();
            if ($approved) {
                DB::table('releases')->where('id', $releaseId)->lockForUpdate()->first();
                $head = JackpotDraftController::revisions($releaseId)[0] ?? null;
                abort_unless($head && $head['version'] === $data['draftVersion'], 409, 'Draft changed. Review the latest revision.');
                abort_unless(isset($head['draft']['sequence']), 422, 'Save the timeline before export.');
                $data += $head['draft'];
                abort_if(str_contains($data['output'], 'C') && empty($data['sequence']['batch']), 422, 'Enable opening C first.');
                unset($data['variant'], $data['sequence']['turns']);
            }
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
                if ($verified) $cacheInput = ['studio_v3', $data, $verified];
                $revision = (string) \Ramsey\Uuid\Uuid::uuid5(\Ramsey\Uuid\Uuid::NAMESPACE_URL,
                    'sleeve:jackpot:'.CoverAnimation::VERSION.':'.$releaseId.':'.json_encode($cacheInput, JSON_THROW_ON_ERROR));
                $prior = (clone $existing)->where('revision_id', $revision)->first();
                if ($prior) {
                    $timelineId = DB::table('jackpot_timelines')->where('project_id', $prior->id)->value('id');
                    $failed = DB::table('render_jobs')->where('timeline_id', $timelineId)->where('status', 'failed')->get();
                    if ($failed->isNotEmpty()) {
                        $this->checkCapacity($release->artist_id);
                        foreach ($failed as $job) {
                            DB::table('render_jobs')->where('id', $job->id)->update([
                                'status'=>'queued', 'error_message'=>null, 'progress_percent'=>0, 'updated_at'=>now(),
                            ]);
                            RenderVariantJob::dispatch($job->id, $timelineId, $job->variant_id)->afterCommit();
                        }
                        DB::table('jackpot_projects')->where('id', $prior->id)->update(['status'=>'analyzing','updated_at'=>now()]);
                    }
                    return ['project_id' => $prior->id, 'timeline_id' => $timelineId, 'render_jobs' => DB::table('render_jobs')
                        ->where('timeline_id', $timelineId)->orderBy('variant_id')->get(['id as job_id', 'variant_id', 'status'])];
                }
            }
            abort_if((clone $existing)->count() >= 30, 422, 'Project limit reached.');
            $this->checkCapacity($release->artist_id);
            $projectId = DB::table('jackpot_projects')->insertGetId([
                'release_id' => $releaseId, 'revision_id' => $revision, 'status' => 'analyzing',
                'created_at' => now(), 'updated_at' => now(),
            ]);
            $compiler = app(TimelineCompilerService::class);
            $timeline = $compiler->compile($projectId, 'moving_sleeve', $selected, $data['music_cues'] ?? [], design: $design, automatic: $automatic);
            if ($verified) $timeline = StudioSequence::apply($timeline, $data, $verified);
            if ($approved) {
                abort_if(($timeline['canvas']['profile'] ?? '') === 'canvas' && $data['output'] !== 'A', 422, 'Canvas uses only the artwork loop.');
                $timeline['draftVersion'] = $data['draftVersion'];
                $timeline['variants'] = array_values(array_filter($timeline['variants'],
                    fn ($variant) => str_contains($data['output'], $variant['id'])));
            }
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

    private function checkCapacity(int $artistId): void
    {
        $active = DB::table('render_jobs as j')->join('jackpot_timelines as t', 'j.timeline_id', '=', 't.id')
            ->join('jackpot_projects as p', 't.project_id', '=', 'p.id')->join('releases as r', 'p.release_id', '=', 'r.id')
            ->where('r.artist_id', $artistId)->whereIn('j.status', ['queued', 'running'])->exists();
        abort_if($active, 409, 'Wait for the current render to finish.');
    }

    public function show(int $projectId)
    {
        $project = DB::table('jackpot_projects')->where('id', $projectId)->first();
        abort_unless($project, 404);
        return app(ProjectStatusService::class)->summarize(collect([$project]))->first();
    }
}
