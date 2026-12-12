#!/usr/bin/env python3
"""Render two reproducible social ads from the supplied Sleeve demo assets.

No remote provider is called: frame-accurate typography and montage are rendered
locally with FFmpeg. A/B have different 3-second hooks and identical 12-second
body and audio. Run from any directory: python3 scripts/render-social-ads.py.
"""
from pathlib import Path
import json
import shutil
import subprocess
import tempfile

ROOT = Path(__file__).resolve().parents[1]
ASSETS = ROOT / "resources/js/assets"
DEST = ROOT / "demo-assets"
FONT = Path("/usr/share/fonts/truetype/dejavu/DejaVuSans-Bold.ttf")
SIZE = "720x1280"
FPS = 30


def run(*args):
    subprocess.run(args, check=True, stdout=subprocess.DEVNULL)


def segment(work, name, image, duration, kicker, headline, subline, accent):
    """Animate a source still into a complete, legible vertical ad segment."""
    txt_files = []
    for index, value in enumerate((kicker, headline, subline)):
        path = work / f"{name}-{index}.txt"
        path.write_text(value, encoding="utf-8")
        txt_files.append(path)

    def caption(path, size, y, color="white", delay=0, shadow=2):
        # A vertical slide-in plus opacity ramp give an observable text animation.
        alpha = f"min(1,max(0,(t-{delay})/0.4))*min(1,max(0,({duration}-t)/0.38))"
        offset = f"{y}+max(0,({delay}+0.45-t))*95"
        return (f"drawtext=fontfile={FONT}:textfile={path}:fontcolor={color}"
                f":fontsize={size}:line_spacing=13:x=(w-text_w)/2:y='{offset}'"
                f":alpha='{alpha}':shadowcolor=black@0.85:shadowx={shadow}:shadowy={shadow}")

    filters = [
        "scale=720:1280:force_original_aspect_ratio=increase",
        "crop=720:1280",
        "zoompan=z='min(zoom+0.00085,1.14)':x='iw/2-iw/zoom/2':y='ih/2-ih/zoom/2':d=1:s=720x1280:fps=30",
        "eq=brightness=-0.075:saturation=1.25",
        "drawbox=x=0:y=0:w=iw:h=ih:color=black@0.25:t=fill",
        "drawbox=x=45:y=118:w=630:h=4:color=0x70F4DD@0.95:t=fill",
        "drawbox=x=40:y=595:w=640:h=350:color=black@0.56:t=fill",
        f"drawbox=x=40:y=595:w=7:h=350:color={accent}:t=fill",
        caption(txt_files[0], 24, 178, "0x76FCE2", 0.05),
        caption(txt_files[1], 61, 647, "white", 0.3),
        caption(txt_files[2], 29, 865, "0xD5F9F4", 0.9),
        "drawtext=fontfile=" + str(FONT)
        + ":text='SLEEVE  /  JACKPOT ENGINE':fontcolor=white@0.9:fontsize=22:x=48:y=50",
        "drawtext=fontfile=" + str(FONT)
        + ":text='MIRA VALE  /  UNDE SCURTE':fontcolor=white@0.85:fontsize=20:x=50:y=1174",
        f"fade=t=in:st=0:d=0.18,fade=t=out:st={duration-0.18}:d=0.18",
        "format=yuv420p",
    ]
    path = work / f"{name}.mp4"
    run("ffmpeg", "-hide_banner", "-loglevel", "error", "-y", "-loop", "1",
        "-framerate", str(FPS), "-i", str(ASSETS / image),
        "-vf", ",".join(filters), "-frames:v", str(duration * FPS),
        "-an", "-c:v", "libx264", "-preset", "veryfast", "-crf", "22",
        "-g", "60", "-pix_fmt", "yuv420p", "-movflags", "+faststart", str(path))
    return path


def compose(work, variant, clips):
    listing = work / f"{variant}.txt"
    listing.write_text("".join(f"file '{clip}'\n" for clip in clips), encoding="utf-8")
    joined = work / f"joined-{variant}.mp4"
    run("ffmpeg", "-hide_banner", "-loglevel", "error", "-y", "-f", "concat",
        "-safe", "0", "-i", str(listing), "-c", "copy", str(joined))
    output = DEST / f"stan-social-{variant}.mp4"
    run("ffmpeg", "-hide_banner", "-loglevel", "error", "-y", "-i", str(joined),
        "-i", str(ROOT / "resources/js/demo.mp3"), "-map", "0:v:0", "-map", "1:a:0",
        "-c:v", "copy", "-c:a", "aac", "-b:a", "160k", "-ar", "48000",
        "-t", "15", "-movflags", "+faststart", str(output))
    return output


def main():
    if not FONT.is_file():
        raise SystemExit(f"Required font missing: {FONT}")
    with tempfile.TemporaryDirectory(prefix="sleeve-social-") as temp:
        work = Path(temp)
        a = segment(work, "hook-a", "mira.webp", 3, "INTRO A  /  RELEASE",
                    "O PIESĂ NOUĂ", "DĂ PLAY. SIMTE VIBE-UL.", "0x70F4DD")
        b = segment(work, "hook-b", "coast.webp", 3, "INTRO B  /  DISCOVERY",
                    "CUM SUNĂ\nNOAPTEA TA?", "DESCOPERĂ UNDE SCURTE", "0xF9B47A")
        body = [
            segment(work, "body-one", "concert.webp", 4, "01  /  ARTIST REVEAL",
                    "MIRA VALE", "UNDE SCURTE  ·  SINGLE", "0x70F4DD"),
            segment(work, "body-two", "actions.webp", 4, "02  /  MUSIC MOMENT",
                    "ASCULTĂ.\nSIMTE. REPETĂ.", "DIN STUDIO, DIRECT LA TINE", "0x70F4DD"),
            segment(work, "body-three", "mira.webp", 4, "03  /  CALL TO ACTION",
                    "ASCULTĂ ACUM", "DESCOPERĂ PE SLEEVE", "0x70F4DD"),
        ]
        for variant, hook in (("A", a), ("B", b)):
            output = compose(work, variant, [hook, *body])
            print(f"Rendered {output} ({output.stat().st_size:,} bytes)")


if __name__ == "__main__":
    main()
