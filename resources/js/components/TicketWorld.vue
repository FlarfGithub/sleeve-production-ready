<script setup lang="ts">
import { computed, nextTick, onMounted, onBeforeUnmount, ref, shallowRef, watch } from 'vue';
import { ArrowLeft, ArrowUpRight, Maximize, Minimize, Navigation2, Building2 as Buildings, Check, Earth, LocateFixed, Map as MapIcon, MapPin, Minus, Music2, Plus, Search, Shuffle, X, LoaderCircle, Layers, Ticket, Crosshair } from '@lucide/vue';
import { locale, tr } from '@/lib/i18n';
import { searchAtlas, stopsFor, type Concert, type Point, type Stop } from '@/lib/ticketWorld';
import { createCamera, jumpDuration, maxZoom } from '@/lib/ticketCamera';
import type { createTerrain } from '@/lib/ticketTerrain';

const props = defineProps<{ concerts: Concert[]; preview?: boolean }>();
const emit = defineEmits<{ preview: [] }>();
const stops = computed(() => stopsFor(props.concerts));
const byPoint = computed(() => new Map(stops.value.map(stop => [stop.point.join(), stop])));
const expanded = ref(false);
const bearing = ref(0);
const atMax = ref(false);
const atMin = ref(true);
const mapTitle = computed(() => tr('Concert map','Harta concertelor','Mapa de conciertos','Carte des concerts'));
const searchTitle = computed(() => tr('Artist, city or venue','Artist, oraș sau sală','Artista, ciudad o sala','Artiste, ville ou salle'));
const canvas = ref<HTMLCanvasElement>();
const detail = ref<HTMLElement>();
const panel = ref<HTMLElement>();
const lite = navigator.hardwareConcurrency <= 4 || ((navigator as Navigator & {deviceMemory?:number}).deviceMemory ?? 8) <= 4;
const mode = ref<'world'|'flat'|'region'|'city'>('world');
const overview = computed(() => mode.value==='world' || mode.value==='flat');
const views = computed(() => [
  {key:'world', label:tr('Globe','Glob','Globo','Globe'), icon:Earth},
  {key:'flat', label:'2D', icon:Layers},
  {key:'region', label:tr('Region','Regiune','Región','Région'), icon:MapIcon},
  {key:'city', label:tr('City','Oraș','Ciudad','Ville'), icon:Buildings},
] as const);
const player = ref<HTMLElement>();
const availableOnly = ref(false);
const loading = ref(false);
const tilted = ref(true);
const offline = ref(false);
const results = ref<HTMLElement>();
const failed = ref(false);
const search = ref('');
const selectedKey = ref('');
const selected = computed(() => byPoint.value.get(selectedKey.value));
const here = shallowRef<Stop | null>(null);
const visited = ref(new Set<string>());
const filtered = computed(() => searchAtlas(props.concerts, stops.value, search.value, availableOnly.value));
const cities = computed(() => filtered.value.cities);
const matches = computed(() => selected.value
  ? filtered.value.concerts.filter(c => c.point?.join() === selectedKey.value)
  : filtered.value.concerts);
