<script setup lang="ts">
import {computed,ref,watch,onMounted,onBeforeUnmount,nextTick} from 'vue';
import {Sparkles, Film, Type, AudioLines, SlidersHorizontal, History, Undo2,Redo2,Maximize,Minimize,Save,Clapperboard,ArrowUp,Plus,Trash2,Check,LockKeyhole,LockKeyholeOpen,ArrowUpRight,LoaderCircle, WandSparkles,Scissors,Mic,Layers3, ChevronDown, ChevronUp} from '@lucide/vue';
import {request} from '@/lib/session';
import {tr,locale} from '@/lib/i18n';
import {createEditor, cueLimit, layouts,palettes} from '@/lib/jackpotEditor';
import {defaultSequence,proposalEdit,captionError,withShot,slotTimes,slots,asEdit,asDraft,sampleLevels,type StudioEdit,type StudioDraft,type Scope,type Media,type Sequence,type Shot,type Slot,type Plan,type Evidence,type RenderProject} from '@/lib/jackpotStudio';
import {groupCaptionWords,type CaptionCue} from '@/lib/captions';
import JackpotMonitor from '@/components/JackpotMonitor.vue';
import JackpotExports from '@/components/JackpotExports.vue';

const props=defineProps<{releaseId:number;title:string;masterId:number|null;coverId:number|null;assets:Media[];projects:RenderProject[];disabled:boolean;rendering:boolean;refresh:()=>Promise<void>}>();
const base='/api/v1/releases/'+props.releaseId;
const api=base+'/jackpot';
const t=(en:string,ro:string)=>locale.value==='ro'?ro:en;
type Options = {approved:{master:number;cover:number;revision:number}|null;planner:boolean;speech:boolean};
type Revision = {version:number;parent:number|null;draft:StudioDraft};
type Saved = {draft:StudioDraft|null;version:number;history:Revision[]};
const sources=ref<Options>(),saved=ref<Saved>(),parent=ref<number>();
const seed:StudioEdit={master:props.masterId??0,cover:props.coverId??0,cue:0,layout:'inset',zoom:100,palette:'ink',sequence:{...defaultSequence(),cta:t('Listen now','Ascultă acum')}};
const editor=createEditor<StudioEdit>(seed);
const edit=computed<StudioEdit>(()=>editor.value),seq=computed<Sequence>(()=>edit.value.sequence);
const monitor=ref<InstanceType<typeof JackpotMonitor>>();
const expanded=ref(false),variant=ref<'A'|'B'|'C'>('A'),slot=ref<Slot>('b');
const busy=ref(''),error=ref(''),notice=ref(''),searching=ref(false);
const draftUrl=api+'/draft?studio=1';
const tab=ref<'create'|'media'|'text'|'audio'|'style'|'versions'>('create');
const tabs=computed(()=>({
 create:[Sparkles,tr('Create','Creează','Crear','Créer')],media:[Film,'Media'],text:[Type,tr('Text','Text','Texto','Texte')],audio:[AudioLines,'Audio'],style:[SlidersHorizontal,tr('Style','Stil','Estilo','Style')],versions:[History,tr('History','Istoric','Historial','Historique')]
} as const));
const pane=ref<HTMLDivElement>();
watch(tab,()=>{if(pane.value)pane.value.scrollTop=0});
const evidence=ref<Evidence>(),analysisError=ref(false),clipId=ref(0);
const masters=computed(()=>props.assets.filter(a=>['master','mastered'].includes(a.role)&&(a.duration_ms??0)>=15000));
const covers=computed(()=>props.assets.filter(a=>a.role==='cover'));
const videos=computed(()=>props.assets.filter(a=>['phone_clip','music_video','bts'].includes(a.role)));
const recordings=computed(()=>props.assets.filter(a=>['voice_note','early_demo'].includes(a.role)));
const media=(id:number)=>props.assets.find(a=>a.id===id);
const seconds=(id:number)=>(media(id)?.duration_ms??0)/1000;
const maxCue=computed(()=>cueLimit(seconds(edit.value.master)));
const shot=computed(()=>seq.value.shots.find(s=>s.slot===slot.value));
const intro=computed(()=>seq.value.intro);
const ready=computed(()=>!!edit.value.master&&!!edit.value.cover&&masters.value.some(a=>a.id===edit.value.master)&&covers.value.some(a=>a.id===edit.value.cover));
const invalid=computed(()=>captionError(seq.value.captions)||seq.value.captions.length>16||/[{}\\\r\n]/.test(seq.value.cta??'')||edit.value.cue>maxCue.value||
 [...seq.value.shots,...(intro.value?[intro.value]:[])].some(s=>s.sourceInMs+3000>seconds(s.assetId)*1000+.01));
