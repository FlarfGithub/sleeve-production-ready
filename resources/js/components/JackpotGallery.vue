<script setup lang="ts">
import JackpotStory from "@/components/JackpotStory.vue";
import {computed,onBeforeUnmount,onMounted,ref} from 'vue';
import {AudioLines,Check,Download,Film,Image,Layers3,Plus,Upload} from '@lucide/vue';
import {locale,tr} from '@/lib/i18n';
import {request} from '@/lib/session';
import {coverConsent,pairName,sourceName,type PairStatus,type PairConsent} from '@/lib/jackpotPair';
import type {Media,RenderProject} from '@/lib/jackpotStudio';
import JackpotConsent from './JackpotConsent.vue';
import ActivityPulse from './ActivityPulse.vue';

const props=defineProps<{
  releaseId:number; title:string; assets:Media[]; projects:RenderProject[];
  selection:{master:number;cover:number}; disabled:boolean;
}>();
const emit=defineEmits<{upload:['master'|'cover'];review:[number];ready:[boolean]}>();
const t=(en:string,ro:string)=>locale.value==='ro'?ro:en;
const base='/api/v1/releases/'+props.releaseId+'/jackpot/pairs';
const studio='/workspace/jackpot?release='+props.releaseId;
const latest=computed(()=>props.projects.find(p=>p.variants.some(v=>v.export_url)));
const progress=computed(()=>props.projects.flatMap(p=>p.variants).filter(v=>['queued','running'].includes(v.status)));
const consent=ref<PairConsent>();
const result=ref<PairStatus>();
const pair=computed(()=>result.value?.pair);
const chosen=computed(()=>result.value?.approved??props.selection);
const name=(role:string)=>sourceName(role,locale.value==='ro');
function opening(slot:string){
  const draft=pair.value?.draft;
  if(!draft)return '';
  const shot=draft.sequence?.shots.find(s=>s.slot===slot);
  const id=shot?.assetId??draft.asset_selections.cover.id;
  const source=name(pair.value?.sources?.[id]??'');
  if(shot)return source+' #'+id+' · '+shot.sourceInMs/1000+'s';
  if(!pair.value?.animation)return source;
  return source+' · '+(slot==='a'?t('Sliding panels','Benzi glisante'):t('Spinning vinyl','Vinil în rotație'));
}
const preparing=computed(()=>['queued','briefing','directing','transcribing','rendering'].includes(pair.value?.state??''));
const stage=computed(()=>({
  queued:t('Initializing Jackpot…','Se inițializează Jackpot…'),
  briefing:t('Gemini is writing a brief from your media…','Gemini pregătește regia pe baza materialelor tale…'),
  directing:t('Choosing shots and matching the music…','Aleg cadrele și sincronizez muzica…'),
  transcribing:t('Whisper is timing the words…','Whisper transcrie și sincronizează cuvintele…'),
  rendering:t('Rendering your private previews…','Se randează previzualizările private…'),
  failed:t('Generation failed. Your saved edit is safe.','Generarea a eșuat. Montajul salvat este intact.'),
  uncertain:t('Check the existing provider request before trying again.','Verifică cererea existentă la furnizor înainte de o nouă încercare.'),
  stale:t('The release or media rights changed. Review sources.','Lansarea sau drepturile s-au schimbat. Verifică sursele.'),
} as Record<string,string>)[pair.value?.state??'']);
const error=ref(''),busy=ref(false),another=ref(false);
const players=ref<HTMLVideoElement[]>([]);
function pause(except?:HTMLVideoElement){for(const player of players.value)if(player!==except)player.pause()}
defineExpose({pause});
let timer:ReturnType<typeof setTimeout>;
const ctrl=new AbortController();
async function load(id?:number){
  clearTimeout(timer);
  error.value='';
  try{
    result.value=await request<PairStatus>(base+(id?'?id='+id:''),'GET',undefined,ctrl.signal);
    emit('ready',pair.value?.state==='ready');
    if(preparing.value)timer=setTimeout(()=>load(pair.value?.id),3500);
  }catch(e){if(!ctrl.signal.aborted)error.value=(e as Error).message}
}
async function create(input=consent.value){
  if(!input||busy.value||props.disabled)return;
  busy.value=true;
  error.value='';
  try{
    const {id}=await request<{id:number}>(base,'POST',{jackpot:{...input,...chosen.value}},ctrl.signal);
    another.value=false;
    await load(id);
  }catch(e){error.value=(e as Error).message}
  finally{busy.value=false}
}
onMounted(()=>load());
onBeforeUnmount(()=>{clearTimeout(timer);ctrl.abort()});
</script>

