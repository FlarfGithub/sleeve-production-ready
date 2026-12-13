<?php

namespace App\Services\Jackpot;

use App\Services\Ai\WorkspaceAi;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

final class AutoCaptions
{
    /** The render and the Whisper excerpt must hear the same intro, including ducking. */
    public static function mixFilter(int $input, string $role, int $level): string
    {
        $voice = $input + 1;
        $duck = $role === 'voice_note' ? '0.18' : '0';
        $gain = $level / 100;

        return "[{$input}:a]aresample=48000,asetnsamples=n=480:p=0,asetpts=PTS-STARTPTS,volume='if(lt(t,3),$duck,1)':eval=frame[m];"
            ."[{$voice}:a]asetpts=PTS-STARTPTS,volume=$gain,afade=t=out:st=2.94:d=0.06[v];"
            .'[m][v]amix=inputs=2:duration=first:normalize=0,alimiter=limit=0.97:level=0:latency=1[out]';
    }

    public function apply(int $release, int $artist, array $draft): array
    {
        $master = StudioSequence::asset($release, $artist, $draft['asset_selections']['master']['id'], ['master', 'mastered']);
        $disk = Storage::disk('local');
        $mix = ['-map', '0:a:0'];
        if ($intro = $draft['sequence']['intro'] ?? null) {
            $audio = StudioSequence::asset($release, $artist, $intro['assetId'], StudioSequence::INTRO);
            $mix = ['-ss', (string) ($intro['sourceInMs'] / 1000), '-t', '3', '-protocol_whitelist', 'file', '-i', $disk->path($audio->object_key),
                '-filter_complex', self::mixFilter(0, $audio->role, $intro['level']), '-map', '[out]'];
        }
        $file = tempnam(sys_get_temp_dir(), 'sleeve-words-');
        try {
            Process::timeout(30)->run([config('media.ffmpeg'), '-nostdin', '-v', 'error', '-y',
                '-ss', (string) ($draft['music_cues']['chorus_start_ms'] / 1000), '-protocol_whitelist', 'file', '-i', $disk->path($master->object_key),
                ...$mix, '-t', '12', '-vn', '-map_metadata', '-1', '-ac', '1', '-ar', '16000', '-f', 'wav', $file])->throw();
            $words = app(WorkspaceAi::class)->transcribe($file, 12000)['words'] ?? [];
        } finally {
            @unlink($file);
        }
        $rows = self::group($words);
        if (! $rows) {
            throw new RuntimeException('No timed words.');
        }
        $draft['sequence']['captions'] = $rows;
        $draft['sequence']['style'] = 'words';

        return $draft;
    }

    public static function group(array $words): array
    {
        $groups = [];
        $last = -1;
        foreach ($words as $word) {
            $text = trim(preg_replace('/[{}\\\\\x00-\x1f]+/u', ' ', $word['text']));
            $start = $word['startMs'];
            if ($text === '' || mb_strlen($text) > 42 || $start < 0 || $start > 11800 || $start <= $last) {
                continue;
            }
            $last = $start;
            $i = count($groups) - 1;
            $previous = $groups[$i] ?? null;
            if (! $previous || mb_strlen($previous['text'].' '.$text) > 42 || count($previous['wordOffsetsMs']) >= 6
                || $start - $previous['endMs'] >= 450 || ($start - $previous['startMs'] >= 750 && preg_match('/[.!?,…]$/u', $previous['text']))) {
                if ($previous && $start - $previous['startMs'] < 200) {
                    continue;
                }
                if ($previous) {
                    $groups[$i]['endMs'] = min($start, $previous['endMs']);
                }
                if (count($groups) >= 16) {
                    break;
                }
                $groups[] = ['text' => $text, 'startMs' => $start, 'endMs' => min(12000, max($start + 200, $word['endMs'])), 'wordOffsetsMs' => [0]];
            } else {
                $groups[$i]['text'] .= ' '.$text;
                $groups[$i]['endMs'] = min(12000, max($previous['endMs'], $word['endMs'], $start + 80));
                $groups[$i]['wordOffsetsMs'][] = $start - $previous['startMs'];
            }
        }
        foreach ($groups as &$group) {
            if (count($group['wordOffsetsMs']) === 1 || count(preg_split('/\s+/u', $group['text'])) !== count($group['wordOffsetsMs'])) {
                unset($group['wordOffsetsMs']);
            }
        }

        return $groups;
    }
}
