import test from 'node:test';
import assert from 'node:assert/strict';
import { pollCover } from '../../resources/js/lib/coverGeneration.ts';

test('polling recovers from a lost check, respects the throttle and stops when ready', async () => {
  const ms: number[] = [];
  const phases: string[] = [];
  const results = ['IN_QUEUE', null, 'IN_PROGRESS', 'COMPLETED'] as const;
  let index = 0;
  const status = await pollCover(
    new AbortController().signal,
    async () => {
      const next = results[index++];
      if (!next) throw new Error('Offline');
      return next;
    },
    (phase) => phases.push(phase),
    async (delay) => {
      ms.push(delay);
    },
  );
  assert.equal(status, 'COMPLETED');
  assert.equal(index, 4);
  assert.deepEqual(ms, [1800, 5000, 5000, 5000]);
  assert.deepEqual(phases, ['In queue…', 'Reconnecting…', 'Creating artwork…']);
});

test('pausing or leaving the album cancels pending waits and late responses', async () => {
  const controller = new AbortController();
  const waiting = pollCover(
    controller.signal,
    async () => assert.fail('Unexpected request'),
    () => {},
  );
  controller.abort();
  await assert.rejects(waiting, { name: 'AbortError' });
  const late = new AbortController();
  await assert.rejects(
    pollCover(
      late.signal,
      async () => {
        late.abort();
        return 'COMPLETED';
      },
      () => {},
      async () => {},
    ),
    { name: 'AbortError' },
  );
});

test('failed jobs and long queues stop without starting a new generation', async () => {
  let checks = 0;
  const signal = new AbortController().signal;
  assert.equal(
    await pollCover(
      signal,
      async () => {
        checks++;
        return 'FAILED';
      },
      () => {},
      async () => {},
    ),
    'FAILED',
  );
  assert.equal(checks, 1);
  checks = 0;
  await assert.rejects(
    pollCover(
      signal,
      async () => {
        checks++;
        return 'IN_QUEUE';
      },
      () => {},
      async () => {},
    ),
    /pending/,
  );
  assert.equal(checks, 36);
  checks = 0;
  await assert.rejects(
    pollCover(
      signal,
      async () => {
        checks++;
        throw Error('Disconnected');
      },
      () => {},
      async () => {},
    ),
    /Disconnected/,
  );
  assert.equal(checks, 3);
});
