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
        if (!$seq || !($rows = self::cues($data))) return null;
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
        foreach ($rows as $row) {
            $start = self::clock($row['startMs'], 'ass');
            $end = self::clock($row['endMs'], 'ass');
            $y = isset($row['outro']) ? 1400 : ['top'=>380,'middle'=>960,'bottom'=>1400][$seq['position']];
            $style = $seq['style'];
            $fx = $style === 'pulse' ? '\fscx84\fscy84\t(0,160,\fscx100\fscy100)' : '';
            $text = str_replace(['{','}',"\r","\n",'\\'], '', $row['text']);
            $file .= "Dialogue: 0,$start,$end,$style,,0,0,0,,{\\pos(540,$y)\\fad(80,60)$fx}$text\n";
        }
        return $file;
    }
}
