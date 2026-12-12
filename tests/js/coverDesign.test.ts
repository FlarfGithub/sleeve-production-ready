import test from 'node:test';
import assert from 'node:assert/strict';
import {
  templates,
  coverFonts,
  fontWeight,
  templateCatalog,
  fitTitle,
  cropSource,
  preset,
  coverBoxes,
  matchConcept,
} from '../../resources/js/lib/coverDesign.ts';

test('all existing presets and the new Experimental series are available', () => {
  assert.equal(Object.keys(templates).length, 114);
  assert.equal(templateCatalog.length, 110);
  assert.equal(new Set(templateCatalog.map((t) => t.id)).size, 110);
  assert.equal(templates.blank.showType, false);
  assert.equal(new Set(['portrait', 'flyer', 'type', 'blank'].map((k) => JSON.stringify(templates[k].image))).size, 4);
});

test('title fitting wraps and splits long words without dropping text', () => {
  const text = 'A photograph from the last train and then another extraordinarilylongword';
  const result = fitTitle(text, (s, size) => s.length * size, 120, 150, 20, 6);
  assert.ok(result.fits);
  assert.equal(result.lines.join('').replaceAll(' ', ''), text.replaceAll(' ', ''));
  assert.ok(result.lines.every((l) => l.length * result.size <= 120));
  assert.equal(fitTitle(text, (s, size) => s.length * size, 20, 30, 20, 12).fits, false);
});

test('focal crop stays inside the original at either end', () => {
  assert.deepEqual(cropSource(1600, 800, 1, 1, 0), [800, 0, 800, 800]);
  assert.deepEqual(cropSource(800, 1600, 1, 0, 1), [0, 800, 800, 800]);
});

test('genre recommendations select bundled fonts, stay in bounds and preserve original IDs', () => {
  assert.equal(matchConcept('Heavy metal · noir'), '8-0');
  assert.equal(preset('8-0').fontId, 'pirata');
  assert.equal(preset('8-1').fontId, 'metal');
  assert.equal(preset(matchConcept('Experimental glitch')).fontId, 'glitch');
  assert.equal(matchConcept('experimental brutalist'), '10-7');
  for (const item of templateCatalog) {
    const design = preset(item.id);
    assert.ok(design.illustration);
    for (const [x, y, w, h] of Object.values(coverBoxes(design))) {
      assert.ok(x >= 0 && y >= 0 && x + w <= 1 && y + h <= 1);
    }
  }
});

test('photo zoom crops around the chosen focus point', () => {
  assert.deepEqual(cropSource(1200, 800, 1, 0.5, 0.5, 2), [400, 200, 400, 400]);
  assert.deepEqual(cropSource(1200, 800, 1, 1, 1, 4), [1000, 600, 200, 200]);
});

test('all template palettes keep ink readable against the paper color', () => {
  function luminance(hex: string) {
    const [r, g, b] = hex
      .slice(1)
      .match(/../g)!
      .map((pair) => parseInt(pair, 16) / 255)
      .map((value) => (value <= 0.04045 ? value / 12.92 : ((value + 0.055) / 1.055) ** 2.4));
    return 0.2126 * r + 0.7152 * g + 0.0722 * b;
  }
  for (const item of templateCatalog) {
    const ratio = (luminance(item.ink) + 0.05) / (luminance(item.background) + 0.05);
    assert.ok(Math.max(ratio, 1 / ratio) >= 4.5, item.name);
  }
});

test('the type picker and genre templates share the expanded font catalog', () => {
  assert.equal(Object.keys(coverFonts).length, 36);
  assert.equal(preset('8-2').fontId, 'unifrakturmaguntia');
  assert.equal(preset('8-5').fontId, 'nosifer');
  assert.equal(preset('10-5').fontId, 'orbitron');
  assert.equal(fontWeight('orbitron'), 700);
  assert.equal(fontWeight('nosifer'), 400);
  for (const genre of new Set(templateCatalog.map((t) => t.genre))) {
    const fonts = new Set(templateCatalog.filter((t) => t.genre === genre).map((t) => t.font));
    assert.ok(fonts.size >= 6, genre);
    for (const font of fonts) assert.ok(coverFonts[font]);
  }
});

test('automatic layout changes retain the cover text independently of the album metadata', () => {
  const before = { ...preset('8-3'), titleText: 'Șoapte', artistText: 'Élan', titleTracking: 5 };
  const after = preset('10-2', before);
  assert.equal(after.titleText, 'Șoapte');
  assert.equal(after.artistText, 'Élan');
  assert.equal(after.titleTracking, undefined);
  assert.equal(after.fontId, 'sync');
});