<template>
  <section id="release-ads" aria-labelledby="pair-heading">
    <header>
      <div class="identity">
        <small>JACKPOT &nbsp; / &nbsp; {{t('PRIVATE PREVIEWS','PREVIZUALIZĂRI PRIVATE')}} · 9:16 · 15 s</small>
        <h2 id="pair-heading" tabindex="-1">{{title}}</h2>
      </div>
      <div class="tools">
        <JackpotStory v-if="chosen.master&&chosen.cover" :release-id="releaseId" v-bind="chosen"
          :ms="pair?.draft?.music_cues.chorus_start_ms??0" @open="pause()"/>
        <select v-if="!preparing&&result?.history?.length&&(result.history.length>1||!pair?.draft)" :value="pair?.id" aria-label="Jackpot A/B" @change="another=false;load(Number(($event.target as HTMLSelectElement).value))">
          <option v-if="!pair?.draft" :value="pair?.id">{{t('Earlier previews','Previzualizări anterioare')}}</option>
          <option v-for="item in result.history" :key="item.id" :value="item.id">#{{item.id}} · {{pairName(item.mode,locale==='ro')}}</option>
        </select>
        <a href="#release-materials"><Plus/>{{t('Add footage or audio','Adaugă filmări sau audio')}}</a>
        <a :href="studio" class="primary"><Film/>Jackpot Studio ↗</a>
      </div>
    </header>
    <div v-if="error" role="alert" class="missing"><p>{{error}}</p><button @click="load()">{{t('Refresh','Actualizează')}}</button></div>
    <ActivityPulse v-else-if="!result||busy">{{t('Initializing Jackpot…','Se inițializează Jackpot…')}}</ActivityPulse>
    <div v-if="preparing&&pair" class="processing" role="status">
      <ActivityPulse>{{stage}}</ActivityPulse>
      <div v-for="v in ['A','B'] as const" :key="v">
        <b>{{v}}</b><progress :value="pair.progress[v]" max="100"/><span>{{pair.progress[v]!==undefined?pair.progress[v]+'%':'15 s'}}</span>
      </div>
      <small>{{t('You can leave this page. Processing continues in the background.','Poți închide pagina. Procesarea continuă în fundal.')}}</small>
    </div>
    <div v-else-if="pair?.state==='ready'&&pair.draft" class="comparison">
      <article v-for="v in ['A','B'] as const" :key="pair.id+'-'+v">
        <video ref="players" :src="base+'/'+pair.id+'/'+v" :poster="base+'/'+pair.id+'/'+v+'?poster=1'" :aria-label="'Jackpot '+v"
          controls playsinline preload="metadata" @play="pause($event.target as HTMLVideoElement)"/>
        <div class="actions">
          <strong>{{v}}</strong>
          <a :href="base+'/'+pair.id+'/'+v" :download="'jackpot-'+pair.id+'-'+v+'.mp4'" :aria-label="'MP4 '+v" title="MP4"><Download/></a>
          <a :href="studio+'&pair='+pair.id+'&variant='+v">Timeline</a>
          <a :href="studio+'&pair='+pair.id+'&variant='+v+'&tool=chat'">Chat</a>
        </div>
      </article>
      <div class="notes">
        <small>{{pairName(pair.mode,locale==='ro')}} <template v-if="pair.revision"> · v{{pair.revision}}</template></small>
        <h3>{{t('Two openings. One track.','Două deschideri. O piesă.')}}</h3>
        <small v-if="pair.mode==='cover'">Master · {{pair.draft.music_cues.chorus_start_ms/1000}} s · {{t('Original audio','Audio original')}}</small>
        <p v-if="pair.reason">{{pair.reason}}</p>
        <details v-if="pair.prompt"><summary>{{t('AI creative brief','Regie generată de AI')}}</summary><p>{{pair.prompt}}</p></details>
        <small v-if="pair.sync">{{pair.sync==='matched'?t('Audio matched · check opening B','Audio sincronizat · verifică începutul B'):t('Sync unconfirmed. Align the master in Studio.','Sincron neconfirmat. Aliniază masterul în Studio.')}}</small>
        <a v-if="pair.transcription==='review'" :href="studio+'&pair='+pair.id+'&tool=text'">{{t('Review AI captions','Verifică subtitrările AI')}} · {{pair.draft.sequence?.captions.length}} ↗</a>
        <small v-if="pair.transcription==='unavailable'">{{t('No usable transcript. Retry in Text.','Transcriere indisponibilă. Reîncearcă în Text.')}}</small>
        <div v-for="v in ['a','b']" :key="v"><b>{{v.toUpperCase()}} · 0–3s</b> {{opening(v)}}</div>
        <div><b>3–15s</b> {{t('Shared edit','Montaj comun')}}</div>
        <small v-if="pair.draft.sequence?.cuts">{{t('Cut on beat','Tăieturi pe ritm')}} · {{pair.draft.sequence.cuts.map(frame=>(frame/30).toFixed(2)+'s').join(' / ')}}</small>
        <small>{{Object.entries(pair.sources??{}).map(([id,role])=>name(role)+' #'+id).join(' · ')}}</small>
        <a class="primary" :href="studio+'&pair='+pair.id+'&tool=export'">{{t('Review & export A/B','Verifică și exportă A/B')}} ↗</a>
        <button v-if="pair.mode!=='cover'&&chosen.master&&chosen.cover" :disabled="busy||disabled" @click="create(coverConsent(locale))">
          <Layers3/>{{t('Animate cover','Animează coperta')}} · 0 {{t('credits','credite')}}
        </button>
        <button @click="another=!another">{{another?t('Close','Închide'):t('Change direction or media','Schimbă regia sau materialele')}}</button>
      </div>
    </div>
    <p v-else-if="stage" role="alert">{{stage}}</p>
    <template v-if="result&&!preparing&&(!pair?.draft||another)">
      <div v-if="!chosen.master||!chosen.cover" class="missing">
        <p>{{t('Add your track and artwork to prepare the A/B pair.','Adaugă piesa și coperta pentru perechea A/B.')}}</p>
        <button @click="emit('upload','master')"><AudioLines/> Master · ≥ 15 s <Check v-if="chosen.master"/><Upload v-else/></button>
        <button @click="emit('upload','cover')"><Image/> {{t('Cover','Copertă')}} · PNG / JPEG <Check v-if="chosen.cover"/><Upload v-else/></button>
      </div>
      <div v-else class="setup">
        <JackpotConsent :key="chosen.master+'-'+chosen.cover" v-model="consent" :modes="result.modes" :assets="assets" :disabled="disabled||busy"/>
        <div class="notes">
          <h3>{{t('Compare the first three seconds','Compară primele trei secunde')}}</h3>
          <p>{{t('Two private MP4s · 15s each','Două MP4 private · câte 15 s')}}</p>
          <small>Master #{{chosen.master}} · {{name('cover')}} #{{chosen.cover}}</small>
          <button v-if="result.modes.length" class="primary" :disabled="!consent||busy||disabled" @click="create()">{{t('Generate A/B','Generează A/B')}} ↗</button>
        </div>
      </div>
    </template>
    <div v-if="progress.length" class="progress">
      <ActivityPulse>{{tr('Rendering…','Se randează…','Renderizando…','Rendu…')}}</ActivityPulse>
      <label v-for="v in progress" :key="v.job_id">{{v.variant_id}} <progress max="100" :value="v.progress_percent"/> {{v.progress_percent}}%</label>
    </div>
    <footer v-if="latest">
      <strong>{{tr('Last export','Ultimul export','Última exportación','Dernier export')}} #{{latest.project_id}}</strong>
      <template v-for="v in latest.variants.filter(v=>v.export_url)" :key="v.job_id">
        <a :href="v.export_url!" :download="'jackpot-'+v.job_id+'.mp4'"><Download/> MP4 · {{v.variant_id}}</a>
        <button v-if="v.duration_ms===15000" class="primary" @click="pause();emit('review',v.job_id)">
          {{tr('Review & publish','Verifică și publică','Revisar y publicar','Vérifier et publier')}} · {{v.variant_id}}
        </button>
      </template>
    </footer>
  </section>
