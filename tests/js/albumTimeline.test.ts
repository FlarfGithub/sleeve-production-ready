import test from "node:test";
import assert from "node:assert/strict";
import { effectScope, shallowRef } from "vue";
import * as album from "../../resources/js/lib/albumTimeline.ts";

class AudioClock extends EventTarget {
  duration = NaN;
  currentTime = 0;
}

test("the timeline follows native playback, bounds seeks and detaches on track changes", () => {
  const first = new AudioClock();
  const audio = shallowRef(first);
  const scope = effectScope();
  const timeline = scope.run(() => album.useAlbumTimeline(() => audio.value))!;
  timeline.seek(25);
  assert.equal(first.currentTime, 0);
  first.duration = 3600;
  first.dispatchEvent(new Event("loadedmetadata"));
  assert.equal(timeline.duration.value, 3600);
  first.currentTime = 900;
  first.dispatchEvent(new Event("timeupdate"));
  assert.equal(timeline.position.value, 900);
  timeline.seek(1830.5);
  assert.equal(first.currentTime, 1830.5);
  assert.equal(timeline.position.value, 1830.5);
  timeline.seek(-1);
  assert.equal(first.currentTime, 0);
  timeline.seek(3700);
  timeline.seek(NaN);
  assert.equal(first.currentTime, 3600);

  audio.value = new AudioClock();
  first.dispatchEvent(new Event("seeked"));
  assert.equal(timeline.duration.value, 0);
  assert.equal(timeline.position.value, 0);
  audio.value.duration = 30;
  audio.value.dispatchEvent(new Event("durationchange"));
  assert.equal(timeline.duration.value, 30);
  scope.stop();
  audio.value.currentTime = 24;
  audio.value.dispatchEvent(new Event("timeupdate"));
  assert.equal(timeline.position.value, 0);
});

test("private peaks follow only the active track and late responses are ignored", async (t) => {
  let resolveFirst!: (response: Response) => void;
  const first = new Promise<Response>(resolve => { resolveFirst = resolve; });
  const url = shallowRef("/api/workspace/albums/5/tracks/3/waveform");
  const requests: RequestInit[] = [];
  t.mock.method(globalThis, "fetch", async (path: string, options: RequestInit) => {
    assert.equal(path, url.value);
    requests.push(options);
    return requests.length === 1 ? first : Response.json({ peaks: [0, 0.8, 0.3] });
  });
  const scope = effectScope();
  const peaks = scope.run(() => album.useAlbumWaveform(() => url.value))!;
  assert.equal(requests[0].mode, "same-origin");
  assert.equal(requests[0].redirect, "error");
  url.value = "/api/workspace/albums/5/tracks/6/waveform";
  await new Promise(resolve => setImmediate(resolve));
  assert.equal(requests[0].signal?.aborted, true);
  assert.deepEqual(peaks.value, [0, 0.8, 0.3]);
  resolveFirst(Response.json({ peaks: [1] }));
  await new Promise(resolve => setImmediate(resolve));
  assert.deepEqual(peaks.value, [0, 0.8, 0.3]);
  scope.stop();
  assert.equal(requests[1].signal?.aborted, true);
});

test("unavailable, oversized or invalid peaks give a plain seek bar", async (t) => {
  const responses = [new Response(null, { status: 503 }), Response.json({ peaks: [2] }),
    Response.json({ peaks: Array(241).fill(0) }), new Response("not JSON")];
  t.mock.method(globalThis, "fetch", async () => responses.shift());
  for (let i = responses.length; i > 0; i--) {
    const scope = effectScope();
    const peaks = scope.run(() => album.useAlbumWaveform(() => "/api/workspace/albums/5/tracks/3/waveform"))!;
    await new Promise(resolve => setImmediate(resolve));
    assert.deepEqual(peaks.value, []);
    scope.stop();
  }
});