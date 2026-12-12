import test from 'node:test';
import assert from 'node:assert/strict';
import { theme, defaults, storeLink, searchShows, mainRelease } from '../../resources/js/lib/artist.ts';

test('cover colour, accessible text, energy, override and withdrawal', () => {
  const red = {accent:'#fe0000', energy:68};
  const a = theme(red, defaults);
  assert.equal(a['--signal'], red.accent);
  assert.equal(a['--paper'], '#090909');
  assert.equal(a['--on-signal'], '#000000');
  assert.notEqual(theme({...red,energy:3},defaults)['--display'],a['--display']);
  assert.notEqual(theme(red,{...defaults,palette:'mint'})['--signal'],a['--signal']);
  assert.equal(mainRelease([{url:'/new'}, {url:'/old'}], '/old'),1);
  assert.equal(mainRelease([{url:'/new'}], '/old'),0);
});

test('only supported store links and accent insensitive show search', () => {
  assert.ok(storeLink('https://nighttrain.bandcamp.com/merch'));
  assert.equal(storeLink('https://nighttrain.bandcamp.com.example.com/merch'),null);
  const list = [{title:'Debut',city:'București',venue:'Arena'}];
  assert.deepEqual(searchShows(list,'bucuresti'),list);
  assert.equal(searchShows(list,'cluj').length,0);
});
