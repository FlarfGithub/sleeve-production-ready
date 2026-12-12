<script setup lang="ts">
import {ref,watch,computed} from 'vue';
import {Download, Link, RefreshCw, Film, CopyPlus} from '@lucide/vue';
import type {RenderProject, StudioDraft} from '@/lib/jackpotStudio';
import {request} from '@/lib/session';
import {tr} from '@/lib/i18n';
const props=defineProps<{projects:RenderProject[];base:string;activeId?:number;refresh:()=>Promise<void>}>();
const emit=defineEmits<{fork:[Omit<StudioDraft,'variant'>]}>();
const chosen=ref<number>(),links=ref<Record<number,string>>({}),error=ref(''),waiting=ref(false);
watch(()=>props.activeId,id=>{chosen.value=id});
const project=computed(()=>props.projects.find(p=>p.project_id===chosen.value)??props.projects[0]);
const hasText=computed(()=>project.value?.edit?.sequence?.captions?.length||project.value?.edit?.sequence?.cta);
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
    <option v-for="p in projects" :key="p.project_id" :value="p.project_id">#{{p.project_id}} · {{p.status}}</option>
   </select>
   <button v-if="project?.edit" @click="emit('fork',project.edit)"><CopyPlus/>{{tr('Edit a copy','Editează o copie','Editar copia','Modifier une copie')}}</button>
   <button :disabled="waiting" @click="update()" aria-label="Refresh exports"><RefreshCw/></button>
  </div>
  <div v-if="error" role="alert">{{error}}</div>
  <div v-if="project" class="outputs">
   <article v-for="v in project.variants" :key="v.job_id">
    <video v-if="v.export_url" playsinline controls :poster="v.poster?v.export_url+'?format=poster':undefined" :src="v.export_url" preload="none"/>
    <div>
     <strong>{{tr('Variant','Varianta','Variante','Variante')}} {{v.variant_id}}</strong>
     <small v-if="!v.export_url">{{v.status}} · {{v.progress_percent}}%</small>
     <progress v-if="['queued','running'].includes(v.status)" :value="v.progress_percent" max="100"/>
     <template v-if="v.export_url">
      <a :href="v.export_url" :download="'jackpot-'+v.job_id+'.mp4'"><Download/> MP4</a>
      <a v-if="v.poster" :href="v.export_url+'?format=poster'" :download="'poster-'+v.job_id+'.jpg'">Poster</a>
      <div v-if="hasText" class="formats"><a v-for="format in ['srt','vtt']" :key="format" :href="v.export_url+'?format='+format" download>{{format.toUpperCase()}}</a></div>
      <button v-if="!links[v.job_id]" :disabled="waiting" @click="update(v.job_id)"><Link/>Hub link</button>
      <input v-else readonly aria-label="Hub link" :value="links[v.job_id]" @focus="($event.target as HTMLInputElement).select()"/>
     </template>
    </div>
   </article>
  </div>
  <small v-else>{{tr('Private MP4 · 1080 × 1920 · 15s','MP4 privat · 1080 × 1920 · 15s','MP4 privado · 1080 × 1920 · 15s','MP4 privé · 1080 × 1920 · 15s')}}</small>
 </div>
</template>
<style scoped>
.exports{border-top:1px solid var(--border);padding:12px 16px;display:grid;gap:12px;min-width:0}
.bar,.formats{display:flex;align-items:center;gap:8px;flex-wrap:wrap}
.bar strong{margin-right:auto}.bar select{width:auto;max-width:175px}
.outputs{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(240px,100%),1fr));gap:10px}
article{display:flex;align-items:center;gap:14px;border:1px solid var(--border);padding:12px;border-radius:12px}
article>div{display:grid;gap:8px;min-width:0}
video{background:#101010;border-radius:7px;aspect-ratio:9/16;width:min(44%,165px)}
article button{padding:0;justify-content:start;min-height:26px}
progress{max-width:100%}
</style>
