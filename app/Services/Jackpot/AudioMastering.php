<?php

namespace App\Services\Jackpot;

use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;

final class AudioMastering
{
    public const LOUDNESS_TARGET = -14; // LUFS
    public const COMPRESSOR_RATIO = 4;
    public const EQ_PRESENCE = 2; // dB boost around 2-4kHz

    public static function master(string $inputPath, string $variant = 'warm'): string
    {
        $outputPath = storage_path('app/mastered/'.uniqid().'_'.$variant.'.wav');
        @mkdir(dirname($outputPath), 0755, true);

        $filters = match ($variant) {
            'bright' => self::brightChain(),
            'warm' => self::warmChain(),
            'loud' => self::loudChain(),
            default => self::warmChain(),
        };

        $cmd = [
            config('media.ffmpeg'),
            '-i', $inputPath,
            '-af', $filters,
            '-y',
            $outputPath,
        ];

        $proc = new Process($cmd);
        $proc->setTimeout(300);
        $proc->run();

        if ($proc->getExitCode() !== 0) {
            throw new \RuntimeException('FFmpeg mastering failed: '.$proc->getErrorOutput());
        }

        return file_get_contents($outputPath);
    }

    private static function warmChain(): string
    {
        return implode(',', [
            'highpass=f=20',
            'lowpass=f=20000',
            "acompressor=ratio=".self::COMPRESSOR_RATIO.":threshold=-20",
            'alimiter=limit=0.9',
            "loudnorm=I=-14:TP=-1.5:LRA=5",
        ]);
    }

    private static function brightChain(): string
    {
        return implode(',', [
            'highpass=f=30',
            'lowpass=f=20000',
            "equalizer=f=3000:g=".self::EQ_PRESENCE.":type=peaking:w=0.7",
            "acompressor=ratio=".self::COMPRESSOR_RATIO.":threshold=-20",
            "loudnorm=I=-14:TP=-1.5:LRA=5",
        ]);
    }

    private static function loudChain(): string
    {
        return implode(',', [
            'highpass=f=20',
            "acompressor=ratio=6:threshold=-15:attack=0.005",
            'alimiter=limit=0.95:attack=0.001:release=0.1',
            "loudnorm=I=-13:TP=-1.0:LRA=4",
        ]);
    }

    public static function compareMatch(string $path1, string $path2): array
    {
        $peak1 = self::getPeak($path1);
        $peak2 = self::getPeak($path2);
        $norm1 = $peak1 > 0 ? 20 * log10(1.0 / $peak1) : 0;
        $norm2 = $peak2 > 0 ? 20 * log10(1.0 / $peak2) : 0;

        $proc1 = new Process([config('media.ffprobe'), '-v', 'error', '-show_entries', 'format=duration', '-of', 'default=noprint_wrappers=1:nokey=1:0', $path1]);
        $proc1->run();
        $duration1 = (float) trim($proc1->getOutput());

        $proc2 = new Process([config('media.ffprobe'), '-v', 'error', '-show_entries', 'format=duration', '-of', 'default=noprint_wrappers=1:nokey=1:0', $path2]);
        $proc2->run();
        $duration2 = (float) trim($proc2->getOutput());

        return [
            'track1' => ['peak_db' => round($peak1, 2), 'normalization' => round($norm1, 2), 'duration' => round($duration1, 2)],
            'track2' => ['peak_db' => round($peak2, 2), 'normalization' => round($norm2, 2), 'duration' => round($duration2, 2)],
            'matched_at_volume' => round(abs($norm1 - $norm2), 2).' dB difference',
        ];
    }

    private static function getPeak(string $path): float
    {
        $cmd = [config('media.ffmpeg'), '-i', $path, '-af', 'volumedetect', '-f', 'null', '-'];
        $proc = new Process($cmd);
        $proc->run();

        if (preg_match('/max_volume:\s*([-\d.]+)\s*dB/', $proc->getErrorOutput(), $m)) {
            return (float) $m[1];
        }
        return 0;
    }
}
