import assert from 'node:assert/strict';
import test from 'node:test';
import { moveCaption } from '../../resources/js/lib/jackpotStudio.ts';
import { asDraft, asEdit, automaticEdit, concepts, defaultSequence, diaryShots, displayCaption, filmShots, proposalEdit, type StudioEdit } from '../../resources/js/lib/jackpotStudio.ts';

const base:StudioEdit={master:1,cover:2,zoom:100,layout:'inset',palette:'ink',cue:0,sequence:defaultSequence()};
const music={id:3,role:'music_video',duration_ms:13000};
const bts={id:4,role:'bts',duration_ms:4100};

test('dragging keeps duration and respects both neighbors and the fixed end card',()=>{
 const cues=[
  {text:'A',startMs:0,endMs:1540},
  {text:'B',startMs:2000,endMs:3200},
  {text:'C',startMs:4100,endMs:5000},
 ];
 assert.deepEqual(moveCaption(cues,1,-100)[1],{text:'B',startMs:1540,endMs:2740});
 assert.deepEqual(moveCaption(cues,1,2509)[1],{text:'B',startMs:2500,endMs:3700});
 assert.equal(moveCaption(cues,1,4500)[1].endMs,4100);
 assert.equal(moveCaption(cues,2,14900)[2].endMs,12000);
 assert.equal(cues[1].startMs,2000);
});

test('three local directions use distinct eligible sources, with complete artwork fallback',()=>{
 assert.deepEqual(concepts([],'Ora de aur'),['cover','title','story']);
 assert.deepEqual(concepts([],'a'.repeat(43)),['cover','story','framed']);
 assert.deepEqual(concepts([music,bts,{id:5,role:'voice_note',duration_ms:3500}],'Track'),['cover','voice_note','montage']);
 assert.deepEqual(diaryShots([bts,{...bts,id:6,duration_ms:6500}]).map(s=>[s.assetId,s.sourceInMs]),[[4,0],[6,0],[6,3000]]);
 const take=automaticEdit(base,'video',[music],'');
 assert.deepEqual(take.sequence.shots.map(s=>s.sourceInMs),[0,3000,6000,9000]);
 assert.equal(automaticEdit(base,'story',[],'',2750).cue,2.75);
});

test('the pinned opening survives a proposal, automatic assembly and a saved round trip',()=>{
 const shots=filmShots(3,0,6200);
 const pinned:StudioEdit={...base,sequence:{...base.sequence,shots,pins:['b'],placement:'Reels'}};
 const plan={cue:1400,shot:null,style:'pulse',position:'top',cta:'Final',layout:'fit',palette:'mint',reason:'New card'} as const;
 const next=proposalEdit(pinned,plan,'ending',0);
 assert.deepEqual(next,{...pinned,sequence:{...pinned.sequence,cta:'Final'}});
 assert.deepEqual(proposalEdit(pinned,plan,'all',0).sequence.shots,shots);
 const auto=automaticEdit(pinned,'cover',[],'');
 assert.deepEqual(auto.sequence.shots,[shots[1]]);
 assert.deepEqual(asEdit(asDraft(auto,'A')),auto);
});

test('word reveals preserve Romanian text and leave short phrases intact',()=>{
 const {sequence}=automaticEdit(base,'title',[],'Șoapte în noapte');
 assert.equal(displayCaption(sequence,0),'Șoapte');
 assert.equal(displayCaption(sequence,1000),'Șoapte în');
 assert.equal(displayCaption(sequence,2999),'Șoapte în noapte');
 assert.equal(displayCaption(sequence,3000),undefined);
 assert.equal(displayCaption({...sequence,burn:false},12000),'');
 assert.equal(displayCaption({...sequence,captions:[{text:'A B',startMs:0,endMs:320}]},0),'A B');
});