const dates = computed(() => new Intl.DateTimeFormat(locale.value, {day:'numeric',month:'short',year:'numeric',timeZone:'UTC'}));
let globe: ReturnType<typeof createCamera> | undefined;
let terrain: ReturnType<typeof createTerrain> | undefined;
let generation = 0;
let lastPoint = stops.value[0].point;
let overviewPoint = lastPoint;
let previousOverview: 'world' | 'flat' = 'world';
const zoomLevels = { world: 1, flat: 1 };
function center() { return terrain?.center() ?? globe?.center() ?? lastPoint; }
function syncPins() {
  if (!panel.value) return;
  const pins = Array.from(panel.value.querySelectorAll<HTMLElement>('.pin'));
  (globe ?? terrain)?.setPins(cities.value, pins);
}
// Position pins after Vue has rendered the location badge and translated controls.
watch([cities, here, loading, offline, locale], syncPins, { flush: 'post' });
function reset() {
  cancelTap();
  generation++;
  if (globe && (mode.value === 'world' || mode.value === 'flat')) {
    zoomLevels[mode.value] = globe.zoom();
    overviewPoint = globe.center();
  }
  globe?.dispose(); globe = undefined;
  terrain?.dispose(); terrain = undefined;
  panel.value?.classList.remove('walking');
  for (const pin of panel.value?.querySelectorAll<HTMLElement>('.pin') ?? []) pin.hidden = true;
}
async function show(view: typeof mode.value, point = center()) {
  lastPoint = point;
  offline.value = false;
  if (terrain && (view==='city' || view==='region')) { terrain.focus(point, view === 'city'); return; }
  if (globe && view === mode.value) { globe.fly(point); return; }
  reset();
  const id = generation;
  mode.value = view;
  loading.value = true;
  atMin.value = atMax.value = false;
  bearing.value = 0;
  here.value = null;
  function unavailable() {
    if (generation !== id) return;
    if (view === 'region' || view === 'city') {
      void show(previousOverview, lastPoint);
      offline.value = true;
    } else if (view === 'world') {
      void show('flat',center());
      offline.value = true;
    } else {
      failed.value = true;
      reset();
    }
  }
  try {
    await nextTick();
    if (id !== generation || !panel.value) return;
    if (view === 'world' || view === 'flat') {
      previousOverview = view;
      const { createRenderer } = view==='flat' ? await import('@/lib/ticketFlat') : await import('@/lib/ticketSphere');
      if (generation !== id || !canvas.value) return;
      const trackZoom = (z: number) => {
        atMin.value = z <= 1;
        atMax.value = z >= maxZoom(view==='flat');
      };
      globe = createCamera(canvas.value, arrive, unavailable, lite, point, view==='flat', createRenderer, zoomLevels[view], trackZoom);
      trackZoom(globe.zoom());
      syncPins();
      loading.value = false;
    } else {
      const { createTerrain } = await import('@/lib/ticketTerrain');
      if (generation !== id || !detail.value) return;
      terrain = createTerrain(detail.value, point, view === 'city', lite, arrive,
        (city,pitch,angle,limit) => {
          mode.value = city ? 'city' : 'region';
          tilted.value = pitch;
          bearing.value = angle;
          atMax.value = limit;
        },
        p => { queueMicrotask(() => { if (generation === id) back(p); }); },
        () => { if (generation === id) loading.value = false; }, unavailable);
      terrainCanvas()?.setAttribute('aria-label', mapTitle.value);
      syncPins();
    }
  } catch { unavailable(); }
}
function terrainCanvas() { return detail.value?.querySelector('canvas'); }
watch(mapTitle, title => terrainCanvas()?.setAttribute('aria-label',title));
function focusMap() {
  (canvas.value ?? terrainCanvas())?.focus({preventScroll:true});
}
async function back(point = overviewPoint) {
  selectedKey.value = '';
  await show(previousOverview, point);
  focusMap();
}
function recenter() {
  const point = selected.value?.point ?? cities.value[0]?.point ?? stops.value[0].point;
  if (globe && !selected.value) globe.magnify(1/globe.zoom());
  void show(mode.value,point);
}
function shortcuts(e:KeyboardEvent) {
  if (e.ctrlKey || e.metaKey || e.altKey) return;
  if (e.key==='Escape') {
    if (expanded.value) expanded.value = false;
    else if (!overview.value) void back();
    else selectedKey.value = '';
    return;
  }
  if (!(e.target instanceof HTMLCanvasElement)) return;
  if (e.key==='+' || e.key==='=') zoom(1);
  else if (e.key==='-') zoom(-1);
  else if (e.key==='Home') recenter();
  else return;
  e.preventDefault();
}
function zoom(delta:number) {
  if (terrain) terrain.zoom(delta);
  else globe?.magnify(1.5 ** delta);
}
watch([selectedKey, search, availableOnly], () => results.value?.scrollTo(0,0), {flush:'post'});
watch(cities, list => {
  if (!list.some(s => s.point.join() === selectedKey.value)) selectedKey.value = '';
});
function clearFilters() {
  selectedKey.value = search.value = '';
  availableOnly.value = false;
}

