import type { CaptionCue } from './captions';
import type { Design, JackpotDraft } from './jackpotEditor';

export type Media = {id:number;role:string;duration_ms:number|null};
export type Slot = 'a'|'b'|'one'|'two'|'three';
export type Shot = {slot:Slot;assetId:number;sourceInMs:number;fit:'contain'|'cover';focus:number;track?:number[]};
export type Intro = {assetId:number;sourceInMs:number;level:number};
export type Turn = {brief:string;reason:string;scope:Scope;provider:'gemini'|'local'};
export const profiles = {
 vertical:{size:[1080,1920],label:'9:16',platform:'Reels'},
 feed:{size:[1080,1350],label:'4:5',platform:'Feed'},
 square:{size:[1080,1080],label:'1:1',platform:'Feed'},
 wide:{size:[1920,1080],label:'16:9',platform:'YouTube'},
 canvas:{size:[576,1024],label:'Canvas',platform:'Canvas'},
} as const;
export type Profile = keyof typeof profiles;
export const placements = ['Reels','TikTok','Shorts'] as const;
export type Sequence = {
  shots:Shot[]; intro?:Intro; captions:CaptionCue[]; cta:string|null;
  style:'clean'|'pulse'|'type'|'words';position:'top'|'middle'|'bottom'; batch:boolean;revision?:number;
  cuts?:[number,number];recipe?:number;eventId?:number;proof?:boolean;pins?:Slot[]; turns?:Turn[]; profile?:Profile;posterMs?:number;placement?:typeof placements[number]|'Feed'|'YouTube'|'Canvas'; copy?:string|null;burn?:boolean;
};
export type StudioEdit = Design & {cue:number;master:number;cover:number;sequence:Sequence};
export type StudioDraft = Omit<JackpotDraft,'variant'> & {variant:'A'|'B'|'C';sequence?:Sequence};
export type RenderProject = {
  project_id:number;status:string;draftVersion?:number|null;edit?:Omit<StudioDraft,'variant'>;
  variants:{job_id:number;variant_id:string;status:string;progress_percent:number;duration_ms?:number|null;export_url?:string|null;poster?:boolean}[]
};
export type Scope = 'all'|'opening'|'ending'|'music'|'style';
export type Plan = Pick<Design,'layout'|'palette'> & Pick<Sequence,'style'|'position'|'cta'> & {cue:number;shot:number|null;reason:string};
export function focusAt(shot:Shot,seconds:number,vertical:boolean){
 const points=shot.track;
 if(!vertical||!points||points.length!==7)return shot.focus;
 const position=Math.max(0,Math.min(6,seconds*2));
 const i=Math.min(5,Math.floor(position));
 return points[i]+(points[i+1]-points[i])*(position-i);
}
export type Evidence = {priorHook?:{project:number;variant:'A'|'B';rates:{A:number;B:number};ms:number}|null;repeats?:{ms:number;repeatMs:number;similarity:number}[];cues:{ms:number;energy:number}[];bins:number[];shots:number[]};
export const slots = ['a','b','one','two','three'] as const;
export const slotTimes = {a:0,b:0,one:3,two:6,three:9} as const;
export function defaultSequence():Sequence {
  return {shots:[],captions:[],cta:'Listen now',position:'bottom',style:'clean',batch:false};
}
export function boundaries(cuts?:Sequence['cuts']){
 const [first,second]=cuts??[180,270];
 return [0,3,first/30,second/30,12,15];
}
export function startAt(slot:Slot,cuts?:Sequence['cuts']){
 return boundaries(cuts)[Math.max(0,slots.indexOf(slot)-1)];
}
export function requiredMs(slot:Slot,cuts?:Sequence['cuts']){
 const times=boundaries(cuts);
 const i=Math.max(0,slots.indexOf(slot)-1);
 return Math.max(3000,Math.round(times[i+1]*1000)-Math.round(times[i]*1000));
}
export function shotAt(t:number,variant:'A'|'B'|'C',cuts?:Sequence['cuts']):Slot|undefined {
 if(t<3)return variant==='C'?undefined:variant==='A'?'a':'b';
 const times=boundaries(cuts);
 return t<times[2]?'one':t<times[3]?'two':t<12?'three':undefined;
}
export function snapCuts(sequence:Sequence,beats:number[],media:Media[]):Sequence['cuts'] {
 if(!beats.length||sequence.pins?.some(s=>slotTimes[s]>0))return;
 const body=sequence.shots.filter(s=>slotTimes[s.slot]>0);
 if(!body.length||body.some(s=>media.find(a=>a.id===s.assetId)?.role==='music_video'))return;
 const frame=(target:number)=>{
  const nearest=beats.map(ms=>Math.round(ms*.03)).sort((a,b)=>Math.abs(a-target)-Math.abs(b-target))[0];
  return Math.abs(nearest-target)<=12?nearest:target;
 };
 const changed:[number,number]=[frame(180),frame(270)];
 if(changed[0]===180&&changed[1]===270)return;
 const fits=body.every(s=>{
  const asset=media.find(a=>a.id===s.assetId);
  return asset&&(asset.duration_ms===null||s.sourceInMs+requiredMs(s.slot,changed)<=asset.duration_ms);
 });
 return fits?changed:undefined;
}
export function withShot(seq:Sequence,slot:Slot,assetId:number,sourceInMs=0) {
  const shots=seq.shots.filter(s=>s.slot!==slot);
  if(assetId) shots.push({slot,assetId,sourceInMs,fit:'contain',focus:50});
  return shots.sort((a,b)=>slotTimes[a.slot]-slotTimes[b.slot] || a.slot.localeCompare(b.slot));
}
export function proposalEdit(before:StudioEdit,plan:Plan,scope:Scope,clip:number): StudioEdit {
  const after={...before,sequence:{...before.sequence}};
  const seq=after.sequence;
  if(scope==='all'||scope==='music') after.cue=plan.cue/1000;
  if((scope==='all'||scope==='opening')&&!seq.pins?.includes('b')) seq.shots=withShot(seq,'b',plan.shot===null?0:clip,plan.shot??0);
  if(scope==='all'||scope==='style'){
    after.layout=plan.layout;after.palette=plan.palette;seq.style=plan.style;seq.position=plan.position;
  }
  if(scope==='all'||scope==='ending')seq.cta=plan.cta;
  return after;
}
export function editCaption(cue:CaptionCue,patch:Partial<CaptionCue>):CaptionCue{
 const updated={...cue,...patch};
 if(updated.wordOffsetsMs && (updated.startMs!==cue.startMs || updated.endMs!==cue.endMs ||
     updated.text.trim().split(/\s+/u).length!==updated.wordOffsetsMs.length))delete updated.wordOffsetsMs;
 return updated;
}
export function captionError(rows:CaptionCue[]){
  return rows.some((row,i)=>!row.text.trim()||row.text.length>42||/[{}\\\r\n]/.test(row.text)||row.startMs<(rows[i-1]?.endMs??0)||row.endMs>12000||row.endMs-row.startMs<200);
}

