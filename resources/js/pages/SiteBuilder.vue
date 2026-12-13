<script setup lang="ts">
import { computed, onMounted, onUnmounted, ref, watch } from 'vue';
import { Head } from '@inertiajs/vue3';
import {
  ArrowDown, ArrowUp, ArrowUpRight, Check, Eye, EyeOff, Globe, GripVertical, History, Image, Lock, LockOpen,
  MapPin, Monitor, Music2, Palette, PanelsTopLeft, RotateCcw, Save, Settings2, ShoppingBag, Smartphone, Sparkles,
  Ticket, UserRound, WandSparkles, X, Redo2, Undo2, MousePointerClick, Send, Pencil, Clock, Plus,
} from '@lucide/vue';
import ActivityPulse from '@/components/ActivityPulse.vue';
import ArtistCanvas from '@/components/ArtistCanvas.vue';
import { request } from '@/lib/session';
import { locale, tr } from '@/lib/i18n';
import { applyAssistantSuggestion, arrange, moveBlock, type AssistantSuggestion, type Builder, type Draft, type Kind, type SiteLayout, type Policy } from '@/lib/siteBuilder';

const api = '/api/v1/artist/site';
const state = ref<Builder>();
const busy = ref(false), error = ref(''), message = ref('');
type Panel = 'sections'|'theme'|'release'|'merch'|'assistant'|'history';
const panelByHash: Partial<Record<string, Panel>> = {'#theme':'theme','#releases':'release','#merch':'merch','#assistant':'assistant'};
const panel = ref<Panel>(panelByHash[location.hash] ?? 'sections');
const selected = ref<Kind>('hero'), dragging = ref(-1);
const phone = ref(false), preview = ref(false);
const command = ref(''), release = ref(''), scheduling = ref(''), consent = ref(false);
const publishModal = ref<HTMLDialogElement>(), aiModal = ref<HTMLDialogElement>();
const baseline = ref(''), undo = ref<string[]>([]), redo = ref<string[]>([]);
const assistantInstruction = ref(''), assistantConsent = ref(false);
const assistantProposal = ref<(AssistantSuggestion & {version:number})|null>(null), assistantDraft = ref('');
const showProposal = ref(false), preparingProposal = ref(false);
const t = (en:string,ro:string) => locale.value==='ro' ? ro : en;
const controls = computed(()=>[
  {key:'sections',name:tr('Sections','Secțiuni','Secciones','Sections'),icon:PanelsTopLeft},
  {key:'theme',name:tr('Theme','Temă','Tema','Thème'),icon:Palette},
  {key:'release',name:tr('Releases','Lansări','Lanzamientos','Sorties'),icon:WandSparkles},
  {key:'merch',name:'Merch',icon:ShoppingBag},
  {key:'assistant',name:t('AI assistant','Asistent AI'),icon:Sparkles},
  {key:'history',name:tr('History','Istoric','Historial','Historique'),icon:History},
] as const);
const titles = computed(()=>({
  hero:t('Cover','Copertă'),music:t('Music','Muzică'),events:t('Shows','Concerte'),bio:t('Biography','Biografie'),
  merch:'Merch',city:t('City requests','Cereri de oraș'),cta:t('Listen button','Buton de ascultare'),
}));
const icons = {hero:Image,music:Music2,events:Ticket,bio:UserRound,merch:ShoppingBag,city:MapPin,cta:MousePointerClick};
const presets = computed(() => ({
  manual:t('Manual','Manual'),shop:t('Shop only','Doar magazin'),banner:t('Banner only','Doar banner'),
  catalog:t('Catalog update','Actualizare catalog'),full:t('Full site refresh','Actualizare completă'),custom:t('Custom','Personalizat'),
}));
const current = computed(()=>state.value?.blocks.find(b=>b.kind===selected.value));
const policy = computed(()=>state.value?.policy);
const layout = computed(()=>state.value?.layout);
const products = computed(()=>state.value?.products.filter(p=>layout.value?.products.includes(p.id)) ?? []);
const draft = computed(() => state.value && JSON.stringify({blocks:state.value.blocks,layout:state.value.layout,policy:state.value.policy}));
const dirty = computed(()=>!!draft.value && draft.value!==baseline.value);
const assistantStale = computed(()=>!!assistantProposal.value && (assistantProposal.value.version!==state.value?.version || assistantDraft.value!==draft.value));
const proposedDraft = computed(() => {
  if (!assistantProposal.value || assistantStale.value || !assistantDraft.value) return null;
  return applyAssistantSuggestion(JSON.parse(assistantDraft.value) as Draft, assistantProposal.value);
});
const proposalVisible = computed(()=>panel.value==='assistant' && showProposal.value && proposedDraft.value!==null);
const canvasBlocks = computed(()=>proposalVisible.value ? proposedDraft.value!.blocks : state.value?.blocks ?? []);
const canvasLayout = computed(()=>proposalVisible.value ? proposedDraft.value!.layout : layout.value);
const proposalChanges = computed(()=>!!proposedDraft.value && JSON.stringify(proposedDraft.value)!==draft.value);
watch(assistantInstruction,()=>{ assistantConsent.value=false; });
const inspiration = computed(()=>state.value?.page.releases.find(r=>r.url===release.value));
const frame = ref<'accent'|'opening'>('accent');
const suggesting = ref(false);
watch(release,()=>{ frame.value='accent'; aiModal.value?.close(); });
const withShop = computed(()=>policy.value && (policy.value.preset==='shop' || (['full','custom'].includes(policy.value.preset) && policy.value.shop)));
const custom = computed(()=>({promote:titles.value.hero,catalog:titles.value.music,theme:t('Theme','Temă'),shop:'Merch',banner:'Banner'}));
const difference = computed(()=>{
  if(!dirty.value || !baseline.value || !state.value) return [];
  const base = JSON.parse(baseline.value) as Draft;
  const names = state.value.blocks.filter(b=>JSON.stringify(b)!==JSON.stringify(base.blocks.find(a=>a.kind===b.kind))).map(b=>titles.value[b.kind]);
  if(JSON.stringify(base.layout)!==JSON.stringify(layout.value)) names.push(t('Design and content','Design și conținut'));
  if(JSON.stringify(base.policy)!==JSON.stringify(policy.value)) names.push(t('Release rules','Reguli de lansare'));
  return names;
});
let replay = false;
watch(draft,(next,previous)=>{
  if (replay || !previous || !next) return;
  undo.value = [...undo.value.slice(-49),previous];
  redo.value = [];
  message.value = '';
},{flush:'sync'});
function travel(back:boolean) {
  const target = (back ? undo : redo).value.pop();
  if (!target || !state.value || !draft.value) return;
  (back ? redo : undo).value.push(draft.value);
  replay=true;
  Object.assign(state.value,JSON.parse(target));
  replay=false;
}
function batch(action:()=>void) {
  const before = draft.value;
  replay=true;
  try { action(); } finally { replay=false; }
  if (before && draft.value!==before) {
    undo.value=[...undo.value.slice(-49),before];
    redo.value=[];
    message.value='';
  }
}
function move(from:number,to:number) {
  if (state.value) batch(()=>moveBlock(state.value!.blocks,from,to));
  dragging.value=-1;
}
function apply() {
  error.value='';
  batch(()=>{
    if (!state.value || !arrange(state.value.blocks,command.value)) {
      error.value=t('Try “move bio before events”.','Încearcă „mută bio înainte de concerte”.');
    } else command.value='';
  });
}
function select(kind:Kind) {
  selected.value=kind;
  panel.value='sections';
}
async function run(action:()=>Promise<void>) {
  if(busy.value) return;
  busy.value=true;
  error.value=message.value='';
  try { await action(); } catch(e) { error.value=(e as Error).message; }
  finally { busy.value=false; }
}
async function load() {
  receive(await request<Builder>(api));
}
function receive(result: Builder) {
  replay=true;
  state.value=result;
  incoming.value=false;
  baseline.value=draft.value!;
  undo.value=[]; redo.value=[];
  replay=false;
  const target = release.value || '/hub/'+new URLSearchParams(location.search).get('hub');
  release.value=result.page.releases.find(r=>r.url===target)?.url ?? result.page.releases[0]?.url ?? '';
}
async function restore(version:number) {
  const old=await request<Builder>(api+'?revision='+version);
  batch(()=>Object.assign(state.value!,{blocks:old.blocks,layout:old.layout,policy:old.policy}));
  message.value=t('Restored in editor','Restaurat în editor')+' · v'+version;
}
async function save(publish=false) {
  if(!state.value || !draft.value) return;
  const data=JSON.parse(draft.value) as Draft;
  if (dirty.value || !state.value.version || state.value.scheduled || (publish && scheduling.value)) {
    const result=await request<{version:number}>(api,'POST',{version:state.value.version,...data});
    state.value.version=result.version;
    state.value.scheduled=null;
    baseline.value=draft.value;
  }
  if (publish) {
    await request(api+'/publish','POST',{version:state.value.version,publication_consent:true,
      automation_consent:consent.value,publish_at:scheduling.value ? new Date(scheduling.value).toISOString():null});
  }
  await load();
  message.value=publish ? (state.value.scheduled ? t('Publication scheduled','Publicare programată') : t('Website published','Site publicat')) : t('Draft saved','Schiță salvată');
}
function openPublish() {
  scheduling.value=''; consent.value=false; publishModal.value?.showModal();
}
async function propose(overrides: Partial<Policy>={}) {
  if (!state.value || !draft.value || !release.value) return;
  const data=JSON.parse(draft.value) as Draft;
  const result=await request<Pick<Builder,'layout'|'products'>>(api+'/propose','POST',{
    ...data,policy:{...data.policy,...overrides},release:release.value,frame:frame.value,
  });
  const changed=JSON.stringify(result.layout)!==JSON.stringify(data.layout);
  batch(()=>Object.assign(state.value!,result));
  message.value=changed ? t('Proposal ready for review','Propunerea poate fi verificată') : t('No changes. Check locked sections.','Nicio schimbare. Verifică secțiunile blocate.');
}
async function suggest() {
  if(!layout.value || !policy.value || !inspiration.value || layout.value.themeLocked) return;
  suggesting.value=true;
  try {
    const result=await request<Pick<SiteLayout,'accent'|'font'|'template'>>(api+'/direction','POST',{
      release:release.value,frame:frame.value,accent:layout.value.baseAccent,influence:policy.value.influence,consent:true,
    });
    batch(()=>Object.assign(layout.value!,result,{themeLocked:true}));
    message.value=t('Gemini theme in draft','Tema Gemini este în schiță');
  } finally { suggesting.value=false; }
}
async function assist() {
  if (!state.value || !draft.value) return;
  const snapshot = draft.value;
  const version = state.value.version;
  const consent = assistantConsent.value;
  assistantConsent.value = false;
  preparingProposal.value = true;
  try {
    const result = await request<AssistantSuggestion & {version:number}>(api+'/assist','POST',{
      ...(JSON.parse(snapshot) as Draft), version, instruction:assistantInstruction.value.trim(), consent,
    });
    if (state.value.version!==result.version || draft.value!==snapshot) {
      throw new Error(t('The draft changed while the suggestion was being prepared. Generate a new suggestion.','Schița s-a schimbat în timpul pregătirii propunerii. Generează o propunere nouă.'));
    }
    assistantProposal.value=result;
    assistantDraft.value=snapshot;
    showProposal.value=false;
    message.value=t('AI proposal ready for review','Propunerea AI este pregătită pentru verificare');
  } finally {
    preparingProposal.value=false;
  }
}
function applyAssistant() {
  if (!state.value || !proposedDraft.value || !proposalChanges.value) return;
  batch(()=>Object.assign(state.value!,proposedDraft.value));
  dismissProposal();
  message.value=t('Proposal applied to the private draft. Save when ready.','Propunerea a fost aplicată în schița privată. Salvează când ești gata.');
}
function dismissProposal() {
  assistantProposal.value=null;
  assistantDraft.value='';
  showProposal.value=false;
}
const follows = computed(()=>policy.value?.preset==='full' || (policy.value?.preset==='custom' && policy.value.theme));
const bannerOn = computed(()=>policy.value?.preset==='banner' || (['custom','full'].includes(policy.value?.preset ?? '') && policy.value?.banner));
const states = computed(()=>({
  queued:t('Queued','În coadă'), scheduled:t('Waiting for scheduled revision','După publicarea programată'),
  draft:t('Draft ready','Schiță pregătită'),published:t('Published','Publicat'),partial:t('Merch pending','Merch în așteptare'),
  failed:t('Failed','Eroare'),skipped:t('No changes','Fără modificări'),withdrawn:t('Withdrawn','Retras'),
}));
const slots = computed(()=>({hero:titles.value.hero,banner:'Banner',popup:t('Pop-up','Anunț')}));
const scheduleIssues = computed(()=>({
  banner:t('Publication paused. The banner expired or its release was withdrawn.','Publicare oprită. Bannerul a expirat sau lansarea a fost retrasă.'),
  release:t('Publication paused. A release is unavailable.','Publicare oprită. O lansare nu mai este disponibilă.'),
  merch:t('Publication paused. A product is unavailable.','Publicare oprită. Un produs nu mai este disponibil.'),
}));
function removeBanner() {
  const active=layout.value;
  if(!active) return;
  batch(()=>{
    active.banner=null;
    active.expires=null;
    delete active.bannerDuration;
    if(!policy.value?.repeatSponsor) active.sponsor=null;
  });
}
const blocked = computed(()=>state.value?.blocks.filter(b=>{
  const preset=policy.value?.preset;
  const enabled=b.kind==='merch'?withShop.value:b.kind==='hero'?(preset==='full'||preset==='custom'&&policy.value?.promote)
    :b.kind==='music'&&(preset==='full'||preset==='catalog'||preset==='custom'&&policy.value?.catalog);
  return enabled && (b.locked||b.hidden);
}) ?? []);
const incoming = ref(false);
async function checkActivity() {
  if(busy.value || !state.value || document.hidden || incoming.value) return;
  const version=state.value.version;
  const result = await request<Builder>(api);
  if (busy.value || state.value.version!==version) return;
  state.value.updates=result.updates;
  state.value.promotions=result.promotions;
  if(result.version!==version || result.scheduled!==state.value.scheduled ||
    result.page.releases.length!==state.value.page.releases.length ||
    result.page.releases.some((r,index)=>r.url!==state.value?.page.releases[index]?.url)) {
    if(dirty.value) incoming.value=true;
    else receive(result);
  }
}
let timer: ReturnType<typeof setInterval>;
function openPanelFromHash(){
  const target=panelByHash[location.hash];
  if(!target) return;
  preview.value=false;
  panel.value=target;
  if(target==='release') void checkActivity().catch(()=>{});
}
onMounted(()=>{window.addEventListener('hashchange',openPanelFromHash);timer=setInterval(()=>{
  if (panel.value==='release' || state.value?.scheduled || state.value?.updates.some(u=>u.status==='queued')) void checkActivity().catch(()=>{});
},12000);});
onUnmounted(()=>{window.removeEventListener('hashchange',openPanelFromHash);clearInterval(timer);});
async function retry(id:number) {
  if(!state.value || dirty.value) return;
  await request(api+'/updates/'+id+'/retry','POST');
  await load();
}
function resetTheme(){
  if(!layout.value) return;
  batch(()=>Object.assign(layout.value!,{accent:layout.value!.baseAccent,font:layout.value!.baseFont,themeLocked:true}));
}
function setBase(){
  if(!layout.value) return;
  const {accent,font}=layout.value;
  Object.assign(layout.value,{baseAccent:accent,baseFont:font,themeLocked:true});
}
function toggleRule(key:'theme'|'shop') {
  const p=policy.value;
  if(!p) return;
  const enabled=!(key==='shop'?withShop.value:follows.value);
  batch(()=>{
    if (p.preset!=='custom') {
      p.catalog=p.preset==='catalog' || p.preset==='full';
      p.banner=!!bannerOn.value;
      p.promote=p.preset==='full';
      p.theme=p.preset==='full';
      p.shop=!!withShop.value;
    }
    p[key]=enabled;
    const active = (Object.keys(custom.value) as (keyof typeof custom.value)[]).filter(k=>p[k]);
    p.preset=active.length===0?'manual':active.length===1 && p.shop?'shop':'custom';
    if(key==='theme' && enabled && layout.value) layout.value.themeLocked=false;
    if(p.preset==='manual') p.automatic=false;
  });
}
function beforeLeave(e:BeforeUnloadEvent) {
  if (dirty.value) e.preventDefault();
}
onMounted(()=>{ void run(load); window.addEventListener('beforeunload',beforeLeave); });
onUnmounted(()=>window.removeEventListener('beforeunload',beforeLeave));
</script>