function switchView(view: typeof mode.value) {
  if (view === mode.value && overview.value) return;
  if (view==='flat' || view==='world') {
    try { localStorage.setItem('sleeve.tickets.flat',String(view==='flat')); } catch { /* optional preference */ }
  }
  void show(view, view==='city' ? here.value?.point ?? center() : center());
}
let tap: PointerEvent | null = null;
let pending: {x:number; y:number; timer:number} | undefined;
function cancelTap() {
  clearTimeout(pending?.timer);
  pending = undefined;
  tap = null;
}
function startTap(e:PointerEvent) {
  if (!e.isPrimary || !(e.target instanceof HTMLCanvasElement)) cancelTap();
  tap = e.isPrimary && e.button===0 && e.target instanceof HTMLCanvasElement ? e : null;
}
function trackTap(e:PointerEvent) {
  if (tap && (e.pointerId!==tap.pointerId || Math.hypot(tap.clientX-e.clientX,tap.clientY-e.clientY)>7)) cancelTap();
}
function endTap(e:PointerEvent) {
  trackTap(e);
  const start = tap; tap = null;
  if (!start || e.timeStamp-start.timeStamp>500 || !panel.value) return;
  const bounds = panel.value.getBoundingClientRect();
  const x = e.clientX-bounds.left, y = e.clientY-bounds.top;
  const twice = pending && Math.hypot(x-pending.x,y-pending.y)<28;
  cancelTap();
  if (twice) {
    if (terrain) terrain.doubleTap(x,y);
    else globe?.magnify(2,e.clientX,e.clientY);
    return;
  }
  // A second tap zooms at the original position, without first moving the map.
  pending = {x,y,timer:window.setTimeout(() => {
    pending = undefined;
    hop(x-bounds.width/2);
    (globe ?? terrain)?.jump(x,y);
  },250)};
}
function hop(dx=0) {
  const robot = player.value;
  if (!robot || matchMedia('(prefers-reduced-motion: reduce)').matches) return;
  const tilt = Math.max(-14,Math.min(14,dx/6));
  const options = {duration:jumpDuration, easing:'linear'};
  for (const el of [robot,robot.firstElementChild]) el?.getAnimations().forEach(a=>a.cancel());
  robot.animate([
    {transform:'none'}, {transform:'scale(1.14,.82)',offset:.11,easing:'ease-out'},
    {transform:`translate(${tilt}px,-48px) rotate(${tilt}deg)`,offset:.5,easing:'ease-in'},
    {transform:'scale(1.16,.80)',offset:.87}, {transform:'none'},
  ],options);
  robot.firstElementChild?.animate([{opacity:0},{opacity:.35},{opacity:0}],options);
}

async function visit(stop: Stop) {
  selectedKey.value = stop.point.join();
  expanded.value = false;
  arrive(stop);
  hop();
  if (mode.value === 'flat' && globe && globe.zoom()<4) globe.magnify(4/globe.zoom());
  await show(mode.value==='flat' ? 'flat' : 'city',stop.point);
  const rect = panel.value?.getBoundingClientRect();
  if (rect && (rect.top < -1 || rect.bottom > innerHeight+1)) panel.value?.scrollIntoView({block:'start'});
  focusMap();
}
function randomStop() {
  const candidates = cities.value.filter(s => !visited.value.has(s.point.join()));
  const pool = candidates.length ? candidates : cities.value.filter(s => s.point.join() !== here.value?.point.join());
  if (pool.length) void visit(pool[Math.floor(Math.random()*pool.length)]);
}
function arrive(stop: Stop | null) {
  here.value = stop;
  if (stop) visited.value.add(stop.point.join());
}
onMounted(() => {
  let flat = false;
  try { flat = localStorage.getItem('sleeve.tickets.flat')==='true'; } catch { /* optional preference */ }
  void show(flat ? 'flat' : 'world');
});
onBeforeUnmount(reset);
</script>