// Dragging preserves duration and snaps to the nearest 30 fps frame inside the free interval.
export function moveCaption(rows:CaptionCue[],index:number,desiredMs:number):CaptionCue[]{
 const cue=rows[index];
 if(!cue||!Number.isFinite(desiredMs))return rows;
 const duration=cue.endMs-cue.startMs;
 const left=rows[index-1]?.endMs??0;
 const right=(rows[index+1]?.startMs??12000)-duration;
 if(duration<200||left>right)return rows;
 const frame=Math.round(Math.round(desiredMs*30/1000)*1000/30);
 const startMs=Math.max(left,Math.min(right,frame));
 return rows.map((row,i)=>i===index?{...row,startMs,endMs:startMs+duration}:row);
}
export function sampleLevels(bins:number[],count:number) {
  if(!bins.length) return [];
  return Array.from({length:count},(_,i)=>Math.max(...bins.slice(Math.floor(bins.length*i/count),Math.ceil(bins.length*(i+1)/count))));
}
export function asEdit(draft:Omit<StudioDraft,'variant'>):StudioEdit {
  const {master,cover,phone_clip}=draft.asset_selections;
  const sequence={...defaultSequence(),cta:'',...draft.sequence};
  if(phone_clip) sequence.shots=withShot(sequence,'b',phone_clip.id);
  return {...draft.design,master:master.id,cover:cover.id,cue:draft.music_cues.chorus_start_ms/1000,sequence};
}
export function asDraft(edit:StudioEdit,variant:StudioDraft['variant']): StudioDraft {
  const {layout,palette,zoom,master,cover,cue,sequence}=edit;
  return {variant,design:{layout,palette,zoom},asset_selections:{master:{id:master},cover:{id:cover}},music_cues:{chorus_start_ms:Math.round(cue*1000)},sequence};
}

