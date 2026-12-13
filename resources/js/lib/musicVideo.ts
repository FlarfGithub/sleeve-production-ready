import { filmShots, freshMontage, requiredMs, respectPins, startAt, withShot, type StudioEdit, type Media, type Evidence, type Sequence } from './jackpotStudio.ts';
import { groupCaptionWords, type CaptionCue } from './captions.ts';

export type VideoFormat = 'reel' | 'pair' | 'backstage' | 'commentary';
export type VideoSelection = {
  format: VideoFormat; video: number; start: number; masterMs: number;
  reveal: number; extra?: number; fit?: 'contain'|'cover'; cta: string; placement: 'Reels'|'Shorts'|'TikTok';
};

export function sceneOptions(cuts: number[], duration: number) {
  const scenes: number[] = [];
  for (const ms of cuts) {
    if (ms >= 0 && ms + 3000 <= duration && (!scenes.length || ms - scenes[scenes.length-1] >= 650)) scenes.push(ms);
  }
  return scenes;
}

// Score each candidate against the current alignment. Bins hold quarter-second RMS estimates.
export function highlights(evidence:Evidence,duration:number,masterEnd:number,offset:number){
  const starts = new Set([...evidence.cues.map(c=>c.ms-offset),...evidence.shots,...(evidence.repeats??[]).map(c=>c.ms-offset)]);
  const ranked = [...starts].flatMap(start=>{
    const ms=start+offset;
    if(start<0||start+12000>duration||ms<0||ms>masterEnd)return [];
    const index=Math.floor(ms/250);
    const bins=evidence.bins.slice(index,index+48);
    if(bins.length<48)return [];
    const mean=(values:number[])=>values.reduce((a,b)=>a+b,0)/values.length;
    const changes=evidence.shots.filter(t=>t>start&&t<start+12000).length;
    const energy=Math.round(mean(bins));
    const repeat=evidence.repeats?.find(c=>c.ms===ms);
    const score=mean(bins.slice(0,12))*0.4+energy*0.6+Math.min(changes,4)*2+(repeat?12*repeat.similarity:0);
    return [{start,ms,energy,changes,score,repeat}];
  }).sort((a,b)=>b.score-a.score||a.start-b.start);
  const picks:typeof ranked=[];
  for(const point of ranked){
    if(picks.every(p=>Math.abs(p.start-point.start)>=3000))picks.push(point);
    if(picks.length===3)break;
  }
  return picks;
}

export function suggestReveal(cuts: number[], start: number, duration: number) {
  const points = sceneOptions(cuts,duration).filter(ms=>Math.abs(ms-start)>=3000);
  return points.sort((a,b)=>Math.abs(a-start-6000)-Math.abs(b-start-6000))[0] ?? start+6000;
}

export function musicVideoEdit(edit: StudioEdit, media: Media[], pick: VideoSelection): StudioEdit | null {
  const fits = (id:number|undefined, roles:string[], start:number, duration:number) =>
    Number.isInteger(start) && start>=0 && media.some(m=>m.id===id && roles.includes(m.role) && (m.duration_ms??0)>=start+duration);
  if (!fits(pick.video,['music_video'],pick.start,12000) ||
      !fits(edit.master,['master','mastered'],pick.masterMs,15000)) return null;
  const pair = pick.format==='pair';
  if (pair && (!fits(pick.video,['music_video'],pick.reveal,3000) || Math.abs(pick.reveal-pick.start)<500)) return null;
  const sequence:Sequence = {
    ...freshMontage(edit.sequence),profile:'vertical',placement:pick.placement,
    shots:filmShots(pick.video,pick.start,pair?pick.reveal:undefined),cta:pick.cta,
    captions:[],copy:null,posterMs:1500,burn:true,
  };
  if (pick.format==='backstage') {
    if (!pick.extra || !fits(pick.extra,['bts','phone_clip'],0,3000)) return null;
    sequence.shots=withShot(sequence,'a',pick.extra);
  }
  if (pick.format==='commentary') {
    if (!pick.extra || !fits(pick.extra,['voice_note'],0,3000)) return null;
    sequence.intro={assetId:pick.extra,sourceInMs:0,level:90};
  }
  // Existing captions belong to the selected audio. Never carry them across a change of excerpt.
  if (!edit.sequence.recipe && edit.sequence.intro?.assetId===sequence.intro?.assetId &&
      (edit.sequence.intro?.sourceInMs??0)===0 && Math.round(edit.cue*1000)===pick.masterMs) {
    sequence.captions=edit.sequence.captions;
  }
  for(const shot of sequence.shots){
    if(shot.assetId!==pick.video)continue;
    const previous=edit.sequence.shots.find(s=>s.assetId===shot.assetId&&s.slot===shot.slot&&s.sourceInMs===shot.sourceInMs);
    shot.fit=pick.fit??previous?.fit??'contain';
    if(shot.fit==='cover'){
      shot.focus=previous?.focus??50;
      if(previous?.track&&!pick.fit)shot.track=previous.track;
    }
  }
  const result=respectPins(edit.sequence,sequence);
  for (const shot of result.shots) {
    if (!result.pins?.includes(shot.slot) && shot.assetId===pick.video && shot.slot!=='b') {
      shot.sourceInMs=pick.start+Math.round(startAt(shot.slot,result.cuts)*1000);
    }
    const asset=media.find(m=>m.id===shot.assetId);
    if (!asset || (asset.duration_ms!==null && shot.sourceInMs+requiredMs(shot.slot,result.cuts)>asset.duration_ms)) return null;
  }
  const opening=result.shots.find(s=>s.slot==='a'), alternate=result.shots.find(s=>s.slot==='b');
  if (pair && opening?.assetId===alternate?.assetId && (!opening || !alternate || Math.abs(opening.sourceInMs-alternate.sourceInMs)<500)) return null;
  return {...edit,cue:pick.masterMs/1000,sequence:result};
}

export function videoExcerpt(sequence:Sequence, media:Media[]) {
  if (sequence.cuts || sequence.intro) return;
  const a=sequence.shots.find(s=>s.slot==='a');
  if (!a || !media.some(m=>m.id===a.assetId && m.role==='music_video')) return;
  if (filmShots(a.assetId,a.sourceInMs).every(ref=>sequence.shots.some(s=>
    s.slot===ref.slot && s.assetId===ref.assetId && s.sourceInMs===ref.sourceInMs))) {
    return {video:a.assetId,ms:a.sourceInMs};
  }
}

export function transcriptLines(words:CaptionCue[], duration=12000) {
  const lines=groupCaptionWords(words.filter(w=>w.startMs>=0 && w.startMs<duration && w.endMs>w.startMs),true);
  let previous=0;
  return lines.map((line,i)=>{
    const limit=Math.min(duration,lines[i+1]?.startMs??duration);
    const startMs=Math.max(previous,Math.min(line.startMs,limit-200));
    const endMs=Math.min(limit,Math.max(startMs+200,line.endMs));
    if (endMs-startMs<200) throw new Error('Overlapping transcript');
    previous=endMs;
    if (line.wordOffsetsMs && (line.wordOffsetsMs.length<2 || startMs!==line.startMs ||
        line.wordOffsetsMs.at(-1)!>=endMs-startMs)) delete line.wordOffsetsMs;
    return {...line,startMs,endMs};
  });
}
