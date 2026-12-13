<script setup lang="ts">
import ActivityPulse from './ActivityPulse.vue';
import {computed, ref, watch, onBeforeUnmount} from 'vue';
import {AudioLines, Clapperboard, Crop, Maximize, ScanFace, WandSparkles, Save, Film, Mic, Scissors, Sparkles, Play, LoaderCircle, Captions, Pin} from '@lucide/vue';
import {request} from '@/lib/session';
import {locale} from '@/lib/i18n';
import {placements,type Media,type StudioEdit,type Evidence} from '@/lib/jackpotStudio';
import {highlights, musicVideoEdit, sceneOptions, suggestReveal, type VideoFormat} from '@/lib/musicVideo';

const props=defineProps<{api:string; assets:Media[]; edit:StudioEdit; video:number; evidence?:Evidence; searching:boolean; speech:boolean;analysis:boolean;planner:boolean;version:number;dirty:boolean;valid:boolean}>();
const emit=defineEmits<{select:[number];apply:[StudioEdit,boolean,boolean];captions:[];pause:[];save:[]}>();
const t=(en:string,ro:string)=>locale.value==='ro'?ro:en;
const clips=computed(()=>props.assets.filter(a=>a.role==='music_video'&&(a.duration_ms??0)>=12000));
const film=computed(()=>clips.value.find(a=>a.id===props.video));
const duration=computed(()=>film.value?.duration_ms??0);
const masterEnd=computed(()=>Math.max(0,(props.assets.find(a=>a.id===props.edit.master)?.duration_ms??0)-15000));
const options=computed(()=>sceneOptions(props.evidence?.shots??[],duration.value));
const format=ref<VideoFormat>('pair'), start=ref(0), cue=ref(0), reveal=ref(0), extra=ref<number>();
const fit=ref<'contain'|'cover'>();
const placement=ref<typeof placements[number]>('Reels');
const goal=ref<'listen'|'watch'>('listen');
const cta=computed(()=>goal.value==='watch'?t('Watch the full video','Vezi videoclipul'):t('Listen now','Ascultă acum'));
const source=ref<HTMLVideoElement>();
const failed=ref(false);
const formats=computed(()=>[
  {key:'pair',icon:Scissors,title:t('Ads A/B','Reclame A/B')},
  {key:'reel',icon:Film,title:'Reel'},
  {key:'backstage',icon:Clapperboard,title:t('Backstage','Din culise')},
  {key:'commentary',icon:Mic,title:t('Commentary','Comentariu')},
] as const);
const extras=computed(()=>props.assets.filter(a=>(a.duration_ms??0)>=3000&&
 (format.value==='commentary'?a.role==='voice_note':['bts','phone_clip'].includes(a.role))));
