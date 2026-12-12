import assert from "node:assert/strict";
import test from "node:test";
import { createEditor, frameAt, cueLimit } from "../../resources/js/lib/jackpotEditor.ts";

test("one drag is one edit; a new change discards the redo branch", () => {
  const editor = createEditor();
  editor.update({ zoom: 111 });
  editor.update({ zoom: 128 });
  editor.commit();
  editor.update({ cue: 1.25, layout: "fill" });
  editor.commit();
  editor.undo();
  assert.equal(editor.value.zoom, 128);
  assert.equal(editor.value.cue, 0);
  editor.undo();
  assert.equal(editor.value.zoom, 100);
  editor.redo();
  assert.equal(editor.value.zoom, 128);
  editor.update({ palette: "mint" });
  editor.commit();
  assert.equal(editor.canRedo, false);
  assert.deepEqual(editor.payload(), {cue: 0, design: {layout: "inset", zoom: 128, palette: "mint"}});
  editor.reset();
  assert.equal(editor.canUndo, false);
  assert.equal(editor.value.zoom, 100);
});

test("A pushes in and B pulls back into one shared continuous body", () => {
  assert.equal(frameAt(0, "A").scale, 1);
  assert.ok(frameAt(0, "B").scale > frameAt(2, "B").scale);
  assert.equal(frameAt(0, "B").accent, true);
  for (const t of [3, 8, 12, 15]) assert.deepEqual(frameAt(t, "A"), frameAt(t, "B"));
  assert.equal(frameAt(3, "B").accent, false);
  assert.equal(frameAt(3, "A").scale, frameAt(2.99, "B").scale);
  assert.ok(frameAt(12, "A").scale > frameAt(3, "A").scale);
  assert.equal(frameAt(15, "B").scale, 1);
});

test("the complete 15 seconds must fit inside the master", () => {
  assert.equal(cueLimit(14.5), 0);
  assert.equal(cueLimit(15), 0);
  assert.equal(cueLimit(19.257), 4.25);
  assert.equal(cueLimit(Infinity), 0);
});

test("a saved opening, assets and audio segment restore as an editable baseline for both renders", () => {
  const first = createEditor();
  const design = { layout: "fit", palette: "rose", zoom: 119 } as const;
  first.update({ ...design, cue: 1.13 });
  const draft = first.draft("B", 24, 42);
  assert.deepEqual(draft, {
    variant: "B", design, asset_selections: { master: { id: 24 }, cover: { id: 42 } },
    music_cues: { chorus_start_ms: 1130 },
  });
  const reopened = createEditor();
  reopened.update({ cue: 9 });
  reopened.commit();
  reopened.update({ zoom: 140 });
  reopened.commit();
  reopened.undo();
  assert.deepEqual(reopened.restore(draft), { variant: "B", masterId: 24, coverId: 42 });
  assert.equal(reopened.canUndo, false);
  assert.equal(reopened.canRedo, false);
  assert.deepEqual(reopened.payload(), { cue: 1.13, design });
  reopened.update({ palette: "mint" });
  reopened.commit();
  assert.equal(reopened.payload().design.palette, "mint");
  reopened.undo();
  assert.deepEqual(reopened.payload(), { cue: 1.13, design });
});