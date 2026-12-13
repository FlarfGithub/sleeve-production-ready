<?php

namespace App\Jobs;

use App\Models\Album;
use App\Models\AlbumTrack;
use App\Services\Media\MasteringPipeline;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

final class MasterAlbumTrack implements ShouldQueue
{
    use Queueable;

    public int $timeout = 2400;
    public int $tries = 1;
    public bool $failOnTimeout = true;

    public function __construct(public int $albumId, public int $trackId, public string $attempt) {}

    public static function schedule(AlbumTrack $track): void
    {
        $track->master_attempt = (string) Str::uuid();
        $track->master_status = 'queued';
        $track->save();
        $job = new self($track->album_id, $track->id, $track->master_attempt);
        DB::afterCommit(static function () use ($job) {
            try {
                dispatch($job);
            } catch (Throwable $error) {
                $job->failed($error);
                report($error);
            }
        });
    }

    // Use the same parent lock as approval, cancellation and deletion.
    private function transition(string $from, string $to, array $extra = []): ?AlbumTrack
    {
        return DB::transaction(function () use ($from, $to, $extra) {
            $album = Album::lockForUpdate()->find($this->albumId);
            $track = $album?->tracks()->where('master_attempt', $this->attempt)
                ->where('master_status', $from)->find($this->trackId);
            if ($track) {
                $track->forceFill(['master_status' => $to] + $extra)->save();
            }
            return $track;
        });
    }

    public function handle(MasteringPipeline $pipeline): void
    {
        $track = $this->transition('queued', 'running');
        if (! $track) {
            return;
        }
        $key = "albums/{$this->albumId}/masters/{$this->attempt}.wav";
        $saved = false;
        try {
            $metrics = $pipeline->automatic($track, $key);
            $saved = (bool) $this->transition('running', 'completed', [
                'master_path' => $key, 'master_metrics' => $metrics, 'use_master' => true,
            ]);
        } finally {
            if (! $saved) {
                Storage::disk('local')->delete($key);
            }
        }
    }

    public function failed(?Throwable $error): void
    {
        if ($this->transition('running', 'failed')) {
            Storage::disk('local')->delete("albums/{$this->albumId}/masters/{$this->attempt}.wav");
        } else {
            $this->transition('queued', 'failed');
        }
    }
}
