<script setup lang="ts">
import {computed,ref,watch,onBeforeUnmount,nextTick} from 'vue';
import {Pause, Play, Volume2,VolumeX, SkipBack, ShieldCheck, Music2,Clapperboard, Captions, Image as ImageIcon} from '@lucide/vue';
import {frameAt,palettes} from '@/lib/jackpotEditor';
import {focusAt,boundaries,startAt,profiles,displayCaption,sampleLevels,shotAt,type Media,type StudioEdit,type Slot} from '@/lib/jackpotStudio';
import {tr} from '@/lib/i18n';
const props=defineProps<{edit:StudioEdit;assets:Media[];base:string;beats:number[];bins:number[];busy:string;title:string;compact?:boolean}>();
const variant=defineModel<'A'|'B'|'C'>('variant',{required:true});
const emit=defineEmits<{start:[];select:[Slot|'end'];caption:[number];audio:[];move:[number,number,boolean]}>();
const seq=computed(()=>props.edit.sequence);
const profile=computed(()=>profiles[seq.value.profile??'vertical']);
const canvas=computed(()=>seq.value.profile==='canvas');
const elapsed=ref(0),playing=ref(false),muted=ref(false),guides=ref('off');
const audio=ref<HTMLAudioElement>(),intro=ref<HTMLAudioElement>(),movie=ref<HTMLVideoElement>();
const issue=ref(''),waiting=ref(false);
const src=(id:number)=>props.base+'/assets/'+id+'/preview';
const times=computed(()=>boundaries(seq.value.cuts));
const columns=computed(()=>({gridTemplateColumns:times.value.slice(1).map((time,i)=>(time-times.value[i])+'fr').join(' ')}));
const slot=computed(()=>shotAt(elapsed.value,variant.value,seq.value.cuts));
const localTime=computed(()=>slot.value?elapsed.value-startAt(slot.value,seq.value.cuts):0);
const shot=computed(()=>canvas.value?undefined:seq.value.shots.find(s=>s.slot===slot.value));
const still=computed(()=>props.assets.find(a=>a.id===shot.value?.assetId&&['cover','mockup'].includes(a.role)));
const introRole=computed(()=>props.assets.find(a=>a.id===seq.value.intro?.assetId)?.role);
const artwork=computed(()=>still.value?.id??props.edit.cover);
const artRatio=ref(1);
function measure(event:Event){
 const img=event.currentTarget as HTMLImageElement;
 artRatio.value=img.naturalWidth/img.naturalHeight;
}
const motion=computed(()=>frameAt(elapsed.value,variant.value));
const loopScale=computed(()=>.8*(1+.055*(1-Math.cos(2*Math.PI*Math.min(179,Math.floor(elapsed.value*30))/179))));
const artStyle=computed(()=>{
 const [w,h]=profile.value.size;
 const layout=still.value?'inset':props.edit.layout;
 const size=still.value ? .8 : props.edit.zoom/100*(layout==='inset' ? .8 : 1);
 const ratio=layout==='fill'?w/h:artRatio.value;
 const width=Math.min(1,h*ratio/w)*size*100;
 return {width:width+'%',height:width*w/h/ratio+'%'};
});
const side=(value:number)=>value*100/Math.max(1,profile.value.size[0]/profile.value.size[1])+'cqw';
const movement=computed(()=>{
 const {x,y,tilt,rotation}=motion.value;
 return {
   artwork:'translate('+side(x)+','+side(y)+') rotate('+tilt+'rad)',
   vinyl:'translate('+side(-x)+','+side(-y)+') rotate('+rotation+'rad)',
 };
});
const caption=computed(()=>canvas.value?'':displayCaption(seq.value,elapsed.value*1000));
const proxy=ref(false);
watch(()=>shot.value?.assetId,()=>{proxy.value=false;issue.value=''});
const movieSrc=computed(()=>{
 const clip=shot.value;
 if(!clip)return '';
 return proxy.value?props.base+'/jackpot/frame?kind=clip&asset='+clip.assetId+'&ms='+clip.sourceInMs:src(clip.assetId);
});
function videoError(){
 if(proxy.value)return fail();
 proxy.value=true;
}
watch(()=>seq.value.placement,p=>{guides.value=p&&['Reels','Shorts','TikTok'].includes(p)?p:'off'},{immediate:true});
const offset=computed(()=>shot.value?shot.value.sourceInMs/1000+localTime.value:0);
const levels=computed(()=>sampleLevels(props.bins.slice(Math.floor(props.edit.cue*4),Math.floor(props.edit.cue*4)+60),114));
let raf=0;
function pause(){
  cancelAnimationFrame(raf);playing.value=false;
  for(const el of [audio.value,intro.value,movie.value]) el?.pause();
}
function fail(){pause();issue.value=tr('Preview unavailable. Check your media.','Previzualizare indisponibilă. Verifică sursele.','Revisa tus archivos.','Vérifiez vos fichiers.')}
function play(el:HTMLMediaElement){
  if(el.paused) el.play().catch(e=>{if(e.name!=='AbortError'&&el.isConnected&&playing.value)fail()});
}
function sync(el:HTMLMediaElement|undefined,time:number,force:boolean){
  if(!el)return;
  if(force||Math.abs(el.currentTime-time)>.15)el.currentTime=time;
  if(playing.value&&!waiting.value)play(el);else el.pause();
}
function layers(force=false){
  const voice=seq.value.intro,active=!canvas.value&&voice&&elapsed.value<3;
  if(audio.value)audio.value.volume=active?(introRole.value==='voice_note'?.18:0):1;
  if(active&&intro.value){intro.value.volume=voice.level/100;sync(intro.value,voice.sourceInMs/1000+elapsed.value,force)}
  else intro.value?.pause();
  if(shot.value)sync(movie.value,proxy.value?localTime.value:offset.value,force);
}
function seek(t:number){
  elapsed.value=Math.min(canvas.value?6:15,Math.max(0,t));
  if(audio.value)audio.value.currentTime=props.edit.cue+elapsed.value;
  if(elapsed.value>=15)pause();
  layers(true);
}
function tick(){
 if(!playing.value||!audio.value)return;
 elapsed.value=Math.max(0,audio.value.currentTime-props.edit.cue);
 if(canvas.value&&elapsed.value>=6)seek(0);
 if(elapsed.value>=15||audio.value.ended){pause();elapsed.value=15;return}
 layers();raf=requestAnimationFrame(tick);
}
function toggle(){
 if(playing.value)return pause();
 emit('start');
 if(!audio.value)return;
 issue.value='';playing.value=true;waiting.value=false;
 seek(elapsed.value>=14.99?0:elapsed.value);
 play(audio.value);tick();
}
let drag:{pointer:number;index:number;origin:number;start:number;width:number;moved:boolean}|undefined;
function beginCaption(event:PointerEvent,index:number){
 if(props.busy||event.button!==0||drag)return;
 const el=event.currentTarget as HTMLElement;
 const width=el.parentElement?.clientWidth;
 if(!width)return;
 pause();
 el.setPointerCapture(event.pointerId);
 drag={pointer:event.pointerId,index,origin:event.clientX,start:seq.value.captions[index].startMs,width,moved:false};
}
function shiftCaption(event:PointerEvent){
 if(!drag||drag.pointer!==event.pointerId||props.busy)return;
 const dx=event.clientX-drag.origin;
 if(!drag.moved&&Math.abs(dx)<4)return;
 drag.moved=true;
 const time=drag.start+15000*dx/drag.width;
 emit('move',drag.index,time,false);
}
function finishCaption(event:PointerEvent){
 if(!drag||drag.pointer!==event.pointerId)return;
 const {index,moved,start}=drag;
 drag=undefined;
 if(moved)emit('move',index,event.type==='pointercancel'?start:seq.value.captions[index].startMs,true);
}
function pick(index:number){
 pause();seek(times.value[index]);
 if(index===4)emit('select','end');else if(slot.value)emit('select',slot.value);
}
watch(canvas,()=>{pause();seek(0)});
watch(variant,()=>{issue.value='';nextTick(()=>layers(true))});
function chooseOpening(name:'A'|'B'|'C'){
 variant.value=name;
 seek(0);
}
watch([()=>props.edit.master,()=>props.edit.cue],()=>{pause();issue.value='';seek(0)});
watch([shot,()=>seq.value.intro],()=>nextTick(()=>layers(true)));
watch(()=>props.edit.master,()=>nextTick(()=>seek(0)));
watch(()=>props.edit.cover,()=>issue.value='');
watch(()=>seq.value.batch,b=>{if(!b&&variant.value==='C')variant.value='A'});
onBeforeUnmount(pause);
defineExpose({seek,pause,toggle,elapsed});
</script>

