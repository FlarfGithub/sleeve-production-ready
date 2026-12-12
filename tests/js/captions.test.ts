import test from 'node:test';
import assert from 'node:assert/strict';
import { captionsToSrt, groupCaptionWords } from '../../resources/js/lib/captions.ts';

test('timed words keep punctuation and split captions after a pause', () => {
  const cues = groupCaptionWords([
    { text: 'lume!', startMs: 1200, endMs: 1550 },
    { text: 'Salut', startMs: 125, endMs: 500 },
    { text: ',', startMs: 490, endMs: 510 },
  ]);
  assert.deepEqual(cues, [
    { text: 'Salut,', startMs: 125, endMs: 510 },
    { text: 'lume!', startMs: 1200, endMs: 1550 },
  ]);
  cues[1].text = 'Piesă nouă!';
  assert.equal(captionsToSrt(cues),
    '1\n00:00:00,125 --> 00:00:00,510\nSalut,\n\n2\n00:00:01,200 --> 00:00:01,550\nPiesă nouă!\n');
  cues[0].text = '  ';
  assert.match(captionsToSrt(cues), /^1\n00:00:01,200/u);
});
