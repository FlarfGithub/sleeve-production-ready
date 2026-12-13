<?php

namespace App\Services\Jackpot;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

final class MusicVideoSync
{
    /** Compare 12 s of picture with the master, reserving 3 s of music for the end card. */
    public function suggest(object $video, object $master, int $ms): array
    {
        $key = "jackpot:sync:v1:{$master->artist_id}:{$video->sha256}:{$master->sha256}:$ms";
        return Cache::lock($key.':lock', 150)->block(2, function () use ($key, $video, $master, $ms) {
            return Cache::remember($key, now()->addDay(), function () use ($video, $master, $ms) {
                $window = $this->envelope($video, $ms, 12);
                if (count($window) < 1195) return ['status'=>'no_audio'];
                $reference = $this->envelope($master, 0, 3600);
                $end = min(count($reference)-count($window), intdiv($master->duration_ms-15000, 10));
                if ($end < 0) return ['status'=>'uncertain'];

                // Shortlist at 50 ms resolution. Refine distinct peaks at 10 ms resolution.
                $coarse = $this->scores($this->reduce($reference), $this->reduce($window), 0, intdiv($end,5));
                arsort($coarse);
                $peaks = [];
                foreach ($coarse as $index => $score) {
                    if ($score < 0.35) break;
                    $sample = 5*$index;
                    foreach ($peaks as $other => $_) {
                        if (abs($sample-$other) < 50) continue 2;
                    }
                    $scores = $this->scores($reference, $window, max(0,$sample-5), min($end,$sample+5));
                    if (!$scores) continue;
                    arsort($scores);
                    $peaks[array_key_first($scores)] = reset($scores);
                    if (count($peaks) === 6) break;
                }
                arsort($peaks);
                $best = reset($peaks);
                if ($best < 0.76 || $best-(array_values($peaks)[1] ?? 0) < 0.06) return ['status'=>'uncertain'];
                return ['status'=>'matched','masterMs'=>array_key_first($peaks)*10,'score'=>round($best,3)];
            });
        });
    }

    private function envelope(object $asset, int $ms, int $seconds): array
    {
        $result = Process::timeout(60)->run([
            config('media.ffmpeg'), '-nostdin','-v','error','-ss',(string)($ms/1000),
            '-protocol_whitelist','file','-i',Storage::disk('local')->path($asset->object_key),
            '-map','0:a:0','-vn','-t',(string)$seconds,
            '-af','aformat=channel_layouts=mono,aeval=abs(val(0)),aresample=100',
            '-ar','100','-ac','1','-f','f32le','-',
        ]);
        if (!$result->successful()) {
            if ($asset->role==='music_video' && str_contains($result->errorOutput(),'matches no streams')) return [];
            throw new RuntimeException('Cannot decode the audio track.');
        }
        return array_values(unpack('g*',$result->output()));
    }

    private function reduce(array $values): array
    {
        $down = [];
        for ($i=0, $n=count($values)-4; $i<$n; $i+=5) {
            $down[] = ($values[$i]+$values[$i+1]+$values[$i+2]+$values[$i+3]+$values[$i+4])/5;
        }
        return $down;
    }

    private function scores(array $audio, array $clip, int $from, int $to): array
    {
        $length = count($clip);
        $mean = array_sum($clip)/$length;
        $variance = 0;
        foreach ($clip as $i => $value) {
            $clip[$i] = $value-$mean;
            $variance += $clip[$i]**2;
        }
        if ($variance < $length*1e-7) return [];
        $results = [];
        $to = min($to, count($audio)-$length);
        for ($start=$from; $start<=$to; $start++) {
            $sum = $square = $dot = 0;
            foreach ($clip as $i => $sample) {
                $value = $audio[$start+$i];
                $sum += $value;
                $square += $value*$value;
                $dot += $value*$sample;
            }
            $power = $square-$sum*$sum/$length;
            if ($power > 1e-9) $results[$start] = $dot/sqrt($power*$variance);
        }
        return $results;
    }
}
