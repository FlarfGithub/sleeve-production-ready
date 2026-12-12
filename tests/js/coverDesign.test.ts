import test from 'node:test';
import assert from 'node:assert/strict';
import { templates, templateCatalog, fitTitle, cropSource } from '../../resources/js/lib/coverDesign.ts';

test('legacy presets and the 100 genre presets remain available', () => {
  assert.equal(Object.keys(templates).length, 104);
  assert.equal(templateCatalog.length, 100);
  assert.equal(new Set(templateCatalog.map(t => t.id)).size, 100);
  assert.equal(templates.blank.showType, false);
  assert.equal(new Set(['portrait', 'flyer', 'type', 'blank'].map(k => JSON.stringify(templates[k].image))).size, 4);
});

test('title fitting wraps and splits long words without dropping text', () => {
  const text = 'A photograph from the last train and then another extraordinarilylongword';
  const result = fitTitle(text, (s, size) => s.length * size, 120, 150, 20, 6);
  assert.ok(result.fits);
  assert.equal(result.lines.join('').replaceAll(' ', ''), text.replaceAll(' ', ''));
  assert.ok(result.lines.every(l => l.length * result.size <= 120));
  assert.equal(fitTitle(text, (s, size) => s.length * size, 20, 30, 20, 12).fits, false);
});

test('focal crop stays inside the original at either end', () => {
  assert.deepEqual(cropSource(1600, 800, 1, 1, 0), [800, 0, 800, 800]);
  assert.deepEqual(cropSource(800, 1600, 1, 0, 1), [0, 800, 800, 800]);
});
