import test from "node:test";
import assert from "node:assert/strict";
import {
  moveTrack,
  clock,
  fileTitle,
  detailsChanged,
  nextTrack,
  uploadFiles,
  uploadBatch,
  uploadIssues,
  dropOrder,
} from "../../resources/js/lib/album.ts";

test("upload checklist follows unsaved date and format without dropping missing media", () => {
  const form = { title: "Echo", artist: "Mira", release_type: "single" as const, release_date: "2028-05-04" };
  const tracks = [{ id: 3, position: 1, title: "One", duration_ms: 1200 }];
  const issues = { release_date: "Missing date", tracks: "Two required" };
  assert.deepEqual(uploadIssues({ tracks, issues }, form), {});
  const incomplete = { tracks, issues: { ...issues, cover: "Cover", "tracks.3": "Missing" } };
  assert.deepEqual(uploadIssues(incomplete, form, true), { "tracks.3": "Missing" });
  assert.equal(uploadIssues(incomplete, form, false).cover, "Cover");
  assert.deepEqual(uploadIssues({ tracks, issues: { ...issues, "tracks.3": "Missing", cover: "Cover" } }, form),
    { "tracks.3": "Missing", cover: "Cover" });
  assert.ok(uploadIssues({ tracks: [], issues }, form).single_track);
  for (const release_type of ["ep", "album"] as const) {
    const next = uploadIssues({ tracks, issues: {} }, { ...form, release_type, release_date: null });
    assert.ok(next.tracks && next.release_date);
  }
});
test("album order is stable at either edge and leaves the saved order intact", () => {
  const ids = [5, 7, 2];
  assert.deepEqual(moveTrack(ids, 0, 2), [7, 2, 5]);
  assert.deepEqual(moveTrack(ids, 1, 0), [7, 5, 2]);
  assert.deepEqual(moveTrack(ids, 0, -1), ids);
  assert.deepEqual(moveTrack(ids, 2, 3), ids);
  assert.deepEqual(ids, [5, 7, 2]);
});
test("album time and titles preserve long records and punctuation", () => {
  assert.equal(clock(3674000), "1:01:14");
  assert.equal(clock(8800), "0:08");
  assert.equal(fileTitle("Night. Pt.2.wav"), "Night. Pt.2");
});

test("fresh account defaults and cleared dates are clean, but actual edits prompt", () => {
  const saved = { title: "", artist: "Mira", release_date: null };
  assert.equal(detailsChanged({ ...saved }, saved), false);
  assert.equal(detailsChanged({ ...saved, release_date: "" }, saved), false);
  assert.equal(detailsChanged({ ...saved, artist: "" }, saved), true);
  assert.equal(detailsChanged({ ...saved, title: "Demo" }, saved), true);
  assert.equal(detailsChanged(saved, { ...saved, release_date: "2026-12-12" }), true);
});

test('the batch retains automatic mastering on retry and defaults to original audio', async () => {
  const files = [new File(['first'], 'first.wav'), new File(['second'], 'second.wav')];
  assert.equal(uploadBatch(files).pending[0].autoMaster, false);
  const batch = uploadBatch(files, true);
  await assert.rejects(batch.run(async () => { throw new Error('offline'); }));
  const settings: boolean[] = [];
  await batch.run(async item => { settings.push(item.autoMaster); });
  assert.deepEqual(settings, [true, true]);
});

test('without randomUUID each track has a valid, stable UUID across retries', async () => {
  const original = Object.getOwnPropertyDescriptor(crypto, 'randomUUID');
  Object.defineProperty(crypto, 'randomUUID', { configurable: true, value: undefined });
  try {
    const file = new File(['audio'], 'demo.wav');
    const queue = uploadBatch([file, file]);
    const ids = queue.pending.map(item => item.id);
    for (const id of ids) assert.match(id, /^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/);
    assert.notEqual(ids[0], ids[1]);
    await assert.rejects(queue.run(async () => { throw new Error('Interrupted'); }));
    const sent: string[] = [];
    await queue.run(async ({id}) => { sent.push(id); });
    assert.deepEqual(sent, ids);
  } finally {
    if (original) Object.defineProperty(crypto, 'randomUUID', original);
    else Reflect.deleteProperty(crypto, 'randomUUID');
  }
});

test('resume retains the failed request identity, skips confirmed files and preserves sequence', async () => {
  const files = ['A','B','C'].map(name => new File([], name));
  const queue = uploadBatch(files);
  const keys = queue.pending.map(item => item.id);
  assert.equal(new Set(keys).size, 3);
  const saved: string[] = [];
  await assert.rejects(queue.run(async item => {
    if (item.file === files[1]) throw new Error('Network');
    saved.push(item.id);
  }));
  assert.deepEqual(queue.pending.map(item => item.id), keys.slice(1));
  await queue.run(async item => { saved.push(item.id); });
  assert.deepEqual(saved, keys);
  assert.equal(queue.pending.length, 0);
});

test('dropping uses stable ids and ignores missing, foreign and same-row drops', () => {
  assert.deepEqual(dropOrder([2,5,8], 8, 2), [8,2,5]);
  assert.equal(dropOrder([2,5,8], 8, 8), null);
  assert.equal(dropOrder([2,5,8], 7, 5), null);
  assert.equal(dropOrder([2,5,8], 5, 9), null);
});

const tracks = [9, 2, 7].map((id, index) => ({
  id,
  position: index + 1,
  title: `Take ${id}`,
  duration_ms: 3000,
}));
test("playback follows the current order and stops on the last or missing track", () => {
  assert.equal(nextTrack(tracks, 9)?.id, 2);
  assert.equal(nextTrack([...tracks].reverse(), 2)?.id, 9);
  assert.equal(nextTrack(tracks, 7), undefined);
  assert.equal(nextTrack(tracks, 4), undefined);
});

test("a failed batch keeps confirmed saves, identifies the failed file and skips the rest", async () => {
  const files = ["one", "two", "three"].map((name) => new File([], name + ".wav"));
  const attempted: string[] = [];
  const saved: string[] = [];
  await assert.rejects(
    uploadFiles(files, async (file) => {
      attempted.push(file.name);
      if (file === files[1]) throw new Error("Invalid audio.");
      saved.push(file.name);
    }),
    /two.wav: Invalid audio. 1 of 3 saved; 1 skipped/,
  );
  assert.deepEqual(attempted, ["one.wav", "two.wav"]);
  assert.deepEqual(saved, ["one.wav"]);
});
