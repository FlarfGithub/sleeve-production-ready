import assert from 'node:assert/strict';
import test from 'node:test';
import { estimate, example, previewUsage, type Catalog } from '../../resources/js/lib/subscriptions.ts';
import { AiCreditError } from '../../resources/js/lib/session.ts';
import { useWorkspaceAi } from '../../resources/js/lib/workspaceAi.ts';

const empty = { simple: 0, design: 0, ideas: 0, insert: 0 };
const catalog: Catalog = {
  costs: { simple: 1, design: 2, ideas: 2, insert: 30 },
  plans: [
    { name: 'Free', price: 0, credits: 30, releases: 1, commissionBps: 2000, sample: { simple: 7, design: 3, ideas: 1, insert: 0 } },
    { name: 'Studio', price: 1200, credits: 240, releases: 4, commissionBps: 1000, sample: { simple: 20, design: 10, ideas: 10, insert: 2 } },
  ],
};

test('cheapest plan includes the exact limit and never recommends a plan above capacity', () => {
  assert.equal(estimate(catalog, { ...empty, insert: 1 }).plan?.name, 'Free');
  assert.equal(estimate(catalog, { ...empty, insert: 1, simple: 1 }).plan?.name, 'Studio');
  assert.equal(estimate(catalog, { ...empty, insert: 8, ideas: 1 }).plan, undefined);
  for (const plan of catalog.plans) {
    const { covers, extra, count, left } = example(plan, catalog.costs);
    assert.ok(left >= 0);
    assert.equal(estimate(catalog, { ...empty, design: covers, [extra]: count, simple: left }).credits, plan.credits);
  }
});

test('preview includes prior account usage, honors exact limits and keeps the saved balance intact', () => {
  const account = { used: 28, limit: 30 };
  const exact = previewUsage(catalog, account, { ...empty, design: 1 });
  assert.equal(exact.remaining, 0);
  assert.equal(exact.shortfall, 0);
  const blocked = previewUsage(catalog, account, { ...empty, insert: 1 });
  assert.equal(blocked.shortfall, 28);
  assert.equal(blocked.plan?.name, 'Studio');
  assert.equal(previewUsage(catalog, account, { ...empty, insert: 8 }).plan, undefined);
  assert.equal(previewUsage(catalog, { used: 35, limit: 30 }, empty).shortfall, 5);
  assert.equal(previewUsage(catalog, { ...account, limit: 240 }, { ...empty, insert: 1 }).remaining, 182);
  assert.deepEqual(account, { used: 28, limit: 30 });
});

test('the release assistant distinguishes a monthly limit from provider failure', async () => {
  const ai = useWorkspaceAi({ mode: 'mock', actions: { brief: true, transcribe: false, 'cover-draft': false } },
    async () => { throw new AiCreditError('Check your plan'); });
  ai.prompt = 'Album launch';
  await ai.send();
  assert.equal(ai.creditError, 'Check your plan');
  ai.prompt = 'New brief';
  assert.equal(ai.creditError, '');
});
