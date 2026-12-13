import test from 'node:test';
import assert from 'node:assert/strict';
import {catalog,composeFormat,eligible} from '../../resources/js/lib/jackpotCatalog.ts';
import {automaticEdit,snapCuts,startAt,shotAt,requiredMs,defaultSequence,asDraft,asEdit,type StudioEdit} from '../../resources/js/lib/jackpotStudio.ts';
import {alignLyrics,parseLyrics,lyricsAt} from '../../resources/js/lib/jackpotLyrics.ts';

const base:StudioEdit={master:1,cover:2,sequence:defaultSequence(),layout:'inset',zoom:100,palette:'ink',cue:0};
const files=['master','cover','cover','bts','phone_clip','music_video','stem','voice_note','instrumental','mockup','mockup']
 .map((role,i)=>({id:i+1,role,duration_ms:['cover','mockup'].includes(role)?null:17000}));
const event={onSale:true,id:1,date:'2027-01-01',city:'Iași',venue:'Hala 1',comparison:['Standard · 20 EUR','VIP · 40 EUR']};

test('each catalog entry resolves to a bounded editable draft and respects missing evidence',()=>{
 assert.equal(catalog.length,28);
 for(const [i,item] of catalog.entries()){
  const used:number[]=[];
  const ids=item.roles.map(role=>{
   const choices=eligible(role,files,base.cover);
   const chosen=choices.find(a=>!used.includes(a.id))??choices[0];
   used.push(chosen.id);
   return chosen.id;
  });
  const text=Object.fromEntries(item.fields.map(name=>[name,'Text confirmat']));
  const edit=composeFormat(base,i+1,files,ids,text,true,event,true);
  assert.ok(edit,item.name);
  assert.equal(edit.sequence.recipe,i+1);
  assert.ok(edit.sequence.shots.every(s=>s.sourceInMs+3000<=(files[s.assetId-1].duration_ms??3000)));
  assert.ok(edit.sequence.captions.every(c=>c.endMs<=12000));
  assert.equal(asEdit(asDraft(edit,'A')).sequence.recipe,i+1);
  if(item.roles.length)assert.equal(composeFormat(base,i+1,[],ids,text,true,event,true),null);
  if(item.proof)assert.equal(composeFormat(base,i+1,files,ids,text,false,event,true),null);
  if(item.fields.length)assert.equal(composeFormat(base,i+1,files,ids,{},true,event,true),null);
  if([22,23,24].includes(i+1))assert.equal(composeFormat(base,i+1,files,ids,text,true,null,true),null);
 }
 assert.deepEqual(base.sequence,defaultSequence());
});
test('cover vote keeps the original first and a new idea clears old evidence',()=>{
 const edit=composeFormat(base,10,files,[3],{},true,null,true)!;
 assert.equal(edit.sequence.shots[0].slot,'one');
 assert.equal(edit.sequence.shots[0].assetId,3);
 const next=automaticEdit(edit,'cover',files,'single');
 assert.equal(next.sequence.recipe,undefined);
 assert.equal(next.sequence.proof,undefined);
 assert.deepEqual(next.sequence.captions,[]);
 assert.equal(composeFormat(base,24,files,[],{},true,{...event,onSale:false},true),null);
});
test('beat cuts keep performance sync, pinned shots and short clips intact',()=>{
 const seq=composeFormat(base,2,files,[4,5,4],{},true,null,true)!.sequence;
 const pulse=[5800,6300,8800,9300];
 const cuts=snapCuts(seq,pulse,files);
 assert.deepEqual(cuts,[174,264]);
 assert.equal(startAt('two',cuts),5.8);
 assert.equal(shotAt(5.79,'A',cuts),'one');
 assert.equal(shotAt(5.8,'B',cuts),'two');
 assert.equal(requiredMs('three',cuts),3200);
 assert.equal(snapCuts({...seq,pins:['one']},pulse,files),undefined);
 assert.equal(snapCuts(seq,[5800,9200],files.map(f=>f.id===4?{...f,duration_ms:6000}:f)),undefined);
 assert.equal(snapCuts(seq,pulse,files.map(f=>f.id===4?{...f,role:'music_video'}:f)),undefined);
});
test('alignment keeps the artist spelling and repeated phrases, rejects low confidence and overlapping timings',()=>{
 const words=['intro','Sunt','aici','again','sunt','aici','again'].map((text,i)=>({text,startMs:i*500,endMs:i*500+400}));
 const source='Sunt aici, again!\nSunt AICI again';
 assert.deepEqual(alignLyrics(source,words),[
  {text:'Sunt aici, again!',startMs:500,endMs:2000},{text:'Sunt AICI again',startMs:2000,endMs:3750}]);
 assert.equal(alignLyrics('Șunt aici',words)[0].text,'Șunt aici');
 assert.throws(()=>alignLyrics('unrelated text',words));
 assert.throws(()=>alignLyrics('Sunt\naici',words.map(w=>({...w,startMs:0}))));
});
test('lyrics use timestamped source ranges or the supplied pulse and reject bad lines',()=>{
 const lyrics=parseLyrics('[ar:artist]\n[00:12.50]Șoapte\n[00:15.008]în noapte\n[00:23]Text',0,[]);
 assert.deepEqual(lyricsAt(lyrics,14000),[
 {text:'Șoapte',startMs:0,endMs:1008},{text:'în noapte',startMs:1008,endMs:9000},{text:'Text',startMs:9000,endMs:12000}]);
 assert.deepEqual(parseLyrics('prima\na doua',5000,[100,610,1120,1630]).map(c=>c.ms),[5100,6120]);
 assert.throws(()=>parseLyrics('[00:65]Oops',0,[]));
 assert.throws(()=>parseLyrics('{not allowed}',0,[]));
 assert.throws(()=>parseLyrics('x'.repeat(43),0,[]));
});
