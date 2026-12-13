<script setup lang="ts">
import {computed,ref,onMounted,onBeforeUnmount,watch} from 'vue';
import {Check,Film,RefreshCw,Save,WandSparkles,Play} from '@lucide/vue';
import {locale} from '@/lib/i18n';
import {request} from '@/lib/session';
import {respectPins,withShot,type Media,type Plan,type StudioEdit,type Shot} from '@/lib/jackpotStudio';
type Idea=Omit<Plan,'shot'> & {shots:Shot[]};
type Kind='insert'|'ideas';
type Receipt={id:number;version:number;operation:Kind;state:string;model:string;estimate:number;result?:{ideas?:Idea[];assetId?:number}};
type Ledger={items:Receipt[];reserved:number;limit:number;cost:Record<Kind,number>};
const props=defineProps<{api:string;sources:{planner:boolean;inserts:boolean};edit:StudioEdit;videos:Media[];version:number;dirty:boolean;allowed:boolean}>();
const emit=defineEmits<{apply:[StudioEdit];save:[];refresh:[]}>();
const t=(en:string,ro:string)=>locale.value==='ro'?ro:en;
const kind=ref<Kind>(props.sources.planner?'ideas':'insert');
const ledger=ref<Ledger>();
const video=ref(0),brief=ref(''),frames=ref(false),consent=ref(false),busy=ref(false),error=ref('');
const estimate=computed(()=>ledger.value?.cost[kind.value]??0);
const records=computed(()=>ledger.value?.items.filter(i=>i.operation===kind.value)??[]);
const url=props.api+'/requests';
const ctl=new AbortController();
onBeforeUnmount(()=>ctl.abort());
onMounted(()=>load());
watch([video,brief,frames,kind,()=>props.version,()=>props.edit,locale],()=>consent.value=false);
const previous=ref<StudioEdit>();
const last=ref<StudioEdit>();
const active=ref(0);
async function load(){
 try{ledger.value=await request<Ledger>(url,'GET',undefined,ctl.signal)}
 catch(e){error.value=(e as Error).message}
}
async function submit(item?:Receipt){
 if(busy.value||(!item&&(!consent.value||props.dirty||!props.allowed)))return;
 busy.value=true;error.value='';
 try{
 const body={version:props.version,operation:kind.value,brief:brief.value.trim(),language:locale.value,consent:true,estimate:estimate.value,
 ...(kind.value==='ideas'&&video.value?{video:video.value,frames:frames.value}:{})};
 const row=await request<Receipt>(item?url+'/'+item.id+'/check':url,'POST',item?{}:body,ctl.signal);
 active.value=row.id;
 if(row.result?.assetId)emit('refresh');
 }catch(e){error.value=(e as Error).message}
 finally{consent.value=false;await load();busy.value=false}
}
function choose(row:Receipt,idea:Idea){
 if(!props.allowed||props.version!==row.version)return;
 if(!previous.value||JSON.stringify(props.edit)!==JSON.stringify(last.value))previous.value=props.edit;
 const original=previous.value;
 const {palette,style,position,cue,cta,shots,layout,reason}=idea;
 const turns=[...(original.sequence.turns??[]).slice(-7),{provider:'gemini' as const,brief:'Jackpot #'+row.id,scope:'all' as const,reason}];
 const sequence=respectPins(original.sequence,{...original.sequence,style,position,shots,cta,turns,batch:false});
 last.value={...original,palette,layout,cue:cue/1000,sequence};
 emit('apply',last.value);
}
function useClip(id:number){
 if(props.edit.sequence.pins?.includes('b'))return;
 emit('apply',{...props.edit,sequence:{...props.edit.sequence,shots:withShot(props.edit.sequence,'b',id)}});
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
     <select v-model="video" aria-label="AI footage"><option :value="0">{{t('Artwork only','Doar coperta')}}</option><option v-for="file in videos" :key="file.id" :value="file.id">{{file.role}} #{{file.id}}</option></select>
     <label v-if="video"><input type="checkbox" v-model="frames"/>{{t('Share up to eight stills','Trimite până la opt miniaturi')}}</label>
    </template>
    <small>{{t('Estimated','Estimare')}} · {{(estimate/1000).toFixed(3)}} USD · {{t('24h reserved','Rezervat în 24 h')}} {{(ledger.reserved/1000).toFixed(3)}} / {{ledger.limit/1000}} USD</small>
    <button v-if="dirty||!version" class="outline" :disabled="!allowed" @click="emit('save')"><Save/>{{t('Save revision','Salvează revizia')}}</button>
    <template v-else>
     <label><input type="checkbox" v-model="consent" :disabled="busy"/>{{kind==='ideas'?t('Send brief and timings to Gemini','Trimit brief și timpi la Gemini'):t('Send cover and brief to fal for 3s of motion','Trimit coperta și textul la fal pentru 3 s de mișcare')}} · v{{version}}</label>
     <button class="primary" :disabled="!allowed||busy||!consent||(kind==='insert'&&!brief.trim())||ledger.reserved+estimate>ledger.limit" @click="submit()"><WandSparkles/>{{busy?t('Waiting…','În așteptare…'):kind==='ideas'?t('Generate three edits','Generează trei montaje'):t('Generate B-roll','Generează insert')}}</button>
    </template>
    <details v-for="row in records" :key="row.id" :open="active===row.id||(!active&&records[0]?.id===row.id)">
     <summary>#{{row.id}} · v{{row.version}} · {{row.state}}</summary>
     <small>{{row.model}}</small>
     <button v-for="(idea,i) in row.result?.ideas" :key="i" class="idea" :disabled="version!==row.version||!allowed" @click="choose(row,idea)">
      <Play/><span>{{idea.reason}}<small>{{idea.palette}} · {{idea.cue/1000}}s · {{idea.shots.length}} {{t('shots','cadre')}}</small></span>
     </button>
     <button v-if="row.state==='pending'" :disabled="busy" @click="submit(row)"><RefreshCw/>{{t('Check status','Verifică cererea')}}</button>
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
.generation{display:grid;grid-template-columns:minmax(0,1fr);gap:9px;overflow-wrap:anywhere}
.actions{display:flex;gap:6px}.actions button{flex:1}
textarea{resize:vertical;min-height:68px;border:1px solid var(--border);border-radius:8px;font:inherit;padding:10px}
.generation label{display:flex;align-items:flex-start;gap:7px;line-height:1.5;font-size:12px}
.generation label input[type=checkbox]{flex:none;width:15px;height:15px;margin-top:2px;accent-color:var(--primary)}
details{font-size:12px}summary{cursor:pointer;font-weight:700;padding-block:5px}
video{width:100%;max-height:250px}small{display:block}.idea{text-align:left;width:100%;justify-content:start;background:var(--muted);margin-top:5px}
</style>
