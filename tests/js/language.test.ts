import test from 'node:test';
import assert from 'node:assert/strict';
import { computed } from 'vue';
import { albumIssue } from '../../resources/js/lib/albumCopy.ts';

test('album checks follow the locale and identify the missing track by position, not id', () => {
  const checks = computed(() => ['tracks', 'cover', 'release_date', 'tracks.42'].map(key =>
    albumIssue(key, 'fallback', [{id:42,position:3}])));
  for (const code of ['en','ro','es','fr']) {
    setLocale(code);
    assert.ok(!checks.value.includes('fallback'));
    assert.match(checks.value[3], /3/);
    if (code === 'ro') assert.equal(checks.value[0], 'Adaugă cel puțin două piese.');
  }
  assert.equal(albumIssue('unknown', 'fallback', []), 'fallback');
  setLocale('en');
});
import { languages, locale, loadLocale, setLocale, tr } from '../../resources/js/lib/i18n.ts';

test('English by default, Romanian second, then Spanish and French', () => {
  assert.deepEqual(Object.keys(languages), ['en','ro','es','fr']);
  assert.equal(loadLocale(null), 'en');
  assert.equal(loadLocale('de'), 'en');
  assert.equal(loadLocale('constructor'), 'en');
  assert.equal(loadLocale('ro'), 'ro');
});

test('a change updates reactive copy and persists just the language code', () => {
  const label = computed(() => tr('Save', 'Salvează', 'Guardar', 'Enregistrer'));
  let saved = '';
  for (const [code, text] of Object.entries({en:'Save',ro:'Salvează',es:'Guardar',fr:'Enregistrer'})) {
    setLocale(code, value => { saved = value; });
    assert.equal(label.value, text);
    assert.equal(loadLocale(saved), code);
  }
  setLocale('ro', () => { throw new Error('Storage blocked'); });
  assert.equal(locale.value, 'ro');
  setLocale('bad');
  assert.equal(label.value,'Save');
});
