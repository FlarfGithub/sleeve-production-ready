<script setup lang="ts">
import {computed,ref,watch} from 'vue';
import {locale} from '@/lib/i18n';
import {coverConsent,pairName,sourceName,type PairOption,type PairConsent} from '@/lib/jackpotPair';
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
const accepted=ref(false);
watch([()=>props.assets,()=>props.modes],()=>{
  const preferred='cover';
  selected.value=(options.value.find(m=>m.available&&m.mode===preferred)??options.value.find(m=>m.available)??options.value[0])?.mode??'';
  videos.value=clips.value.slice(0,4).map(a=>a.id);
  movie.value=films.value[0]?.id??0;
  intro.value=0;
  accepted.value=false;
},{immediate:true});
watch([selected,direction],()=>{accepted.value=false});
watch([videos,movie,intro,locale],()=>{accepted.value=false});
watch([choice,accepted,videos,movie,intro,locale,direction],()=>{
  const option=choice.value;
  if(option?.mode==='cover'){
    model.value=option.available && (!props.distribution || accepted.value)
      ? coverConsent(locale.value)
      : undefined;
    return;
  }
  model.value=accepted.value && option?.available ? {
    mode:option.mode,consent:true,language:locale.value,estimate:option.estimate,transcribe:false,
    ...(direction.value.trim()?{direction:direction.value.trim()}:{}),
    videos:option.mode==='video'?[movie.value]:videos.value,...(intro.value?{intro:intro.value}:{}),
  }:undefined;
},{immediate:true});
</script>

<template>
  <fieldset :disabled="disabled" class="pair-choice">
    <legend>Jackpot · A/B</legend>
    <p v-if="!modes.length">{{t('Preview options are unavailable.','Opțiunile de previzualizare sunt indisponibile.')}}</p>
    <template v-else>
      <select v-if="options.length>1" v-model="selected" aria-label="Jackpot">
        <option v-for="m in options" :value="m.mode" :key="m.mode">{{pairName(m.mode,locale==='ro')}} · {{m.credits}} {{t('credits','credite')}}</option>
      </select>
      <template v-if="selected==='cover'">
        <strong>{{t('Animated cover','Copertă animată')}} · 0 {{t('credits','credite')}}</strong>
        <p>A · {{t('Sliding panels','Benzi glisante')}} &nbsp; B · {{t('Spinning vinyl','Vinil în rotație')}}</p>
        <p>{{t('Local render · original track · no captions','Randare locală · piesa originală · fără subtitrări')}}</p>
        <label v-if="distribution" class="consent"><input type="checkbox" v-model="accepted"/>
          {{t('Generate A/B when I submit the release','Generează A/B la trimiterea lansării')}}
        </label>
      </template>
      <template v-else>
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
          <strong>{{choice.credits}} {{t('credits · estimate','credite · estimare')}} {{(choice.estimate/1000).toFixed(3)}} USD</strong>
        </template>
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