<template>
  <main class="atlas" :class="{ fallback:failed, expanded:expanded && !failed }">
    <section v-show="!failed" ref="panel" class="space" :data-mode="mode" :aria-busy="loading"
      @keydown="shortcuts" @wheel.capture="cancelTap" @pointerdown.capture="startTap" @pointermove.capture="trackTap" @pointerup.capture="endTap" @pointercancel.capture="cancelTap">
      <canvas v-if="overview" :key="mode" ref="canvas" tabindex="0" :aria-label="mapTitle" />
      <div v-else ref="detail" class="terrain" />
      <button v-for="stop in cities" :key="stop.point.join()" hidden class="pin"
        :class="{ live:stop.concerts.length, current:here === stop }" :title="stop.name" :aria-label="stop.name" @click="visit(stop)">
        <span v-if="stop.concerts.length"><Music2 :size="14" /></span><i v-else />
        <b>{{ stop.name }}</b>
      </button>
      <div class="shadow" aria-hidden="true" />
      <div class="player" ref="player" aria-hidden="true">
        <i />
        <svg width="44" height="58" viewBox="0 0 44 58" fill="none" stroke="#071127" stroke-width="2.3" stroke-linejoin="round">
          <path class="shoe" d="M15 41h7v11H11v-4l4-2z" fill="#fff"/><path class="shoe" d="M29 41h-7v11h11v-4l-4-2z" fill="#fff"/>
          <path d="M14 27Q5 30 5 41l7 1 1-5v8h18v-8l1 5 7-1q0-11-9-14" fill="#ff784b"/>
          <rect x="7" y="4" width="30" height="27" rx="12" fill="#fff1c6"/>
          <rect x="11" y="12" width="22" height="14" rx="7" fill="#142641"/>
          <path d="M18 17v4m8-4v4" stroke="#8efbe7" stroke-linecap="round"/>
          <path d="M6 19C4-3 40-3 38 19" stroke="#ffd158" stroke-width="3"/>
          <rect x="2" y="14" width="7" height="12" rx="3" fill="#ffd158"/><rect x="35" y="14" width="7" height="12" rx="3" fill="#ffd158"/>
          <path d="M17 34l-2 6m8-6-2 6m8-6-2 6" stroke="white"/>
        </svg>
      </div>
      <div v-if="overview" class="score">
        <LoaderCircle v-if="loading" class="animate-spin" :size="17" /><Earth v-else :size="17" />
        {{ visited.size }} / {{ stops.length }} <span>{{ tr('cities visited','orașe vizitate','ciudades visitadas','villes visitées') }}</span>
      </div>
      <button v-else class="score back" :title="tr('Back to map','Înapoi la hartă','Volver al mapa','Retour à la carte')" @click="back()">
        <ArrowLeft :size="18"/>{{ previousOverview==='flat' ? '2D' : views[0].label }}
      </button>
      <div class="tools scales">
        <button v-for="view in views" :key="view.key" :aria-pressed="mode===view.key" :title="view.label" :aria-label="view.label" @click="switchView(view.key)">
          <component :is="view.icon" /><span :class="{always:view.key==='flat'}">{{ view.label }}</span>
        </button>
      </div>
      <div v-if="loading" class="loading" role="status"><LoaderCircle class="animate-spin" :size="16"/>{{ tr('Loading map','Se încarcă harta','Cargando mapa','Chargement de la carte') }}</div>
      <button v-if="offline" class="unavailable" @click="offline=false">{{ tr('Map details unavailable','Detaliile hărții nu sunt disponibile','Mapa detallado no disponible','Carte détaillée indisponible') }}<X :size="16"/></button>
      <div class="tools utilities">
        <button :title="expanded ? tr('Show list','Arată lista','Ver lista','Afficher la liste') : tr('Expand map','Extinde harta','Ampliar mapa','Agrandir la carte')" :aria-expanded="expanded" @click="expanded=!expanded"><Minimize v-if="expanded"/><Maximize v-else/></button>
        <button :disabled="!cities.length || (cities.length===1 && !!here)" :title="tr('Random city','Oraș la întâmplare','Ciudad al azar','Ville au hasard')" @click="randomStop"><Shuffle /></button>
      </div>
      <div class="tools zoom">
        <template v-if="!overview">
          <button class="north" :title="tr('Reset north','Nord în sus','Orientar al norte','Réorienter au nord')" @click="terrain?.north()"><Navigation2 :style="{transform:'rotate('+(-bearing)+'deg)'}" /></button>
          <button :aria-pressed="tilted" :title="tr('Tilt','Înclinare','Inclinación','Inclinaison')" @click="terrain?.tilt()">3D</button>
        </template>
        <button :disabled="atMax" :title="tr('Zoom in','Apropie','Acercar','Agrandir')" @click="zoom(1)"><Plus /></button>
        <button :disabled="atMin" :title="tr('Zoom out','Depărtează','Alejar','Réduire')" @click="zoom(-1)"><Minus /></button>
        <button :title="tr('Recenter','Recentrează','Volver al centro','Recentrer')" @click="recenter"><Crosshair /></button>
      </div>
      <button v-if="here" class="location" @click="visit(here)"><LocateFixed :size="17"/><b>{{ here.name }}</b> <span v-if="here.concerts.length">{{ here.concerts.length }} ♫</span></button>
    </section>
    <section class="directory">
      <div class="eyeline"><Music2 :size="16"/> SLEEVE TICKETS{{ preview?' / DEMO':'' }}</div>
      <h1>{{ mapTitle }}</h1>
      <div class="lookup"><Search :size="18"/><input type="search" v-model="search" @input="selectedKey = ''" :aria-label="searchTitle" :placeholder="searchTitle"
        @keydown.enter.prevent="!$event.isComposing && !failed && search.trim() && cities.length && visit(cities[0])" />
        <button :aria-pressed="availableOnly" :title="tr('Available tickets only','Doar cu locuri disponibile','Solo con entradas disponibles','Places disponibles uniquement')" @click="availableOnly=!availableOnly"><Ticket :size="20" /></button>
      </div>
      <div class="heading">
        <h2 aria-live="polite">{{ selected?.name ?? tr('Upcoming concerts','Concerte viitoare','Próximos conciertos','Prochains concerts') }}</h2>
        <button v-if="selected" @click="selectedKey=''" :title="tr('All cities','Toate orașele','Todas las ciudades','Toutes les villes')"><X :size="18"/></button>
        <strong v-else>{{ matches.length }}</strong>
      </div>
      <div class="results" ref="results">
        <article v-for="concert in matches" :key="concert.url">
          <time :datetime="concert.date">{{ dates.format(new Date(concert.date)) }}</time>
          <a :href="concert.url" @click="preview && ($event.preventDefault(), emit('preview'))">{{ concert.title }} <ArrowUpRight :size="18"/></a>
          <p>{{ concert.artist }} · {{ concert.venue }}</p>
          <button v-if="concert.point && !failed" @click="visit(byPoint.get(concert.point.join())!)"><MapPin :size="15"/>{{ concert.city }}</button>
          <p v-else>{{ concert.city }}</p>
          <small>
            {{ concert.free ? tr('Free','Gratuit','Gratis','Gratuit') : concert.proposed ? tr('Proposed','Propus','Propuesto','Proposé') : tr('Confirmed','Confirmat','Confirmado','Confirmé') }}
            <template v-if="concert.from_minor"> · {{ tr('from','de la','desde','dès') }} {{ (concert.from_minor / 100).toLocaleString(locale) }} {{ concert.currency }}</template>
            · {{ concert.available ? concert.available + ' ' + (concert.available===1 ? tr('place left','loc disponibil','plaza disponible','place disponible') : tr('places left','locuri disponibile','plazas disponibles','places disponibles')) : tr('Unavailable','Indisponibil','No disponible','Indisponible') }}
          </small>
          <button v-if="preview" class="vip" @click="emit('preview')"><Ticket :size="18"/> {{ !concert.available ? tr('My demo pass','Biletul meu demo','Mi entrada demo','Mon billet démo') : tr('Last VIP ticket','Ultimul bilet VIP','Última entrada VIP','Dernière place VIP') }} <ArrowUpRight :size="16"/></button>
        </article>
        <p v-if="!matches.length" role="status">{{ search.trim() || availableOnly ? tr('No matching concerts.','Niciun concert găsit.','Sin resultados.','Aucun résultat.') : tr('No concerts announced yet.','Încă nu sunt concerte anunțate.','Todavía no hay conciertos anunciados.','Aucun concert annoncé pour le moment.') }}</p>
        <button v-if="!matches.length && (search.trim() || availableOnly)" class="clear" @click="clearFilters"><X :size="16"/>{{ tr('Clear filters','Șterge filtrele','Quitar filtros','Réinitialiser les filtres') }}</button>
        <template v-if="cities.length && !failed">
          <h3>{{ tr('Explore cities','Explorează orașe','Explorar ciudades','Explorer les villes') }}</h3>
          <button v-for="city in cities" :key="city.point.join()" :aria-current="selectedKey === city.point.join() ? 'location' : undefined" class="city" @click="visit(city)">
            <Check v-if="visited.has(city.point.join())" :size="16"/><MapPin v-else :size="16"/>{{ city.name }}
            <span v-if="city.concerts.length">{{ city.concerts.length }} ♫</span><LocateFixed :size="16"/>
          </button>
        </template>
      </div>
      <div class="credit">© <a href="https://www.geonames.org/">GeoNames</a> · <a href="https://creativecommons.org/licenses/by/4.0/">CC BY 4.0</a> · Natural Earth</div>
      <div class="credit"><a href="https://openfreemap.org/">OpenFreeMap</a> · © OpenMapTiles · © <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> · <a href="https://registry.opendata.aws/terrain-tiles/">AWS Terrain Tiles</a></div>
    </section>
  </main>
