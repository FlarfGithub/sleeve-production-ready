<script setup lang="ts">
import ActivityPulse from './ActivityPulse.vue';
import {computed,ref,onMounted,onBeforeUnmount,watch} from 'vue';
import {Check,Film,RefreshCw,Save,WandSparkles,Play} from '@lucide/vue';
import {locale} from '@/lib/i18n';
import {request} from '@/lib/session';
import {freshMontage,respectPins,withShot,type Media,type Plan,type StudioEdit,type Shot} from '@/lib/jackpotStudio';
type Idea=Omit<Plan,'shot'> & {shots:Shot[]};
type Kind='insert'|'ideas';
type Receipt={id:number;version:number;operation:Kind;state:string;model:string;estimate:number;result?:{ideas?:Idea[];assetId?:number}};
type Ledger={credits?:{remaining:number;liveLimit:number;liveUsed:number;resets:string};creditCosts?:Record<Kind,number>;items:Receipt[];reserved:number;limit:number;cost:Record<Kind,number>};
const props=defineProps<{api:string;sources:{planner:boolean;inserts:boolean;voice?:boolean};edit:StudioEdit;videos:Media[];version:number;dirty:boolean;allowed:boolean}>();
const emit=defineEmits<{apply:[edit:StudioEdit,opening?:'A'|'B'];save:[];refresh:[]}>();
const t=(en:string,ro:string)=>locale.value==='ro'?ro:en;
const kind=ref<Kind>(props.sources.planner?'ideas':'insert');
const ledger=ref<Ledger>();
const selected=ref<number[]>([]),brief=ref(''),frames=ref(false),consent=ref(false),busy=ref(false),error=ref('');
const shareLines=ref(false);
const approvedLines=computed(()=>props.edit.sequence.captions.filter(c=>c.endMs<=3000));
const estimate=computed(()=>ledger.value?.cost[kind.value]??0);
const credits=computed(()=>ledger.value?.credits);
const available=computed(()=>credits.value?Math.max(0,Math.min(credits.value.remaining,credits.value.liveLimit-credits.value.liveUsed)):null);
const charge=computed(()=>ledger.value?.creditCosts?.[kind.value]??0);
const insufficient=computed(()=>available.value!==null&&charge.value>available.value);
const records=computed(()=>ledger.value?.items.filter(i=>i.operation===kind.value)??[]);
const url=props.api+'/requests';
const ctl=new AbortController();
let timer:ReturnType<typeof setTimeout>|undefined;
onBeforeUnmount(()=>{clearTimeout(timer);ctl.abort()});
watch(()=>props.videos,files=>{
 const ids=selected.value.filter(id=>files.some(file=>file.id===id));
 if(ids.length!==selected.value.length)selected.value=ids;
});
watch(selected,()=>frames.value=false);
onMounted(()=>load());
watch([()=>props.version,()=>props.edit,kind],()=>shareLines.value=false);
watch([selected,shareLines,brief,frames,kind,()=>props.version,()=>props.edit,locale],()=>consent.value=false);
const previous=ref<StudioEdit>();
const last=ref<StudioEdit>();
const active=ref(0);
async function load(){
 clearTimeout(timer);
 try{
  const data=await request<Ledger>(url,'GET',undefined,ctl.signal);
  if(ctl.signal.aborted)return;
  const open=ledger.value?.items.filter(row=>row.state==='pending')??[];
  ledger.value=data;
  if(data.items.some(row=>row.result?.assetId&&open.some(p=>p.id===row.id)))emit('refresh');
  if(data.items.some(row=>['submitting','pending'].includes(row.state)))timer=setTimeout(load,12000);
 }
 catch(e){error.value=(e as Error).message}
}
async function submit(item?:Receipt){
 if(busy.value||(!item&&(!consent.value||props.dirty||!props.allowed)))return;
 busy.value=true;error.value='';
 try{
 const body={version:props.version,operation:kind.value,brief:brief.value.trim(),language:locale.value,consent:true,estimate:estimate.value,
 ...(kind.value==='ideas'&&shareLines.value?{shareLines:true}:{}),
 ...(kind.value==='ideas'&&selected.value.length?{videos:selected.value,frames:frames.value}:{})};
 const row=await request<Receipt>(item?url+'/'+item.id+'/check':url,'POST',item?{}:body,ctl.signal);
 active.value=row.id;
 if(row.result?.assetId)emit('refresh');
 }catch(e){error.value=(e as Error).message}
 finally{consent.value=false;await load();busy.value=false}
}
function choose(row:Receipt,idea:Idea){
 if(!props.allowed||props.version!==row.version||(props.dirty&&JSON.stringify(last.value)!==JSON.stringify(props.edit)))return;
 if(!previous.value||JSON.stringify(props.edit)!==JSON.stringify(last.value))previous.value=props.edit;
 const original=previous.value;
 const {palette,style,position,cue,cta,shots,layout,reason}=idea;
 const turns=[...(original.sequence.turns??[]).slice(-7),{provider:'gemini' as const,brief:'Jackpot #'+row.id,scope:'all' as const,reason}];
 const base=original.sequence.recipe?freshMontage(original.sequence):original.sequence;
 const sequence=respectPins(original.sequence,{...base,style,position,shots,cta,turns,batch:false,cuts:undefined,
  intro:original.sequence.intro,captions:original.sequence.intro?original.sequence.captions:base.captions});
 last.value={...original,palette,layout,cue:cue/1000,sequence};
 emit('apply',last.value);
}
function useClip(id:number){
 if(props.edit.sequence.pins?.includes('b'))return;
 emit('apply',{...props.edit,sequence:{...props.edit.sequence,shots:withShot(props.edit.sequence,'b',id)}},'B');
}
</script>
<template>
 <div class="generation">
  <div class="actions">
   <button v-if="sources.planner" :aria-pressed="kind==='ideas'" @click="kind='ideas'"><WandSparkles/>Gemini</button>
   <button v-if="sources.inserts" :aria-pressed="kind==='insert'" @click="kind='insert'"><Film/>B-roll</button>
  </div>
  <template v-if="ledger">
    <textarea v-model="brief" maxlength="800" :placeholder="kind==='ideas'?t('Optional direction','Direcție opțională'):t('Describe the atmosphere','Descrie atmosfera')" rows="2" aria-label="Jackpot AI brief"/>
    <template v-if="kind==='ideas'&&videos.length">
     <details class="selection">
      <summary>{{selected.length?t('Selected footage','Filmări selectate')+' · '+selected.length+'/4':t('Artwork only','Doar coperta')}}</summary>
      <label v-for="file in videos" :key="file.id">
       <input type="checkbox" v-model="selected" :value="file.id" :disabled="busy||(!selected.includes(file.id)&&selected.length>=4)"/>
       {{file.role}} #{{file.id}} · {{((file.duration_ms??0)/1000).toFixed(1)}}s
      </label>
     </details>
     <label v-if="selected.length"><input type="checkbox" v-model="frames"/>{{t('Share up to eight stills','Trimite până la opt miniaturi')}}</label>
    </template>
    <label v-if="kind==='ideas'&&approvedLines.length&&edit.sequence.intro&&sources.voice">
      <input type="checkbox" v-model="shareLines"/><span>{{t('Include approved lines','Includ replicile aprobate')}} · {{approvedLines.map(c=>c.text).join(' / ')}}</span>
     </label>
     <small v-if="available!==null" :class="{low:insufficient}">{{charge}} {{t('credits','credite')}} · {{available}} {{t('available live','disponibile live')}}<span v-if="insufficient"> · {{t('Reset','Resetare')}} {{credits?.resets}} UTC</span></small>
    <small v-if="kind==='insert'">{{t('Silent video estimate','Estimare video fără sunet')}} · 0.252 USD</small>
    <small>{{kind==='insert'?t('Budget hold','Rezervă'):t('Estimated','Estimare')}} · {{(estimate/1000).toFixed(3)}} USD · {{t('24h reserved','Rezervat în 24 h')}} {{(ledger.reserved/1000).toFixed(3)}} / {{ledger.limit/1000}} USD</small>
    <a href="/workspace/subscription" target="_blank" rel="noopener">{{ t('AI credits and usage','Credite și consum AI') }}</a>
    <button v-if="dirty||!version" class="outline" :disabled="!allowed" @click="emit('save')"><Save/>{{t('Save revision','Salvează revizia')}}</button>
    <template v-else>
     <label><input type="checkbox" v-model="consent" :disabled="busy||insufficient"/>{{kind==='ideas'?t('Send brief and timings to Gemini','Trimit brief și timpi la Gemini'):t('Send cover and brief to fal for 3s of motion','Trimit coperta și textul la fal pentru 3 s de mișcare')}} · v{{version}}</label>
     <button class="primary" :disabled="!allowed||busy||insufficient||!consent||(kind==='insert'&&!brief.trim())||ledger.reserved+estimate>ledger.limit" @click="submit()"><WandSparkles/>{{busy?t('Waiting…','În așteptare…'):kind==='ideas'?t('Generate three edits','Generează trei montaje'):t('Generate B-roll','Generează insert')}}</button>
    </template>
    <ActivityPulse v-if="busy || records.some(row=>['pending','submitting'].includes(row.state))">
      {{ kind==='ideas'?t('Waiting for edits…','Aștept montajele…'):t('Waiting for footage…','Aștept clipul…') }}
    </ActivityPulse>
    <details v-for="row in records" :key="row.id" :open="active===row.id||(!active&&records[0]?.id===row.id)">
     <summary>#{{row.id}} · v{{row.version}} · {{row.state}}</summary>
     <small>{{row.model}}</small>
     <button v-for="(idea,i) in row.result?.ideas" :key="i" class="idea" :disabled="version!==row.version||!allowed||(dirty&&JSON.stringify(last)!==JSON.stringify(edit))" @click="choose(row,idea)">
      <Play/><span>{{idea.reason}}<small>{{idea.shots.map(s=>s.slot+' · #'+s.assetId+' @ '+s.sourceInMs/1000+'s').join(' / ')||t('Artwork only','Doar coperta')}}</small><small>{{idea.palette}} · {{idea.cue/1000}}s · {{idea.shots.length}} {{t('shots','cadre')}}</small></span>
     </button>
     <button v-if="row.state==='pending'" :disabled="busy" @click="submit(row)"><RefreshCw/>{{t('Check status','Verifică cererea')}}</button>
     <small v-if="row.state==='stale'">{{t('Revision changed','Revizia s-a schimbat')}}</small>
     <small v-if="['failed','uncertain','submitting'].includes(row.state)">{{t('Check provider history before another request.','Verifică istoricul furnizorului înaintea altei cereri.')}}</small>
     <template v-if="row.result?.assetId&&videos.some(v=>v.id===row.result?.assetId)">
       <video controls muted playsinline :src="api.replace('/jackpot','')+'/assets/'+row.result.assetId+'/preview'"/>
       <button :disabled="edit.sequence.pins?.includes('b')" @click="useClip(row.result.assetId)"><Check/>{{t('Use in B','Aplică pe B')}}</button>
     </template>
    </details>
  </template>
  <div v-if="error" role="alert">{{error}} <button @click="load()"><RefreshCw/></button></div>
 </div>
</template>
<style scoped>
.selection label{padding:6px 0}
.generation .idea{white-space:normal;height:auto;line-height:1.45;padding:9px}
.generation .idea span{min-width:0}
.generation .idea svg{flex:none}
.low{color:var(--destructive)}
.generation{display:grid;grid-template-columns:minmax(0,1fr);gap:9px;overflow-wrap:anywhere}
.actions{display:flex;gap:6px}.actions button{flex:1}
textarea{resize:vertical;min-height:68px;border:1px solid var(--border);border-radius:8px;font:inherit;padding:10px}
.generation label{display:flex;align-items:flex-start;gap:7px;line-height:1.5;font-size:12px}
.generation label input[type=checkbox]{flex:none;width:15px;height:15px;margin-top:2px;accent-color:var(--primary)}
details{font-size:12px}summary{cursor:pointer;font-weight:700;padding-block:5px}
video{width:100%;max-height:250px}small{display:block}.idea{text-align:left;width:100%;justify-content:start;background:var(--muted);margin-top:5px}
</style>
