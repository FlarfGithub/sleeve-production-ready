import test from 'node:test';
import assert from 'node:assert/strict';
import { applyAssistantSuggestion, arrange, moveBlock, type Block, type Draft } from '../../resources/js/lib/siteBuilder.ts';

test('artist section commands preserve pins and ordering', () => {
  const blocks: Block[] = [{kind:'bio',order:0},{kind:'merch',order:1},{kind:'events',order:2,locked:true}];
  assert.ok(arrange(blocks,'Pune concertul înainte de merch'));
  assert.equal(blocks[1].locked,true);
  assert.ok(arrange(blocks,'move bio after merch'));
  assert.deepEqual(blocks.map(b=>b.kind),['events','merch','bio']);
  assert.deepEqual(blocks.map(b=>b.order),[0,1,2]);
  assert.ok(arrange(blocks,'hide bio'));
  assert.equal(blocks[2].hidden,true);
  assert.ok(arrange(blocks,'show bio'));
  assert.equal(blocks[2].hidden,false);
  moveBlock(blocks,-1,1);
  assert.equal(blocks[2].kind,'bio');
  assert.equal(arrange(blocks,'put events before missing'),false);
});

test('AI website suggestions preserve locked and hidden sections and unrelated draft settings', () => {
  const draft = {
    blocks: [
      { kind: 'hero', order: 0, text: 'Original hero', locked: true },
      { kind: 'bio', order: 1, text: 'Original bio', hidden: true },
      { kind: 'cta', order: 2, text: 'Original action' },
    ],
    layout: {
      template: 'stage', font: 'display', action: 'watch', accent: '#112233', featured: null, catalog: [],
      banner: null, expires: null, baseAccent: '#112233', baseFont: 'display', sponsor: null,
      themeLocked: false, popup: false, products: [12],
    },
    policy: { preset: 'manual', shop: false, banner: false, promote: false, theme: false, catalog: false,
      automatic: false, shirt: false, poster: false, shirtPrice: 25, posterPrice: 20, garment: 'black',
      placement: 'center', pickup: false, bannerDays: 7, repeatSponsor: false, influence: 50 },
  } as Draft;
  const result = applyAssistantSuggestion(draft, {
    copy: [
      { kind: 'hero', text: 'Changed hero' },
      { kind: 'bio', text: 'Changed bio' },
      { kind: 'cta', text: 'Listen now' },
    ],
    template: 'vinyl', accent: '#abcdef', font: 'serif', action: 'listen', rationale: 'A clearer release path.',
  });

  assert.equal(result.blocks[0].text, 'Original hero');
  assert.equal(result.blocks[1].text, 'Original bio');
  assert.equal(result.blocks[2].text, 'Listen now');
  assert.equal(result.layout.template, 'vinyl');
  assert.equal(result.layout.baseAccent, '#abcdef');
  assert.equal(result.layout.baseFont, 'serif');
  assert.equal(result.layout.themeFrom, null);
  assert.equal(result.layout.action, 'listen');
  assert.deepEqual(result.layout.products, [12]);
  assert.deepEqual(result.policy, draft.policy);

  const themeLocked = applyAssistantSuggestion({ ...draft, layout: { ...draft.layout, themeLocked: true } }, {
    copy: [], template: 'minimal', accent: '#ffffff', font: 'mono', action: 'events', rationale: 'Keep the theme.',
  });
  assert.equal(themeLocked.layout.template, 'stage');
  assert.equal(themeLocked.layout.accent, '#112233');
  assert.equal(themeLocked.layout.font, 'display');
  assert.equal(themeLocked.layout.action, 'events');

  const ctaLocked = applyAssistantSuggestion({
    ...draft,
    blocks: draft.blocks.map(block => block.kind === 'cta' ? { ...block, locked: true } : block),
  }, {
    copy: [{ kind: 'cta', text: 'Change this action' }],
    template: 'minimal', accent: '#ffffff', font: 'mono', action: 'events', rationale: 'Keep the action locked.',
  });
  assert.equal(ctaLocked.blocks[2].text, 'Original action');
  assert.equal(ctaLocked.layout.action, 'watch');
});
