<script setup lang="ts">
import ActivityPulse from './ActivityPulse.vue';
import {computed,ref,watch,onBeforeUnmount} from 'vue';
import {Captions,Check,Play,Save,Trash2} from '@lucide/vue';
import {locale} from '@/lib/i18n';
import {request} from '@/lib/session';
import {captionError,editCaption,type StudioEdit,type Media} from '@/lib/jackpotStudio';
import {transcriptLines,videoExcerpt} from '@/lib/musicVideo';
import type {CaptionCue} from '@/lib/captions';

const props=defineProps<{api:string;edit:StudioEdit;assets:Media[];version:number;dirty:boolean;valid:boolean;analysis?:boolean}>();
const emit=defineEmits<{save:[];apply:[CaptionCue[]];listen:[number]}>();
const t=(en:string,ro:string)=>locale.value==='ro'?ro:en;
const video=computed(()=>videoExcerpt(props.edit.sequence,props.assets));
const selected=ref<'master'|'video'>('master');
const source=computed(()=>selected.value==='video'&&video.value?video.value:{master:props.edit.master,ms:Math.round(props.edit.cue*1000)});
const vocals=ref(false),consent=ref(false),pending=ref(false),error=ref(''),lines=ref<CaptionCue[]>([]);
const invalid=computed(()=>lines.value.length>16||captionError(lines.value));
let controller:AbortController|undefined;
function clear(){
 controller?.abort();pending.value=false;consent.value=false;lines.value=[];error.value='';
}
watch([()=>props.edit,()=>props.version,selected,vocals],clear);
watch(video,value=>{if(!value)selected.value='master'});
onBeforeUnmount(clear);
async function transcribe(){
 if(pending.value||!consent.value||props.dirty||!props.version||!props.valid)return;
 const abort=new AbortController();
 controller=abort;
 const version=props.version,edit=props.edit;
 consent.value=false;pending.value=true;error.value='';
 try{
  const result=await request<{words:CaptionCue[]}>(props.api+'/lyric-timing','POST',{...source.value,version,consent:true,...(vocals.value?{vocals:true}:{})},abort.signal);
  if(abort.signal.aborted||edit!==props.edit||version!==props.version||props.dirty)return;
  const rows=transcriptLines(result.words);
  if(!rows.length)throw Error(t('No timed words.','Nu am găsit cuvinte.'));
  lines.value=rows;
 }catch(e){
  if(!abort.signal.aborted)error.value=e instanceof Error?e.message:t('Transcription unavailable.','Transcriere indisponibilă.');
 }finally{if(!abort.signal.aborted)pending.value=false}
}
</script>

<template>
 <div class="transcription">
  <strong><Captions/>{{t('AI captions','Subtitrări AI')}}</strong>
  <ActivityPulse v-if="pending">{{t('Transcribing…','Transcriere…')}}</ActivityPulse>
  <select v-model="selected" :disabled="pending" aria-label="Transcription source">
   <option value="master">Master #{{edit.master}}</option>
   <option v-if="video" value="video">{{t('Original video audio','Sunetul videoclipului')}} #{{video.video}}</option>
  </select>
  <label v-if="analysis&&!lines.length"><input v-model="vocals" type="checkbox" :disabled="pending"/>{{t('Reduce backing music locally','Atenuează acompaniamentul local')}}</label>
  <small>{{source.ms/1000}}–{{source.ms/1000+12}}s · Groq Whisper · 1 credit</small>
  <button v-if="dirty||!version" :disabled="!valid" @click="emit('save')"><Save/>{{t('Save revision','Salvează revizia')}}</button>
  <template v-else-if="!lines.length">
   <label><input v-model="consent" type="checkbox" :disabled="pending"/>{{t('Send 12s of selected audio to Groq','Trimit 12 s de audio selectat la Groq')}} · v{{version}}</label>
   <button class="primary" :disabled="!consent||pending||!valid" @click="transcribe"><Captions/>{{pending?t('Transcribing…','Transcriere…'):t('Transcribe automatically','Transcrie automat')}}</button>
  </template>
  <p v-if="error" role="alert">{{error}}</p>
  <template v-if="lines.length">
   <small>{{t('Review transcript','Verifică transcrierea')}} · {{lines.length}} / 16</small>
   <div v-for="(row,i) in lines" :key="row.startMs" class="line">
    <button :title="t('Listen','Ascultă')" @click="emit('listen',row.startMs)"><Play/>{{row.startMs/1000}}s</button>
    <button :title="t('Remove','Șterge')" @click="lines.splice(i,1)"><Trash2/></button>
    <input v-model="row.text" :aria-label="'Transcript '+(i+1)" maxlength="42"/>
   </div>
   <small v-if="invalid" role="alert">{{t('Check text and line count.','Verifică textul și numărul de rânduri.')}}</small>
   <button class="primary" :disabled="invalid" @click="emit('apply',lines.map(c=>editCaption(c,{text:c.text.trim()})))"><Check/>{{edit.sequence.captions.length?t('Replace captions','Înlocuiește subtitrările'):t('Apply captions','Aplică subtitrările')}}</button>
   <button @click="clear">{{t('Discard','Renunță')}}</button>
  </template>
 </div>
</template>
<style scoped>
.transcription{display:grid;gap:8px;grid-template-columns:minmax(0,1fr);border-bottom:1px solid var(--border);padding-bottom:14px}
.transcription label,.line{display:flex;align-items:center;gap:7px;flex-wrap:wrap;font-size:12px}
.transcription label input[type=checkbox]{width:16px;height:16px;flex:none;accent-color:var(--primary)}
.line{justify-content:space-between;gap:3px}
.line button{padding:4px}
</style>
