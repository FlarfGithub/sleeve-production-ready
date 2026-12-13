import assert from 'node:assert/strict';
import test from 'node:test';
import { euroCents, royaltySplit } from '../../resources/js/lib/royalties.ts';

test('royalty simulation accepts EUR with a comma or decimal point and rejects invalid precision', () => {
  assert.equal(euroCents('125,05'), 12505);
  assert.equal(euroCents(' 1.1 '), 110);
  assert.equal(euroCents('1000000'), 100000000);
  assert.equal(euroCents('0,00', true), 0);
  for (const bad of ['', '0', '1.001', '-1', '0.001', '1e3', '1,2.3', '1000000.01']) {
    assert.equal(euroCents(bad), null);
  }
});

test('artist and distributor shares reconcile to the cent even at half-cent boundaries', () => {
  assert.deepEqual(royaltySplit(12505, 2000), { fee: 2501, artist: 10004 });
  assert.deepEqual(royaltySplit(105, 1000), { fee: 11, artist: 94 });
  for (const rate of [2000, 1000, 500, 200]) {
    for (const cents of [1, 10, 102, 12505, 100000000]) {
      const split = royaltySplit(cents, rate);
      assert.equal(split.artist + split.fee, cents);
    }
  }
});
