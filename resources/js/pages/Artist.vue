<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import { locale, tr } from '@/lib/i18n';
import LanguagePicker from '@/components/LanguagePicker.vue';
import { Head } from '@inertiajs/vue3';
import { ArrowUpRight, ChevronLeft, ChevronRight, Play, X, ShoppingBag, Search, Ticket } from '@lucide/vue';
import { mainRelease, theme, searchShows, storeLink, type ArtistSite } from '../lib/artist';

import ArtistCanvas from '@/components/ArtistCanvas.vue';
import type { SiteLayout, Block, Product } from '@/lib/siteBuilder';
const props = defineProps<ArtistSite & {preview?:boolean; blocks?: Block[] | null; layout?:SiteLayout; products?:Product[]; cityUrl?:string|null}>();
const block = (kind: string) => props.blocks?.find(b => b.kind === kind);
const visible = (kind: string) => !props.blocks || !!block(kind) && !block(kind)?.hidden;
const order = (kind: string) => props.blocks ? {order: block(kind)?.order ?? 99} : undefined;
const biography = computed(() => block('bio')?.text ?? props.profile.bio);
const index = ref(mainRelease(props.releases, props.design.featured));
const shop = computed(() => storeLink(props.design.shop));
const search = ref('');
const shows = computed(() => searchShows(props.events, search.value));
const announce = ref<HTMLDialogElement>();
const query = ref<HTMLInputElement>();
function findShows() {
  announce.value?.close();
  query.value?.focus({ preventScroll:true });
  query.value?.scrollIntoView({block:'center'});
}
onMounted(() => {
  if (!props.design.popup || !featured.value || !announce.value || (!props.preview && location.hash)) return;
  const key = 'sleeve.announcement:' + featured.value.url;
  if (!props.preview) {
    try {
      if (sessionStorage.getItem(key)) return;
      sessionStorage.setItem(key, '1');
    } catch { /* Storage is optional. */ }
  }
  announce.value.showModal();
});
const featured = computed(() => props.releases[index.value]);
const video = ref<HTMLVideoElement>();
const failed = ref(false);
const screening = ref(false);
const date = computed(() => new Intl.DateTimeFormat(locale.value === 'en' ? 'en-GB' : locale.value, {
  day: '2-digit', month: 'short', year: 'numeric', timeZone: 'UTC',
}));
const longestWord = computed(() => Math.max(...props.profile.name.split(/\s+/).map(word => word.length)));

function releaseLabel(type: string) {
  if (type === 'single') return tr('single', 'single', 'sencillo', 'single');
  if (type === 'album') return tr('album', 'album', 'álbum', 'album');
  return type;
}

function select(step: number) {
  failed.value = false;
  index.value = (index.value + step + props.releases.length) % props.releases.length;
}

function closePlayer() {
  video.value?.pause();
  screening.value = false;
}

function unavailable() {
  closePlayer();
  failed.value = true;
}

function play() {
  if (!video.value) return;
  screening.value = true;
  void video.value.play().catch(error => {
    if (error.name !== 'AbortError') unavailable();
  });
}
</script>