watch([extras,format],()=>{if(!extras.value.some(a=>a.id===extra.value))extra.value=extras.value[0]?.id},{immediate:true});
type Direction={startMs:number;revealMs:number;story:string;reason:string};
type Receipt={version:number;state:string;operation:string;result?:{video:number;direction:Direction}};
type Ledger={credits:{remaining:number;liveLimit:number;liveUsed:number};cost:{director:number};reserved:number;limit:number;items:Receipt[]};
const ledger=ref<Ledger>(),consent=ref(false),aiBusy=ref(false),problem=ref(''),phase=ref('');
const direction=computed(()=>!props.dirty&&ledger.value?.items.find(r=>r.operation==='director'&&r.version===props.version&&r.result?.video===props.video)?.result?.direction);
const available=computed(()=>ledger.value?Math.min(ledger.value.credits.remaining,ledger.value.credits.liveLimit-ledger.value.credits.liveUsed):0);
const prior=computed(()=>props.evidence?.priorHook);
const follow=ref(false),tracking=ref(''),withCaptions=ref(false);
const lifetime=new AbortController();
async function load(){
 if(!props.planner)return;
 try{ledger.value=await request<Ledger>(props.api+'/requests','GET',undefined,lifetime.signal)}
 catch{problem.value=t('Credit history unavailable.','Istoricul creditelor nu e disponibil.')}
}
void load();
watch([()=>props.edit,()=>props.version,()=>props.video,locale],()=>{consent.value=false;problem.value=''});
watch([()=>props.video,start,format,reveal,fit,follow],()=>tracking.value='');
async function analyze(){
 if(!consent.value||aiBusy.value||!ledger.value||props.dirty||!props.valid||!props.version)return;
 aiBusy.value=true;consent.value=false;problem.value='';source.value?.pause();emit('pause');
 try{
   const result=await request<Receipt>(props.api+'/requests','POST',{
     version:props.version,operation:'director',language:locale.value,consent:true,shareVideo:true,
     estimate:ledger.value.cost.director,video:props.video,
   },lifetime.signal);
   if(result.state!=='ready')problem.value=t('No usable direction. Check the request history.','Fără sugestie validă. Verifică istoricul cererilor.');
 }catch(e){problem.value=(e as Error).message}
 finally{if(!lifetime.signal.aborted)await load();aiBusy.value=false}
}
const pending=ref(false),syncState=ref(''),score=ref(0);
let controller:AbortController|undefined;
function cancel(){controller?.abort();pending.value=false;syncState.value=''}
onBeforeUnmount(()=>{lifetime.abort();cancel();source.value?.pause()});
function number(event:Event,max:number){
 const value=(event.target as HTMLInputElement).valueAsNumber;
 return Number.isFinite(value)?Math.max(0,Math.min(max,Math.round(value*1000))):0;
}
function seek(ms:number){
 const video=source.value;
 if(video){video.pause();video.currentTime=ms/1000}
}
function choose(ms:number){
 cancel();
 start.value=Math.min(Math.max(0,ms),duration.value-12000);
 reveal.value=suggestReveal(options.value,start.value,duration.value);
 seek(start.value);
}
function alternate(ms:number){
 reveal.value=ms;
 seek(ms);
}
const manualReveal=ref(false);
watch([()=>film.value?.id,()=>props.edit.master],()=>{
 manualReveal.value=false;
 cancel();failed.value=false;
 if(!film.value)return;
 cue.value=Math.round(props.edit.cue*1000);
 const shots=props.edit.sequence.shots;
 const current=shots.find(s=>s.slot==='a'&&s.assetId===props.video);
 const body=shots.find(s=>s.slot==='one'&&s.assetId===props.video);
 const first=shots.find(s=>s.slot==='a');
 const intro=props.edit.sequence.intro;
 const backstage=body&&props.assets.some(m=>m.id===first?.assetId&&['bts','phone_clip'].includes(m.role));
 const voice=current&&intro&&props.assets.some(m=>m.id===intro.assetId&&m.role==='voice_note');
 fit.value=undefined;
 follow.value=!!(current??body)?.track;
 choose(current?.sourceInMs??(body?body.sourceInMs-3000:cue.value));
 const b=props.edit.sequence.shots.find(s=>s.slot==='b'&&s.assetId===props.video);
 if(b){reveal.value=b.sourceInMs;manualReveal.value=true}
 format.value=backstage?'backstage':voice?'commentary':current&&!b?'reel':'pair';
 extra.value=backstage?first?.assetId:voice?intro?.assetId:undefined;
 if(current||body)placement.value=placements.find(p=>p===props.edit.sequence.placement)??'Reels';
 if(current && props.edit.sequence.cta===t('Watch the full video','Vezi videoclipul'))goal.value='watch';
},{immediate:true});
watch(options,()=>{
 if(!manualReveal.value)reveal.value=suggestReveal(options.value,start.value,duration.value);
});
const peaks=computed(()=>props.evidence?highlights(props.evidence,duration.value,masterEnd.value,cue.value-start.value):[]);
const framing=computed(()=>fit.value??props.edit.sequence.shots.find(s=>s.assetId===props.video)?.fit??'contain');
const mark=ref<'a'|'b'>('a');
watch(format,()=>{mark.value='a'});
function markPoint(ms:number){
 if(mark.value==='b'){manualReveal.value=true;alternate(Math.min(ms,duration.value-3000))}
 else {manualReveal.value=false;choose(ms)}
}
function pickPeak(ms:number){
 const offset=cue.value-start.value;
 mark.value='a';manualReveal.value=false;
 choose(ms-offset);
 cue.value=ms;
}
async function sync(){
 cancel();
 const abort=new AbortController();
 controller=abort;pending.value=true;
 try{
  const data=await request<{status:string;masterMs?:number;score?:number}>(props.api+'/video-sync?master='+props.edit.master+'&video='+props.video+'&ms='+start.value,'GET',undefined,abort.signal);
  if(abort.signal.aborted)return;
  syncState.value=data.status;
  if(data.masterMs!==undefined){cue.value=data.masterMs;score.value=data.score??0}
 }catch{if(!abort.signal.aborted)syncState.value='error'}
 finally{if(!abort.signal.aborted)pending.value=false}
}
const proposed=computed(()=>musicVideoEdit(props.edit,props.assets,{
 fit:fit.value,format:format.value,video:props.video,start:start.value,masterMs:cue.value,reveal:reveal.value,extra:extra.value,cta:cta.value,placement:placement.value,
}));
defineExpose({pause:()=>source.value?.pause()});
async function apply(){
 if(!proposed.value||pending.value||aiBusy.value)return;
 const proposal=proposed.value,original=props.edit,video=props.video;
 const next={...proposal,sequence:{...proposal.sequence,shots:proposal.sequence.shots.map(shot=>({...shot}))}};
 source.value?.pause();emit('pause');problem.value='';
 let status='';
 if(props.analysis&&follow.value&&framing.value==='cover'){
   const shots=next.sequence.shots.filter(s=>s.assetId===video&&!next.sequence.pins?.includes(s.slot));
   const times=Array.from(new Set(shots.map(s=>s.sourceInMs)));
   if(times.length){
     phase.value=t('Tracking…','Urmăresc subiectul…');
     try{
       const {tracks}=await request<{tracks:{ms:number;points:number[];faces:number}[]}>(props.api+'/tracking','POST',{video,times},lifetime.signal);
       if(lifetime.signal.aborted||original!==props.edit||video!==props.video||proposal!==proposed.value)return;
       for(const shot of shots){
         const match=tracks.find(row=>row.ms===shot.sourceInMs);
         if(match){shot.track=match.points;shot.focus=match.points[0]}
       }
       const faces=tracks.filter(row=>row.faces>0).length;
       status=t('Face detected','Față detectată')+' · '+faces+'/'+tracks.length+' · '+t('motion fallback','altfel mișcare');
     }catch{problem.value=t('Tracking unavailable. Try fixed framing.','Urmărire indisponibilă. Alege încadrarea fixă.');return}
     finally{phase.value=''}
   }
 }
 emit('apply',next,format.value==='pair',props.speech&&withCaptions.value);
 tracking.value=status;
}
async function automatic(visual?:Direction){
 if(phase.value||aiBusy.value||pending.value)return;
 const current=props.edit;
 source.value?.pause();emit('pause');problem.value='';tracking.value='';
 phase.value=t('Aligning…','Sincronizez…');
 try{
   if(visual){
     manualReveal.value=true;choose(visual.startMs);reveal.value=visual.revealMs;
   }else{
     await sync();
     if(current!==props.edit||lifetime.signal.aborted||syncState.value!=='matched')return;
     const pick=peaks.value[0];
     if(pick&&pick.ms!==cue.value)pickPeak(pick.ms);
     const best=prior.value;
     if(best&&Math.abs(best.ms-start.value)>=500&&best.ms+3000<=duration.value){
       manualReveal.value=true;reveal.value=best.ms;
     }
   }
   if(syncState.value!=='matched')await sync();
   if(current!==props.edit||lifetime.signal.aborted||syncState.value!=='matched')return;
   fit.value='cover';follow.value=props.analysis;
   if(!proposed.value){problem.value=t('Check sources and pins.','Verifică sursele și cadrele fixate.');return}
   await apply();
 }finally{phase.value=''}
}
</script>
<template>
 <div class="film-edit">
  <ActivityPulse v-if="aiBusy || phase || pending">{{aiBusy ? t('Gemini is reviewing the video…','Gemini analizează clipul…') : phase || t('Matching audio…','Sincronizez sunetul…')}}</ActivityPulse>
  <strong><Film/>{{t('Music video','Videoclip')}} · 15s</strong>
  <fieldset v-if="film" class="video-config" :disabled="!!phase||aiBusy||pending">
   <select :value="video" aria-label="Music video" @change="emit('select',Number(($event.target as HTMLSelectElement).value))">
    <option v-for="clip in clips" :key="clip.id" :value="clip.id">Video #{{clip.id}} · {{(clip.duration_ms??0)/1000}}s</option>
   </select>
   <div class="modes">
    <button v-for="item in formats" :key="item.key" :data-format="item.key" :aria-pressed="format===item.key" @click="format=item.key"><component :is="item.icon"/>{{item.title}}</button>
   </div>
   <template v-if="format==='commentary'||format==='backstage'">
    <select v-if="extras.length" v-model="extra" aria-label="Extra source"><option v-for="file in extras" :key="file.id" :value="file.id">{{file.role}} #{{file.id}} · 0–3s</option></select>
    <a v-else href="#release-materials">{{format==='commentary'?t('Add a voice note','Adaugă o notă vocală'):t('Add BTS or phone footage','Adaugă BTS sau o filmare de telefon')}} ↗</a>
   </template>
   <label v-if="speech" class="option"><input v-model="withCaptions" type="checkbox" aria-label="Save and open captions"/><Captions/>{{t('Save edit and open captions','Salvează și deschide subtitrările')}}</label>
   <button class="primary automatic" :disabled="searching||((format==='backstage'||format==='commentary')&&!extra)" @click="automatic()"><WandSparkles/>{{phase||t('Automatic edit','Montaj automat')}}</button>
   <small v-if="tracking" role="status"><ScanFace/> {{tracking}}</small>
   <small v-if="problem" role="alert">{{problem}}</small>
   <small v-if="syncState&&syncState!=='matched'" role="alert">{{t('Review video and master times below.','Verifică timpii video și master de mai jos.')}}</small>
   <details class="director" v-if="planner">
    <summary><Sparkles/>{{t('Visual direction','Regie vizuală')}} · Gemini</summary>
    <small v-if="duration>600000">{{t('Maximum 10 minutes','Maximum 10 minute')}}</small>
    <template v-else-if="direction">
      <p>{{direction.story}}</p><p>{{direction.reason}}</p>
      <button class="outline use-direction" @click="automatic(direction)"><Play/>{{t('Preview edit','Vezi montajul')}} · {{direction.startMs/1000}}s</button>
    </template>
    <button v-else-if="!version||dirty" :disabled="!valid" @click="emit('save')"><Save/>{{t('Save revision','Salvează revizia')}}</button>
    <template v-else-if="ledger">
     <small>2 {{t('credits','credite')}} · {{available}} {{t('available','disponibile')}} · {{t('hold','rezervă')}} {{ledger.cost.director/1000}} USD</small>
     <label class="option"><input v-model="consent" type="checkbox"/>{{t('Send the whole silent video to Gemini','Trimit tot videoclipul fără sunet la Gemini')}} · 384 px · 2 fps · v{{version}}</label>
     <button class="outline analyze" :disabled="!valid||!consent||available<2||ledger.reserved+ledger.cost.director>ledger.limit" @click="analyze"><Sparkles/>{{aiBusy?t('Analyzing…','Analizez…'):t('Analyze video','Analizează videoclipul')}}</button>
     <small v-if="ledger.reserved+ledger.cost.director>ledger.limit">{{t('Daily budget reached','Buget zilnic atins')}}</small>
    </template>
    <button v-else @click="load">{{t('Reload','Reîncarcă')}}</button>
   </details>
   <video v-if="!failed" ref="source" :key="video" :src="api.replace('/jackpot','/assets/')+video+'/preview'" playsinline controls preload="metadata" @play="emit('pause')" @loadedmetadata="seek(start)" @error="failed=true"/>
   <small v-else>{{t('Use the scene stills for this codec.','Pentru acest codec sunt disponibile miniaturile.')}}</small>
   <div class="marks">
    <button v-for="key in (format==='pair'?['a','b'] as const:['a'] as const)" :key="key" :aria-pressed="mark===key" @click="mark=key;seek(key==='a'?start:reveal)">{{key.toUpperCase()}} · {{key==='a'?t('Start','Început'):t('Reveal','Dezvăluire')}}</button>
    <button v-if="!failed" :title="t('Use current frame','Marchează cadrul curent')" @click="markPoint(Math.round((source?.currentTime??0)*1000))"><Pin/></button>
   </div>
   <small v-if="searching">{{t('Detecting cuts…','Detectez scenele…')}}</small>
   <div class="stills" v-if="options.length">
    <button v-for="point in options" :key="point" :disabled="mark==='a'&&point+12000>duration" :aria-pressed="point===(mark==='a'?start:reveal)" @click="markPoint(point)">
     <img :src="api+'/frame?asset='+video+'&ms='+point" loading="lazy" alt=""/>{{point/1000}}s
    </button>
   </div>
   <div class="fields">
    <label>Video A (s)<input type="number" step=".01" min="0" :max="(duration-12000)/1000" :value="start/1000" @change="choose(number($event,duration-12000))"/></label>
    <label>Master (s)<input type="number" step=".01" min="0" :max="masterEnd/1000" :value="cue/1000" @change="cancel();cue=number($event,masterEnd)"/></label>
   </div>
   <label v-if="format==='pair'">Video B (s)<input type="number" step=".01" min="0" :max="(duration-3000)/1000" :value="reveal/1000" @change="manualReveal=true;alternate(number($event,duration-3000))"/></label>
   <button class="sync" :disabled="pending" @click="sync"><LoaderCircle v-if="pending"/><AudioLines v-else/>{{pending?t('Matching…','Compar…'):t('Match audio locally','Sincronizează local')}}</button>
   <small v-if="syncState" role="status">{{syncState==='matched'?t('Audio match','Potrivire audio')+' · '+Math.round(score*100)+'% · '+cue/1000+'s':syncState==='no_audio'?t('No audio track. Set master manually.','Fără sunet. Alege manual poziția în master.'):t('Uncertain match. Set both times manually.','Potrivire incertă. Reglează manual timpii.')}}</small>
   <template v-if="prior&&format==='pair'">
    <small>CTR · #{{prior.project}} · A {{prior.rates.A}}% · B {{prior.rates.B}}%</small>
    <button :disabled="Math.abs(prior.ms-start)<500" @click="manualReveal=true;alternate(prior.ms)"><Play/>{{t('Reuse in B','Reia în B')}} · {{prior.ms/1000}}s</button>
   </template>
   <details v-if="peaks.length" open><summary><Sparkles/>{{t('Suggested excerpts','Fragmente sugerate')}}</summary>
     <button v-for="p in peaks" :key="p.ms" class="highlight" :aria-pressed="start===p.start" @click="pickPeak(p.ms)">
      <Play/>{{p.start/1000}}s <small>{{p.repeat?t('Repeated','Repetat'):p.changes+' '+t('cuts','tăieturi')}}</small><AudioLines/>{{p.energy}}%
     </button>
   </details>
   <div class="modes">
    <button :aria-pressed="framing==='contain'" @click="fit='contain'"><Maximize/>{{t('Full frame','Cadru întreg')}}</button>
    <button :aria-pressed="framing==='cover'" @click="fit='cover'"><Crop/>{{t('Fill 9:16','Umple 9:16')}}</button>
   </div>
   <label class="option" v-if="analysis&&framing==='cover'"><input type="checkbox" v-model="follow" @change="fit='cover'"/><ScanFace/>{{t('Track subject','Urmărește subiectul')}}</label>
   <div class="fields">
    <label>{{t('Goal','Obiectiv')}}<select v-model="goal"><option value="listen">{{t('Listen','Ascultare')}}</option><option value="watch">Video</option></select></label>
    <label>{{t('Placement','Platformă')}}<select v-model="placement"><option v-for="p in placements" :key="p">{{p}}</option></select></label>
   </div>
   <small>{{cta}} · 12–15s</small>
   <small v-if="edit.sequence.pins?.length"><Pin/> {{t('Pinned','Fixate')}} · {{edit.sequence.pins.join(', ')}}</small>
   <small v-if="format==='pair'&&Math.abs(reveal-start)<500" role="alert">{{t('Choose a different reveal.','Alege alt început pentru B.')}}</small>
   <small v-if="!proposed&&edit.sequence.pins?.length" role="alert">{{t('Check pinned shots and cut lengths.','Verifică secvențele fixate și duratele lor.')}}</small>
   <button class="primary assemble" :disabled="pending||!proposed" @click="apply"><Scissors/>{{format==='pair'?t('Create ads A/B','Creează reclame A/B'):t('Make Reel','Creează Reel')}}<Play/></button>
   <button v-if="speech" @click="source?.pause();emit('captions')"><Captions/>{{t('AI captions on timeline','Subtitrări AI pe timeline')}}</button>
  </fieldset>
 </div>
