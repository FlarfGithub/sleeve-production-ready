<?php

namespace App\Jobs;

use App\Services\Media\MasteringPipeline;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

final class GenerateMasteringCandidates implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 2400;
    public int $tries = 1;

    public function __construct(private int $runId) {}

    public function middleware(): array
    {
        return [(new WithoutOverlapping('sleeve-mastering:'.$this->runId))->expireAfter(2500)];
    }

    public function handle(MasteringPipeline $pipeline): void
    {
        $run = DB::table('mastering_runs')->where('id', $this->runId)->first();
        if (!$run || $run->status === 'completed') return;
        $source = DB::table('media_assets')->where('id', $run->source_asset_id)
            ->where('release_id', $run->release_id)->where('role', 'master')
            ->where('rights_consent', true)->first();
        if (!$source) throw new RuntimeException('Mastering source is no longer available.');
        DB::table('mastering_runs')->where('id', $run->id)->update([
            'status' => 'running', 'error_message' => null, 'updated_at' => now(),
        ]);
        foreach (MasteringPipeline::PROFILES as $profile) {
            if (DB::table('mastering_candidates')->where('run_id', $run->id)->where('profile', $profile)->exists()) {
                continue;
            }
            $result = $pipeline->render($source, $run->id, $profile);
            DB::transaction(function () use ($run, $source, $profile, $result) {
                $assetId = DB::table('media_assets')->insertGetId([
                    'artist_id' => $source->artist_id, 'release_id' => $source->release_id,
                    'role' => 'mastered', 'sha256' => $result['sha256'],
                    'object_key' => $result['object_key'], 'mime_type' => 'audio/wav',
                    'duration_ms' => $source->duration_ms, 'codec' => 'pcm_s24le',
                    'rights_consent' => true, 'revision' => 1,
                    'created_at' => now(), 'updated_at' => now(),
                ]);
                DB::table('mastering_candidates')->insert([
                    'run_id' => $run->id, 'release_id' => $run->release_id,
                    'source_asset_id' => $run->source_asset_id, 'asset_id' => $assetId,
                    'profile' => $profile, 'measurements' => json_encode($result['measurements'], JSON_THROW_ON_ERROR),
                    'created_at' => now(), 'updated_at' => now(),
                ]);
            });
        }
        DB::table('mastering_runs')->where('id', $run->id)->update(['status' => 'completed', 'updated_at' => now()]);
    }

    public function failed(Throwable $error): void
    {
        DB::table('mastering_runs')->where('id', $this->runId)->where('status', '!=', 'completed')
            ->update(['status' => 'failed', 'error_message' => 'Masteringul audio a eșuat. Poți încerca din nou.', 'updated_at' => now()]);
    }
}