</template>

<style scoped>
.progress { display:flex;gap:14px;align-items:center;flex-wrap:wrap;margin-top:14px;font-size:13px }
progress { accent-color:var(--primary);max-width:120px;vertical-align:middle }
article { animation:sleeve-rise .35s var(--sleeve-ease) backwards }
article:nth-child(2) { animation-delay:.06s }
section{grid-column:1/-1;min-width:0;container-type:inline-size;scroll-margin-top:18px;padding-bottom:20px;border-bottom:1px solid var(--border)}
header,footer,.tools,.actions,.missing,a,button{display:flex;align-items:center;gap:8px}
header{justify-content:space-between}
header,.missing,footer,.tools,.actions{flex-wrap:wrap}
.identity{min-width:0;flex:1 1 250px}
h2,h3{margin:0;letter-spacing:0;font-weight:850;overflow-wrap:anywhere;line-height:1.2}
h2{font-size:28px;margin:3px 0}
h3{font-size:16px}
.identity small,b{font-weight:800;color:var(--deep-blue);font-size:11px}
p,small{font-size:13px;color:var(--muted-foreground);line-height:1.5;overflow-wrap:anywhere}
.missing,footer{margin-top:10px}
.missing p{width:100%;margin-bottom:4px}
select,button,a{background:var(--ice-blue);color:var(--deep-blue);font-weight:750;font-size:12px;padding:8px 12px;border-radius:7px;cursor:pointer;min-height:38px;justify-content:center}
button:hover,a:hover{box-shadow:inset 0 0 0 1px currentColor}
.primary{background:var(--primary);color:var(--primary-foreground)}
button:disabled{opacity:.5;cursor:default}
svg{width:16px;height:16px;flex:none}
.setup,.comparison{display:grid;grid-template-columns:minmax(0,1.5fr) minmax(0,1fr);gap:22px;align-items:center;margin-top:18px}
.comparison{grid-template-columns:repeat(2,minmax(0,280px)) minmax(210px,1fr);gap:16px}
article{min-width:0;background:var(--card);border-radius:16px;overflow:hidden;border:1px solid var(--border)}
video{width:100%;aspect-ratio:9/16;background:#0b1528;display:block}
.actions{padding:10px;justify-content:space-between;flex-wrap:wrap;gap:5px}.actions a{padding:6px 8px}.actions strong{margin-inline:6px auto}
.notes,.processing{display:grid;gap:12px;padding:18px;min-width:0;font-size:13px}
.notes h3{font-size:21px}.notes p{margin:0}.notes b{margin-right:8px}.notes small{line-height:1.75}
.processing{margin-top:16px;background:var(--ice-blue);border-radius:16px}
.processing>div{display:flex;align-items:center;gap:12px}.processing progress{flex:1;max-width:none}
footer{font-size:12px}
@container(max-width:820px){.setup,.comparison{grid-template-columns:1fr 1fr}.notes{grid-column:1/-1;padding:2px}.setup{grid-template-columns:1fr}.actions{gap:4px;padding:6px}.actions a{padding:6px}.comparison{gap:8px}}
@container(max-width:480px){.comparison{grid-template-columns:minmax(0,1fr)}article{max-width:290px;width:100%;justify-self:center}}
</style>