export function displayCaption(seq:Sequence,timeMs:number){
 if(seq.burn===false)return '';
 if(timeMs>=12000)return seq.cta;
 const cue=seq.captions.find(c=>c.startMs<=timeMs&&timeMs<c.endMs);
 if(!cue||seq.style!=='words')return cue?.text;
 const words=cue.text.trim().split(/\s+/u);
 const duration=cue.endMs-cue.startMs;
 if(cue.wordOffsetsMs?.length===words.length){
   const visible=cue.wordOffsetsMs.filter(ms=>ms<=timeMs-cue.startMs).length;
   return words.slice(0,visible).join(' ');
 }
 if(duration<words.length*200)return cue.text;
 return words.slice(0,1+Math.floor((timeMs-cue.startMs)*words.length/duration)).join(' ');
}

export function respectPins(before:Sequence,next:Sequence):Sequence{
 const pins=before.pins??[];
 if(!pins.length)return next;
 return {...next,pins,cuts:pins.some(s=>slotTimes[s]>0)?before.cuts:next.cuts,shots:slots.flatMap(slot=>{
   const source=pins.includes(slot)?before:next;
   return source.shots.filter(shot=>shot.slot===slot);
 })};
}

// Prefer complete, non-repeating ranges and keep the four performance shots in sync.
export function filmShots(id:number,startMs:number,alternateMs?:number): Shot[]{
 return slots.flatMap((slot,index)=>{
   const sourceInMs=index===1?alternateMs:startMs+slotTimes[slot]*1000;
   return sourceInMs===undefined?[]:[{slot,assetId:id,sourceInMs,focus:50,fit:'contain' as const}];
 });
}

export function diaryShots(media:Media[]): Shot[]{
 const clips=media.filter(m=>['bts','phone_clip'].includes(m.role));
 const shots:Shot[]=[];
 for(let ms=0;ms<12000;ms+=3000){
   for(const file of clips){
     if(ms+3000>(file.duration_ms??0))continue;
     const slot=(['a','one','two','three'] as const)[shots.length];
     shots.push({slot,assetId:file.id,sourceInMs:ms,fit:'contain',focus:50});
     if(shots.length===4)return shots;
   }
 }
 return shots;
}

export type Concept='cover'|'title'|'voice_note'|'early_demo'|'stem'|'instrumental'|'montage'|'video'|'story'|'framed';
export function concepts(media:Media[],title:string):Concept[]{
 const has=(role:string)=>media.some(m=>m.role===role&&(m.duration_ms??0)>=3000);
 const titleFits=!!title.trim()&&title.length<=42&&!/[{}\\\x00-\x1f]/.test(title);
 const stories:Concept[]=[];
 if(has('voice_note'))stories.push('voice_note');
 if(has('phone_clip')||has('bts'))stories.push('montage');
 if(has('music_video'))stories.push('video');
 for(const role of ['early_demo','stem','instrumental'] as const)if(has(role))stories.push(role);
 const artwork:Concept[]=titleFits?['cover','title','story']:['cover','story','framed'];
 // Keep one artwork treatment when only two narrative sources are available.
 if(stories.length>=3)return stories.slice(0,3);
 if(stories.length===2)return ['cover',...stories];
 if(stories.length===1)return ['cover',artwork[1],stories[0]];
 return artwork;
}