<template>
 <div class="monitor" :class="{compact}">
  <div class="stage">
    <div v-if="!compact" class="overlayTools">
      <strong v-if="canvas" class="safe">Spotify Canvas</strong><div v-else class="selector"><button v-for="name in (seq.batch?['A','B','C']:['A','B'])" :key="name" :aria-pressed="variant===name" :aria-label="'Preview '+name" @click="chooseOpening(name as 'A'|'B'|'C')">{{name}}</button></div>
      <label class="safe" v-if="profile.label==='9:16'"><ShieldCheck/><select v-model="guides" aria-label="Safe areas"><option value="off">{{tr('Guides','Ghidaje','Guías','Guides')}}</option><option>Reels</option><option>Shorts</option><option>TikTok</option></select></label>
    </div>
    <div class="screen" :class="seq.profile" :style="{'--ratio':profile.size[0]/profile.size[1],background:shot&&!still?'#000':palettes[edit.palette]}" @click="toggle">
      <img v-if="canvas&&edit.cover" :src="src(edit.cover)" :alt="title" @error="fail" :style="{objectFit:'contain',transform:'scale('+loopScale+')'}"/>
      <template v-else-if="artwork&&(!shot||still)">
        <img class="backdrop" :style="{opacity:edit.palette==='ink'?.42:.15}" :src="src(artwork)" alt="" @load="measure" @error="fail"/>
        <template v-if="motion.panels.length">
          <img v-for="(dy,i) in motion.panels" :key="i" class="print sleeve-strip" :src="src(artwork)" :alt="i?'':title"
            :style="{...artStyle,clipPath:'inset(0 '+((5-i)*100/6)+'% 0 '+(i*100/6)+'%)',transform:'translateY('+side(dy)+')'}"/>
        </template>
        <template v-else>
          <div class="record" :style="{width:side(.78),transform:movement.vinyl}">
            <img :src="src(artwork)" alt=""/>
          </div>
          <img class="print" :src="src(artwork)" :alt="title" :style="{...artStyle,transform:movement.artwork}"/>
        </template>
      </template>
      <video v-else-if="shot" ref="movie" :key="movieSrc" :src="movieSrc" muted playsinline :preload="compact?'metadata':'auto'" @loadedmetadata="layers(true)" @error="videoError" :style="{objectFit:shot.fit,objectPosition:focusAt(shot,localTime,profile.label==='9:16')+'% center'}"/>
      <div v-if="!edit.cover&&!shot" class="empty"><ImageIcon/>{{tr('Add artwork','Adaugă coperta','Añadir portada','Ajouter la pochette')}}</div>
      <div v-if="!canvas&&(variant==='C'||(variant==='B'&&shot))&&elapsed<3" :class="['border-frame',{framed:variant==='C',footage:!!shot}]"></div>
      <div v-if="caption" :key="seq.style==='words'?'words':caption" :class="['subtitle',seq.style]" :style="{top:elapsed>=12?'70%':{top:'20%',middle:'50%',bottom:'70%'}[seq.position]}">{{caption}}</div>
      <div v-if="!compact&&guides!=='off'" :class="['guide',guides]"><span>{{guides}} · ~</span></div>
      <div v-if="busy" class="shimmer"><Clapperboard/>{{busy}}</div>
    </div>
    <div class="source" v-if="!compact&&edit.cover">{{still?still.role+' #'+still.id:shot?'Video #'+shot.assetId+' · '+offset.toFixed(2)+'s':'Cover #'+edit.cover}}<br/>{{elapsed<3?'Hook '+variant:elapsed<12?'Shared':'Outro'}}</div>
    <p v-if="issue" role="alert">{{issue}}</p>
    <audio v-if="edit.master" :key="edit.master" ref="audio" :src="src(edit.master)" :muted="muted||canvas" :preload="compact?'none':'metadata'" @error="fail" @loadedmetadata="seek(elapsed)" @waiting="waiting=true" @playing="waiting=false"/>
    <audio v-if="!canvas&&seq.intro" :key="'i'+seq.intro.assetId" ref="intro" :src="src(seq.intro.assetId)" :muted="muted" :preload="compact?'none':'metadata'" @error="fail"/>
  </div>
  <div class="transport">
    <button v-if="!compact" title="Restart" aria-label="Restart" @click="seek(0)"><SkipBack/></button>
    <button class="play" :title="playing?'Pause':'Play'" :disabled="!edit.master" :aria-label="playing?'Pause':'Play'" @click="toggle"><Pause v-if="playing"/><Play v-else/></button>
    <button v-if="!canvas" :title="muted?'Unmute':'Mute'" :aria-label="muted?'Unmute':'Mute'" @click="muted=!muted"><VolumeX v-if="muted"/><Volume2 v-else/></button>
    <input v-if="compact" type="range" min="0" max="15" step=".01" :aria-label="tr('Position','Poziție','Posición','Position')" :value="elapsed" @input="seek(($event.target as HTMLInputElement).valueAsNumber)"/>
    <b v-if="compact">{{Math.floor(elapsed)}} / 15s</b>
    <b v-else>{{elapsed.toFixed(2)}} <span>/ {{canvas?'06.00':'15.00'}}</span></b>
    <small v-if="!compact">{{profile.label}} · 30 fps</small>
  </div>
  <input v-if="canvas" type="range" min="0" max="6" step=".01" aria-label="Canvas" :value="elapsed" @input="seek(($event.target as HTMLInputElement).valueAsNumber)"/>
  <div v-else-if="!compact" class="timeline">
    <div class="row"><Clapperboard/><div class="tracks">
      <i class="beat" v-for="ms in beats" :key="ms" :style="{left:ms/150+'%'}"></i><div class="scale" :style="columns"><span v-for="i in times.slice(0,5)" :key="i">{{+i.toFixed(2)}}s</span></div>
      <input type="range" min="0" max="15" step=".01" aria-label="Scrub timeline" :value="elapsed" @input="seek(($event.target as HTMLInputElement).valueAsNumber)"/>
      <div class="cuts" :style="columns"><button v-for="(label,i) in ['Hook '+variant,'01','02','03','Outro']" :key="i" :class="{pinned:seq.pins?.includes(shotAt(times[i],variant,seq.cuts)!),active:elapsed>=times[i]&&(elapsed<times[i+1]||i===4)}" @click="pick(i)"><span>{{label}}</span>
      <small>{{seq.shots.some(s=>s.slot===shotAt(times[i],variant,seq.cuts))?'#'+seq.shots.find(s=>s.slot===shotAt(times[i],variant,seq.cuts))?.assetId:i===4?'CTA':'Art'}}</small></button></div>
      <i class="head" :style="{left:elapsed/15*100+'%'}"></i>
    </div></div>
    <div class="row"><Captions/><div class="text-track"><button v-for="(cue,i) in seq.captions" :key="i" class="movable" :title="cue.text" @pointerdown="beginCaption($event,i)" @pointermove="shiftCaption" @pointerup="finishCaption" @pointercancel="finishCaption" @lostpointercapture="finishCaption" :style="{left:cue.startMs/150+'%',width:(cue.endMs-cue.startMs)/150+'%'}" @click="pause();seek(cue.startMs/1000);emit('caption',i)">{{cue.text}}</button><button v-if="seq.cta" style="left:80%;width:20%" @click="pick(4)">{{seq.cta}}</button></div></div>
    <div class="row"><Music2/><button class="wave" aria-label="Edit audio" @click="emit('audio')"><i v-for="(v,i) in levels" :key="i" :style="{height:Math.max(4,v)+'%'}"/><b>{{seq.intro?introRole+' → ':''}}Master · {{edit.cue.toFixed(2)}}s</b></button></div>
  </div>
 </div>
