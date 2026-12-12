import test from 'node:test';
import assert from 'node:assert/strict';
import { useWorkspaceAi, type AiResult } from '../../resources/js/lib/workspaceAi.ts';

const actions = { brief: true, 'cover-draft': true, transcribe: true };

test('live consent is tied to one action and input, even during a pending call', async () => {
  const calls: [string, FormData][] = [];
  const ai = useWorkspaceAi({ mode: 'live', actions }, async (path, data) => {
    calls.push([path, data]);
    return { status: 'COMPLETED', provider: 'gemini', text: 'Caption' };
  });
  ai.prompt = 'blue';
  ai.consent = true;
  ai.prompt = 'green';
  await ai.send();
  assert.equal(calls.length, 0);
  ai.consent = true;
  await Promise.all([ai.send(), ai.send()]);
  assert.equal(calls.length, 1);
  assert.deepEqual(Array.from(calls[0][1]), [['prompt', 'green'], ['consent', '1']]);
  assert.equal(ai.result?.text, 'Caption');
  assert.equal(ai.consent, false);
  ai.consent = true;
  ai.action = 'transcribe';
  assert.equal(ai.consent, false);
  assert.equal(ai.prompt, '');
  assert.equal(ai.result, null);
});

test('cover checks are explicit and never resubmit the prompt', async () => {
  const calls: string[] = [];
  const ai = useWorkspaceAi({ mode: 'live', actions }, async (path, data): Promise<AiResult> => {
    calls.push(path);
    if (calls.length === 1) return { provider: 'fal', status: 'IN_QUEUE', requestId: 'job' };
    assert.deepEqual(Array.from(data.keys()), ['consent']);
    return { provider: 'fal', status: 'IN_PROGRESS' };
  });
  ai.action = 'cover-draft';
  ai.prompt = 'red';
  ai.consent = true;
  await ai.send();
  await ai.send();
  assert.deepEqual(calls, ['cover-draft']);
  ai.consent = true;
  await ai.send();
  assert.deepEqual(calls, ['cover-draft', 'cover-draft/job']);
  assert.equal(ai.consent, false);
});

test('mock clip is the only input, unavailable actions do nothing', async () => {
  const calls: FormData[] = [];
  const ai = useWorkspaceAi({ mode: 'mock', actions: { ...actions, brief: false } }, async (_, data) => {
    calls.push(data);
    return { provider: 'mock', status: 'COMPLETED' };
  });
  ai.action = 'brief';
  ai.prompt = 'test';
  await ai.send();
  assert.equal(calls.length, 0);
  ai.action = 'transcribe';
  ai.audio = new File(['test'], 'audio.wav');
  await ai.send();
  assert.deepEqual(Array.from(calls[0].keys()), ['audio']);
  assert.equal(ai.result?.provider, 'mock');
});