<template>
  <Head title="Site builder" />
  <main class="builder" :class="{preview}">
    <header class="tools">
      <div class="identity"><Globe :size="23" /><h1>Site builder</h1>
        <small v-if="state">{{ dirty ? t('Unsaved','Nesalvat') : state.version ? 'v'+state.version : t('New','Nou') }}</small>
      </div>
      <div class="segment">
        <button :aria-label="t('Undo','Anulează')" :title="t('Undo','Anulează')" :disabled="!undo.length || busy" @click="travel(true)"><Undo2 /></button>
        <button :aria-label="t('Redo','Refă')" :title="t('Redo','Refă')" :disabled="!redo.length || busy" @click="travel(false)"><Redo2 /></button>
      </div>
      <div class="segment">
        <button :aria-pressed="!phone" title="Desktop" @click="phone=false"><Monitor /></button>
        <button :aria-pressed="phone" :title="t('Phone','Telefon')" @click="phone=true"><Smartphone /></button>
      </div>
      <button class="tool" @click="preview=!preview"><component :is="preview?Pencil:Eye"/>{{ preview?t('Edit','Editează'):t('Preview','Preview') }}</button>
      <button class="tool save" :disabled="busy || !state || proposalVisible || (!dirty && !!state.version)" @click="run(()=>save())"><Save /> {{ tr('Save draft','Salvează','Guardar','Enregistrer') }}</button>
      <button class="tool primary" :disabled="busy || !state || proposalVisible" @click="openPublish"><Globe />{{ tr('Publish','Publică','Publicar','Publier') }}</button>
    </header>
    <div v-if="incoming" class="notice" role="status">
      {{ t('New site data. Local edits are still open.','A apărut o actualizare. Editările locale sunt păstrate.') }}
      <button @click="run(load)"><RotateCcw />{{ t('Discard edits and reload','Renunță la editări și reîncarcă') }}</button>
    </div>
    <div v-if="state?.history[0]?.issue" class="notice bad" role="alert">
      {{ scheduleIssues[state.history[0].issue] }}
      <button @click="panel='history'"><History />{{ t('History','Istoric') }}</button>
    </div>
    <div v-if="error || message || busy" class="notice" :class="{bad:error}" role="status">
      <ActivityPulse v-if="busy">{{ preparingProposal ? t('Gemini is preparing a site proposal…','Gemini pregătește o propunere pentru site…') : suggesting ? t('Gemini is preparing a theme…','Gemini pregătește tema…') : t('Working…','Se procesează…') }}</ActivityPulse>
      <template v-else>{{ error || message }}</template>
      <button v-if="!busy" :title="t('Close','Închide')" @click="error=message=''"><X /></button>
    </div>
    <div v-if="state && layout && policy" class="work">
      <nav v-if="!preview" class="rail" :aria-label="t('Website Builder tools','Instrumente Website Builder')">
        <button v-for="tab in controls" :key="tab.key" :aria-pressed="panel===tab.key" @click="panel=tab.key">
          <component :is="tab.icon" :size="21"/>{{ tab.name }}
        </button>
      </nav>
      <fieldset v-if="!preview" class="inspector" :disabled="busy">
        <h2>{{ controls.find(c=>c.key===panel)?.name }}</h2>
        <template v-if="panel==='sections'">
          <div class="layers">
            <div v-for="(b,i) in state.blocks" :key="b.kind" class="layer" :class="{active:selected===b.kind,muted:b.hidden}"
              draggable="true" @dragstart="dragging=i" @dragover.prevent @drop.prevent="move(dragging,i)" @dragend="dragging=-1">
              <button class="pick" @click="select(b.kind)"><GripVertical class="grip"/><component :is="icons[b.kind]" />{{ titles[b.kind] }}</button>
              <button :title="b.locked?t('Follow releases','Urmărește lansările'):t('Lock section','Protejează secțiunea')" @click="b.locked=!b.locked"><component :is="b.locked ? Lock : LockOpen"/></button>
              <button :title="b.hidden?t('Show','Arată'):t('Hide','Ascunde')" @click="b.hidden=!b.hidden"><component :is="b.hidden ? EyeOff : Eye"/></button>
            </div>
          </div>
          <div v-if="current" class="group">
            <div class="row"><h3>{{ titles[selected] }}</h3>
              <button :disabled="!current.order" :title="t('Move up','Mută sus')" @click="move(current.order,current.order-1)"><ArrowUp /></button>
              <button :disabled="current.order===state.blocks.length-1" :title="t('Move down','Mută jos')" @click="move(current.order,current.order+1)"><ArrowDown /></button>
            </div>
            <textarea v-if="selected==='bio'" v-model="current.text" :aria-label="titles.bio" :placeholder="state.page.profile.bio || titles.bio" rows="4" maxlength="1200" @input="current.locked=true" />
            <input v-else v-model="current.text" :aria-label="titles[selected]" :placeholder="selected==='hero'?state.page.profile.name:titles[selected]" maxlength="90">
            <template v-if="selected==='hero'">
              <label>{{ t('Featured release','Lansare principală') }}
                <select v-model="layout.featured" @change="current.locked=true"><option :value="null">{{ t('Artist only','Doar artistul') }}</option>
                  <option v-for="r in state.page.releases" :key="r.url" :value="r.url">{{ r.title }}</option></select>
              </label>
              <label>{{ t('First action','Acțiune principală') }}<select v-model="layout.action">
                <option value="listen">{{ t('Listen','Ascultă') }}</option><option value="watch">{{ t('Watch','Vezi clipul') }}</option>
                <option value="events">{{ titles.events }}</option><option value="merch">Merch</option>
              </select></label>
              <label class="check"><input v-model="layout.popup" type="checkbox">{{ t('Release pop-up','Anunț la intrare') }}</label>
            </template>
            <template v-if="selected==='music'">
              <label class="check" v-for="r in state.page.releases" :key="r.url"><input v-model="layout.catalog" type="checkbox" :value="r.url">{{ r.title }}</label>
              <a href="/workspace">{{ t('Release Studio','Studio de lansări') }} <ArrowUpRight /></a>
            </template>
            <a v-if="selected==='events'" href="/workspace/shows">{{ t('Manage shows','Gestionează concertele') }} <ArrowUpRight /></a>
            <a v-if="selected==='hero' || selected==='bio'" href="/workspace/artist">{{ t('Artist profile','Profil artist') }} <ArrowUpRight /></a>
            <button class="action" v-if="selected==='merch'" @click="panel='merch'"><ShoppingBag />{{ t('Choose products','Alege produse') }}</button>
            <p v-if="selected==='city'" v-for="v in state.cities" :key="v.city">{{ v.city }} · {{ v.votes }}</p>
          </div>
          <form class="row" @submit.prevent="apply">
            <input v-model="command" :aria-label="t('Layout command','Comandă de aranjare')" :placeholder="t('Move bio before events','Mută bio înainte de concerte')" maxlength="160" required />
            <button :title="t('Apply command','Aplică comanda')"><Send /></button>
          </form>
        </template>
        <template v-if="panel==='theme'">
          <div class="templates">
            <button v-for="style in (['stage','vinyl','minimal'] as const)" :key="style" :class="style" :aria-pressed="layout.template===style"
              :style="{'--swatch':layout.accent}" @click="layout.template=style">{{ style }} <Check v-if="layout.template===style" /></button>
          </div>
          <label>{{ t('Typeface','Font') }}<select v-model="layout.font" @change="setBase"><option value="display">Manrope</option><option value="serif">Georgia Italic</option><option value="mono">Mono</option></select></label>
          <div class="row colors"><button v-for="color in ['#9bdebe','#a7caff','#f4cf6b','#ff775b','#debbf8']" :key="color"
            :style="{background:color}" :title="color" @click="layout.accent=color;setBase()" /><input type="color" v-model="layout.accent" title="Accent" @change="setBase"></div>
          <button v-if="layout.accent!==layout.baseAccent || layout.font!==layout.baseFont" @click="resetTheme"><RotateCcw />{{ t('Restore base theme','Revino la tema de bază') }}</button>
          <label class="check"><input type="checkbox" v-model="layout.themeLocked">{{ t('Lock colors and font','Protejează culorile și fontul') }}</label>
          <div class="group">
            <h3>{{ t('Theme source','Sursa temei') }}</h3>
            <template v-if="inspiration">
              <select v-model="release" :aria-label="t('Release','Lansare')">
                <option v-for="r in state.page.releases" :key="r.url" :value="r.url">{{ r.title }}</option>
              </select>
              <div class="row" v-if="inspiration.identity">
                <button v-for="key in (['accent','opening'] as const)" :key="key" :disabled="!inspiration.identity[key]"
                  :aria-pressed="frame===key" @click="frame=key">
                  <i class="sample" :style="{background:inspiration.identity[key] ?? 'transparent'}"/>
                  {{ key==='accent'?t('Artwork','Copertă'):t('Opening','Intro') }}
                </button>
              </div>
              <small v-if="inspiration.identity">{{ inspiration.identity[frame] }} · {{ t('Audio energy','Energie audio') }} {{ inspiration.identity.energy }}/100</small>
            </template>
            <a v-else href="/workspace#release-hub">{{ t('Publish a preview','Publică un clip') }} ↗</a>
            <label class="check"><input type="checkbox" :checked="follows" @change="toggleRule('theme')">{{ t('Follow new releases','Urmărește lansările noi') }}</label>
            <label>{{ t('Theme influence','Influență asupra temei') }} · {{ policy.influence }}%<input type="range" min="0" max="100" v-model.number="policy.influence"></label>
          <p v-if="follows && !layout.themeLocked && !policy.influence">{{ t('Next release · base color and typeface','Următoarea lansare · culoarea și fontul de bază') }}</p>
            <button class="action" :disabled="!inspiration?.identity?.[frame] || layout.themeLocked || !policy.influence" @click="run(()=>propose({preset:'custom',theme:true,promote:false,catalog:false,shop:false,banner:false}))"><Palette /> {{ t('Match release','Preia tema lansării') }}</button>
            <button class="action" :disabled="!state.gemini || !inspiration || !policy.influence || layout.themeLocked" @click="aiModal?.showModal()"><Sparkles /> {{ state.gemini ? t('Gemini suggestion','Propunere Gemini') : t('Gemini unavailable','Gemini indisponibil') }}</button>
          </div>
        </template>
        <template v-if="panel==='release'">
          <label>{{ t('On each new Hub','La fiecare Hub nou') }}<select v-model="policy.preset" @change="policy.automatic=false">
            <option v-for="(label,key) in presets" :key="key" :value="key">{{ label }}</option></select></label>
          <template v-if="policy.preset==='custom'">
            <label class="check" v-for="(name,key) in custom" :key="key"><input type="checkbox" v-model="policy[key]">{{ name }}</label>
          </template>
          <label class="check" v-if="policy.preset==='full'"><input type="checkbox" v-model="policy.shop">{{ t('Include merch','Include merch') }}</label>
          <label class="check" v-if="policy.preset==='full'"><input type="checkbox" v-model="policy.banner">{{ t('Release banner','Banner de lansare') }}</label>
          <label v-if="bannerOn">{{ t('New banner duration (days)','Durata bannerului nou (zile)') }}<input type="number" min="1" max="365" v-model.number="policy.bannerDays"></label>
          <label v-if="bannerOn || layout.banner">{{ layout.banner?t('Current banner sponsor','Sponsorul bannerului curent'):t('Next banner sponsor','Sponsorul următorului banner') }}<input v-model="layout.sponsor" maxlength="80" @input="policy.repeatSponsor=false" /></label>
          <label v-if="(bannerOn || layout.banner) && layout.sponsor" class="check"><input type="checkbox" v-model="policy.repeatSponsor">{{ t('Keep this sponsor for future releases','Păstrează sponsorul la lansările următoare') }}</label>
          <p v-if="layout.banner && layout.expires">{{ t('Banner ends','Banner activ până la') }} {{ new Date(layout.expires).toLocaleString() }}</p>
          <button class="action" v-if="layout.banner" @click="removeBanner"><X /> {{ t('Remove banner','Elimină bannerul') }}</button>
          <template v-if="policy.preset!=='manual'">
            <label>{{ t('Publication','Publicare') }}<select v-model="policy.automatic"><option :value="false">{{ t('Review draft','Verifică schița') }}</option><option :value="true">{{ t('Automatic','Automată') }}</option></select></label>
            <button v-if="withShop" class="action" @click="panel='merch'"><Settings2 /> {{ t('Product settings','Setări produse') }}</button>
            <button v-for="b in blocked" :key="b.kind" class="warning" @click="select(b.kind)">
              <component :is="b.locked?Lock:EyeOff"/>{{ titles[b.kind] }} · {{ b.locked?t('Locked','Protejat'):t('Hidden','Ascuns') }}
            </button>
            <p v-if="layout.themeLocked && follows">{{ t('Theme locked','Tema este protejată') }}</p>
          </template>
          <div class="group" v-if="inspiration">
            <label>{{ t('Preview with','Previzualizare cu') }}<select v-model="release"><option v-for="r in state.page.releases" :key="r.url" :value="r.url">{{ r.title }}</option></select></label>
            <button class="action" @click="run(()=>propose(policy?.preset==='manual'?{preset:'full',shop:false}:{}))"><WandSparkles /> {{ t('Apply to draft','Aplică în schiță') }}</button>
          </div>
          <a v-else href="/workspace">{{ t('Publish a Hub in Studio','Publică un Hub din Studio') }}<ArrowUpRight /></a>
          <div class="group activity">
            <div class="row"><h3>{{ t('Release activity','Activitate lansări') }}</h3>
              <button :title="t('Refresh','Actualizează')" @click="checkActivity().catch(e=>error=e.message)"><RotateCcw /></button>
            </div>
            <p v-if="!state.updates.length">{{ t('No automatic updates yet','Nicio actualizare automată până acum') }}</p>
            <div v-for="u in state.updates" :key="u.id" class="entry">
              <div><strong>{{ u.title }}</strong>
              <p :class="{warning:u.issue||u.status==='failed'}">{{ u.issue==='manual'?t('Paused by manual draft','Automatizări oprite de schița manuală'):states[u.status] }} <span v-if="u.version">· v{{u.version}}</span></p></div>
              <button v-if="['failed','partial','queued'].includes(u.status)" :disabled="dirty" :title="dirty?t('Save your draft first','Salvează întâi schița'):t('Retry','Reîncearcă')" @click="run(()=>retry(u.id))"><RotateCcw /></button>
            </div>
          </div>
          <div class="group activity">
            <h3>{{ t('Site promotions','Promovare pe site') }}</h3>
            <p v-if="!state.promotions.length">{{ t('No clicks yet','Niciun click înregistrat') }}</p>
            <div v-for="(promo,index) in state.promotions" :key="index">
              <strong>{{ promo.title }} · {{ slots[promo.slot] }}</strong>
              <p>{{promo.clicks}} {{ promo.clicks===1?'click':t('clicks','clickuri') }} · {{promo.reservations}} {{ promo.reservations===1?t('reservation','rezervare'):t('reservations','rezervări') }}</p>
            </div>
          </div>
        </template>
        <template v-if="panel==='merch'">
          <label class="check"><input type="checkbox" :checked="withShop" @change="toggleRule('shop')">{{ t('Create merch with each release','Merch la fiecare lansare') }}</label>
          <div v-for="kind in (['shirt','poster'] as const)" :key="kind" class="row">
            <label class="check"><input type="checkbox" v-model="policy[kind]">{{ kind==='shirt'?t('T-shirt','Tricou'):'Poster' }}</label>
            <input type="number" :aria-label="kind+' EUR'" min="5" max="200" v-model.number="policy[kind==='shirt'?'shirtPrice':'posterPrice']"> EUR
          </div>
          <template v-if="policy.shirt">
            <label>{{ t('Fabric','Material') }}<select v-model="policy.garment"><option value="black">{{ t('Black','Negru') }}</option><option value="white">{{ t('White','Alb') }}</option></select></label>
            <label>{{ t('Placement','Poziție') }}<select v-model="policy.placement"><option value="center">{{ t('Center','Centru') }}</option><option value="chest">{{ t('Chest','Pe piept') }}</option></select></label>
          </template>
          <label class="check"><input type="checkbox" v-model="policy.pickup">{{ t('Concert pickup','Ridicare la concert') }}</label>
          <template v-if="inspiration">
            <select v-model="release"><option v-for="r in state.page.releases" :key="r.url" :value="r.url">{{ r.title }}</option></select>
            <button class="action" :disabled="!policy.shirt && !policy.poster" @click="run(()=>propose({preset:'shop'}))"><Plus /> {{ t('Generate mockups','Generează machete') }}</button>
          </template>
          <button v-if="withShop" @click="panel='release'"><Settings2 />{{ policy.automatic?t('Automatic publication','Publicare automată'):t('Review before publishing','Verificare înainte de publicare') }}</button>
          <a href="/workspace/merch">Merch Studio <ArrowUpRight /></a>
          <div class="group">
            <h3>{{ t('Products on site','Produse pe site') }} · {{ products.length }}</h3>
            <label v-for="product in state.products" :key="product.id" class="check product">
              <input type="checkbox" v-model="layout.products" :value="product.id">
              <img :src="product.image" alt="" /><span>{{ product.title }} · {{ product.kind==='shirt'?t('T-shirt','Tricou'):'Poster' }}<br>€{{ product.price }} {{ product.ppi ? ' · '+product.ppi+' PPI':'' }}</span>
            </label>
          </div>
        </template>
        <template v-if="panel==='assistant'">
          <form class="group assistant-panel" @submit.prevent="apply">
            <label>{{ t('Arrange sections locally','Aranjează secțiunile local') }}
              <input v-model="command" maxlength="160" required
                :placeholder="t('Put the next show above music','Pune concertul înainte de muzică')">
            </label>
            <button class="tool" :disabled="!command.trim()"><Send />{{ t('Apply layout command','Aplică aranjarea') }}</button>
          </form>
          <form v-if="state.gemini" class="group assistant-panel" @submit.prevent="run(assist)">
            <p>{{ t('Describe what the website should communicate and what visitors should do first. Gemini will prepare an editable proposal.','Descrie ce ar trebui să comunice site-ul și ce ar trebui să facă vizitatorii mai întâi. Gemini va pregăti o propunere editabilă.') }}</p>
            <label>{{ t('Your direction','Instrucțiunea ta') }}
              <textarea v-model="assistantInstruction" rows="5" maxlength="600" minlength="8"
                :placeholder="t('Make the artist introduction clearer and guide listeners to the latest release.','Clarifică prezentarea artistului și îndrumă ascultătorii către cea mai nouă lansare.')" required />
            </label>
            <label class="check assistant-consent">
              <input v-model="assistantConsent" type="checkbox">
              {{ t('I agree to send this instruction, my artist name and bio, release titles and formats, editable section text and theme settings to Gemini. This uses 1 AI credit.','Sunt de acord să trimit către Gemini instrucțiunea, numele și biografia artistului, titlurile și formatele lansărilor, textele secțiunilor editabile și setările temei. Se consumă 1 credit AI.') }}
            </label>
            <small>{{ t('Hidden or locked section text, audio, artwork, private asset paths and private IDs are excluded. The proposal stays in this draft and is never published automatically.','Textele secțiunilor ascunse sau protejate, fișierele audio, grafica, căile materialelor private și ID-urile private sunt excluse. Propunerea rămâne în schiță și nu este publicată automat.') }}</small>
            <button class="action" :disabled="!assistantConsent || assistantInstruction.trim().length<8 || busy">
              <Sparkles />{{ t('Prepare AI proposal','Pregătește propunerea AI') }} · 1 {{ t('credit','credit') }}
            </button>
          </form>
          <p v-else class="muted">{{ t('Gemini is not enabled for this workspace.','Gemini nu este activat pentru acest workspace.') }}</p>
          <div v-if="assistantProposal" class="group assistant-result">
            <h3>{{ t('Proposal','Propunere') }}</h3>
            <p>{{ assistantProposal.rationale }}</p>
            <div v-if="assistantProposal.copy.length" class="assistant-copy">
              <div v-for="item in assistantProposal.copy" :key="item.kind">
                <strong>{{ titles[item.kind] }}</strong>
                <p>{{ item.text }}</p>
              </div>
            </div>
            <div class="row assistant-theme">
              <i class="sample" :style="{background:assistantProposal.accent}" />
              <span>{{ assistantProposal.template }} · {{ assistantProposal.font }} · {{ assistantProposal.action }}</span>
            </div>
            <p v-if="assistantStale" class="warning" role="status">{{ t('The draft has changed since this proposal was generated. Prepare a new one.','Schița s-a schimbat de când a fost generată propunerea. Pregătește una nouă.') }}</p>
            <p v-else-if="!proposalChanges" role="status">{{ t('The proposal matches the current draft.','Propunerea coincide cu schița curentă.') }}</p>
            <button class="tool" :disabled="!proposalChanges || busy" :aria-pressed="proposalVisible" @click="showProposal=!showProposal">
              <Eye />{{ proposalVisible ? t('Show current draft','Arată schița curentă') : t('Preview proposal','Previzualizează propunerea') }}
            </button>
            <button class="action" :disabled="!proposalChanges || busy" @click="applyAssistant"><Check />{{ t('Apply to draft','Aplică în schiță') }}</button>
            <button class="tool" @click="dismissProposal"><X />{{ t('Discard proposal','Renunță la propunere') }}</button>
          </div>
        </template>
        <template v-if="panel==='history'">
          <p v-if="!state.history.length">{{ t('No saved drafts yet','Nicio schiță salvată') }}</p>
          <p v-if="state.scheduled">{{ t('Scheduled','Programat') }} · {{ new Date(state.scheduled).toLocaleString() }}</p>
          <button v-if="state.scheduled" class="action" @click="run(()=>save())"><X /> {{ t('Cancel schedule','Anulează programarea') }}</button>
          <button :title="t('Restore in editor','Restaurează în editor')" class="revision" v-for="item in state.history" :key="item.version" @click="run(()=>restore(item.version))">
            <span><b>v{{ item.version }} · {{ item.version===state.published && state.url ? 'Live' : item.status }}</b>
            <br>{{ new Date(item.date).toLocaleString() }}<span v-if="item.issue" class="warning"><br>{{ scheduleIssues[item.issue] }}</span></span><WandSparkles v-if="item.release"/><RotateCcw />
          </button>
        </template>
      </fieldset>
      <div class="stage-area">
        <div class="status">
          <span><i :class="{live:state.url && !proposalVisible}"></i>{{ proposalVisible ? t('AI proposal preview','Previzualizarea propunerii AI') : state.url ? 'Live · v'+(state.published || 0) : t('Private draft','Schiță privată') }}</span>
          <a v-if="state.url" :href="state.url" target="_blank" rel="noopener">{{ t('View site','Vezi site-ul') }} <ArrowUpRight /></a>
          <span v-else>{{ state.page.profile.name }}</span>
        </div>
        <div class="screen" :class="{phone, 'proposal-screen':proposalVisible}" tabindex="0"
          role="region" :aria-label="proposalVisible ? t('AI proposal preview','Previzualizarea propunerii AI') : t('Artist website preview','Previzualizarea site-ului artistului')">
          <ArtistCanvas v-bind="state.page" :key="String(preview)" :blocks="canvasBlocks" :layout="canvasLayout ?? layout" :products="products"
            :selected="panel==='sections'?selected:undefined" :editing="!preview && !proposalVisible" preview @select="select" />
        </div>
      </div>
    </div>
    <button v-else-if="error" class="tool" @click="run(load)"><RotateCcw />{{ t('Retry','Reîncearcă') }}</button>
    <dialog ref="publishModal" v-if="state && policy">
      <h2>{{ t('Publish artist site','Publică site-ul artistului') }}</h2>
      <p>{{ state.page.profile.name }} · {{ presets[policy.preset] }}</p>
      <p v-if="withShop">{{ [policy.shirt?t('T-shirt','Tricou')+' €'+policy.shirtPrice:null,policy.poster?'Poster €'+policy.posterPrice:null].filter(Boolean).join(' · ') }}</p>
      <p v-if="bannerOn">{{ t('New banners','Bannere noi') }} · {{ policy.bannerDays }} {{ t('days','zile') }}</p>
      <p v-if="layout?.sponsor">{{ layout.sponsor }} · {{ policy.repeatSponsor?t('Recurring sponsor','Sponsor recurent'):layout.banner?t('Current banner only','Doar bannerul curent'):t('Next banner only','Doar următorul banner') }}</p>
      <p v-if="difference.length">{{ difference.join(' · ') }}</p>
      <label v-if="state.url">{{ t('Schedule (optional, local time)','Programare (opțional, ora locală)') }}<input type="datetime-local" v-model="scheduling"></label>
      <label class="check" v-if="policy.automatic"><input type="checkbox" v-model="consent">{{ t('I approve future automatic updates for new public Hubs.','Aprob actualizările automate la publicarea fiecărui Hub.') }}</label>
      <div class="row"><button class="tool" @click="publishModal?.close()">{{ t('Cancel','Renunță') }}</button>
        <button class="tool primary" :disabled="busy || policy.automatic && !consent" @click="publishModal?.close();run(()=>save(true))">
          <component :is="scheduling?Clock:Globe" />{{ scheduling?t('Schedule','Programează'):t('Publish now','Publică acum') }}
        </button></div>
    </dialog>
    <dialog ref="aiModal">
      <strong>{{ inspiration?.title }} · {{ inspiration?.identity?.[frame] }}</strong>
      <h2>Gemini · 1 {{ t('credit','credit') }}</h2>
      <p>{{ t('Send the public release title, format, color and energy to Gemini for this suggestion?','Trimiți la Gemini titlul public, formatul, culoarea și energia lansării pentru această propunere?') }}</p>
      <div class="row"><button class="tool" @click="aiModal?.close()">{{ t('Cancel','Renunță') }}</button>
        <button class="tool primary" @click="aiModal?.close();run(suggest)"><Sparkles />{{ t('Send','Trimite') }}</button></div>
    </dialog>
  </main>
</template>

<style scoped src="./siteBuilder.css"></style>
<style scoped>
.sample { display:inline-block;width:16px;height:16px;border-radius:50%;border:1px solid currentColor }
button[aria-pressed=true]:has(.sample) { outline:2px solid var(--ring) }
</style>
