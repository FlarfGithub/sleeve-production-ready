<script setup lang="ts">
import {computed,ref,watch} from 'vue';
import {locale} from '@/lib/i18n';
import {pairNames,sourceName,type PairOption,type PairConsent} from '@/lib/jackpotPair';
import type {Media} from '@/lib/jackpotStudio';
const props=defineProps<{assets:Media[];modes:PairOption[];disabled:boolean;distribution?:boolean}>();
const model=defineModel<PairConsent>();
const t=(en:string,ro:string)=>locale.value==='ro'?ro:en;
const clips=computed(()=>props.assets.filter(a=>['phone_clip','music_video','bts'].includes(a.role)&&(a.duration_ms??0)>=3000));
const audio=computed(()=>props.assets.filter(a=>['early_demo','stem','instrumental','voice_note'].includes(a.role)&&(a.duration_ms??0)>=3000));
const films=computed(()=>clips.value.filter(a=>a.role==='music_video'&&(a.duration_ms??0)>=12000&&(a.duration_ms??0)<=600000));
const options=computed(()=>props.modes.filter(m=>m.mode!=='video'||films.value.length));
const selected=ref(''), direction=ref('');
const choice=computed(()=>options.value.find(m=>m.mode===selected.value));
const videos=ref<number[]>([]);
const movie=ref(0), intro=ref(0);
const accepted=ref(false),transcribe=ref(false);
const estimate=computed(()=>(choice.value?.estimate??0)+(transcribe.value?choice.value?.speechMills??0:0));
watch([()=>props.assets,()=>props.modes],()=>{
  const preferred=films.value.length?'video':'assisted';
  selected.value=(options.value.find(m=>m.available&&m.mode===preferred)??options.value.find(m=>m.available)??options.value[0])?.mode??'';
  videos.value=clips.value.slice(0,4).map(a=>a.id);
  movie.value=films.value[0]?.id??0;
  intro.value=0;
  accepted.value=false;
  transcribe.value=false;
},{immediate:true});
watch([selected,direction],()=>{transcribe.value=false;accepted.value=false});
watch([videos,movie,intro,locale],()=>{accepted.value=false;transcribe.value=false});
watch([choice,accepted,videos,movie,intro,locale,transcribe,direction],()=>{
  const option=choice.value;
  model.value=accepted.value && option?.available ? {
    mode:option.mode,consent:true,language:locale.value,estimate:estimate.value,transcribe:transcribe.value,
    ...(direction.value.trim()?{direction:direction.value.trim()}:{}),
    videos:option.mode==='video'?[movie.value]:videos.value,...(intro.value?{intro:intro.value}:{}),
  }:undefined;
},{immediate:true});
</script>

<template>
  <fieldset :disabled="disabled" class="pair-choice">
    <legend>Jackpot AI · A/B</legend>
    <p v-if="!modes.length">{{t('AI generation is unavailable. Check your workspace providers.','Generarea AI este indisponibilă. Verifică furnizorii configurați în workspace.')}}</p>
    <template v-else>
      <select v-model="selected" aria-label="Jackpot AI">
        <option v-for="m in options" :value="m.mode" :key="m.mode">{{pairNames[m.mode]}} · {{m.credits}} {{t('credits','credite')}}</option>
      </select>
      <p>{{t('Gemini writes the brief from your artwork, footage and audio energy, then directs two edits.','Gemini scrie regia din copertă, filmări și energia audio, apoi construiește două montaje.')}}</p>
      <template v-if="selected==='video'">
        <select v-model="movie" aria-label="Music video">
          <option v-for="a in films" :key="a.id" :value="a.id">Video #{{a.id}} · {{(a.duration_ms??0)/1000}}s</option>
        </select>
        <p>{{t('Selects a continuous performance, matches it to the master and finds a second opening.','Alege o secvență continuă, caută sincronul cu masterul și găsește o a doua deschidere.')}}</p>
      </template>
      <div v-else-if="clips.length" class="clips">
        <label v-for="a in clips" :key="a.id">
          <input type="checkbox" v-model="videos" :value="a.id" :disabled="!videos.includes(a.id)&&videos.length>=4" />
          {{sourceName(a.role,locale==='ro')}} #{{a.id}} · {{Math.round((a.duration_ms??0)/1000)}}s
        </label>
      </div>
      <select v-if="audio.length" v-model="intro" aria-label="Intro audio">
        <option :value="0">{{t('Original master','Master original')}}</option>
        <option v-for="a in audio" :key="a.id" :value="a.id">0–3s · {{sourceName(a.role,locale==='ro')}} #{{a.id}}</option>
      </select>
      <p v-if="!choice?.available">{{t('This exceeds the available credits or daily release budget.','Depășește soldul de credite sau bugetul zilnic al lansării.')}}</p>
      <template v-else>
        <label class="direction">
          {{t('Direction for Gemini · optional','Indicații pentru Gemini · opțional')}}
          <textarea v-model="direction" rows="2" maxlength="320" :placeholder="t('Start with a close-up and cut to the crowd on the beat.','Începe cu un prim-plan și treci pe ritm la public.')"/>
        </label>
        <label class="consent"><input type="checkbox" v-model="accepted"/>
          <span>{{distribution?t('Generate automatically on submission.','Generează automat la trimiterea lansării.'):''}}
          <template v-if="direction.trim()">{{t('Include my notes.','Includ indicațiile mele.')}} </template>
          {{selected==='video'
            ?t('Send the reduced artwork, two frames, energy and the full silent proxy (384 px, 2 fps) to Gemini.','Trimit la Gemini coperta redusă, două cadre, energia și tot videoclipul fără sunet (384 px, 2 fps).')
            :t('Send the reduced artwork, up to 16 stills and energy measurements to Gemini.','Trimit la Gemini coperta redusă, până la 16 miniaturi și valorile energiei audio.')}}</span>
        </label>
        <label v-if="choice.speech" class="consent"><input type="checkbox" v-model="transcribe"/>
          <span>{{t('Automatic captions · send the first 12s of the edit audio to Groq Whisper (+1 credit).','Subtitrări automate · trimit primele 12 s de audio din montaj la Groq Whisper (+1 credit).')}}</span>
        </label>
        <small v-else>{{t('Whisper unavailable or insufficient credits.','Whisper indisponibil sau credite insuficiente.')}}</small>
        <strong>{{choice.credits+Number(transcribe)}} {{t('credits · estimate','credite · estimare')}} {{(estimate/1000).toFixed(3)}} USD</strong>
      </template>
    </template>
  </fieldset>
</template>
<style scoped>
.pair-choice{display:grid;min-width:0;gap:12px;padding:18px;border:1px solid var(--border);border-radius:16px;background:var(--card,#fff);color:var(--foreground);font-size:13px;line-height:1.55}
legend{font-weight:850;letter-spacing:.04em;padding:0 6px}
p{margin:0}select{font:inherit;font-weight:750;background:var(--secondary);padding:10px;border-radius:9px;width:100%;min-width:0;color:inherit}
.clips{display:flex;flex-wrap:wrap;gap:6px;max-height:115px;overflow:auto}
label{display:flex;gap:8px;align-items:baseline;cursor:pointer}
.clips label{background:var(--background);border-radius:8px;padding:6px;font-size:12px}
input{flex:none;accent-color:var(--primary);width:15px;height:15px}
.direction{display:grid;font-weight:650}.direction textarea{width:100%;padding:10px 12px;color:var(--foreground);background:var(--background);border:1px solid var(--border);border-radius:10px;resize:vertical;font:inherit;font-weight:450}
.consent{align-items:flex-start}.consent input{margin-top:3px}
</style>
