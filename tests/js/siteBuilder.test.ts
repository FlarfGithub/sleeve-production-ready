import test from 'node:test';
import assert from 'node:assert/strict';
import { arrange, moveBlock, type Block } from '../../resources/js/lib/siteBuilder.ts';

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