</template>

<style scoped>
.vip {background:#ffda76;color:#151e2b;padding:11px 18px;border-radius:6px;font-weight:800;margin-top:12px}
button.vip:hover {background:#ffe4a1;color:#131922}
.atlas {display:grid;color:#f5f9ff;grid-template-columns:minmax(0,1fr) minmax(340px,32%);min-height:640px;height:calc(100svh - 68px);background:#050d20;letter-spacing:0;--gold:#ffd36f}
.atlas.expanded {grid-template-columns:1fr}
.expanded .directory {display:none}
.space {position:relative;container-type:inline-size;--edge:16px;--target:44px;isolation:isolate;overflow:hidden;background-image:radial-gradient(circle at 15px 35px,#ffffff82 .7px,transparent 1px),radial-gradient(circle at 70px 51px,#96caff70 1px,transparent 1.3px);background-size:97px 135px,167px 93px}
canvas {width:100%;height:100%;display:block;touch-action:none;cursor:grab;position:absolute;inset:0;filter:drop-shadow(0 0 17px #418dff66)}
canvas:active {cursor:grabbing}
.terrain {position:absolute;inset:0;background:#173c51}
.unavailable,.loading {position:absolute;top:calc(var(--edge) + 54px);left:var(--edge);font-size:13px;padding:10px 12px;background:#071127ec;border-radius:8px;max-width:calc(100% - 80px);display:flex;align-items:center;gap:8px}
.loading {color:#bce9ff;pointer-events:none}
canvas:focus-visible,.terrain :deep(canvas:focus-visible) {outline:2px solid #8ed4ff;outline-offset:-2px}
button:disabled {opacity:.42;cursor:default}
button {cursor:pointer;color:inherit;display:inline-flex;align-items:center;justify-content:center;gap:8px}
button[hidden] {display:none}
.pin,.player {position:absolute;left:50%;top:50%}
.pin {width:40px;height:40px;text-shadow:0 1px 4px #00112a,0 0 5px #00112a}
.pin i {width:11px;height:11px;background:#eafaff;border:2px solid #246293;border-radius:50%;box-shadow:0 0 8px #b3f5ff}
.pin span {background:var(--gold);color:#171c39;padding:6px;border:2px solid #481d08;border-radius:50%;box-shadow:0 0 0 5px #ffae4650}
.pin b {display:none;position:absolute;top:34px;font-size:12px;pointer-events:none;white-space:nowrap;max-width:115px;overflow:hidden;text-overflow:ellipsis}
.pin.named b,.pin:hover b,.pin:focus-visible b {display:block}
.pin.current {visibility:hidden}
.pin:hover,.pin:focus-visible {z-index:1;color:var(--gold)}
.player {pointer-events:none;margin:-54px 0 0 -22px;transform-origin:50% 93%;filter:drop-shadow(0 2px 3px #06132a80)}
.shadow {position:absolute;left:50%;top:50%;transform:translate(-50%,-50%);width:36px;height:11px;background:#03132988;box-shadow:0 0 0 2px #ffdc86;border-radius:50%;pointer-events:none}
.player i {position:absolute;top:45px;left:4px;width:36px;height:54px;opacity:0;background:linear-gradient(#ffef9a,transparent);clip-path:polygon(14% 0,80% 0,60% 100%,46% 55%,30% 95%)}
.space[data-mode=flat] canvas {filter:none}
@media(prefers-reduced-motion:no-preference){.walking .shoe{animation:step .32s infinite alternate}.walking .shoe+.shoe{animation-delay:-.32s}.walking svg{animation:bounce .16s infinite alternate}}
@keyframes step {to{transform:translateY(-5px)}}
@keyframes bounce {to{transform:translateY(2px)}}
.score,.tools,.location {position:absolute;display:flex;align-items:center;gap:9px;background:#071127ed;border:1px solid #ffffff29;padding:10px 14px;border-radius:8px;font-size:13px;font-weight:750}
.score,.tools,.location,.loading,.unavailable {z-index:2;box-shadow:0 3px 10px #0002}
.score {left:var(--edge);top:var(--edge);color:#bce9ff;height:calc(var(--target) + 2px);pointer-events:none}
.back {pointer-events:auto;color:white}
.tools {right:var(--edge);bottom:var(--edge);flex-direction:column;padding:0;gap:0;overflow:hidden}
.tools button {width:var(--target);height:var(--target)}
.tools svg {width:19px;height:19px;flex:none}
.tools.scales {bottom:auto;top:var(--edge);flex-direction:row}
.tools.scales button {width:auto;min-width:var(--target);padding-inline:12px;gap:6px}
.tools.scales button:nth-child(3) {border-left:1px solid #ffffff29}
.tools.utilities {right:auto;left:var(--edge)}
.north svg {color:#ff996a;fill:#ff784b}
.tools button:enabled:hover {background:#ffffff10}
button:focus-visible,article a:focus-visible {outline:2px solid var(--gold);outline-offset:-2px}
.tools button[aria-pressed=true],.city[aria-current] {color:var(--gold);background:#ffffff14}
.location {bottom:var(--edge);left:50%;transform:translateX(-50%);color:var(--gold);max-width:calc(100% - 148px);height:calc(var(--target) + 2px)}
.location b {white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.location svg {flex:none}
.location span,.city span {white-space:nowrap;color:var(--gold)}
.directory {display:flex;flex-direction:column;min-height:0;min-width:0;background:#101b2c;padding:28px 24px 16px;border-left:1px solid #ffffff17;overflow-wrap:anywhere}
.eyeline,.lookup,.heading,article a {display:flex;align-items:center;gap:9px}
.eyeline {font-size:12px;color:var(--gold);font-weight:800}
h1 {font-size:32px;font-weight:800;line-height:1.15;margin:10px 0 20px;letter-spacing:0}
.lookup {background:#fff;color:#233950;padding:0 13px;min-height:46px;border-radius:8px}
.lookup input {width:100%;min-width:0;font-size:16px;background:none;color:inherit;outline:none;border:none}
.lookup:focus-within {box-shadow:0 0 0 3px #73bdff}
.lookup button {flex:none;width:38px;height:36px;border-radius:6px;margin-right:-8px;color:#28445e;background:#e5eff6}
.lookup button[aria-pressed=true] {background:#116650;color:white}
.lookup svg {flex:none}
.heading,article a {justify-content:space-between}
.heading {margin-top:22px;min-height:35px}
.heading button {height:36px;width:36px}
h2,h3,.heading strong {font-weight:750;font-size:15px;letter-spacing:0}
h3 {margin:22px 0 9px}
.results {min-height:0;overflow:auto;scrollbar-width:thin;scrollbar-color:#46638f transparent;padding-right:6px;flex:1}
.results:focus-within {scroll-padding:6px}
article,.city {border-top:1px solid #ffffff1c;font-size:14px}
article {padding:16px 0;position:relative}
article time {display:block;font-variant-numeric:tabular-nums}
article small {color:#79e4bc}
article:focus-within,article:hover {border-color:#73bdfd}
article a {font-size:19px;font-weight:800;color:#fff;margin:4px 0}
article svg {flex:none}
.results p {font-size:14px;color:#b5c8e1;margin:6px 0}
article time,article small {font-size:12px;color:var(--gold);font-weight:700}
article small {display:block;margin-top:5px}
article button,.city svg:first-child {color:#8ed4ff}
.city {display:flex;width:100%;justify-content:flex-start;text-align:left;min-height:46px;font-weight:650}
.city svg {flex:none}
.city svg:last-child {margin-left:auto;color:#87a4ce;flex:none}
.clear {color:#8ed4ff;min-height:42px;font-size:14px}
button:enabled:hover,article a:hover {color:var(--gold)}
.credit {font-size:11px;color:#9aafc9;padding-top:14px}
.credit a {text-decoration:underline}
.fallback {display:block;height:auto}
.fallback .directory {max-width:900px;margin:auto}
@container (max-width:640px) {
  .tools.scales button {padding-inline:8px}
  .scales span:not(.always),.score span {display:none}
  .score {padding-inline:10px;gap:6px;font-size:12px}
  .location {font-size:12px;gap:6px;padding-inline:10px;max-width:calc(100% - 124px)}
}
@container (max-width:360px) {
  .tools.scales button:nth-child(2) svg {display:none}
  .score {padding-inline:8px}
}
@media (max-width:820px) {
  .atlas {display:block;height:auto;min-height:0}
  .space {height:clamp(325px,46svh,530px);--edge:8px;--target:42px}
  .expanded .space {height:max(320px,calc(100dvh - 68px))}
  .directory {padding:18px 20px;min-height:420px}
  .results {flex:auto;overflow:visible}
  .heading button,.lookup button {height:42px;width:42px}
  .lookup input {text-overflow:ellipsis}
  h1 {font-size:26px;margin:6px 0 14px}
  .heading {margin-top:12px}
}
@media (max-height:710px) and (min-width:821px) {
  .atlas {min-height:420px}
  .directory {padding:16px}
  .heading {margin-top:10px}
  h1 {font-size:24px;margin-block:6px 12px}
  .credit {padding-top:6px}
}
@media (prefers-reduced-motion:no-preference) {
  .tools button,.city,.location {transition:background-color .16s,color .16s}
  .location,.back,.tools.scales button[aria-pressed=true] {animation:reveal .18s ease-out}
}
@keyframes reveal {from {opacity:.45}}
</style>
