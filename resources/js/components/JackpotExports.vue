<script setup lang="ts">
import {ref,watch,computed} from 'vue';
import {ClipboardCheck,Copy,Download, Link, RefreshCw, Film, CopyPlus} from '@lucide/vue';
import {profiles} from '@/lib/jackpotStudio';
import type {RenderProject, StudioDraft} from '@/lib/jackpotStudio';
import {request} from '@/lib/session';
import {tr} from '@/lib/i18n';
const props=defineProps<{projects:RenderProject[];base:string;activeId?:number;refresh:()=>Promise<void>}>();
const emit=defineEmits<{fork:[Omit<StudioDraft,'variant'>]}>();
const chosen=ref<number>(),links=ref<Record<number,string>>({}),error=ref(''),waiting=ref(false);
watch(()=>props.activeId,id=>{chosen.value=id});
const project=computed(()=>props.projects.find(p=>p.project_id===chosen.value)??props.projects[0]);
const seq=computed(()=>project.value?.edit?.sequence);
const copied=ref(false);
const checks=ref<Record<number,string[]>>({});
const checklist=computed(()=>[
 tr('Text and framing','Text și încadrare','Texto y encuadre','Texte et cadrage'),
 tr('Music rights and timing','Drepturi și sincronizare','Derechos y sincronización','Droits et synchronisation'),
 tr('Caption and destination','Descriere și destinație','Descripción y destino','Description et destination'),
]);
watch(project,p=>{copied.value=false;if(p)checks.value[p.project_id]??=[]},{immediate:true});
async function copyPost(){
 if(!seq.value?.copy)return;
 try{await navigator.clipboard.writeText(seq.value.copy);copied.value=true}
 catch{error.value=tr('Select the caption to copy it.','Selectează descrierea pentru a o copia.','Selecciona la descripción.','Sélectionnez la description.')}
}
const hasText=computed(()=>seq.value?.profile!=='canvas'&&(seq.value?.captions?.length||seq.value?.cta));
async function update(job?:number){
 if(waiting.value)return;
 error.value='';waiting.value=true;
 try{
 if(!job)await props.refresh();
 else {
 const response=await request<{url:string}>(props.base+'/campaign-links','POST',{job_id:job});
 links.value[job]=new URL(response.url,location.origin).href;
 }
 }catch(e){error.value=e instanceof Error?e.message:'Request failed.'}finally{waiting.value=false}
}
</script>
<template>
 <div class="exports">
  <div class="bar">
   <strong><Film/>{{tr('Exports','Exporturi','Exportaciones','Exports')}}</strong>
   <select v-if="project" :value="project.project_id" @change="chosen=Number(($event.target as HTMLSelectElement).value)" aria-label="Export history">
    <option v-for="p in projects" :key="p.project_id" :value="p.project_id">#{{p.project_id}} {{p.draftVersion?' · v'+p.draftVersion:''}} · {{p.status}}</option>
   </select>
   <button v-if="project?.edit" @click="emit('fork',project.edit)"><CopyPlus/>{{tr('Edit a copy','Editează o copie','Editar copia','Modifier une copie')}}</button>
   <button :disabled="waiting" @click="update()" aria-label="Refresh exports"><RefreshCw/></button>
  </div>
  <div v-if="error" role="alert">{{error}}</div>
  <div v-if="project" class="outputs">
   <article v-for="v in project.variants" :key="v.job_id">
    <video v-if="v.export_url" :style="{aspectRatio:profiles[seq?.profile??'vertical'].size.join('/')}" :loop="seq?.profile==='canvas'" playsinline controls :poster="v.poster?v.export_url+'?format=poster':undefined" :src="v.export_url" preload="none"/>
    <div>
     <strong>{{tr('Variant','Varianta','Variante','Variante')}} {{v.variant_id}}</strong>
     <small v-if="!v.export_url">{{v.status}} · {{v.progress_percent}}%</small>
     <progress v-if="['queued','running'].includes(v.status)" :value="v.progress_percent" max="100"/>
     <template v-if="v.export_url">
      <a :href="v.export_url" :download="'jackpot-'+v.job_id+'.mp4'"><Download/> MP4</a>
      <a v-if="v.poster" :href="v.export_url+'?format=poster'" :download="'poster-'+v.job_id+'.jpg'">Poster</a>
      <div v-if="hasText" class="formats"><a v-for="format in ['srt','vtt']" :key="format" :href="v.export_url+'?format='+format" download>{{format.toUpperCase()}}</a></div>
      <button v-if="seq?.profile!=='canvas'&&!links[v.job_id]" :disabled="waiting" @click="update(v.job_id)"><Link/>Hub link</button>
      <input v-else-if="links[v.job_id]" readonly aria-label="Hub link" :value="links[v.job_id]" @focus="($event.target as HTMLInputElement).select()"/>
     </template>
    </div>
   </article>
  </div>
  <small v-else>{{tr('Private MP4 · 1080 × 1920 · 15s','MP4 privat · 1080 × 1920 · 15s','MP4 privado · 1080 × 1920 · 15s','MP4 privé · 1080 × 1920 · 15s')}}</small>
  <div v-if="project?.status==='completed'&&seq" class="handoff">
    <strong><ClipboardCheck/>{{seq.placement??'Reels'}}</strong>
    <label v-for="check in checklist" :key="check"><input type="checkbox" v-model="checks[project.project_id]" :value="check"/>{{check}}</label>
    <div v-if="seq.copy&&seq.profile!=='canvas'"><p>{{seq.copy}}</p><button @click="copyPost" aria-label="Copy post caption"><ClipboardCheck v-if="copied"/><Copy v-else/></button></div>
   </div>
 </div>
</template>
<style scoped>
.exports{border-top:1px solid var(--border);padding:12px 16px;display:grid;gap:12px;min-width:0}
.handoff,.handoff label,.handoff>div{display:flex;align-items:center;gap:8px;flex-wrap:wrap;font-size:12px}
.handoff label{margin-inline:5px}
.handoff>div{flex-basis:100%;background:var(--muted);border-radius:8px;padding:5px 10px}
.handoff p{flex:1;min-width:0;white-space:pre-wrap;overflow-wrap:anywhere;margin:0}
.handoff label input[type=checkbox]{width:15px;accent-color:var(--primary)}
.bar,.formats{display:flex;align-items:center;gap:8px;flex-wrap:wrap}
.bar strong{margin-right:auto}.bar select{width:auto;max-width:175px}
.outputs{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(240px,100%),1fr));gap:10px}
article{display:flex;align-items:center;gap:14px;border:1px solid var(--border);padding:12px;border-radius:12px}
article>div{display:grid;gap:8px;min-width:0}
video{background:#101010;border-radius:7px;aspect-ratio:9/16;width:min(44%,165px)}
article button{padding:0;justify-content:start;min-height:26px}
progress{max-width:100%}
</style>
