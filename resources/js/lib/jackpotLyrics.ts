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
// Match the artist's lines in order. ASR supplies time references only.
export function alignLyrics(source:string,words:CaptionCue[]):CaptionCue[] {
 const normalize=(text:string)=>text.normalize('NFD').replace(/\p{M}/gu,'').toLowerCase().match(/[\p{L}\p{N}]+/gu)??[];
 const lines=parseLyrics(source,0,[]);
 if(lines.length>16)throw Error('Line count');
 const expected=lines.flatMap((line,i)=>normalize(line.text).map(word=>({word,i})));
 const heard=words.filter(w=>Number.isFinite(w.startMs)&&w.startMs>=0&&w.startMs<w.endMs&&w.endMs<=12000)
  .slice(0,120).flatMap(w=>normalize(w.text).map(word=>({...w,word}))).slice(0,240);
 const scores=Array.from({length:expected.length+1},()=>new Uint16Array(heard.length+1));
 for(let i=expected.length-1;i>=0;i--)for(let j=heard.length-1;j>=0;j--){
  scores[i][j]=expected[i].word===heard[j].word?1+scores[i+1][j+1]:Math.max(scores[i+1][j],scores[i][j+1]);
 }
 const hits=lines.map(()=>[] as CaptionCue[]);
 for(let i=0,j=0;i<expected.length&&j<heard.length;){
  if(expected[i].word===heard[j].word)hits[expected[i++].i].push(heard[j++]);
  else if(scores[i+1][j]>scores[i][j+1])i++;
  else j++;
 }
 return lines.map((line,i)=>{
  const matches=hits[i];
  if(!matches.length||matches.length*3<normalize(line.text).length*2)throw Error('Uncertain alignment');
  const startMs=Math.round(matches[0].startMs);
  const endMs=Math.min(12000,Math.round(hits[i+1]?.[0]?.startMs??matches.at(-1)!.endMs+350));
  if(endMs-startMs<200||endMs<Math.round(matches.at(-1)!.startMs))throw Error('Uncertain timing');
  return {text:line.text,startMs,endMs};
 });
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
