import type { CaptionCue } from './captions';
import type { Design, JackpotDraft } from './jackpotEditor';

export type Media = {id:number;role:string;duration_ms:number|null};
export type Slot = 'a'|'b'|'one'|'two'|'three';
export type Shot = {slot:Slot;assetId:number;sourceInMs:number;fit:'contain'|'cover';focus:number};
export type Intro = {assetId:number;sourceInMs:number;level:number};
export type Sequence = {
  shots:Shot[]; intro?:Intro; captions:CaptionCue[]; cta:string|null;
  style:'clean'|'pulse'|'type';position:'top'|'middle'|'bottom'; batch:boolean;revision?:number;
};
export type StudioEdit = Design & {cue:number;master:number;cover:number;sequence:Sequence};
export type StudioDraft = JackpotDraft & {sequence?:Sequence};
export type RenderProject = {
  project_id:number;status:string;edit?:Omit<StudioDraft,'variant'>;
  variants:{job_id:number;variant_id:string;status:string;progress_percent:number;export_url?:string|null;poster?:boolean}[]
};
export type Scope = 'all'|'opening'|'ending'|'music'|'style';
export type Plan = Pick<Design,'layout'|'palette'> & Pick<Sequence,'style'|'position'|'cta'> & {cue:number;shot:number|null;reason:string};
export type Evidence = {cues:{ms:number;energy:number}[];bins:number[];shots:number[]};
export const slots = ['a','b','one','two','three'] as const;
export const slotTimes = {a:0,b:0,one:3,two:6,three:9} as const;
export function defaultSequence():Sequence {
  return {shots:[],captions:[],cta:'Listen now',position:'bottom',style:'clean',batch:false};
}
export function shotAt(t:number,variant:'A'|'B'|'C'):Slot|undefined {
  if (t<3) return variant==='C'?undefined:variant==='A'?'a':'b';
  return slots[1+Math.floor(t/3)];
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
  if(scope==='all'||scope==='opening') seq.shots=withShot(seq,'b',plan.shot===null?0:clip,plan.shot??0);
  if(scope==='all'||scope==='style'){
    after.layout=plan.layout;after.palette=plan.palette;seq.style=plan.style;seq.position=plan.position;
  }
  if(scope==='all'||scope==='ending')seq.cta=plan.cta;
  return after;
}
export function captionError(rows:CaptionCue[]){
  return rows.some((row,i)=>!row.text.trim()||row.text.length>42||/[{}\\\r\n]/.test(row.text)||row.startMs<(rows[i-1]?.endMs??0)||row.endMs>12000||row.endMs-row.startMs<200);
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
export function asDraft(edit:StudioEdit,variant:'A'|'B'): StudioDraft {
  const {layout,palette,zoom,master,cover,cue,sequence}=edit;
  return {variant,design:{layout,palette,zoom},asset_selections:{master:{id:master},cover:{id:cover}},music_cues:{chorus_start_ms:Math.round(cue*1000)},sequence};
}
