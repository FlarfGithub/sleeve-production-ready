import type {Media,Shot,Slot,StudioEdit} from './jackpotStudio';

export type EventInfo={onSale:boolean;id:number;date:string;venue:string;city:string;comparison:string[]|null};
export type CatalogContext={event?:EventInfo|null;products?:{id:number;product_type:string}[]};
type Format={name:string;ro:string;roles:string[];fields:string[];proof:boolean;native?:string};
function format(name:string,ro:string,roles:string[]=[],fields:string[]=[],proof=false,native?:string):Format{
 return {name,ro,roles,fields,proof,native};
}
export const catalog=[
 format('Behind the Song','Povestea piesei',['voice_note','video'],['quote']),
 format('Release Diary','Jurnal de lansare',['phone','phone','phone']),
 format('One-Take Introduction','Introducere dintr-o dublă',['voice_note']),
 format('Set to Screen','Din culise pe ecran',['phone','music_video']),
 format('Detail Hunt','Descoperă detaliul',['video']),
 format('Reply to a Fan','Răspuns pentru un fan',['voice_note'],['question'],true),
 format('Response Invitation','Invitație la duet',[],['prompt'],false,'Duet / Remix'),
 format('Add Yours','Adaugă și tu',['phone'],['prompt'],false,'Instagram · Add Yours'),
 format('Fan Montage','Montajul fanilor',['phone','phone'],['credits'],true),
 format('Vote Between Sleeves','Votează coperta',['alternative'],[],true,'Poll'),
 format('City Roll Call','În ce oraș?',[],['city'],false,'Poll'),
 format('Tour Thank-You','Mulțumiri după turneu',['video'],['quote'],true),
 format('Release Reveal','Anunț de lansare',[],['title']),
 format('Music Video Trailer','Trailer videoclip',['music_video']),
 format('Poster Loop','Poster în buclă'),
 format('Single-to-EP Story','De la single la EP',['alternative'],['credits'],true),
 format('Catalog Rediscovery','Din arhivă',[],['title','date'],true),
 format('Editorial Endorsement','Citat din presă',[],['quote','credits','date'],true),
 format('Merch Drop','Colecție nouă',['mockup'],[],true),
 format('Collection Carousel','Carusel de produse',['mockup','mockup'],[],true),
 format('Unboxing','Deschiderea coletului',['phone'],['title'],true),
 format('Event Announcement','Anunț de concert'),
 format('VIP Comparison','Comparație VIP'),
 format('On-Sale Reminder','Reamintire bilete'),
 format('Open Verse','Strofă liberă',['instrumental'],['prompt'],false,'Duet / Remix'),
 format('Guess the Next Line','Ghicește versul următor',[],['question','answer']),
 format('Isolated Detail','Pistă izolată',['stem']),
 format('Rehearsal to Stage','De la repetiție la concert',['phone','video']),
];
export function eligible(role:string,assets:Media[],cover:number){
 return assets.filter(a=>{
  if(role==='alternative')return a.role==='cover'&&a.id!==cover;
  if(role==='mockup')return a.role==='mockup';
  if((a.duration_ms??0)<3000)return false;
  if(role==='phone')return ['phone_clip','bts'].includes(a.role);
  if(role==='video')return ['phone_clip','bts','music_video'].includes(a.role);
  return a.role===role;
 });
}

export function composeFormat(base:StudioEdit,id:number,assets:Media[],inputs:number[],text:Record<string,string>,
 proof:boolean,event:EventInfo|null|undefined,ro:boolean):StudioEdit|null{
 const spec=catalog[id-1];
 if(!spec||spec.proof&&!proof)return null;
 const media=spec.roles.map((role,i)=>eligible(role,assets,base.cover).find(a=>a.id===inputs[i]));
 if(media.some(a=>!a)||spec.fields.some(k=>!text[k]?.trim()))return null;
 if([9,20,28].includes(id)&&new Set(inputs).size!==inputs.length)return null;
 const invitation=[22,23,24].includes(id);
 if(invitation&&(!event||(id===24&&!event.onSale)||(id===23&&!event.comparison)))return null;
 const t=(en:string,local:string)=>ro?local:en;
 const next:StudioEdit={...base,layout:'inset',zoom:100,sequence:{...base.sequence,
  shots:[],cuts:undefined,intro:undefined,recipe:id,proof:spec.proof?proof:undefined,eventId:invitation?event?.id:undefined,
  profile:id===15?'canvas':'vertical',placement:id===15?'Canvas':'Reels',batch:false,captions:[],burn:true,
  cta:t('Play the full track','Ascultă piesa'),style:'clean',position:'top',copy:null}};
 const seq=next.sequence;
 const slots:Slot[]=['a','one','two','three'];
 const add=(file:Media,slot:Slot,ms=0,fit:Shot['fit']='contain')=>{
  seq.shots.push({slot,assetId:file.id,sourceInMs:ms,fit,focus:50});
 };
 const recording=media.find(a=>a&&['instrumental','voice_note','stem'].includes(a.role));
 if(recording)seq.intro={assetId:recording.id,sourceInMs:0,level:90};
 const visuals=media.filter((a):a is Media=>!!a&&a!==recording);
 const used=new Map<number,number>();
 for(const [i,file] of visuals.entries()){
  const offset=used.get(file.id)??0;
  if(file.duration_ms!==null&&file.duration_ms<offset+3000)return null;
  add(file,slots[i],offset,id===5?'cover':'contain');
  used.set(file.id,offset+3000);
 }
 const first=visuals[0];
 if(id===10||id===16)seq.shots[0].slot='one';
 if(id===5)add(first,'one');
 if(id===14){
  if((first.duration_ms??0)<6000)return null;
  const start=Math.round(next.cue*1000);
  if(start+6000>(first.duration_ms??0))return null;
  seq.shots[0].sourceInMs=start;
  add(first,'b',start+3000);
  for(let i=1;i<=3&&start+(i+1)*3000<=first.duration_ms!;i++)add(first,slots[i],start+i*3000);
 }
 let lines=spec.fields.map(k=>text[k].trim());
 if(id===5)lines=[t('What did you notice?','Ce detaliu ai observat?')];
 if(id===16)lines=[t('Single','Single'),text.credits.trim()];
 if(id===10)lines=[t('Cover A','Coperta A'),t('Cover B','Coperta B')];
 if(id===11)lines=[text.city+'?'];
 if(id===19||id===20)lines=visuals.map(()=>t('Merch preview','Simulare produs'));
 if(invitation&&event){
  lines=[event.city+' · '+event.date,event.venue,...(id===23?event.comparison??[]:[])];
  seq.cta=t('Event details','Detalii concert');
 }
 if(id===26)seq.style='words';
 if(spec.native)seq.cta=id===10?'A / B?':t('Your turn','Rândul tău');
 if(lines.some(s=>s.length>42||/[{}\\\r\n]/.test(s)))return null;
 seq.captions=lines.map((s,i)=>({text:s,startMs:i*3000,endMs:(i+1)*3000}));
 if(id===15)seq.cta=null;
 return next;
}