export function freshMontage(before:Sequence):Sequence{
 const next:Sequence={...before,cuts:undefined,shots:[],intro:undefined,batch:false};
 if(before.recipe){
  Object.assign(next,defaultSequence(),{recipe:undefined,proof:undefined,eventId:undefined,copy:null,burn:true});
 }
 if(before.profile==='canvas')Object.assign(next,{profile:'vertical',placement:'Reels'});
 return next;
}

export function automaticEdit(before:StudioEdit,kind:Concept,media:Media[],title:string,peak?:number):StudioEdit{
 const sequence=freshMontage(before.sequence);
 const next:StudioEdit={...before,sequence,layout:'inset',zoom:100,palette:'ink'};
 if(['voice_note','early_demo','stem','instrumental'].includes(kind)){
   const voice=media.find(m=>m.role===kind&&(m.duration_ms??0)>=3000);
   if(voice)sequence.intro={assetId:voice.id,sourceInMs:0,level:90};
   next.palette=kind==='voice_note'?'mint':'ice';
 }
 if(kind==='title'){
   next.palette='ice';sequence.style='words';sequence.position='top';
   sequence.captions=[{text:title,startMs:0,endMs:3000},...sequence.captions.filter(c=>c.startMs>=3000)].slice(0,16);
   sequence.burn=true;
 }
 if(kind==='montage')sequence.shots=diaryShots(media);
 if(kind==='video'){
   const available=media.filter(m=>m.role==='music_video'&&(m.duration_ms??0)>=3000);
   const film=available.find(m=>(m.duration_ms??0)>=12000)??available[0];
   if(film){
     const start=before.cue*1000+12000<=(film.duration_ms??0)?Math.round(before.cue*1000):0;
     sequence.shots=filmShots(film.id,start).filter(s=>s.sourceInMs+3000<=(film.duration_ms??0));
     next.cue=start/1000;
   }
 }
 if(kind==='story'){
   next.cue=(peak??Math.round(before.cue*1000))/1000;
   next.palette='rose';sequence.style='type';
 }
 if(kind==='framed'){sequence.batch=true;next.palette='mint'}
 next.sequence=respectPins(before.sequence,sequence);
 return next;
}

export type ReleaseSources={master:number;cover:number;revision?:number};
export type SocialIdea={kind:Concept;edit:StudioEdit;variant:StudioDraft['variant'];sources:Media[]};
export type IdeaTarget='chat'|'timeline'|'export';
export type AdLabels={cta:string;early_demo:string;stem:string;instrumental:string;master:string};

export function socialIdeas(media:Media[], selection:ReleaseSources, title:string, labels:AdLabels, peakMs=0):SocialIdea[]{
 const master=media.find(m=>m.id===selection.master&&['master','mastered'].includes(m.role)&&(m.duration_ms??0)>=15000);
 const cover=media.find(m=>m.id===selection.cover&&m.role==='cover');
 if(!master||!cover)return [];
 const peak=Number.isInteger(peakMs)&&peakMs>=0&&peakMs+15000<=master.duration_ms! ? peakMs : 0;
 return concepts(media,title).map((kind,index)=>{
   const base:StudioEdit={
     master:master.id,cover:cover.id,cue:kind==='montage'?peak/1000:0,
     layout:'inset',zoom:100,palette:'ink',
     sequence:{...defaultSequence(),revision:selection.revision,profile:'vertical',placement:placements[index],
       cta:labels.cta,copy:[title,labels.cta].filter(Boolean).join(' · ')},
   };
   const edit=automaticEdit(base,kind,media,title,peak);
   const seq=edit.sequence;
   if(kind==='early_demo'||kind==='stem'||kind==='instrumental'){
     seq.position='top';
     seq.captions=[{text:labels[kind],startMs:0,endMs:3000},{text:labels.master,startMs:3000,endMs:6000}];
   }
   const ids=new Set([master.id,cover.id,seq.intro?.assetId,...seq.shots.map(s=>s.assetId)]);
   return {kind,edit,variant:kind==='framed'?'C':'A',sources:media.filter(m=>ids.has(m.id))};
 });
}