<template>
  <Head :title="profile.name" />
  <ArtistCanvas v-if="layout && blocks" v-bind="props" :layout="layout" :blocks="blocks" :products="products ?? []" />
  <main v-else class="site" :style="theme(featured?.identity,design)" :data-first="design.layout" @keydown.esc="closePlayer">
    <dialog v-if="featured && design.popup" ref="announce" aria-labelledby="release-title" class="announcement">
      <button autofocus class="dismiss" :aria-label="tr('Close','Închide','Cerrar','Fermer')" @click="announce?.close()"><X /></button>
      <div class="bill">
        <small>{{ profile.name }} / {{ design.featured ? tr('Featured','În prim-plan','Destacado','À la une') : tr('New release','Lansare nouă','Nuevo lanzamiento','Nouvelle sortie') }}</small>
        <h2 id="release-title">{{ featured.title }}</h2>
        <a class="listen" :href="featured.url"><Play :size="20" fill="currentColor" />{{ tr('Listen now','Ascultă acum','Escuchar ahora','Écouter') }}</a>
        <a v-if="shop" :href="shop" target="_blank" rel="noopener noreferrer"><ShoppingBag :size="20" />{{ tr('Shop merch','Cumpără merch','Ver tienda','Boutique') }} <ArrowUpRight :size="16" /></a>
        <button v-if="events.length" @click="findShows"><Ticket :size="20" />{{ tr('Find shows','Caută concerte','Buscar conciertos','Trouver un concert') }}</button>
      </div>
    </dialog>
    <header v-if="visible('hero')" class="stage" :class="{ screening }">
      <div class="print" aria-hidden="true">{{ profile.name.slice(0, 2) }}</div>
      <video v-if="featured && !failed" :key="featured.url" ref="video" :src="featured.url + '/preview#t=0.5'"
        playsinline preload="metadata" :controls="screening" :aria-hidden="!screening"
        :aria-label="tr(`${featured.title} preview`, `Fragment din ${featured.title}`, `Avance de ${featured.title}`, `Extrait de ${featured.title}`)" @error="unavailable" @ended="closePlayer" />
      <button v-if="screening" class="close" :aria-label="tr('Close preview', 'Închide previzualizarea', 'Cerrar vista previa', 'Fermer l’aperçu')" @click="closePlayer"><X /></button>
      <div v-show="!screening" class="cover shell">
        <nav :aria-label="tr('Artist sections', 'Secțiunile artistului', 'Secciones del artista', 'Rubriques de l’artiste')">
          <a class="wordmark" href="/">sleeve<span>.</span></a>
          <a v-if="releases.length" href="#music">{{ tr('Music', 'Muzică', 'Música', 'Musique') }}</a>
          <a v-if="events.length" href="#shows">{{ tr('Live', 'Concerte', 'Conciertos', 'Concerts') }}</a>
          <a v-if="profile.bio" href="#about">{{ tr('About', 'Despre', 'Biografía', 'À propos') }}</a>
          <a v-if="shop" :href="shop" target="_blank" rel="noopener noreferrer"><ShoppingBag :size="16" /> {{ tr('Merch','Magazin','Tienda','Boutique') }}</a>
          <LanguagePicker />
        </nav>
        <h1 :class="{ long: longestWord > 10 || profile.name.length > 32 }">{{ profile.name }}</h1>
        <div v-if="featured" class="spotlight">
          <button v-if="!failed" class="play" :aria-label="tr(`Play preview of ${featured.title}`, `Redă un fragment din ${featured.title}`, `Reproducir avance de ${featured.title}`, `Écouter un extrait de ${featured.title}`)" @click="play"><Play fill="currentColor" /></button>
          <a :href="featured.url">
            <small>{{ failed
              ? tr('Preview unavailable', 'Fragment indisponibil', 'Avance no disponible', 'Extrait indisponible')
              : tr('15s preview', 'Fragment de 15 s', 'Avance de 15 s', 'Extrait de 15 s') }} / {{ releaseLabel(featured.type) }}</small>
            <strong>{{ featured.title }} <ArrowUpRight :size="18" /></strong>
          </a>
          <div v-if="releases.length > 1" class="switcher">
            <button :aria-label="tr('Previous release', 'Lansarea anterioară', 'Lanzamiento anterior', 'Sortie précédente')" @click="select(-1)"><ChevronLeft /></button>
            <span aria-live="polite">{{ index + 1 }} / {{ releases.length }}</span>
            <button :aria-label="tr('Next release', 'Lansarea următoare', 'Siguiente lanzamiento', 'Sortie suivante')" @click="select(1)"><ChevronRight /></button>
          </div>
        </div>
      </div>
    </header>

    <div class="shell sections">
      <section v-if="releases.length" id="music" :style="order('hero')">
        <h2>{{ tr('Releases', 'Lansări', 'Lanzamientos', 'Sorties') }}</h2>
        <a v-for="(release, i) in releases" :key="release.url" class="record" :href="release.url">
          <small>{{ String(i + 1).padStart(2, '0') }}</small>
          <strong>{{ release.title }}</strong><small>{{ releaseLabel(release.type) }}</small><ArrowUpRight />
        </a>
      </section>
      <section v-if="events.length && visible('events')" id="shows" :style="order('events')">
        <h2>{{ tr('Live', 'Concerte', 'Conciertos', 'Concerts') }}</h2>
        <label class="lookup"><Search :size="20" />
          <input ref="query" type="search" v-model="search" :placeholder="tr('City, venue or show','Oraș, sală sau concert','Ciudad, sala o concierto','Ville, salle ou concert')" :aria-label="tr('Find shows','Caută concerte','Buscar conciertos','Chercher des concerts')" />
        </label>
        <p v-if="!shows.length" role="status">{{ tr('No matching shows.','Niciun concert găsit.','Sin resultados.','Aucun concert trouvé.') }}</p>
        <a v-for="event in shows" :key="event.url" class="show" :href="event.url">
          <time :datetime="event.date">{{ date.format(new Date(event.date)) }}</time>
          <div><strong>{{ event.title }}</strong><p>{{ event.venue }}, {{ event.city }}</p></div>
          <ArrowUpRight />
        </a>
      </section>
      <section v-if="biography && visible('bio')" id="about" :style="order('bio')">
        <h2>{{ tr('About', 'Despre', 'Biografía', 'À propos') }}</h2><p>{{ biography }}</p>
      </section>
      <section v-if="shop && visible('merch')" id="merch" :style="order('merch')">
        <h2>Merch</h2><a :href="shop" target="_blank" rel="noopener noreferrer">{{ tr('Shop merch','Cumpără merch','Ver tienda','Boutique') }} ↗</a>
      </section>
      <section v-if="featured && visible('cta')" :style="order('cta')">
        <a :href="featured.url">{{ block('cta')?.text || tr('Listen now','Ascultă acum','Escuchar ahora','Écouter') }} ↗</a>
      </section>
      <footer><strong>{{ profile.name }}</strong><a href="/">{{ tr('Made with sleeve', 'Creat cu sleeve', 'Hecho con sleeve', 'Créé avec sleeve') }} <ArrowUpRight :size="16" /></a></footer>
    </div>
  </main>
