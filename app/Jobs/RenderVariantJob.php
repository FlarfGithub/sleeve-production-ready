<?php

namespace App\Jobs;

use App\Services\Jackpot\VideoRenderService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

class RenderVariantJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $timeout = 600;
    public $tries = 3;
    public $backoff = 15;

    public function __construct(
        private int $renderJobId,
        private int $timelineId,
        private string $variantId
    ) {}

    public function middleware(): array
    {
        return [(new WithoutOverlapping('sleeve-render:'.$this->renderJobId))->releaseAfter(20)->expireAfter(650)];
    }

    public function handle(VideoRenderService $renderService): void
    {
        $job = DB::table('render_jobs')->where('id', $this->renderJobId)
            ->where('timeline_id', $this->timelineId)->where('variant_id', $this->variantId)->first();
        if (!$job || $job->status === 'completed') return;

        DB::table('render_jobs')->where('id', $job->id)->update([
            'status' => 'running', 'started_at' => now(), 'progress_percent' => 0,
            'error_message' => null, 'updated_at' => now(),
        ]);

        $result = null;
        try {
            $result = $renderService->renderVariant($this->timelineId, $this->variantId, function (int $percent) use ($job) {
                DB::table('render_jobs')->where('id', $job->id)->update(['progress_percent' => $percent, 'updated_at' => now()]);
            });
            DB::transaction(function () use ($result, $job) {
                DB::table('render_jobs')->where('id', $job->id)->lockForUpdate()->first();
                DB::table('media_exports')->updateOrInsert(['render_job_id' => $job->id], [
                    'timeline_id' => $this->timelineId, 'variant_id' => $this->variantId,
                    'export_url' => $result['export_url'], 'poster_url' => $result['poster_url'] ?? null,
                    'duration_ms' => $result['duration_ms'], 'file_size_bytes' => $result['file_size'] ?? null,
                    'created_at' => now(), 'updated_at' => now(),
                ]);
                DB::table('render_jobs')->where('id', $job->id)->update([
                    'status' => 'completed', 'progress_percent' => 100, 'completed_at' => now(), 'updated_at' => now(),
                ]);
                $this->updateProjectStatus();
            });
        } catch (Throwable $e) {
            if ($result) Storage::disk('local')->delete(array_filter([$result['export_url'], $result['poster_url'] ?? null]));
            DB::table('render_jobs')->where('id', $job->id)->where('status', '!=', 'completed')->update([
                'status' => 'queued', 'error_message' => 'Render attempt failed.', 'updated_at' => now(),
            ]);
            throw $e;
        }
    }

    public function failed(Throwable $exception): void
    {
        DB::transaction(function () {
            DB::table('render_jobs')->where('id', $this->renderJobId)->where('status', '!=', 'completed')
                ->update(['status' => 'failed', 'error_message' => 'Render failed.', 'updated_at' => now()]);
            $this->updateProjectStatus();
        });
    }

    private function updateProjectStatus(): void
    {
        $projectId = DB::table('jackpot_timelines')->where('id', $this->timelineId)->value('project_id');
        if (!$projectId) return;
        DB::table('jackpot_projects')->where('id', $projectId)->lockForUpdate()->first();
        $statuses = DB::table('render_jobs')->where('timeline_id', $this->timelineId)->pluck('status');
        $status = $statuses->contains(fn ($s) => in_array($s, ['queued', 'running'], true)) ? 'analyzing' :
            ($statuses->isNotEmpty() && $statuses->every(fn ($s) => $s === 'completed') ? 'ready' : 'failed');
        DB::table('jackpot_projects')->where('id', $projectId)->update(['status' => $status, 'updated_at' => now()]);
    }
}
