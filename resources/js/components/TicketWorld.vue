<script setup lang="ts">
import { computed, nextTick, onMounted, onBeforeUnmount, ref, shallowRef, watch } from 'vue';
import { ArrowUpRight, Building2 as Buildings, Check, Earth, LocateFixed, Map as MapIcon, MapPin, Minus, Music2, Plus, Search, Shuffle, X, LoaderCircle, Layers, Ticket, Crosshair } from '@lucide/vue';
import { locale, tr } from '@/lib/i18n';
import { normalize, stopsFor, type Concert, type Point, type Stop } from '@/lib/ticketWorld';
import { createCamera, jumpDuration } from '@/lib/ticketCamera';
import type { createTerrain } from '@/lib/ticketTerrain';

const props = defineProps<{ concerts: Concert[]; preview?: boolean }>();
const emit = defineEmits<{ preview: [] }>();
const stops = stopsFor(props.concerts);
const byPoint = new Map(stops.map(stop => [stop.point.join(), stop]));
const canvas = ref<HTMLCanvasElement>();
const detail = ref<HTMLElement>();
const panel = ref<HTMLElement>();
const lite = navigator.hardwareConcurrency <= 4 || ((navigator as Navigator & {deviceMemory?:number}).deviceMemory ?? 8) <= 4;
const mode = ref<'world'|'flat'|'region'|'city'>('world');
const overview = computed(() => mode.value==='world' || mode.value==='flat');
const player = ref<HTMLElement>();
const availableOnly = ref(false);
const loading = ref(false);
const tilted = ref(true);
const offline = ref(false);
const results = ref<HTMLElement>();
const failed = ref(false);
const search = ref('');
const selected = shallowRef<Stop | null>(null);
const here = shallowRef<Stop | null>(null);
const visited = ref(new Set<string>());
const query = computed(() => normalize(search.value.trim()));
const matches = computed(() => props.concerts.filter(c =>
  (!selected.value || (c.point && byPoint.get(c.point.join()) === selected.value)) &&
  (!availableOnly.value || c.available>0) && normalize([c.title,c.venue,c.artist,c.city].join(' ')).includes(query.value)));
const cities = computed(() => stops.filter(s => normalize(s.name).includes(query.value)));
const dates = computed(() => new Intl.DateTimeFormat(locale.value, {day:'numeric',month:'short',year:'numeric',timeZone:'UTC'}));
let globe: ReturnType<typeof createCamera> | undefined;
let terrain: ReturnType<typeof createTerrain> | undefined;
let generation = 0;
let lastPoint = stops[0].point;
let previousOverview: 'world' | 'flat' = 'world';
const zoomLevels = { world: 1, flat: 1 };
function center() { return terrain?.center() ?? globe?.center() ?? lastPoint; }
function reset() {
  generation++;
  if (globe && (mode.value === 'world' || mode.value === 'flat')) zoomLevels[mode.value] = globe.zoom();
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
    const pins = Array.from(panel.value.querySelectorAll<HTMLElement>('.pin'));
    if (view === 'world' || view === 'flat') {
      previousOverview = view;
      const { createRenderer } = view==='flat' ? await import('@/lib/ticketFlat') : await import('@/lib/ticketSphere');
      if (generation !== id || !canvas.value) return;
      globe = createCamera(canvas.value, stops, pins, arrive, unavailable, lite, point, view==='flat', createRenderer, zoomLevels[view]);
      loading.value = false;
    } else {
      const { createTerrain } = await import('@/lib/ticketTerrain');
      if (generation !== id || !detail.value) return;
      terrain = createTerrain(detail.value, point, view === 'city', lite, stops, pins, arrive,
        (city,pitch) => { mode.value = city ? 'city' : 'region'; tilted.value = pitch; },
        p => { queueMicrotask(() => { if (generation === id) void show('world',p); }); },
        () => { loading.value = false; }, unavailable);
    }
  } catch { unavailable(); }
}
function zoom(delta:number) {
  if (terrain) terrain.zoom(delta);
  else globe?.magnify(1.5 ** delta);
}
watch([selected, search, availableOnly], () => results.value?.scrollTo(0,0));

