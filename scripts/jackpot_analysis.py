"""Private, bounded local analysis. FFmpeg handles all source decoding."""
import json
import subprocess
import sys
import wave

import numpy as np


def decode(ffmpeg, path, start, duration, *args):
    return subprocess.check_output([
        ffmpeg, "-v", "error", "-nostdin", "-ss", str(start / 1000),
        "-protocol_whitelist", "file", "-i", path, "-t", str(duration),
        *args, "-",
    ], timeout=50)


def repeats(ffmpeg, path):
    # Chroma and spectral shape per 500 ms. Compare normalized 12 s passages.
    pcm = decode(ffmpeg, path, 0, 600, "-vn", "-ac", "1", "-ar", "8000", "-f", "f32le")
    x = np.frombuffer(pcm, "<f4")
    n = len(x) // 4000
    if n < 54:
        return []
    frames = x[:n * 4000].reshape(n, 4000)
    spectrum = abs(np.fft.rfft(frames * np.hanning(4000), axis=1))[:, 30:1800]
    chroma = np.rint(12 * np.log2(np.arange(30, 1800) / 220)).astype(int) % 12
    pitch = np.stack([spectrum[:, chroma == i].sum(axis=1) for i in range(12)], axis=1)
    bands = spectrum.reshape(n, 30, 59).sum(axis=2)
    features = np.log1p(np.column_stack((pitch, bands)))
    features -= features.mean(axis=0)
    windows = np.lib.stride_tricks.sliding_window_view(features, 24, axis=0).reshape(n - 23, -1)
    windows /= np.maximum(np.linalg.norm(windows, axis=1, keepdims=True), 1e-6)
    similarity = windows @ windows.T
    idx = np.arange(len(windows))
    similarity[abs(idx[:, None] - idx) < 26] = -1
    power = np.sqrt(np.mean(frames ** 2, axis=1))
    energy = np.convolve(power, np.ones(24) / 24, "valid")
    matches = similarity.max(axis=1)
    chosen = []
    for i in np.argsort(-(matches + 0.18 * energy / max(energy.max(), 1e-6))):
        j = int(np.argmax(similarity[i]))
        if matches[i] < 0.72 or min(energy[i], energy[j]) < 0.003 or i + 30 > n:
            continue
        if any(abs(row["ms"] - int(i) * 500) < 6000 for row in chosen):
            continue
        chosen.append(dict(ms=int(i) * 500, repeatMs=j * 500, similarity=round(float(matches[i]), 3)))
        if len(chosen) == 4:
            break
    return chosen


def vocals(ffmpeg, path, start, output):
    # Soft mask a repeating accompaniment estimated from non-adjacent similar frames.
    raw = decode(ffmpeg, path, start, 12, "-vn", "-ac", "2", "-ar", "16000", "-f", "f32le")
    audio = np.frombuffer(raw, "<f4").reshape(-1, 2)
    if len(audio) < 191200:
        raise ValueError("Incomplete audio")
    size, hop = 1024, 256
    window = np.hanning(size)
    padded = np.pad(audio, ((size, size), (0, 0)))
    frames = np.lib.stride_tricks.sliding_window_view(padded, size, axis=0)[::hop]
    spec = np.fft.rfft(frames * window)
    mid = spec.mean(axis=1)
    side = abs(spec[:, 0] - spec[:, 1]) / 2
    mag = abs(mid)
    norms = mag / np.maximum(np.linalg.norm(mag, axis=1, keepdims=True), 1e-8)
    sim = norms @ norms.T
    idx = np.arange(len(frames))
    sim[abs(idx[:, None] - idx) < 65] = -1
    neighbors = np.argpartition(-sim, 12, axis=1)[:, :12]
    background = np.median(mag[neighbors], axis=1)
    foreground = np.maximum(0, mag - background)
    mask = foreground ** 2 / (foreground ** 2 + background ** 2 + side ** 2 + 1e-9)
    mask[:, :6] = 0
    estimate = np.fft.irfft(mid * (0.12 + 0.88 * mask)) * window
    signal = np.zeros(len(padded))
    for i, frame in enumerate(estimate):
        signal[i * hop:i * hop + size] += frame
    signal = signal[size:size + len(audio)]
    peak = np.max(abs(signal))
    if peak < 0.0001:
        raise ValueError("Silent excerpt")
    with wave.open(output, "wb") as wav:
        wav.setparams((1, 2, 16000, 0, "NONE", ""))
        wav.writeframes((signal * (28000 / peak)).astype("<i2").tobytes())
    return {"samples": len(signal)}


def track(ffmpeg, path, start, model, ratio):
    import cv2
    cv2.setNumThreads(1)
    w, h = 384, 384
    active_width = min(w, h * ratio)
    left = (w - active_width) / 2
    fraction = min(1, 9 / (16 * ratio))
    detector = cv2.FaceDetectorYN.create(model, "", (w, h), 0.78, 0.3, 200)
    raw = decode(ffmpeg, path, start, 3, "-map", "0:V:0", "-an", "-vf",
                 f"fps=6,scale={w}:{h}:force_original_aspect_ratio=decrease,pad={w}:{h}:(ow-iw)/2:(oh-ih)/2", "-pix_fmt", "bgr24", "-f", "rawvideo")
    frames = np.frombuffer(raw, np.uint8).reshape(-1, h, w, 3)
    if len(frames) < 16:
        raise ValueError("Incomplete video")
    previous, x, count, centers = None, 0.5, 0, []
    for frame in frames:
        gray = cv2.cvtColor(frame, cv2.COLOR_BGR2GRAY)
        diff = cv2.absdiff(previous, gray) if previous is not None else None
        cut = previous is None or diff.mean() > 45
        faces = detector.detect(frame)[1]
        target = x
        if faces is not None and len(faces):
            def rank(box):
                distance = abs((box[0] + box[2] / 2 - left) / active_width - x)
                return box[2] * box[3] / (1 + (0 if cut else 6) * distance)
            face = max(faces, key=rank)
            target = (face[0] + face[2] / 2 - left) / active_width
            count += 1
        elif diff is not None and not cut and count == 0:
            weights = np.maximum(0, diff.astype(float) - 18).sum(axis=0)
            if weights.sum() > 3500:
                target = np.average((np.arange(w) - left) / active_width, weights=weights)
        if cut:
            x = target
        elif abs(target - x) > 0.018:
            x += np.clip((target - x) * 0.5, -0.12, 0.12)
        centers.append(50 if fraction >= 0.99 else int(np.clip(round(100 * (x - fraction / 2) / (1 - fraction)), 0, 100)))
        previous = gray
    # Seven crop positions at 0.5 s intervals, including the last visible frame.
    return {"points": [centers[min(i, len(centers) - 1)] for i in range(0, 19, 3)], "faces": count}


if __name__ == "__main__":
    action, binary, source, *params = sys.argv[1:]
    if action == "repeats":
        data = repeats(binary, source)
    elif action == "vocals":
        data = vocals(binary, source, int(params[0]), params[1])
    elif action == "track":
        data = track(binary, source, int(params[0]), params[1], float(params[2]))
    else:
        raise ValueError("Unknown operation")
    print(json.dumps(data, allow_nan=False))
