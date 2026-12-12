#!/usr/bin/env python3
"""Make two *different* local campaign creatives from completed AI/Jackpot ads.

Original 15-second fal/Kling + Jackpot outputs remain untouched. This creates
presentation-only FFmpeg editorial variants; still photos are not called AI video.
No external API or paid inference runs here.
"""
from pathlib import Path
import subprocess

ROOT = Path(__file__).resolve().parents[1]
ASSETS = ROOT / 'demo-assets'
IMAGES = ROOT / 'resources/js/assets'
FONT = Path('/usr/share/fonts/truetype/dejavu/DejaVuSans-Bold.ttf')


def text(label, start, end, size=47, y='h-235', color='white', x='(w-text_w)/2'):
    # All labels are ASCII and do not need drawtext's complex colon escaping.
    return (f'drawtext=fontfile={FONT}:text={label}:fontsize={size}:'
            f'fontcolor={color}:borderw=2:bordercolor=0x071327@0.8:'
            f'x={x}:y={y}:enable=between(t\\,{start}\\,{end})')


def render(variant):
    source = ASSETS / f'jackpot-ai-{variant}.mp4'
    output = ASSETS / f'jackpot-creative-{variant}.mp4'
    if variant == 'A':
        # Atmospheric music release, minimal typography and one album-art card.
        inputs = ['-i', str(source), '-loop', '1', '-framerate', '30', '-i', str(IMAGES / 'mira.webp')]
        parts = [
            '[0:v]scale=720:1280:flags=lanczos,setsar=1,format=yuv420p[base]',
            '[1:v]scale=158:158:force_original_aspect_ratio=increase,crop=158:158,format=rgba[cover]',
            '[base][cover]overlay=x=W-w-35:y=H-h-34:enable=between(t\\,11\\,15)[visual]',
            '[visual]drawbox=x=0:y=1020:w=720:h=260:color=0x04162b@0.64:t=fill,'
            + ','.join([
                text('MIRA VALE', .3, 3.0, 29, 'h-232', '0xacf6ff'),
                text('UNDE SCURTE', .3, 3.0, 63, 'h-180'),
                text('UN SUNET NOU', 3.1, 7.3, 48, 'h-180'),
                text('DINCOLO DE VALURI', 7.4, 10.9, 36, 'h-180'),
                text('DESCOPERA SINGLE-UL', 11, 15, 30, 'h-150', x='43'),
            ]) + '[v]'
        ]
    else:
        # Event interest: film, concert still, artist portrait and explicit city CTA.
        inputs = ['-i', str(source),
                  '-loop', '1', '-framerate', '30', '-i', str(IMAGES / 'concert.webp'),
                  '-loop', '1', '-framerate', '30', '-i', str(IMAGES / 'mira.webp')]
        parts = [
            '[0:v]scale=720:1280:flags=lanczos,setsar=1,format=yuv420p[base]',
            '[1:v]scale=720:1280:force_original_aspect_ratio=increase,crop=720:1280,format=rgba[concert]',
            '[2:v]scale=720:1280:force_original_aspect_ratio=increase,crop=720:1280,format=rgba[portrait]',
            '[base][concert]overlay=0:0:enable=between(t\\,4\\,7.4)[mid]',
            '[mid][portrait]overlay=0:0:enable=between(t\\,10\\,12)[visual]',
            '[visual]drawbox=x=0:y=0:w=720:h=238:color=0x04162b@0.68:t=fill,'
            'drawbox=x=0:y=1000:w=720:h=280:color=0x04162b@0.72:t=fill,'
            + ','.join([
                text('ALT FEL DE POVESTE', 0, 3.9, 37, 'h-183', '0xffe6a3'),
                text('LIVE?', 4, 7.4, 105, 'h-195', '0xffe6a3'),
                text('UNDE SCURTE', 7.5, 9.9, 57, 'h-185'),
                text('MIRA VALE', 10, 12, 56, 'h-182'),
                text('IN CE ORAS NE VEDEM?', 12.1, 15, 34, 'h-175', '0xffe6a3'),
                text('SLEEVE / FAN HUB', .1, 15, 27, '82', 'white', '43'),
            ]) + '[v]'
        ]
    command = ['ffmpeg', '-nostdin', '-hide_banner', '-loglevel', 'error', '-y', *inputs,
               '-filter_complex', ';'.join(parts), '-map', '[v]', '-map', '0:a:0',
               '-t', '15', '-r', '30', '-c:v', 'libx264', '-preset', 'veryfast',
               '-crf', '22', '-pix_fmt', 'yuv420p', '-c:a', 'aac', '-b:a', '160k',
               '-movflags', '+faststart', str(output)]
    subprocess.run(command, check=True)
    print(f'{variant}: {output} ({output.stat().st_size:,} bytes)', flush=True)


if __name__ == '__main__':
    for selected in 'AB':
        render(selected)