</template>
<style scoped>
.film-edit .video-config{display:grid;grid-template-columns:minmax(0,1fr);gap:10px;padding:0;margin:0;border:none;min-width:0}
.film-edit .director[open]{display:grid;grid-template-columns:minmax(0,1fr);gap:8px}
.director p{font-size:12px;line-height:1.5;overflow-wrap:anywhere}
.film-edit label.option{display:flex;align-items:center;gap:6px;line-height:1.45}
.film-edit label.option input{flex:none;width:15px;height:15px;accent-color:var(--primary)}
.film-edit{display:grid;grid-template-columns:minmax(0,1fr);gap:10px}
.modes,.fields{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:5px}
.modes button,.sync,.marks button{background:var(--muted)}
.modes button{padding:6px 3px;font-size:11px}
video{width:100%;height:130px;background:#0c1321;border-radius:6px}
.marks,.stills,summary{display:flex;align-items:center;gap:5px}
.marks button{flex:1;padding-inline:5px}
.marks button:last-child{flex:0 0 auto}
.stills{overflow:auto;padding-bottom:5px}
.stills button{flex:none;flex-direction:column;font-size:11px;padding:4px;gap:3px;border-radius:6px}
.stills img{width:62px;height:38px;object-fit:contain;border-radius:3px;background:#142034}
.fields label{display:grid;gap:4px;font-size:11px;color:var(--muted-foreground)}
.fields select{padding-inline:3px}
summary{cursor:pointer;font-size:12px}
.film-edit button.highlight{width:100%;font-size:11px;margin-top:4px}
.highlight small{margin-inline:auto}
.fields input,.fields select{min-width:0;width:100%}
.assemble{width:100%}
</style>
