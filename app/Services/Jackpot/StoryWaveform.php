<?php

namespace App\Services\Jackpot;

use Illuminate\Support\Facades\Process;
use RuntimeException;

final class StoryWaveform
{
    private const FRAMES = 450;

    private const BARS = 64;

    /** One RMS measurement per video frame. Use a short symmetric filter so transients stay in sync. */
    private function envelope(string $path, int $ms): array
    {
        $pcm = Process::timeout(15)->run([
            config('media.ffmpeg'), '-nostdin', '-v', 'error', '-ss', (string) ($ms / 1000),
            '-protocol_whitelist', 'file', '-i', $path, '-t', '15', '-map', '0:a:0',
            '-ac', '1', '-ar', '12000', '-f', 's16le', '-',
        ])->throw()->output();
        if (strlen($pcm) < 800 * (self::FRAMES - 1)) {
            throw new RuntimeException('Incomplete story waveform.');
        }
        $rms = [];
        foreach (str_split($pcm, 800) as $block) {
            $sum = 0;
            foreach (unpack('v*', $block) as $value) {
                $sum += ($value > 32767 ? $value - 65536 : $value) ** 2;
            }
            $rms[] = sqrt($sum / 400);
        }
        $sorted = $rms;
        sort($sorted);
        // Keep quiet parts visible without letting one clipped peak flatten the entire waveform.
        $reference = max(48, $sorted[(int) (count($sorted) * .96)]);
        $smooth = [];
        for ($i = 0; $i < self::FRAMES; $i++) {
            $sum = 0;
            for ($offset = -3; $offset <= 3; $offset++) {
                $sample = $rms[max(0, min(count($rms) - 1, $i + $offset))];
                $sum += (4 - abs($offset)) * min(1, $sample / $reference);
            }
            $smooth[] = $sum / 16;
        }

        return $smooth;
    }

    /** Stream just the player strip at double resolution. FFmpeg downsamples before compositing. */
    public function frames(string $path, int $ms, int $background): \Generator
    {
        $energy = $this->envelope($path, $ms);
        $peaks = [];
        for ($i = 0; $i < self::BARS; $i++) {
            $start = (int) round($i * self::FRAMES / self::BARS);
            $length = (int) round(($i + 1) * self::FRAMES / self::BARS) - $start;
            $window = array_slice($energy, $start, $length);
            $peaks[] = .65 * array_sum($window) / $length + .35 * max($window);
        }
        $strip = imagecreate(1024, 288);
        $base = imagecolorallocate($strip, $background >> 16, ($background >> 8) & 255, $background & 255);
        // A short colour ramp keeps the moving highlight from flashing one bar at a time.
        $tones = [];
        foreach ([[73, 103, 133], [141, 202, 255]] as $side => [$red, $green, $blue]) {
            for ($step = 0; $step <= 32; $step++) {
                $t = $step / 32;
                $tones[$side][$step] = imagecolorallocate($strip,
                    (int) round($red + (233 - $red) * $t),
                    (int) round($green + (242 - $green) * $t),
                    (int) round($blue + (255 - $blue) * $t));
            }
        }
        $white = imagecolorallocate($strip, 255, 255, 255);
        $text = imagecolorallocate($strip, 197, 221, 248);
        $font = '/usr/share/fonts/truetype/dejavu/DejaVuSans.ttf';
        for ($frame = 0; $frame < self::FRAMES; $frame++) {
            imagefilledrectangle($strip, 0, 0, 1023, 287, $base);
            $cursor = 6 + 1012 * $frame / (self::FRAMES - 1);
            foreach ($peaks as $i => $peak) {
                $x = 8 + $i * 16;
                $distance = abs($cursor - $x);
                $near = exp(-($distance / 115) ** 2);
                $pulse = $energy[max(0, $frame - (int) round($distance / 20))];
                $height = (int) round(5 + 48 * $peak + (6 + 23 * $near) * $pulse);
                $color = $tones[(int) ($x < $cursor)][(int) round(32 * exp(-($distance / 38) ** 2))];
                imagefilledrectangle($strip, $x - 4, 96 - $height, $x + 4, 96 + $height, $color);
                imagefilledellipse($strip, $x, 96 - $height, 9, 9, $color);
                imagefilledellipse($strip, $x, 96 + $height, 9, 9, $color);
            }
            $x = (int) round($cursor);
            imagefilledrectangle($strip, $x - 2, 6, $x + 2, 186, $white);
            imagefilledellipse($strip, $x, 6, 11, 11, $white);
            $elapsed = sprintf('0:%02d', intdiv($frame, 30));
            imagettftext($strip, 30, 0, 0, 265, $text, $font, $elapsed);
            imagettftext($strip, 30, 0, 932, 265, $text, $font, '0:15');
            ob_start();
            try {
                imagepng($strip, null, 1);
                $png = ob_get_contents();
            } finally {
                ob_end_clean();
            }
            yield $png;
        }
    }
}