</template>
<style scoped>
.monitor{min-width:0;display:grid;grid-template-rows:minmax(260px,1fr) auto auto;container-type:inline-size}
.stage{display:grid;place-items:center;position:relative;background:radial-gradient(var(--input) .8px,transparent 1px) 0 0/14px 14px,var(--muted);container-type:size;isolation:isolate;overflow:hidden}
.screen{position:relative;overflow:hidden;height:min(calc(100cqh - 34px),calc(83cqw / var(--ratio)));aspect-ratio:var(--ratio);box-shadow:0 12px 30px #04092035,0 1px 5px #05092038;container-type:inline-size;cursor:pointer}
.screen.wide,.screen.square,.screen.feed{height:min(calc(100cqh - 72px),calc(88cqw / var(--ratio)));margin-top:32px}
.screen.wide .subtitle{font-size:3.1cqw}
.screen img,.screen video,.empty,.border-frame,.shimmer{width:100%;height:100%;position:absolute;inset:0;user-select:none;pointer-events:none}
.screen .backdrop{object-fit:cover;filter:blur(7cqw);transform:scale(1.15)}
.screen .print,.record{position:absolute;inset:0;margin:auto;max-width:none;max-height:none;object-fit:cover;pointer-events:none}
.screen .print{border:1px solid #fff3;box-shadow:0 1.6cqw 3cqw #0008}
.screen .sleeve-strip{box-shadow:none}
.record{aspect-ratio:1;border-radius:50%;border:1px solid #ffffff61;background:repeating-radial-gradient(#0001 0 .8%,#ffffff0d 1.2% 2.3%),conic-gradient(from 42deg,#0b0c11,#484950 6%,#0b0c11 12% 50%,#484950 56%,#0b0c11 62%);mask-image:radial-gradient(transparent 1.6%,black 1.8%)}
.screen .record img{width:33%;height:33%;margin:auto;object-fit:cover;border-radius:50%}
.empty,.shimmer{display:flex;flex-direction:column;justify-content:center;align-items:center;color:white;gap:12px;background:#142442;font-weight:650}
.shimmer{background:linear-gradient(112deg,#08152ed9 25%,#4a68aede 50%,#08152ed9 75%);background-size:300% 100%;animation:slide 2s infinite linear}
@keyframes slide{from{background-position:100%}to{background-position:0}}
.border-frame{border:1.48cqw solid #45dcc2;box-shadow:inset 0 0 0 .4cqw #101f3e}
.border-frame.footage{box-shadow:none}
.border-frame.framed{inset:5%;width:90%;height:90%;border:.5cqw solid #fffd;box-shadow:none}
.subtitle{position:absolute;translate:-50% -50%;width:max-content;max-width:79%;text-align:center;left:50%;font:700 5.4cqw/1.16 'DejaVu Sans',sans-serif;color:white;overflow-wrap:anywhere;-webkit-text-stroke:.75cqw #0a1018;paint-order:stroke fill;animation:fade .1s}
.subtitle.pulse{color:#d8f85b;font-size:5.95cqw;animation:pop .16s}
.subtitle.type{font:700 4.7cqw/1.2 'DejaVu Sans Mono',monospace;background:#0a1018;padding:1cqw}
@keyframes pop{from{scale:.84;opacity:.1}}
@keyframes fade{from{opacity:0}}
@media(prefers-reduced-motion:reduce){.screen *{animation:none!important}}
.guide{position:absolute;inset:12% 16% 21% 7%;border:1px dashed white;box-shadow:0 0 0 100cqw #07132550;pointer-events:none;color:white}
.guide.TikTok{inset:13% 18% 24% 6%}.guide.Shorts{inset:9% 17% 20% 5%}
.guide span{font-size:10px;background:#071325aa;padding:2px 6px}
.overlayTools{position:absolute;inset:14px 14px auto;display:flex;justify-content:space-between;pointer-events:none;z-index:1}
.selector,.safe{background:var(--card);border:1px solid var(--border);border-radius:10px;padding:3px;display:flex;gap:2px;box-shadow:0 2px 4px #07132509;align-items:center;pointer-events:auto}
.selector button{width:30px;height:29px;min-height:0;padding:0}
.safe{padding:0 7px}.safe select{font-size:11px;width:auto;background:var(--card);border:0;padding:3px;cursor:pointer}
.source{position:absolute;bottom:16px;left:14px;color:var(--muted-foreground);font-size:10px;line-height:1.65}
.stage p{position:absolute;bottom:4px;padding:6px;background:var(--card);border-radius:5px;font-size:11px}
.transport{display:flex;align-items:center;gap:4px;border-block:1px solid var(--border);padding:6px 12px}
.transport b{font-size:12px;font-variant-numeric:tabular-nums;margin-left:8px}.transport span,.transport small{color:var(--muted-foreground);font-weight:550}
.transport small{margin-left:auto;font-size:11px}
.transport .play{border-radius:50%;background:var(--primary);color:var(--primary-foreground);width:32px;height:32px}
.timeline{align-content:start;display:grid;gap:5px;padding:10px 18px 15px 14px;min-width:0;--accent-blue:color-mix(in srgb,#518ffe 17%,var(--card))}
.timeline .row{padding:0;margin:0;border:0;display:grid;grid-template-columns:16px minmax(0,1fr);align-items:center;gap:10px;color:var(--muted-foreground)}
.tracks,.text-track,.wave{position:relative;min-width:0}
.scale,.cuts{display:grid;grid-template-columns:repeat(5,minmax(0,1fr));gap:3px}
.scale{font:10px/20px monospace;background:repeating-linear-gradient(90deg,var(--input) 0 1px,transparent 1px 3.333%) left bottom /100% 4px no-repeat}
.beat{position:absolute;top:10px;bottom:0;background:#3878fb69;width:1px;pointer-events:none;z-index:1}
.scale span{padding-left:3px}
.tracks input{position:absolute;inset:0 0 auto;opacity:0;width:100%;height:21px;cursor:ew-resize}
.tracks:focus-within .scale{outline:1px solid var(--ring)}
.cuts button{background:var(--accent-blue);padding:4px 5px;font-size:11px;color:var(--foreground);border-radius:5px;flex-direction:column;gap:1px;line-height:1.4;overflow:hidden}
.cuts button:first-child{background:color-mix(in srgb,#9953fd 19%,var(--card))}
.cuts .pinned{border-bottom:3px solid var(--primary)}
.cuts .active{box-shadow:inset 0 0 0 1px var(--ring)}
.cuts small{font-weight:500;opacity:.8}
.head{position:absolute;width:2px;background:#f05465;top:15px;bottom:-67px;pointer-events:none;z-index:1}
.head:before{content:'';position:absolute;left:-4px;top:-3px;border:5px solid transparent;border-top:8px solid #f05465}
.movable{touch-action:pan-y;cursor:grab;user-select:none}
.movable:active{cursor:grabbing;box-shadow:inset 0 0 0 1px var(--ring)}
.text-track{height:23px;background:var(--muted);border-radius:5px}
.text-track button{position:absolute;background:color-mix(in srgb,#fbb323 27%,var(--card));border-radius:4px;font-size:10px;min-height:0;height:100%;display:block;padding:0 6px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;color:var(--foreground);border-right:1px solid var(--card)}
button.wave{gap:1px;height:34px;background:color-mix(in srgb,#14af98 20%,var(--card));color:var(--foreground);padding:0 4px;border-radius:4px}
.wave i{flex:1;background:#14af98;opacity:.6}
.wave b{position:absolute;left:5px;font-size:10px;background:color-mix(in srgb,var(--card) 86%,transparent);padding:2px 6px;border-radius:4px}
@container(max-width:515px){.overlayTools{inset:6px 7px auto}.screen{height:min(calc(100cqh - 62px),calc(87cqw / var(--ratio)));margin-top:37px}.source{display:none}.transport small,.cuts small{display:none}.cuts button{font-size:10px;white-space:nowrap}.timeline{padding-inline:9px}}
.monitor.compact{display:flex;flex-direction:column}
.compact .stage{height:254px;border-radius:8px 8px 0 0}
.compact .screen{height:min(100cqh,177.77cqw);margin:0;box-shadow:0 2px 12px #0f172a1a}
.compact .transport{padding:7px 12px;gap:8px;background:var(--card);border:0;border-bottom:1px solid var(--border)}
.compact .transport button{display:grid;place-items:center;cursor:pointer;width:35px;height:35px;flex:none}
.compact .transport input{width:0;min-width:0;flex:1;accent-color:var(--primary);cursor:pointer}
.compact .transport b{font-size:11px;min-width:44px;text-align:right;margin:0}
.compact .transport svg{width:17px;height:17px}
.compact .stage p{margin:6px;max-width:95%;color:var(--foreground)}
</style>
