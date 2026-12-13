import assert from 'node:assert/strict';
import test from 'node:test';
import {highlights,musicVideoEdit,sceneOptions,suggestReveal,transcriptLines,videoExcerpt,type VideoSelection} from '../../resources/js/lib/musicVideo.ts';
import {asDraft,asEdit,defaultSequence,displayCaption,editCaption,focusAt,moveCaption,type StudioEdit} from '../../resources/js/lib/jackpotStudio.ts';

const media=['master','cover','music_video','bts','voice_note'].map((role,i)=>({role,id:i+1,duration_ms:[23000,null,18000,3000,3300][i]}));
const seed:StudioEdit={master:1,cover:2,cue:0,layout:'inset',zoom:100,palette:'ink',sequence:defaultSequence()};
const pair: VideoSelection={format:'pair',video:3,start:3000,masterMs:5000,reveal:9000,cta:'Ascultă',placement:'Shorts'};

test('video pair shares a synchronized body with distinct opening choices and intact framing',()=>{
 const edit=musicVideoEdit(seed,media,pair)!;
 assert.equal(edit.cue,5);
 assert.deepEqual(edit.sequence.shots.map(s=>s.sourceInMs),[3000,9000,6000,9000,12000]);
 assert.ok(edit.sequence.shots.every(s=>s.fit==='contain'));
 assert.deepEqual(videoExcerpt(edit.sequence,media),{video:3,ms:3000});
 assert.deepEqual(asEdit(asDraft(edit,'B')),edit);
 assert.deepEqual(seed.sequence,defaultSequence());
 assert.equal(musicVideoEdit(seed,media,{...pair,masterMs:8001}),null);
 assert.equal(musicVideoEdit(seed,media,{...pair,start:6001}),null);
 assert.equal(musicVideoEdit(seed,media,{...pair,reveal:3000}),null);
 assert.equal(musicVideoEdit(seed,media,{...pair,reveal:15001}),null);
});

test('backstage, commentary and scene edits keep the intended source and reject mismatched audio',()=>{
 const backstage=musicVideoEdit(seed,media,{...pair,format:'backstage',extra:4})!;
 assert.equal(backstage.sequence.shots[0].assetId,4);
 assert.equal(videoExcerpt(backstage.sequence,media),undefined);
 assert.equal(musicVideoEdit(seed,media,{...pair,format:'commentary',extra:4}),null);
 const voice=musicVideoEdit(seed,media,{...pair,format:'commentary',extra:5})!;
 assert.equal(voice.sequence.intro?.assetId,5);
 const reel=musicVideoEdit({...seed,sequence:{...backstage.sequence,pins:['a']}},media,{...pair,format:'reel'})!;
 assert.equal(reel.sequence.shots[0].assetId,4);
 assert.equal(reel.sequence.shots.length,4);
});

test('custom boundaries preserve pinned shots and keep the remaining video in sync',()=>{
 const pinned=musicVideoEdit(seed,media,pair)!;
 pinned.sequence.pins=['one'];
 pinned.sequence.cuts=[195,285];
 const next=musicVideoEdit(pinned,media,pair)!;
 assert.deepEqual(next.sequence.shots.map(s=>s.sourceInMs),[3000,9000,6000,9500,12500]);
 assert.equal(musicVideoEdit(pinned,media,{...pair,start:6000}),null);
 pinned.sequence.pins=['b'];
 assert.equal(musicVideoEdit(pinned,media,{...pair,start:3000,reveal:4000})?.sequence.shots[1].sourceInMs,9000);
});

test('highlights use the audio offset, prefer energetic openings and skip out-of-bounds excerpts',()=>{
 const evidence={bins:Array.from({length:120},(_,i)=>i>=32&&i<48?95:12),
   shots:[0,200,3000,6000,6700,9000,12000,21000],cues:[{ms:0,energy:30},{ms:8000,energy:80}]};
 const results=highlights(evidence,24000,15000,2000);
 assert.equal(results[0].start,6000);
 assert.equal(results[0].ms,8000);
 assert.equal(results.length,3);
 assert.ok(results.every(p=>p.start+12000<=24000&&p.ms<=15000));
 assert.deepEqual(highlights(evidence,12000,1000,2000),[]);
});

test('vertical reframing preserves pinned shots and prior manual focus',()=>{
 const edit=musicVideoEdit(seed,media,pair)!;
 edit.sequence.shots[0].focus=28;
 edit.sequence.pins=['one'];
 const next=musicVideoEdit(edit,media,{...pair,fit:'cover'})!;
 assert.equal(next.sequence.shots[0].focus,28);
 assert.equal(next.sequence.shots[0].fit,'cover');
 assert.equal(next.sequence.shots[2].fit,'contain');
 assert.equal(edit.sequence.shots[0].fit,'contain');
});

test('tracking interpolates the same half-second waypoints as the render filter',()=>{
 const shot={...musicVideoEdit(seed,media,pair)!.sequence.shots[0],track:[5,15,25,40,55,60,70]};
 assert.equal(focusAt(shot,0.25,true),10);
 assert.equal(focusAt(shot,1.25,true),32.5);
 assert.equal(focusAt(shot,3.25,true),70);
 assert.equal(focusAt(shot,0,false),50);
});

test('matching repeated passages influence suggestions only when they fit the video',()=>{
 const evidence={bins:Array(300).fill(50),shots:[0,3000,6000],cues:[],repeats:[
   {ms:5000,repeatMs:30000,similarity:0.99},{ms:30000,repeatMs:5000,similarity:0.99}]};
 const ranked=highlights(evidence,20000,40000,0);
 assert.equal(ranked[0].start,5000);
 assert.equal(ranked[0].repeat?.repeatMs,30000);
 assert.ok(ranked.every(row=>row.start<=8000));
});

test('the reveal ignores flash cuts and the end of the file',()=>{
 assert.deepEqual(sceneOptions([0,100,650,5100,11000],12000),[0,650,5100]);
 assert.equal(suggestReveal([0,500,6100,9200],0,12000),6100);
 assert.equal(suggestReveal([],1300,14000),7300);
});

test('captions use the spoken onset and follow the phrase when moved',()=>{
 const rows=transcriptLines([{text:'Prima',startMs:10,endMs:480},{text:'dată,',startMs:560,endMs:820},
   {text:'acum',startMs:840,endMs:1300}]);
 assert.equal(rows.length,2);
 assert.deepEqual(rows[0].wordOffsetsMs,[0,550]);
 const seq={...seed.sequence,style:'words' as const,captions:rows};
 assert.equal(displayCaption(seq,559),'Prima');
 assert.equal(displayCaption(seq,560),'Prima dată,');
 const shifted=moveCaption(rows.slice(0,1),0,1000);
 assert.equal(displayCaption({...seq,captions:shifted},1549),'Prima');
 assert.equal(displayCaption({...seq,captions:shifted},1550),'Prima dată,');
 assert.deepEqual(editCaption(rows[0],{text:'Azi cânt'}).wordOffsetsMs,[0,550]);
 assert.equal(editCaption(rows[0],{text:'Ieri'}).wordOffsetsMs,undefined);
 assert.equal(editCaption(rows[0],{endMs:520}).wordOffsetsMs,undefined);
});

test('the transcript fits within the excerpt including a final short word',()=>{
 const lines=transcriptLines([{text:'Încă',startMs:0,endMs:190},{text:'o dată',startMs:250,endMs:840},{text:'aici',startMs:11900,endMs:12100}]);
 assert.deepEqual(lines,[{text:'Încă o dată',startMs:0,endMs:840},{text:'aici',startMs:11800,endMs:12000}]);
});
