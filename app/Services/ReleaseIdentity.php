<?php

namespace App\Services;

use Illuminate\Support\Facades\Storage;
use Symfony\Component\Process\Process;
use Symfony\Component\Process\Exception\ProcessTimedOutException;

final class ReleaseIdentity
{
    // Sample only the authorized 15s render. The closing shot carries the selected artwork.
    public function extract(string $key): ?string
    {
        $input = [config('media.ffmpeg'), '-nostdin', '-loglevel', 'error', '-threads', '1',
            '-protocol_whitelist', 'file', '-f', 'mov', '-i', Storage::disk('local')->path($key)];
        $accent = $this->color($input, '12.4');
        if (!$accent) return null;
        $opening = $this->color($input, '1.5');
        $pcm = $this->sample([...$input, '-vn', '-t', '15', '-ac', '1', '-ar', '4000', '-f', 's16le', '-']);
        $sum = 0;
        foreach (unpack('v*', $pcm) as $value) {
            $sum += ($value > 32767 ? $value - 65536 : $value) ** 2;
        }
        $energy = min(100, (int) round(400 * sqrt($sum / max(1, strlen($pcm)/2)) / 32768));
        return json_encode(compact('accent', 'opening', 'energy'), JSON_THROW_ON_ERROR);
    }

    public function artworkColor(string $objectKey): ?string
    {
        return $this->color([config('media.ffmpeg'), '-nostdin', '-v', 'error', '-threads', '1',
            '-protocol_whitelist', 'file', '-i', Storage::disk('local')->path($objectKey)], '0');
    }

    private function color(array $input, string $at): ?string
    {
        $rgb = $this->sample([...$input, '-ss', $at, '-frames:v', '1', '-an', '-vf',
            'crop=min(iw\\,ih):min(iw\\,ih),scale=48:48', '-pix_fmt', 'rgb24', '-f', 'rawvideo', '-']);
        if (strlen($rgb) !== 48 * 48 * 3) return null;

        // Prefer large chromatic regions over neutral borders or a few bright pixels.
        $bins = [];
        foreach (str_split($rgb, 3) as $pixel) {
            [$r, $g, $b] = array_values(unpack('C3', $pixel));
            $key = (($r >> 5) << 6) | (($g >> 5) << 3) | ($b >> 5);
            $bins[$key] ??= [0, 0, 0, 0, 0];
            $bins[$key][0] += 8 + max($r,$g,$b) - min($r,$g,$b);
            $bins[$key][1]++;
            $bins[$key][2] += $r;
            $bins[$key][3] += $g;
            $bins[$key][4] += $b;
        }
        [, $count, $r, $g, $b] = max($bins);
        return sprintf('#%02x%02x%02x', round($r/$count), round($g/$count), round($b/$count));
    }

    private function sample(array $command): string
    {
        $process = new Process($command);
        $process->setTimeout(5);
        try {
            return $process->run() === 0 ? $process->getOutput() : '';
        } catch (ProcessTimedOutException) {
            return '';
        }
    }
}
