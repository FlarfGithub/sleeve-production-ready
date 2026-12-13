import type {CaptionCue} from './captions';

export type Lyric={ms:number;text:string};

export function parseLyrics(source:string,offset:number,beats:number[]):Lyric[]{
 const lines=source.split(/\r?\n/).map(s=>s.trim()).filter(s=>s&&!/^\[(ar|ti|al|by|length):/i.test(s));
 const timed=lines.some(s=>s.startsWith('['));
 if(!lines.length||(!timed&&lines.length>16))throw Error('Line count');
 const usable=beats.filter(b=>b>=0&&b<=11800);
 return lines.map((line,i)=>{
  const parts=timed?/^\[(\d{1,2}):([0-5]\d)(?:[.:](\d{1,3}))?\]\s*(.+)$/.exec(line):null;
  if(timed&&!parts)throw Error('Timestamp');
  const text=(parts?.[4]??line).trim();
  if(!text||text.length>42||/[{}\\\x00-\x1f]/u.test(text))throw Error('Text');
  const ms=parts?(Number(parts[1])*60+Number(parts[2]))*1000+Number((parts[3]??'').padEnd(3,'0')):
    offset+(usable.length>=lines.length?usable[Math.floor(i*usable.length/lines.length)]:Math.round(i*12000/lines.length));
  return {ms,text};
 }).sort((a,b)=>a.ms-b.ms);
}
export function lyricsAt(source:Lyric[],offset:number):CaptionCue[]{
 const cues=source.flatMap(({ms,text},index)=>{
  const startMs=Math.max(0,ms-offset);
  const endMs=Math.min(12000,(source[index+1]?.ms??ms+3000)-offset);
  if(endMs<=0||startMs>=12000)return [];
  if(endMs-startMs<200)throw Error('Short line');
  return [{text,startMs,endMs}];
 });
 if(cues.length>16)throw Error('Line count');
 return cues;
}
