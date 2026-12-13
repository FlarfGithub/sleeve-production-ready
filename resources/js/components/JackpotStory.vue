<script setup lang="ts">
import {onBeforeUnmount,ref,watch} from 'vue';
import {AudioLines,Download,GalleryVerticalEnd,X} from '@lucide/vue';
import {locale} from '@/lib/i18n';
const props=defineProps<{releaseId:number;master:number;cover:number;ms:number}>();
const emit=defineEmits<{open:[]}>();
const t=(en:string,ro:string)=>locale.value==='ro'?ro:en;
const modal=ref<HTMLDialogElement>(),player=ref<HTMLVideoElement>();
const src=ref(''),hex=ref(''),error=ref('');
let controller:AbortController|undefined;
function reset(){
  controller?.abort();
  modal.value?.close();
  if(src.value)URL.revokeObjectURL(src.value);
  src.value=hex.value=error.value='';
}
watch(()=>[props.releaseId,props.master,props.cover],reset);
onBeforeUnmount(reset);
async function open(){
  emit('open');
  modal.value?.showModal();
  if(src.value&&start===props.ms)return;
  controller?.abort();
  const {signal}=controller=new AbortController();
  if(src.value)URL.revokeObjectURL(src.value);
  src.value=hex.value=error.value='';
  start=props.ms;
  try{
    const response=await fetch('/api/v1/releases/'+props.releaseId+'/jackpot/story',{
      method:'POST',signal,credentials:'same-origin',redirect:'error',
      headers:{Accept:'application/json','Content-Type':'application/json','X-CSRF-TOKEN':document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content??''},
      body:JSON.stringify({master:props.master,cover:props.cover,ms:start}),
    });
    if(!response.ok||!response.headers.get('Content-Type')?.startsWith('video/mp4'))throw new Error();
    const blob=await response.blob();
    if(signal.aborted)return;
    hex.value=response.headers.get('X-Sleeve-Color')??'';
    src.value=URL.createObjectURL(blob);
  }catch{
    if(!signal.aborted)error.value=t('Check the artwork and choose 15 seconds of audio.','Verifică imaginea și alege 15 secunde de muzică.');
  }
}
let start=0;
</script>
<template>
  <button type="button" class="story-trigger" @click="open"><GalleryVerticalEnd :size="16"/>Story instant</button>
  <Teleport to="body">
    <dialog ref="modal" aria-label="Story instant" class="story-dialog" @close="player?.pause();controller?.abort()">
      <header><strong>Story instant</strong><button type="button" :aria-label="t('Close','Închide')" @click="modal?.close()"><X :size="20"/></button></header>
      <video v-if="src" ref="player" :src="src" controls playsinline loop/>
      <p v-else role="status"><AudioLines v-if="!error" :size="36"/>{{error||t('Preparing the cover and music…','Pregătesc coperta și muzica…')}}</p>
      <footer>
        <span><i :style="{background:hex}"/>{{hex||'9:16'}} · 15 s · {{t('No AI','Fără AI')}}</span>
        <a v-if="src" :href="src" :download="'Sleeve-Story-'+releaseId+'.mp4'"><Download :size="16"/> MP4</a>
      </footer>
    </dialog>
  </Teleport>
</template>
<style scoped>
.story-trigger,.story-dialog header,.story-dialog footer,.story-dialog a,.story-dialog span{display:flex;align-items:center;gap:7px}
.story-trigger{justify-content:center;min-height:36px;border:1px solid var(--border);border-radius:9px;padding:6px 12px;font-size:13px;font-weight:600;cursor:pointer}
.story-dialog{margin:auto;padding:16px;background:var(--card);color:var(--foreground);border:1px solid var(--border);border-radius:20px;width:min(94vw,calc(38dvh + 34px),420px);max-height:96dvh}
.story-dialog::backdrop{background:#071127b8}
.story-dialog header,.story-dialog footer{justify-content:space-between}
.story-dialog header button{cursor:pointer;color:inherit;padding:5px}
.story-dialog video,.story-dialog p{width:100%;margin:12px auto;aspect-ratio:9/16;max-height:67dvh;border-radius:12px;background:var(--stage-ink);color:var(--ice-blue)}
.story-dialog p{display:grid;place-content:center;justify-items:center;gap:14px;padding:24px;text-align:center;color:#e9f2ff}
.story-dialog footer{font-size:12px;flex-wrap:wrap;gap:8px}.story-dialog i{border-radius:50%;width:13px;height:13px}
.story-dialog a{background:var(--primary);color:var(--primary-foreground);padding:9px 13px;border-radius:22px;font-weight:650}
.story-dialog p svg{color:var(--stage-blue)}
@media(prefers-reduced-motion:no-preference){.story-dialog p svg{animation:story-wait 1.15s ease-in-out infinite alternate}}
@keyframes story-wait{from{transform:scaleY(.5);opacity:.65}to{transform:scaleY(1)}}
</style>