const draft=computed(()=>asDraft(edit.value,variant.value==='B'?'B':'A'));
const baseline=ref(JSON.stringify(edit.value));
const isDirty=()=>baseline.value!==JSON.stringify(edit.value);
defineExpose({isDirty});
const activeProject=ref<number>();
const working=computed(()=>props.projects.find(p=>p.variants.some(v=>['running','queued'].includes(v.status))));
const lifetime=new AbortController();
const transcript=ref<{assetId:number;sourceInMs:number;words:CaptionCue[]}>();
const approval=computed(()=>sources.value?.approved);
const slotLabel=(key:Slot)=>({a:'Hook A',b:'Hook B',one:'03 – 06s',two:'06 – 09s',three:'09 – 12s'})[key];
const selectNumber=(event:Event)=>Number((event.target as HTMLInputElement).value);
const field=(event:Event)=>(event.target as HTMLInputElement).value;
const ms=(event:Event,max=15)=>Math.max(0,Math.round(Math.min(max,selectNumber(event))*1000));
function change(patch:Partial<StudioEdit>,commit=true){
 editor.update(patch);if(commit)editor.commit();notice.value='';error.value='';
}
function sequence(patch:Partial<Sequence>,commit=true){change({sequence:{...seq.value,...patch}},commit)}
function setSources(master:number,cover:number,revision?:number){
 change({master,cover,cue:0,sequence:{...seq.value,revision}});
}
function initialSources(){
 if(saved.value?.draft||isDirty())return;
 const approved=approval.value;
 editor.reset({...edit.value,master:approved?.master??props.masterId??0,cover:approved?.cover??props.coverId??0,sequence:{...seq.value,revision:approved?.revision}});
 baseline.value=JSON.stringify(edit.value);
}
watch([()=>props.masterId,()=>props.coverId],initialSources);
async function loadDraft(){
 const data=await request<Saved>(draftUrl,'GET',undefined,lifetime.signal);
 saved.value=data;parent.value=data.version||undefined;
 if(data.draft){editor.reset(asEdit(data.draft));variant.value=data.draft.variant;baseline.value=JSON.stringify(edit.value)}
 else initialSources();
}
onMounted(async()=>{
 busy.value=t('Opening…','Deschidere…');
 const [settings,doc]=await Promise.allSettled([request<Options>(api+'/sources','GET',undefined,lifetime.signal),loadDraft()]);
 if(settings.status==='fulfilled'){sources.value=settings.value;initialSources()}
 else error.value=t('Approved sources unavailable. Check your release.','Verifică sursele aprobate ale lansării.');
 if(doc.status==='rejected')error.value=t('Draft unavailable. Recheck the selected source files.','Schiță indisponibilă. Verifică sursele.');
 busy.value='';
 if(location.hash==='#release-jackpot')await nextTick(()=>document.getElementById('release-jackpot')?.scrollIntoView());
});
onBeforeUnmount(()=>{lifetime.abort();document.body.classList.remove('editing-jackpot')});
watch(expanded,v=>document.body.classList.toggle('editing-jackpot',v));
const refreshSignal=ref(0);
watch([()=>edit.value.master,clipId,refreshSignal],([master,video],_,cleanup)=>{
 evidence.value=undefined;analysisError.value=false;searching.value=false;
 if(!master)return;
 const ctrl=new AbortController();
 searching.value=true;
 const timer=setTimeout(async()=>{
 try{
 const result=await request<Evidence>(api+'/evidence?master='+master+(video?'&video='+video:''),'GET',undefined,ctrl.signal);
 if(!ctrl.signal.aborted)evidence.value=result;
 }catch{if(!ctrl.signal.aborted)analysisError.value=true}
 finally{if(!ctrl.signal.aborted)searching.value=false}
 },280);
 cleanup(()=>{clearTimeout(timer);ctrl.abort()});
},{immediate:true});
async function run(label:string,work:()=>Promise<void>){
 if(busy.value||props.disabled)return;
 monitor.value?.pause();busy.value=label;notice.value=error.value='';
 try{await work()}catch(e){error.value=e instanceof Error?e.message:'Request failed.'}finally{busy.value=''}
}
function save(){
 if(!saved.value)return;
 return run(t('Saving…','Salvare…'),async()=>{
 const data=await request<Saved>(draftUrl,'PUT',{...draft.value,version:saved.value!.version,parent:parent.value},lifetime.signal);
 saved.value=data;parent.value=data.version;baseline.value=JSON.stringify(edit.value);
 notice.value=t('Draft saved','Schiță salvată')+' · v'+data.version;
 });
}
function fork(data:Omit<StudioDraft,'variant'>,version?:number){
 change(asEdit(data));parent.value=version??saved.value?.version;variant.value='A';monitor.value?.seek(0);tab.value='media';
}
function render(localBatch=false){
 if(props.rendering||(!localBatch&&(!ready.value||invalid.value)))return;
 return run(t('Preparing export…','Pregătesc exportul…'),async()=>{
 const body=localBatch?{mode:'automatic'}:draft.value;
 const result=await request<{project_id:number}>(api,'POST',{recipe_type:'moving_sleeve',...body},lifetime.signal);
 activeProject.value=result.project_id;await props.refresh();
 notice.value=t('Export','Export')+' #'+result.project_id;
 });
}
function selectSlot(key:Slot|'end'){
 if(key==='end'){tab.value='text';return}
 slot.value=key;tab.value='media';
 if(key==='a'||key==='b')variant.value=key==='a'?'A':'B';
 nextTick(()=>monitor.value?.seek(slotTimes[key]));
 if(shot.value)clipId.value=shot.value.assetId;
}
function assign(id:number){
 if(id)clipId.value=id;
 sequence({shots:withShot(seq.value,slot.value,id)});
 selectSlot(slot.value);
}
function patchShot(patch:Partial<Shot>,commit=true){
 sequence({shots:seq.value.shots.map(s=>s.slot===slot.value?{...s,...patch}:s)},commit);
}
function updateIntro(id:number){
 sequence({intro:id?{assetId:id,sourceInMs:0,level:85}:undefined});monitor.value?.seek(0)
}
function setCue(value:number,commit=true){change({cue:Math.max(0,Math.min(maxCue.value,Math.round(value*1000)/1000))},commit)}
const currentCaption=ref(0);
function focusCaption(index:number){tab.value='text';currentCaption.value=index;monitor.value?.seek(seq.value.captions[index]?.startMs/1000||0)}
function caption(index:number,patch:Partial<CaptionCue>,commit=true){
 sequence({captions:seq.value.captions.map((c,i)=>i===index?{...c,...patch}:c)},commit);
}
function addCaption(text=''){
 const rows=seq.value.captions;
 const startMs=rows.at(-1)?.endMs??0;
 if(startMs>11800||rows.length>=16)return;
 sequence({captions:[...rows,{startMs,endMs:Math.min(startMs+2500,12000),text}]});
 focusCaption(rows.length);
}
function transcribe(){
 const clip=intro.value;if(!clip)return;
 run(t('Transcribing…','Transcriere…'),async()=>{
 const {words}=await request<{words:CaptionCue[]}>(api+'/speech','POST',{assetId:clip.assetId,sourceInMs:clip.sourceInMs},lifetime.signal);
 transcript.value={...clip,words};
 });
}
const spoken=computed(()=>transcript.value&&intro.value?.assetId===transcript.value.assetId&&intro.value?.sourceInMs===transcript.value.sourceInMs?groupCaptionWords(transcript.value.words):[]);
function useTranscript(){
 const lines=spoken.value.map(c=>({...c,endMs:Math.max(c.endMs,c.startMs+200)}));
 const captions=[...lines,...seq.value.captions.filter(c=>c.startMs>=3000)];
 if(captions.length>16)return;
 sequence({captions});focusCaption(0)
}
const mode=ref<'auto'|'chat'>('auto');
const prompt=ref(''),scope=ref<Scope>('all'),locked=ref(false);
const proposal=ref<{plan:Plan;scope:Scope;clip:number}>();
watch([prompt,scope,clipId,mode,edit],()=>{proposal.value=undefined});
function plan(){
 const target=mode.value==='auto'?'all':scope.value;
 const {master,layout,palette}=edit.value,video=clipId.value;
 run(t('Directing…','Aleg montajul…'),async()=>{
 const result=await request<Plan>(api+'/plan','POST',{master,video:video||undefined,brief:mode.value==='auto'?'':prompt.value,scope:target,current:{layout,palette,style:seq.value.style}},lifetime.signal);
 proposal.value={plan:result,scope:target,clip:video};
 });
}
function acceptPlan(){
 if(!proposal.value)return;
 const {plan,scope,clip}=proposal.value;
 const result=proposalEdit(edit.value,plan,scope,clip);
 if(locked.value)result.sequence.shots=seq.value.shots;
 if(mode.value==='auto')result.sequence.batch=true;
 change(result);
 variant.value=scope==='opening'||scope==='all'?'B':variant.value;
 nextTick(()=>monitor.value?.seek(scope==='ending'?12:0));
 proposal.value=undefined;
}
const templates=computed(()=>[
 {name:'Moving sleeve',icon:Layers3,detail:t('Intact cover · gentle push','Copertă întreagă · zoom lent'),kind:'cover'},
 {name:'Lyric reveal',icon:Type,detail:t('Timed lines · pulse','Versuri sincronizate'),kind:'lyrics'},
 {name:'Music Story',icon:AudioLines,detail:t('Peak energy · 15s','Energie ridicată · 15s'),kind:'story'},
 {name:'Behind the line',icon:Mic,detail:t('Voice note · ducking','Voce peste piesă'),kind:'voice_note'},
 {name:'Demo to final',icon:Scissors,detail:t('Match two recordings','Aliniază înregistrările'),kind:'early_demo'},
 {name:'Phone / BTS',icon:Film,detail:t('Three shots · one body','Trei cadre comune'),kind:'montage'},
 {name:'Music video A/B',icon:Clapperboard,detail:t('Mark the sync point','Marchează sincronizarea'),kind:'video'},
 {name:'Commentary',icon:Mic,detail:t('Music video + voice','Videoclip și voce'),kind:'commentary'},
]);
function preset(kind:string){
 const next={...edit.value,sequence:{...defaultSequence(),revision:seq.value.revision,cta:seq.value.cta,captions:seq.value.captions}};
 const s=next.sequence;
 let tool:typeof tab.value='style';
 const voice=recordings.value.find(a=>a.role===(kind==='early_demo'?'early_demo':'voice_note'));
 if(['voice_note','early_demo','commentary'].includes(kind)){
 if(!voice){error.value=t('Add the original recording in Studio first.','Încarcă înregistrarea originală în Studio.');return}
 s.intro={assetId:voice.id,sourceInMs:0,level:90};tool='audio';
 }
 if(kind==='video'||kind==='commentary'){
 const film=videos.value.find(a=>a.role==='music_video'&&seconds(a.id)>=12);
 if(!film){error.value=t('Add a music video of at least 12 seconds.','Încarcă un videoclip de minimum 12 secunde.');return}
 for(const [i,key] of slots.entries())s.shots=withShot(s,key,film.id,[0,7000,3000,6000,9000][i]);
 clipId.value=film.id;tool='media';
 }
 if(kind==='montage'){
 const bts=videos.value.filter(a=>a.role!=='music_video');
 if(!bts.length){error.value=t('Add a phone or BTS clip in Studio.','Încarcă un clip de telefon sau BTS.');return}
 for(const [i,key] of slots.slice(2).entries()){
 const a=bts[i%bts.length];s.shots=withShot(s,key,a.id,Math.min(Math.floor(i/bts.length)*3000,(a.duration_ms??3000)-3000));
 }
 slot.value='one';clipId.value=bts[0].id;tool='media'
 }
 if(kind==='cover'){next.layout='inset';next.zoom=100;next.palette='ink'}
 if(kind==='lyrics'){s.style='pulse';s.position='middle';next.palette='ink';tool='text'}
 if(kind==='story'){next.cue=(evidence.value?.cues[0]?.ms??0)/1000;next.layout='fit';next.palette='rose';s.style='type';tool='audio'}
 if(locked.value)s.shots=seq.value.shots;
 change(next);tab.value=tool;variant.value='A';monitor.value?.seek(0);
 if(kind==='lyrics'&&!s.captions.length)addCaption();
}
function shortcut(e:KeyboardEvent){
 if(e.key==='Escape')expanded.value=false;
 if((e.target as HTMLElement).matches('input,textarea,select')||busy.value)return;
 if((e.ctrlKey||e.metaKey)&&e.key.toLowerCase()==='z'){e.preventDefault();e.shiftKey?editor.redo():editor.undo()}
 else if(e.code==='Space'&&!(e.target as HTMLElement).closest('button')){e.preventDefault();monitor.value?.toggle()}
}
const wave=computed(()=>sampleLevels(evidence.value?.bins??[],85));
const showMore=ref(false);
</script>
<template>
 <section class="jackpot" :class="{expanded}" @keydown="shortcut" aria-label="Jackpot studio">
  <div class="topbar">
   <div class="identity"><Clapperboard/><strong>Jackpot</strong><small>{{title}}</small></div>
   <div class="tools">
    <button aria-label="Undo" :disabled="!editor.canUndo||!!busy" @click="editor.undo"><Undo2/></button>
    <button aria-label="Redo" :disabled="!editor.canRedo||!!busy" @click="editor.redo"><Redo2/></button>
    <button :aria-label="expanded?'Exit full screen':'Full screen'" @click="expanded=!expanded"><Minimize v-if="expanded"/><Maximize v-else/></button>
   </div>
   <button class="outline" :disabled="!!busy||disabled||!ready||invalid||!saved" @click="save" aria-label="Save draft"><Save/>{{tr('Save','Salvează','Guardar','Enregistrer')}}<span v-if="isDirty()">•</span></button>
   <button class="primary" :disabled="!!busy||disabled||rendering||!ready||invalid" @click="render()"><LoaderCircle v-if="rendering" class="spin"/><ArrowUpRight v-else/>{{rendering?t('Rendering','Randare'):t('Export','Exportă')}} {{seq.batch?'A/B/C':'A/B'}}</button>
  </div>
  <div v-if="error||notice||!ready||invalid||working" class="notice" :role="error?'alert':'status'">
   <template v-if="error">{{error}}</template>
   <template v-else-if="working"><LoaderCircle class="spin"/>#{{working.project_id}} <span v-for="v in working.variants" :key="v.job_id">{{v.variant_id}} · {{v.progress_percent}}%</span></template>
   <template v-else-if="!ready">{{t('Add a 15s master and a cover to start.','Adaugă un master de minimum 15 s și o copertă.')}}</template>
   <template v-else-if="invalid">{{t('Check your media ranges and captions. Lines need text and at least 0.2s without overlap.','Verifică intervalele și subtitrările. Fiecare rând trebuie să aibă text și minimum 0,2 s fără suprapunere.')}}</template>
   <template v-else><Check/>{{notice}}</template>
   <a v-if="!ready||error" href="#release-media" @click="expanded=false">Studio ↗</a>
  </div>
  <div class="bench">
    <nav aria-label="Jackpot tools">
     <button v-for="([icon,label],key) in tabs" :key="key" :aria-pressed="tab===key" @click="tab=key"><component :is="icon"/>{{label}}</button>
    </nav>
    <div class="drawer" ref="pane">
     <fieldset :disabled="!!busy||disabled" @change="editor.commit()">
      <template v-if="tab==='create'">
       <strong><Sparkles/>Create with Sleeve</strong>
       <div class="seg"><button v-for="m in ['auto','chat'] as const" :key="m" :aria-pressed="mode===m" @click="mode=m">{{m==='auto'?t('Automatic','Automat'):'Chat'}}</button></div>
       <small v-if="seq.revision">{{t('Approved sources','Surse aprobate')}} · v{{seq.revision}}</small>
       <small v-else>{{t('Private preview · current master and artwork','Preview privat · masterul și coperta selectate')}}</small>
       <label v-if="videos.length">{{t('Footage for B','Filmarea pentru B')}}<select v-model="clipId"><option :value="0">{{t('Cover only','Doar coperta')}}</option><option v-for="a in videos" :key="a.id" :value="a.id">{{a.role}} #{{a.id}}</option></select></label>
       <template v-if="mode==='chat'">
        <label>{{t('Change','Modifică')}}<select v-model="scope"><option value="all">{{t('Full direction','Întregul montaj')}}</option><option value="opening">Hook B</option><option value="music">{{t('Music cue','Fragmentul audio')}}</option><option value="style">{{t('Visual style','Stilul vizual')}}</option><option value="ending">{{t('Only the ending','Doar finalul')}}</option></select></label>
        <textarea v-model="prompt" rows="4" maxlength="800" aria-label="Creative brief" :placeholder="t('A quiet blue intro, cut to the most energetic passage…','Un intro albastru, apoi pasajul cu mai multă energie…')" @keydown.ctrl.enter.prevent="sources?.planner&&prompt.trim()&&ready&&plan()"/>
       </template>
       <template v-if="sources?.planner">
        <button class="primary" :disabled="!ready||mode==='chat'&&!prompt.trim()" @click="plan"><WandSparkles/>{{mode==='auto'?t('Plan three cuts','Propune trei variante'):t('Suggest edits','Propune editări')}}<ArrowUp/></button>
        <small>Gemini · {{t('Brief, timing and energy only. Charges may apply.','Doar brief, intervale și energia audio. Pot exista costuri.')}}</small>
       </template>
       <small v-else>{{t('AI unavailable. Local editing and rendering still work.','AI indisponibil. Editarea și randarea locală funcționează.')}}</small>
       <div v-if="proposal" class="proposal">
        <b>{{t('Suggested changes','Propunere')}}</b><p>{{proposal.plan.reason}}</p>
        <span v-if="['all','music'].includes(proposal.scope)">Audio · {{proposal.plan.cue/1000}}s</span>
        <span v-if="['all','opening'].includes(proposal.scope)">B · {{locked?'Locked':proposal.plan.shot===null?'Artwork':'#'+proposal.clip+' · '+proposal.plan.shot/1000+'s'}}</span>
        <span v-if="['all','style'].includes(proposal.scope)">{{proposal.plan.layout}} · {{proposal.plan.palette}} · {{proposal.plan.style}} · {{proposal.plan.position}}</span>
        <span v-if="['all','ending'].includes(proposal.scope)">CTA · {{proposal.plan.cta||'—'}}</span>
        <button class="primary" @click="acceptPlan"><Check/>{{t('Apply to timeline','Aplică pe timeline')}}</button>
       </div>
       <template v-if="mode==='auto'">
        <button class="outline" :disabled="rendering||(!approval&&!ready)" @click="render(true)"><Clapperboard/>{{t('Quick local export × 3','Export local rapid × 3')}}</button>
        <small>{{approval?t('Uses approved package','Folosește pachetul aprobat')+' v'+approval.revision:t('Uses the latest eligible release files.','Folosește ultimele fișiere eligibile.')}} {{t('Ignores timeline edits.','Ignoră editările de pe timeline.')}}</small>
       </template>
       <hr/>
       <div class="line"><strong>{{t('Templates','Șabloane')}}</strong><small>08</small></div>
       <div class="recipes"><button v-for="item in templates.slice(0,showMore?8:4)" :key="item.kind" @click="preset(item.kind)" class="recipe outline">
         <span :class="['swatch',item.kind]"><img v-if="edit.cover" :src="base+'/assets/'+edit.cover+'/preview'" alt=""/><component :is="item.icon"/></span>
         <span>{{item.name}}<small>{{item.detail}}</small></span>
       </button></div>
       <button @click="showMore=!showMore">{{showMore?t('Show less','Mai puține'):t('All templates','Toate șabloanele')}}<ChevronUp v-if="showMore"/><ChevronDown v-else/></button>
      </template>
      <template v-else-if="tab==='media'">
       <div class="line"><strong><Film/>{{t('Sources','Surse')}}</strong><a href="#release-media" @click="expanded=false">+ Media</a></div>
       <button v-if="approval" class="outline" :aria-pressed="!!seq.revision" @click="setSources(approval.master,approval.cover,approval.revision)">{{t('Approved package','Pachet aprobat')}} · v{{approval.revision}}</button>
       <label>Master<select :value="edit.master" @change="setSources(selectNumber($event),edit.cover)"><option v-for="a in masters" :key="a.id" :value="a.id">#{{a.id}} · {{a.role}} · {{seconds(a.id).toFixed(1)}}s</option></select></label>
       <label>{{t('Artwork','Copertă')}}<select :value="edit.cover" @change="setSources(edit.master,selectNumber($event))"><option v-for="a in covers" :key="a.id" :value="a.id">{{t('Cover','Copertă')}} #{{a.id}}</option></select></label>
       <hr/>
       <div class="line"><strong>{{t('Footage','Filmări')}}</strong><button :aria-pressed="locked" aria-label="Lock shots" @click="locked=!locked"><LockKeyhole v-if="locked"/><LockKeyholeOpen v-else/>{{locked?t('Locked','Blocat'):t('Lock','Blochează')}}</button></div>
       <div class="slots">
        <button v-for="key in slots" :key="key" :aria-pressed="slot===key" @click="selectSlot(key)">{{slotLabel(key)}}<small>{{seq.shots.find(s=>s.slot===key)?.assetId?'#'+seq.shots.find(s=>s.slot===key)?.assetId:'Art'}}</small></button>
       </div>
       <label>{{slotLabel(slot)}}<select :value="shot?.assetId??0" :disabled="locked" @change="assign(selectNumber($event))"><option :value="0">{{t('Animated artwork','Copertă animată')}}</option><option v-for="a in videos" :key="a.id" :value="a.id">#{{a.id}} · {{a.role}} · {{seconds(a.id)}}s</option></select></label>
       <template v-if="shot">
        <label>{{t('Source in','Start în sursă')}} (s)<input type="number" step=".01" min="0" :max="seconds(shot.assetId)-3" :value="shot.sourceInMs/1000" :disabled="locked" @change="patchShot({sourceInMs:ms($event,seconds(shot.assetId)-3)})"/></label>
        <div v-if="clipId===shot.assetId&&evidence?.shots.length" class="chips"><button v-for="point in evidence.shots" :key="point" class="outline" :disabled="locked" @click="patchShot({sourceInMs:point})">{{point/1000}}s</button></div>
        <div class="seg"><button v-for="fit in ['contain','cover'] as const" :key="fit" :aria-pressed="shot.fit===fit" :disabled="locked" @click="patchShot({fit})">{{fit}}</button></div>
        <label v-if="shot.fit==='cover'">{{t('Focal point','Focalizare')}} · {{shot.focus}}%<input type="range" min="0" max="100" :disabled="locked" :value="shot.focus" @input="patchShot({focus:selectNumber($event)},false)"/></label>
        <small>{{t('Original clip muted. Line up the video with the master before exporting.','Sunetul filmării este oprit. Aliniază scena cu masterul înainte de export.')}}</small>
       </template>
       <small v-else>{{t('Choose a clip for each 3s cut. Shots after the hook are shared.','Alege un clip pentru fiecare interval de 3 s. Cadrele după intro sunt comune.')}}</small>
       <small v-if="searching">{{t('Detecting cuts…','Detectez cadre…')}}</small>
      </template>
      <template v-else-if="tab==='text'">
       <strong><Type/>{{t('Captions','Subtitrări')}}</strong>
       <div class="seg"><button v-for="style in ['clean','pulse','type'] as const" :key="style" :aria-pressed="seq.style===style" @click="sequence({style})">{{style}}</button></div>
       <label>{{t('Position','Poziție')}}<select :value="seq.position" @change="sequence({position:field($event) as Sequence['position']})"><option>top</option><option>middle</option><option>bottom</option></select></label>
       <div v-for="(c,i) in seq.captions" :key="i" :class="['cue',{current:currentCaption===i}]">
        <div class="line"><button @click="focusCaption(i)">{{c.startMs/1000}} – {{c.endMs/1000}}s</button><button aria-label="Delete caption" @click="sequence({captions:seq.captions.filter((_,idx)=>i!==idx)})"><Trash2/></button></div>
        <input :value="c.text" maxlength="42" :aria-label="'Caption '+(i+1)" :placeholder="t('Approved lyrics or text','Versuri sau text aprobat')" @focus="focusCaption(i)" @input="caption(i,{text:field($event)},false)"/>
        <div v-if="currentCaption===i" class="times"><label>In (s)<input type="number" min="0" max="11.8" step=".05" :value="c.startMs/1000" @change="caption(i,{startMs:ms($event,11.8)});focusCaption(i)"/></label><label>Out (s)<input type="number" min=".2" max="12" step=".05" :value="c.endMs/1000" @change="caption(i,{endMs:ms($event,12)})"/></label></div>
       </div>
       <button class="outline" :disabled="(seq.captions.at(-1)?.endMs??0)>11800||seq.captions.length>=16" @click="addCaption()"><Plus/>{{t('Add caption','Adaugă subtitrare')}}</button>
       <button v-if="!seq.captions.length" @click="addCaption(title.slice(0,42))">{{t('Use release title','Folosește titlul lansării')}}</button>
       <hr/>
       <label>{{t('End card','Card final')}} · 12 – 15s<input maxlength="30" :value="seq.cta??''" @focus="monitor?.seek(12.5)" @input="sequence({cta:field($event)},false)"/></label>
       <small>{{t('Text is burned into the MP4. SRT and VTT are included with the export.','Textul apare în MP4. Exportul include fișiere SRT și VTT.')}}</small>
      </template>
      <template v-else-if="tab==='audio'">
       <strong><AudioLines/>{{t('Music cue','Fragment muzical')}}</strong>
       <small>Master #{{edit.master}} · {{edit.cue.toFixed(2)}} – {{(edit.cue+15).toFixed(2)}}s</small>
       <div class="waveform" v-if="wave.length"><i v-for="(v,i) in wave" :key="i" :style="{height:Math.max(v,3)+'%'}"/><div :style="{left:100*edit.cue/seconds(edit.master)+'%',width:1500/seconds(edit.master)+'%'}"/><input type="range" min="0" :max="maxCue" step=".01" :value="edit.cue" aria-label="Master waveform" @input="setCue(selectNumber($event),false)"/></div>
       <label>{{t('Start time','Start')}} (s)<input type="number" min="0" :max="maxCue" step=".01" :value="edit.cue" @change="setCue(selectNumber($event))"/></label>
       <small v-if="searching">{{t('Measuring energy…','Măsor energia…')}}</small>
       <button v-if="analysisError" @click="refreshSignal++">{{t('Retry analysis','Reîncearcă analiza')}}</button>
       <template v-if="evidence"><small>{{t('Suggested by measured energy','Sugestii după energia măsurată')}}</small><div class="chips"><button v-for="c in evidence.cues" :key="c.ms" :aria-pressed="edit.cue===c.ms/1000" class="outline" @click="setCue(c.ms/1000)">{{c.ms/1000}}s</button></div></template>
       <hr/>
       <strong><Mic/>{{t('Opening mix','Mix de intro')}} · 0 – 3s</strong>
       <label>{{t('Recording','Înregistrare')}}<select :value="intro?.assetId??0" @change="updateIntro(selectNumber($event))"><option :value="0">{{t('Master only','Doar master')}}</option><option v-for="a in recordings" :key="a.id" :value="a.id">{{a.role}} #{{a.id}}</option></select></label>
       <template v-if="intro">
        <label>{{t('Recording start','Start înregistrare')}} (s)<input type="number" min="0" :max="seconds(intro.assetId)-3" step=".01" :value="intro.sourceInMs/1000" @change="sequence({intro:{...intro,sourceInMs:ms($event,seconds(intro.assetId)-3)}});monitor?.seek(0)"/></label>
        <label>{{t('Level','Volum')}} · {{intro.level}}%<input type="range" min="10" max="100" :value="intro.level" @input="sequence({intro:{...intro,level:selectNumber($event)}},false)"/></label>
        <template v-if="media(intro.assetId)?.role==='voice_note'">
         <small>{{t('Music drops to 18% under your voice.','Muzica scade la 18% sub voce.')}}</small>
         <template v-if="sources?.speech">
          <button class="outline" @click="transcribe">{{t('Transcribe 3s · Groq','Transcrie 3 s · Groq')}}</button>
          <small>{{t('Sends only this excerpt. Charges may apply.','Trimite doar acest fragment. Pot exista costuri.')}}</small>
          <div v-if="spoken.length" class="proposal"><p>{{spoken.map(c=>c.text).join(' ')}}</p><button @click="useTranscript">{{t('Replace intro captions','Înlocuiește subtitrările de intro')}}</button></div>
         </template>
        </template>
        <small v-else>{{t('Match the early recording to the same phrase. The master enters at','Aliniază înregistrarea cu aceeași frază. Masterul intră la')}} {{(edit.cue+3).toFixed(2)}}s.</small>
       </template>
       <a v-else href="#release-media" @click="expanded=false">+ {{t('Add voice note or demo','Adaugă o voce sau un demo')}}</a>
      </template>
      <template v-else-if="tab==='style'">
       <strong><SlidersHorizontal/>{{t('Artwork motion','Mișcarea copertei')}}</strong>
       <div class="seg"><button v-for="layout in layouts" :key="layout" :aria-pressed="edit.layout===layout" @click="change({layout})">{{layout}}</button></div>
       <label>Zoom · {{edit.zoom}}%<input type="range" min="100" max="140" :value="edit.zoom" @input="change({zoom:selectNumber($event)},false)"/></label>
       <strong>{{t('Backdrop','Fundal')}}</strong>
       <div class="colors"><button v-for="(color,palette) in palettes" :key="palette" class="outline" :aria-pressed="edit.palette===palette" @click="change({palette})"><i :style="{background:color}"/>{{palette}}</button></div>
       <hr/>
       <strong>{{t('Experiment','Experiment')}}</strong>
       <div class="seg"><button v-for="batch in [false,true]" :key="String(batch)" :aria-pressed="seq.batch===batch" @click="sequence({batch})">{{batch?'A/B/C':'A/B'}}</button></div>
       <small>{{t('A pushes in. B pulls back or uses your shot. C adds a framed cover. From 3s all versions share the same edit and audio.','A apropie, B depărtează sau folosește filmarea. C adaugă o ramă. După 3 s montajul și sunetul sunt comune.')}}</small>
      </template>
      <template v-else>
       <strong><History/>{{t('Saved revisions','Revizii salvate')}}</strong>
       <small>{{t('Open an earlier cut, then save to create a new revision. The last 15 are kept.','Deschide un montaj anterior și salvează o revizie nouă. Se păstrează ultimele 15.')}}</small>
       <button class="outline" v-for="item in saved?.history" :key="item.version" :aria-pressed="parent===item.version" @click="fork(item.draft,item.version)">v{{item.version}} · {{item.draft.design.palette}} · {{item.draft.music_cues.chorus_start_ms/1000}}s</button>
       <button @click="run('Loading…',loadDraft)"><History/>{{t('Reload latest draft','Reîncarcă ultima schiță')}}</button>
      </template>
     </fieldset>
    </div>
    <JackpotMonitor ref="monitor" v-model:variant="variant" :edit="edit" :assets="assets" :base="base" :title="title" :bins="evidence?.bins??[]" :busy="busy" @select="selectSlot" @caption="focusCaption" @audio="tab='audio'"/>
  </div>
  <JackpotExports :base="base" :projects="projects" :active-id="activeProject" :refresh="refresh" @fork="fork"/>
 </section>