</template>

<style scoped>
.site { --lime:var(--highlight); color:var(--ink); background:var(--paper); min-height:100svh; overflow-wrap:anywhere; }
h1, h2 { letter-spacing:0; }
.shell { width:min(90%, 1280px); margin:auto; }
.stage { background:color-mix(in srgb,var(--signal) 24%,black); position:relative; isolation:isolate; overflow:hidden; color:white; }
.print, video, .stage::after { position:absolute; inset:0; z-index:-1; width:100%; height:100%; }
.print { display:grid; place-items:center; font:italic 900 55rem/.75 Georgia,serif; text-transform:uppercase; color:var(--signal); white-space:nowrap; transform:rotate(-14deg); }
video { object-fit:cover; background:transparent; }
.stage::after { content:''; background:#060a0a88; pointer-events:none; }
.cover, .screening { min-height:clamp(420px, 70svh, 780px); }
.cover { display:flex; flex-direction:column; justify-content:space-between; padding:18px 0 32px; gap:48px; }
.screening video { object-fit:contain; background:black; z-index:1; }
.close { position:absolute; top:16px; right:5%; z-index:2; background:var(--paper); border-radius:50%; }
nav, .spotlight, .switcher, footer, footer a { display:flex; align-items:center; gap:18px; }
nav a, footer a { display:inline-flex; min-height:44px; align-items:center; font-weight:800; }
.wordmark { font-size:1.6rem; margin-right:auto; }
.wordmark span { color:var(--lime); }
h1 { font-size:8rem; line-height:1; text-wrap:balance; }
h1.long { font-size:4rem; }
button { display:grid; place-items:center; min-width:44px; height:44px; }
.play { width:62px; height:62px; border-radius:50%; background:var(--signal); color:var(--on-signal); flex-shrink:0; }
.switcher { margin-left:auto; gap:4px; white-space:nowrap; font-variant-numeric:tabular-nums; }
.spotlight { border-top:1px solid #ffffff80; padding-top:20px; }
.spotlight strong { display:block; font-size:1.4rem; }
.spotlight svg { display:inline; }
small, time { font:600 .8rem/1.5 ui-monospace, monospace; text-transform:uppercase; }
section { padding:52px 0 10px; }
h2 { font:italic 3.4rem/1.1 Georgia,serif; margin-bottom:26px; }
.record, .show { display:grid; align-items:center; gap:24px; border-top:1px solid #bdbfb8; padding:22px 0; }
.record { grid-template-columns:3rem 1fr auto auto; }
.show { grid-template-columns:9rem 1fr auto; }
section strong { font-size:1.65rem; line-height:1.25; }
.show p { color:inherit; margin-top:4px; }
#about p { color:inherit; white-space:pre-line; max-width:52ch; font-size:1.3rem; }
footer { border-top:2px solid; margin-top:64px; padding:20px 0; justify-content:space-between; }
footer { flex-wrap:wrap; order:100; }
footer a { gap:4px; }
.stage :focus-visible { outline-color:var(--lime); }
.stage a:hover, .switcher button:hover { color:var(--lime); }
.record:hover, .show:hover, .record:focus-visible, .show:focus-visible { background:var(--signal); color:var(--on-signal); }
@media (prefers-reduced-motion:no-preference) {
  h1, video { animation:develop .55s ease-out; }
  .play, .record, .show { transition:transform .2s ease, padding .2s ease; }
  .play:hover { transform:scale(1.08); }
  .record:hover, .show:hover { padding-inline:14px; }
  @keyframes develop { from { opacity:0; transform:translateY(10px); } }
}
@media (max-width:1000px) { h1 { font-size:5rem; } }
@media (max-width:640px) {
  h1 { font-size:3.5rem; }
  h1.long { font-size:2.5rem; }
  nav, .spotlight { gap:12px; flex-wrap:wrap; }
  .spotlight a { flex:1; min-width:50%; }
  .switcher { width:100%; justify-content:flex-end; }
  .cover { padding-bottom:18px; }
  .record { grid-template-columns:1.3rem 1fr auto auto; gap:10px; }
  .show { grid-template-columns:1fr auto; gap:8px; }
  time { grid-column:1 / -1; }
  section { padding-top:36px; }
  section strong, #about p { font-size:1.12rem; }
  h2 { font-size:2.6rem; }
  .print { font-size:32rem; }
}
.site h1,.site h2 {font-family:var(--display);font-weight:var(--weight);font-style:var(--slant)}
.sections {display:flex;flex-direction:column}
[data-first=tour] #shows,[data-first=bio] #about {order:-1}
.lookup {display:flex;align-items:center;gap:12px;border-bottom:2px solid var(--highlight);max-width:500px;margin-bottom:24px}
.lookup input {width:100%;min-width:0;padding:14px 0;font-size:16px}
.lookup input::placeholder {color:#ccc}
.site nav {flex-wrap:wrap}
.announcement {margin:auto;width:min(92%,640px);max-height:90dvh;overflow:auto;color:var(--ink);background:var(--paper);border-top:10px solid var(--signal);overscroll-behavior:contain}
.announcement::backdrop {background:#000a}
.announcement .dismiss {position:absolute;right:10px;top:10px}
.bill {padding:48px 7% 32px;overflow-wrap:anywhere}
.bill small {display:block;color:var(--highlight);padding-right:28px}
.bill h2 {margin:18px 0 32px;line-height:1.06}
.bill a,.bill button {width:100%;display:flex;gap:12px;align-items:center;justify-content:center;font-weight:800;border-bottom:1px solid #ffffff35;min-height:54px}
.bill .listen {background:var(--signal);color:var(--on-signal)}
.bill a:hover,.bill button:hover {text-decoration:underline}
@media (prefers-reduced-motion:no-preference) { .announcement[open] {animation:develop .3s ease-out} }
@media (max-width:480px) { .bill h2 {font-size:2rem} }
</style>
