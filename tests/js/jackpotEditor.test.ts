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

test("the sleeve assembles in panels or reveals a spinning record, then shares every frame", () => {
  const start = frameAt(0, 'A').panels;
  assert.equal(start.length, 6);
  assert.ok(start[0] < 0 && start[1] > 0);
  assert.ok(frameAt(.7, 'A').panels[0] > start[0]);
  assert.ok(frameAt(2.99, 'A').panels.every(dy => dy === 0));
  assert.deepEqual(frameAt(0, 'B').panels, []);
  assert.ok(frameAt(1, 'B').y > frameAt(0, 'B').y);
  assert.ok(frameAt(2, 'B').rotation > frameAt(1, 'B').rotation);
  for (let frame = 90; frame < 450; frame++) {
    const t = (frame + .5) / 30;
    assert.deepEqual(frameAt(t, 'A'), frameAt(t, 'B'));
  }
  assert.ok(frameAt(6, 'A').y < 0 && frameAt(12, 'B').y > 0);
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
