#!/usr/bin/env python3
"""Offline listening excerpts using the same DSP and loudness passes as MasteringPipeline.

Backend stores private 24-bit WAV assets. These MP3 copies are presentation-only
audition proxies made from the public fictional demo track; approval stays in the app.
"""
import json
import re
import subprocess
from pathlib import Path

ROOT = Path(__file__).resolve().parents[1]
SOURCE = ROOT / 'resources/js/demo.mp3'
DEST = ROOT / 'demo-assets'
EFFECTS = {
    'reference': 'anull',
    'warm': 'highpass=f=28,equalizer=f=140:t=q:w=0.8:g=1.2,acompressor=threshold=0.15:ratio=1.7:attack=20:release=150',
    'clear': 'highpass=f=28,equalizer=f=3500:t=q:w=0.7:g=1.4,acompressor=threshold=0.18:ratio=1.5:attack=12:release=140',
}
LOUDNESS = 'loudnorm=I=-14:TP=-1:LRA=11:print_format=json'


def ffmpeg(*args):
    return subprocess.run(['ffmpeg', '-nostdin', '-hide_banner', *args],
                          capture_output=True, text=True, check=True)


def measure(path, filters):
    result = ffmpeg('-v', 'info', '-i', str(path), '-map', '0:a:0', '-vn',
                    '-af', filters, '-f', 'null', '-')
    matches = re.findall(r'\{\s*"input_i"\s*:[\s\S]*?\}', result.stderr)
    if not matches:
        raise RuntimeError(f'No loudness measurement for {path}')
    return json.loads(matches[-1])


def main():
    DEST.mkdir(exist_ok=True)
    results = {}
    for profile, effect in EFFECTS.items():
        first = measure(SOURCE, effect + ',' + LOUDNESS)
        second = (effect + ',' + LOUDNESS +
                  ':measured_I={input_i}:measured_LRA={input_lra}'
                  ':measured_TP={input_tp}:measured_thresh={input_thresh}'
                  ':offset={target_offset}:linear=true').format(**first)
        out = DEST / f'mastering-{profile}.mp3'
        ffmpeg('-v', 'error', '-y', '-i', str(SOURCE), '-map', '0:a:0', '-vn',
               '-af', second, '-ar', '48000', '-ac', '2', '-c:a', 'libmp3lame',
               '-b:a', '160k', str(out))
        actual = measure(out, LOUDNESS)
        results[profile] = {
            'output_lufs': float(actual['input_i']),
            'output_true_peak_db': float(actual['input_tp']),
            'loudness_range_lu': float(actual['input_lra']),
        }
        print(profile, results[profile], out.stat().st_size, 'bytes')
    (DEST / 'mastering-preview-measurements.json').write_text(
        json.dumps(results, ensure_ascii=False, indent=2) + '\n', encoding='utf-8')


if __name__ == '__main__':
    main()