function switchView(view: typeof mode.value) {
  if (view==='flat' || view==='world') {
    try { localStorage.setItem('sleeve.tickets.flat',String(view==='flat')); } catch { /* optional preference */ }
  }
  void show(view, view==='city' ? here.value?.point ?? center() : center());
}
let tap: PointerEvent | null = null;
function startTap(e:PointerEvent) {
  tap = e.isPrimary && e.button===0 && e.target instanceof HTMLCanvasElement ? e : null;
}
function trackTap(e:PointerEvent) {
  if (tap && (e.pointerId!==tap.pointerId || Math.hypot(tap.clientX-e.clientX,tap.clientY-e.clientY)>7)) tap = null;
}
function endTap(e:PointerEvent) {
  trackTap(e);
  const start = tap; tap = null;
  if (!start || e.timeStamp-start.timeStamp>500 || !panel.value) return;
  const bounds = panel.value.getBoundingClientRect();
  const x = e.clientX-bounds.left, y = e.clientY-bounds.top;
  hop(x-bounds.width/2);
  // Let MapLibre finish processing the pointer release before starting the camera.
  const id = generation;
  requestAnimationFrame(() => { if (id===generation) (globe ?? terrain)?.jump(x,y); });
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

function visit(stop: Stop) {
  search.value = '';
  selected.value = stop;
  arrive(stop);
  hop();
  void show(mode.value==='flat' ? 'flat' : 'city',stop.point);
  if (panel.value && panel.value.getBoundingClientRect().top < 0) panel.value.scrollIntoView({block:'center'});
}
function randomStop() {
  const candidates = stops.filter(s => !visited.value.has(s.name));
  const pool = candidates.length ? candidates : stops.filter(s => s !== here.value);
  visit(pool[Math.floor(Math.random()*pool.length)]);
}
function arrive(stop: Stop | null) {
  here.value = stop;
  if (stop) visited.value.add(stop.name);
}
onMounted(() => {
  let flat = false;
  try { flat = localStorage.getItem('sleeve.tickets.flat')==='true'; } catch { /* optional preference */ }
  void show(flat ? 'flat' : 'world');
});
onBeforeUnmount(reset);
</script>

<template>
  <main class="atlas" :class="{ fallback:failed }">
    <section v-show="!failed" ref="panel" class="space" :data-mode="mode" :aria-busy="loading"
      @pointerdown.capture="startTap" @pointermove.capture="trackTap" @pointerup.capture="endTap" @pointercancel.capture="tap=null">
      <canvas v-if="overview" :key="mode" ref="canvas" tabindex="0" :aria-label="tr('Concert map','Harta concertelor','Mapa de conciertos','Carte des concerts')" />
      <div v-else ref="detail" class="terrain" />
      <button v-for="stop in stops" :key="stop.point.join()" hidden class="pin"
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
      <div class="score"><LoaderCircle v-if="loading" class="animate-spin" :size="17" /><Earth v-else :size="17" /> {{ visited.size }} / {{ stops.length }} <span>{{ tr('cities visited','orașe vizitate','ciudades visitadas','villes visitées') }}</span></div>
      <div class="tools scales">
        <button :aria-pressed="mode==='world'" :title="tr('Globe','Glob','Globo','Globe')" @click="switchView('world')"><Earth /></button>
        <button :aria-pressed="mode==='region'" :title="tr('Region','Regiune','Región','Région')" @click="switchView('region')"><MapIcon /></button>
        <button :aria-pressed="mode==='city'" :title="tr('City','Oraș','Ciudad','Ville')" @click="switchView('city')"><Buildings /></button>
        <button class="flat" :aria-pressed="mode==='flat'" title="2D · Low poly" @click="switchView('flat')"><Layers />2D</button>
      </div>
      <p v-if="offline" role="status" class="unavailable">{{ tr('Map details unavailable','Detaliile hărții nu sunt disponibile','Mapa detallado no disponible','Carte détaillée indisponible') }}</p>
      <div class="tools">
        <button v-if="!overview" :aria-pressed="tilted" :title="tr('Tilt','Înclinare','Inclinación','Inclinaison')" @click="terrain?.tilt()">3D</button>
        <button :title="tr('Zoom in','Apropie','Acercar','Agrandir')" @click="zoom(1)"><Plus /></button>
        <button :title="tr('Zoom out','Depărtează','Alejar','Réduire')" @click="zoom(-1)"><Minus /></button>
        <button :title="tr('Recenter','Recentrează','Volver al centro','Recentrer')" @click="show(mode,selected?.point ?? stops[0].point)"><Crosshair /></button>
        <button :title="tr('Random city','Oraș la întâmplare','Ciudad al azar','Ville au hasard')" @click="randomStop"><Shuffle /></button>
      </div>
      <button v-if="here" class="location" @click="visit(here)"><LocateFixed :size="17"/>{{ here.name }} <span v-if="here.concerts.length">{{ here.concerts.length }} ♫</span></button>
    </section>
    <section class="directory">
      <div class="eyeline"><Music2 :size="16"/> SLEEVE TICKETS{{ preview?' / DEMO':'' }}</div>
      <h1>{{ tr('Concert map','Harta concertelor','Mapa de conciertos','Carte des concerts') }}</h1>
      <div class="lookup"><Search :size="18"/><input type="search" v-model="search" @input="selected = null"
        :placeholder="tr('Artist, city or venue','Artist, oraș sau sală','Artista, ciudad o sala','Artiste, ville ou salle')" />
        <button :aria-pressed="availableOnly" :title="tr('Available tickets only','Doar cu locuri disponibile','Solo con entradas disponibles','Places disponibles uniquement')" @click="availableOnly=!availableOnly"><Ticket :size="20" /></button>
      </div>
      <div class="heading">
        <h2 aria-live="polite">{{ selected?.name ?? tr('Upcoming concerts','Concerte viitoare','Próximos conciertos','Prochains concerts') }}</h2>
        <button v-if="selected" @click="selected=null" :title="tr('All cities','Toate orașele','Todas las ciudades','Toutes les villes')"><X :size="18"/></button>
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
        <p v-if="!matches.length" role="status">{{ query || availableOnly ? tr('No matching concerts.','Niciun concert găsit.','Sin resultados.','Aucun résultat.') : tr('No concerts announced yet.','Încă nu sunt concerte anunțate.','Todavía no hay conciertos anunciados.','Aucun concert annoncé pour le moment.') }}</p>
        <template v-if="cities.length && !failed">
          <h3>{{ tr('Explore cities','Explorează orașe','Explorar ciudades','Explorer les villes') }}</h3>
          <button v-for="city in cities" :key="city.point.join()" class="city" @click="visit(city)">
            <Check v-if="visited.has(city.name)" :size="16"/><MapPin v-else :size="16"/>{{ city.name }}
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
.space {position:relative;isolation:isolate;overflow:hidden;background-image:radial-gradient(circle at 15px 35px,#ffffff82 .7px,transparent 1px),radial-gradient(circle at 70px 51px,#96caff70 1px,transparent 1.3px);background-size:97px 135px,167px 93px}
canvas {width:100%;height:100%;display:block;touch-action:none;cursor:grab;position:absolute;inset:0;filter:drop-shadow(0 0 17px #418dff66)}
canvas:active {cursor:grabbing}
.terrain {position:absolute;inset:0;background:#173c51}
.unavailable {position:absolute;top:66px;left:10px;font-size:13px;padding:5px;background:#071127}
button {cursor:pointer;color:inherit;display:inline-flex;align-items:center;justify-content:center;gap:8px}
button[hidden] {display:none}
.pin,.player {position:absolute;left:50%;top:50%}
.pin {width:34px;height:34px;text-shadow:0 1px 4px #00112a,0 0 5px #00112a}
.pin i {width:11px;height:11px;background:#eafaff;border:2px solid #246293;border-radius:50%;box-shadow:0 0 8px #b3f5ff}
.pin span {background:var(--gold);color:#171c39;padding:6px;border:2px solid #481d08;border-radius:50%;box-shadow:0 0 0 5px #ffae4650}
.pin b {display:none;position:absolute;top:31px;font-size:11px;white-space:nowrap;max-width:115px;overflow:hidden;text-overflow:ellipsis}
.pin.named b,.pin:hover b,.pin:focus-visible b {display:block}
.pin.current {visibility:hidden}
.pin:hover,.pin:focus-visible {z-index:2;color:var(--gold)}
.player {pointer-events:none;margin:-54px 0 0 -22px;transform-origin:50% 93%;filter:drop-shadow(0 2px 3px #06132a80)}
.shadow {position:absolute;left:50%;top:50%;transform:translate(-50%,-50%);width:36px;height:11px;background:#03132988;box-shadow:0 0 0 2px #ffdc86;border-radius:50%;pointer-events:none}
.player i {position:absolute;top:45px;left:4px;width:36px;height:54px;opacity:0;background:linear-gradient(#ffef9a,transparent);clip-path:polygon(14% 0,80% 0,60% 100%,46% 55%,30% 95%)}
.space[data-mode=flat] canvas {filter:none}
@media(prefers-reduced-motion:no-preference){.walking .shoe{animation:step .32s infinite alternate}.walking .shoe+.shoe{animation-delay:-.32s}.walking svg{animation:bounce .16s infinite alternate}}
@keyframes step {to{transform:translateY(-5px)}}
@keyframes bounce {to{transform:translateY(2px)}}
.score,.tools,.location {position:absolute;display:flex;align-items:center;gap:9px;background:#071127ed;border:1px solid #ffffff29;padding:10px 14px;border-radius:8px;font-size:13px;font-weight:750}
.score {left:16px;top:16px;color:#bce9ff;pointer-events:none}
.tools {right:16px;bottom:16px;flex-direction:column;padding:0;gap:0}
.tools button {width:44px;height:44px}
.tools svg {width:18px}
.tools.scales {bottom:auto;top:16px;flex-direction:row;overflow:hidden}
.tools button.flat {width:68px;gap:5px;border-left:1px solid #ffffff30}
.tools button:hover {background:#ffffff10}
button:focus-visible,article a:focus-visible {outline:2px solid var(--gold);outline-offset:-2px}
.tools button[aria-pressed=true] {color:var(--gold);background:#ffffff14}
.location {bottom:16px;left:50%;transform:translateX(-50%);color:var(--gold);max-width:60%;overflow-wrap:anywhere}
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
button:hover,article a:hover {color:var(--gold)}
.credit {font-size:11px;color:#9aafc9;padding-top:14px}
.credit a {text-decoration:underline}
.fallback {display:block;height:auto}
.fallback .directory {max-width:900px;margin:auto}
@media(max-width:820px){.atlas{display:block;height:auto;min-height:0}.space{height:clamp(325px,44svh,530px)}.directory{padding:22px 20px;min-height:420px}.results{max-height:450px;flex:auto}.tools{right:8px;bottom:8px}.score{left:8px;top:8px;font-size:11px;padding:7px 9px}.location{bottom:8px;font-size:12px}h1{font-size:26px;margin:6px 0 14px}}
@media(max-width:820px){.tools.scales{top:8px}.tools button{width:42px;height:42px}.score span{display:none}.score{height:44px}.location {max-width:calc(100% - 124px)}.directory{padding-top:18px}}
</style>
