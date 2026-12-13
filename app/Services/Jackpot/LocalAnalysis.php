<?php

namespace App\Services\Jackpot;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

final class LocalAnalysis
{
    public static function installed(): bool
    {
        return is_executable(storage_path('app/jackpot-env/bin/python'))
            && is_file(storage_path('app/jackpot-env/yunet.onnx'));
    }

    private function run(string $task, object $asset, array $args = []): array
    {
        if (!self::installed()) throw new RuntimeException('Local analysis unavailable.');
        $result = Process::timeout(75)->env(['OPENBLAS_NUM_THREADS'=>'1', 'OMP_NUM_THREADS'=>'1'])->run([
            storage_path('app/jackpot-env/bin/python'), '-I', base_path('scripts/jackpot_analysis.py'),
            $task, config('media.ffmpeg'), Storage::disk('local')->path($asset->object_key), ...$args,
        ])->throw();
        return json_decode($result->output(), true, flags: JSON_THROW_ON_ERROR);
    }

    private function cached(string $task, object $asset, array $args = []): array
    {
        $key = "jp:local:v2:$task:$asset->artist_id:$asset->sha256:".hash('sha256', json_encode($args));
        return Cache::lock($key.':lock',90)->block(3,fn()=>Cache::remember(
            $key,now()->addDay(),fn()=>$this->run($task,$asset,$args)
        ));
    }

    public function repeats(object $master): array
    {
        if ($master->duration_ms < 27000) return [];
        return $this->cached('repeats',$master);
    }

    public function track(object $asset, int $ms): array
    {
        return $this->cached('track',$asset,[(string)$ms,storage_path('app/jackpot-env/yunet.onnx'),
            (string)($asset->width/max(1,$asset->height))]);
    }

    public function vocals(object $asset, int $ms, string $output): void
    {
        $this->run('vocals',$asset,[(string)$ms,$output]);
    }
}