</template>
<style scoped>
.jackpot{container:jackpot/inline-size;min-width:0;background:var(--card);border:1px solid var(--border);border-radius:16px;box-shadow:0 6px 25px #0f172a08;overflow:hidden;font-size:13px;color:var(--foreground);scroll-margin-top:14px;--height:clamp(605px,calc(100dvh - 190px),810px)}
:global(body.editing-jackpot){overflow:hidden}
.jackpot.expanded{position:fixed;inset:0;z-index:101;border-radius:0;overflow:auto;--height:max(605px,calc(100dvh - 66px))}
.topbar,.tools,.line,.jackpot :deep(strong),.notice,.identity,.jackpot :deep(a){display:flex;align-items:center;gap:8px}
.topbar{padding:10px 15px;min-height:62px;border-bottom:1px solid var(--border)}
.identity{flex:1;min-width:0}.identity strong{font-size:16px;letter-spacing:-.03em}.identity small{white-space:nowrap;overflow:hidden;text-overflow:ellipsis;border-left:1px solid var(--border);padding-left:12px;margin-left:4px}
.tools{gap:2px}.line{justify-content:space-between}
.jackpot :deep(strong){font-weight:760}
:where(.jackpot) :deep(button),.jackpot :deep(a){font-weight:650;font-size:12px;line-height:1.35}
:where(.jackpot) :deep(button){display:inline-flex;align-items:center;justify-content:center;min-height:34px;padding:7px 9px;border-radius:8px;gap:6px;transition:background .15s,color .15s}
.jackpot :deep(button:hover:not(:disabled)){background:var(--muted)}
.jackpot :deep(button:disabled){opacity:.43;cursor:not-allowed}
.jackpot :deep(button[aria-pressed=true]){background:var(--accent);color:var(--accent-foreground)}
.jackpot :deep(svg){height:16px;width:16px;stroke-width:1.8;flex:none}
.jackpot :deep(a){color:var(--primary);text-decoration:none}
.jackpot :deep(small){font-weight:500;line-height:1.5;color:var(--muted-foreground);font-size:11px}
.jackpot :deep(button.primary){color:var(--primary-foreground);background:var(--primary);padding-inline:13px}
.jackpot :deep(button.primary:hover:not(:disabled)){background:color-mix(in srgb,var(--primary) 88%,var(--card))}
.outline{border:1px solid var(--border)}
.notice{padding:8px 14px;background:var(--accent);color:var(--accent-foreground);font-size:12px;flex-wrap:wrap}
.notice a{margin-left:auto}
.jackpot :deep([role=alert]){background:var(--error-bg);color:var(--destructive)}
.bench{display:grid;grid-template-columns:74px clamp(255px,26cqw,310px) minmax(0,1fr);height:var(--height);grid-template-rows:minmax(0,1fr)}
nav,.drawer{overflow:auto;scrollbar-width:thin;border-right:1px solid var(--border);scrollbar-color:var(--input) transparent}
nav{display:flex;align-items:stretch;flex-direction:column;gap:6px;padding:10px 6px}
nav button{flex-direction:column;font-size:10px;padding:9px 3px;min-height:58px}
nav button svg{width:19px;height:19px}
.drawer{padding:16px;min-width:0}
fieldset,.proposal,.recipes,.cue{display:grid;min-width:0;grid-template-columns:minmax(0,1fr);gap:13px}
fieldset>hr{border-color:var(--border);margin-block:2px}
.proposal,.cue{background:var(--muted);padding:10px;border-radius:10px;gap:8px;font-size:12px;overflow-wrap:anywhere;line-height:1.55}
.proposal p{margin:0}
.cue.current{box-shadow:inset 0 0 0 1px var(--ring)}
.cue .line button{padding:0 4px;min-height:24px}
.drawer label{display:grid;gap:6px;min-width:0;color:var(--muted-foreground);font-size:12px;font-weight:650}
:where(.jackpot) :deep(input:not([type=range])),:where(.jackpot) :deep(select),textarea{min-width:0;width:100%;padding:9px;border:1px solid var(--input);border-radius:8px;color:var(--foreground);background:var(--card);font-size:12px;line-height:1.45;font-weight:550}
textarea{resize:vertical;min-height:98px;border-radius:14px;line-height:1.6;padding:12px}
.drawer input[type=range]{width:100%;accent-color:var(--primary)}
.seg{display:flex;gap:2px;padding:3px;border-radius:10px;background:var(--muted)}
.seg button{flex:1;min-width:0;text-transform:capitalize}
.seg button[aria-pressed=true]{background:var(--card);color:var(--foreground);box-shadow:0 1px 5px #07162514}
.chips{display:flex;flex-wrap:wrap;gap:5px}
.chips button{font-size:11px;padding:4px 8px;min-height:28px}
.recipes{gap:7px}
.recipes button{justify-content:flex-start;text-align:left;gap:10px;padding:7px}
.recipe small{display:block;font-size:10px}
.swatch{position:relative;width:38px;height:48px;display:grid;place-items:center;overflow:hidden;flex:none;border-radius:5px;background:#1a3055;color:white}
.swatch img{position:absolute;object-fit:cover;width:100%;height:100%;opacity:.48}
.swatch svg{position:relative;filter:drop-shadow(0 1px 3px #0008)}
.lyrics{background:#713e91}.story{background:#bd7756}.voice_note{background:#0b6556}.montage{background:#aa496d}.video{background:#4351a2}
.times,.colors,.slots{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:7px}
.slots button{justify-content:space-between;background:var(--muted);padding-inline:7px;font-size:11px}
.colors button{text-transform:capitalize;flex-direction:column}.colors i{border-radius:5px;width:100%;height:40px}
.waveform{position:relative;height:66px;background:var(--muted);display:flex;align-items:center;gap:1px;border-radius:8px;overflow:hidden}
.waveform i{flex:1;background:var(--muted-foreground)}
.waveform div{position:absolute;top:0;bottom:0;background:#4184ff38;border:2px solid #528aea}
.waveform input{cursor:ew-resize;opacity:0;position:absolute;inset:0}
.spin{animation:rotate 1s linear infinite}
@keyframes rotate{to{transform:rotate(360deg)}}
@container jackpot (max-width:760px){
.bench{grid-template-columns:minmax(0,1fr);height:auto;grid-template-rows:clamp(505px,70dvh,645px) auto auto}
.bench :deep(.monitor){grid-row:1;grid-template-rows:minmax(285px,1fr) auto auto}
nav{flex-direction:row;gap:2px;padding:5px;border-block:1px solid var(--border);border-right:0}
nav button{flex:1;min-width:41px;padding:5px 1px;font-size:9px;min-height:47px}
.drawer{max-height:405px;border:0}
.topbar{gap:3px;flex-wrap:wrap;padding:6px;min-height:48px}
.identity small,.identity>svg{display:none}
.identity strong{font-size:13px}
.topbar button,.topbar button.primary{font-size:11px;padding:5px;gap:4px}
}
@container jackpot (max-width:405px){.identity{flex-basis:100%;padding:3px 6px}.identity small{display:block}.tools{margin-right:auto}.topbar button.primary{padding-inline:7px}}
</style>
