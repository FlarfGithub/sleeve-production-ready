<?php

namespace App\Services\Jackpot;

final class StudioCaptions
{
    private static function cues(array $data): array
    {
        $rows = $data['captions'];
        if (filled($cta = $data['sharedBody']['cta']['text'] ?? null)) {
            $rows[] = ['startMs'=>12000, 'endMs'=>15000, 'text'=>$cta, 'outro'=>true];
        }
        return $rows;
    }

    private static function clock(int $ms, string $kind): string
    {
        if ($kind === 'ass') return sprintf('0:00:%02d.%02d', intdiv($ms, 1000), intdiv($ms % 1000, 10));
        return sprintf('00:00:%02d%s%03d', intdiv($ms, 1000), $kind === 'srt' ? ',' : '.', $ms % 1000);
    }

    public static function subtitles(array $data, string $kind): string
    {
        $result = $kind === 'vtt' ? "WEBVTT\n\n" : '';
        foreach (self::cues($data) as $i=>$row) {
            $text = htmlspecialchars($row['text'], ENT_NOQUOTES, 'UTF-8');
            $result .= ($i+1)."\n".self::clock($row['startMs'], $kind).' --> '.self::clock($row['endMs'], $kind)."\n$text\n\n";
        }
        return $result;
    }

    public static function ass(array $data): ?string
    {
        $seq = $data['edit']['sequence'] ?? null;
        if (!$seq || !($seq['burn'] ?? true) || !($rows = self::cues($data))) return null;
        $file = <<<'ASS'
[Script Info]
ScriptType: v4.00+
PlayResX: 1080
PlayResY: 1920
WrapStyle: 0
ScaledBorderAndShadow: yes
[V4+ Styles]
Format: Name, Fontname, Fontsize, PrimaryColour, SecondaryColour, OutlineColour, BackColour, Bold, Italic, Underline, StrikeOut, ScaleX, ScaleY, Spacing, Angle, BorderStyle, Outline, Shadow, Alignment, MarginL, MarginR, MarginV, Encoding
Style: clean,DejaVu Sans,68,&H00FFFFFF,&H00FFFFFF,&H0018100A,&H80000000,-1,0,0,0,100,100,0,0,1,5,1,5,115,115,0,1
Style: pulse,DejaVu Sans,74,&H005BF8D8,&H00FFFFFF,&H0018100A,&H80000000,-1,0,0,0,100,100,0,0,1,6,2,5,115,115,0,1
Style: type,DejaVu Sans Mono,58,&H00FFFFFF,&H00FFFFFF,&H0018100A,&H80000000,-1,0,0,0,100,100,1,0,3,14,0,5,115,115,0,1
[Events]
Format: Layer, Start, End, Style, Name, MarginL, MarginR, MarginV, Effect, Text

ASS;
        $width = $data['captionCanvas']['width'] ?? $data['canvas']['width'] ?? 1080;
        $height = $data['captionCanvas']['height'] ?? $data['canvas']['height'] ?? 1920;
        $file = str_replace(['PlayResX: 1080','PlayResY: 1920'],["PlayResX: $width","PlayResY: $height"],$file);
        $x = (int) ($width/2);
        $positions = ['top'=>(int)round($height*0.2),'middle'=>(int)($height/2),'bottom'=>(int)round($height*0.70)];
        foreach ($rows as $row) {
            if ($seq['style'] === 'words' && !isset($row['outro'])) {
                // Keep fast phrases intact. Sidecars always contain the complete cue.
                $words = preg_split('/\s+/u', trim($row['text']));
                $duration = $row['endMs'] - $row['startMs'];
                $offsets = $row['wordOffsetsMs'] ?? null;
                if ($offsets || $duration >= count($words) * 200) {
                    if ($offsets) $offsets[] = $duration;
                    foreach ($words as $index => $word) {
                        $start = self::clock($row['startMs'] + ($offsets[$index] ?? intdiv($index * $duration, count($words))), 'ass');
                        $end = self::clock($row['startMs'] + ($offsets[$index+1] ?? intdiv(($index+1) * $duration, count($words))), 'ass');
                        $y = $positions[$seq['position']];
                        $phrase = implode(' ', array_slice($words, 0, $index + 1));
                        $file .= "Dialogue: 0,$start,$end,clean,,0,0,0,,{\\pos($x,$y)}$phrase\n";
                    }
                    continue;
                }
            }
            $start = self::clock($row['startMs'], 'ass');
            $end = self::clock($row['endMs'], 'ass');
            $y = $positions[isset($row['outro']) ? 'bottom' : $seq['position']];
            $style = $seq['style'] === 'words' ? 'clean' : $seq['style'];
            $fx = $style === 'pulse' ? '\fscx84\fscy84\t(0,160,\fscx100\fscy100)' : '';
            $text = str_replace(['{','}',"\r","\n",'\\'], '', $row['text']);
            $file .= "Dialogue: 0,$start,$end,$style,,0,0,0,,{\\pos($x,$y)\\fad(80,60)$fx}$text\n";
        }
        return $file;
    }
}
