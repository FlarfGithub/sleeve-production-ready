<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue';
import { ArrowUpRight, AudioLines, Play, X, Search, MapPin, ArrowRight, ShoppingBag } from '@lucide/vue';
import { tr, locale } from '@/lib/i18n';
import { searchShows, storeLink, theme, type ArtistSite } from '@/lib/artist';
import { request } from '@/lib/session';
import type { Block, Kind, Product, SiteLayout } from '@/lib/siteBuilder';

const props = defineProps<ArtistSite & {
  layout: SiteLayout; blocks: Block[]; products: Product[]; cityUrl?: string | null;
  preview?: boolean; editing?: boolean; selected?: Kind;
}>();
const emit = defineEmits<{select: [kind: Kind]}>();
const find = (url: string | null) => props.releases.find(r => r.url === url);
const featured = computed(() => find(props.layout.featured));
const promotion = (slot: 'banner'|'hero'|'popup',url: string) =>
  !props.preview && props.layout.promotionBase ? props.layout.promotionBase+'/'+slot+'/'+url.slice(5) : url;
const now = ref(Date.now());
const banner = computed(() => !props.layout.expires || Date.parse(props.layout.expires)>now.value ? find(props.layout.banner) : undefined);
watch(()=>props.layout.expires,(expiry,_,cleanup)=>{
  now.value=Date.now();
  if(!expiry) return;
  let timer: ReturnType<typeof setTimeout>;
  const tick=()=>{
    now.value=Date.now();
    const delay=Date.parse(expiry)-now.value;
    if(delay>0) timer=setTimeout(tick,Math.min(delay,86400000));
  };
  tick();
  cleanup(()=>clearTimeout(timer));
},{immediate:true});
const catalog = computed(() => props.releases.filter(r => props.layout.catalog.includes(r.url)));
const bio = computed(() => props.blocks.find(b=>b.kind==='bio')?.text || props.profile.bio);
const shop = computed(() => storeLink(props.design.shop));
const palette = computed(() => theme({accent:props.layout.accent,energy:50}, {...props.design,font:props.layout.font,palette:'auto'}));
const names = computed(() => ({
  hero: props.profile.name, music: tr('Music','Muzică','Música','Musique'), bio:tr('About','Despre','Biografía','À propos'),
  events: tr('Shows','Concerte','Conciertos','Concerts'), merch:'Merch', city:tr('Request a show','Cere un concert','Pide un concierto','Demander un concert'),
  cta:tr('Listen now','Ascultă acum','Escuchar ahora','Écouter'),
}));
const visible = computed(() => props.blocks.filter(b=>!b.hidden && ({
  hero:true, music:catalog.value.length, bio:bio.value, events:props.events.length,
  merch:shop.value || props.products.length, city:true, cta:featured.value
})[b.kind]));
const has = (kind:Kind) => visible.value.some(b=>b.kind===kind);
const primary = computed(() => {
  const action = props.layout.action;
  if (action==='events' && has('events')) return {url:'#events',label:names.value.events};
  if (action==='merch' && has('merch')) return {url:'#merch',label:'Merch'};
  if (featured.value) return {url:promotion('hero',featured.value.url),label:names.value.cta};
  const first = visible.value.find(b=>b.kind!=='hero');
  return first && {url:'#'+first.kind,label:names.value[first.kind]};
});
const query = ref('');
const showSearchLabel = computed(()=>tr('Find a show','Caută un concert','Buscar','Rechercher'));
const cityLabel = computed(()=>tr('City','Oraș','Ciudad','Ville'));
const shows = computed(() => searchShows(props.events,query.value));
const date = computed(()=>new Intl.DateTimeFormat(locale.value,{day:'numeric',month:'short',year:'numeric',timeZone:'UTC'}));
const popup = ref<HTMLDialogElement>();
const player = ref<HTMLDialogElement>();
const video = ref<HTMLVideoElement>();
const active = ref('');
const failed = ref(false);
function play(url:string) {
  if (props.editing || !video.value) return;
  active.value = url;
  failed.value = false;
  video.value.src = url+'/preview';
  player.value?.showModal();
  void video.value.play().catch(() => failed.value=true);
}
onMounted(()=>{
  if (!props.layout.popup || !featured.value || props.editing || location.hash || !has('hero')) return;
  const key = 'sleeve.announcement:'+featured.value.url;
  try {
    if (!props.preview && sessionStorage.getItem(key)) return;
    if (!props.preview) sessionStorage.setItem(key,'1');
  } catch { /* Session storage is optional. */ }
  popup.value?.showModal();
});
const city = ref(''), email = ref(''), pending = ref(false), sent = ref(false), error = ref('');
async function vote() {
  if (!props.cityUrl || pending.value) return;
  pending.value = true;
  error.value = '';
  try {
    await request(props.cityUrl,'POST',{city:city.value,email:email.value});
    sent.value = true;
  } catch (e) { error.value = (e as Error).message; }
  finally { pending.value = false; }
}
function choose(kind:Kind,event:MouseEvent) {
  if (props.editing) {
    event.preventDefault();
    emit('select',kind);
  }
}
</script>

<template>
  <div class="artist-canvas" :style="palette" :class="[layout.template,{editing,'public-site':!preview}]">
    <dialog ref="popup" v-if="featured" class="promo">
      <button aria-label="Close" @click="popup?.close()"><X /></button>
      <small>{{ profile.name }}</small><h2>{{ featured.title }}</h2>
      <a class="pill" :href="promotion('popup',featured.url)">{{ names.cta }} <ArrowUpRight /></a>
    </dialog>
    <dialog ref="player" @close="video?.pause()">
      <button aria-label="Close" @click="player?.close()"><X /></button>
      <a v-if="failed" class="pill" :href="active">{{ names.cta }} <ArrowUpRight /></a>
      <video v-show="!failed" ref="video" playsinline controls />
    </dialog>
    <a v-if="banner" class="banner" :href="promotion('banner',banner.url)" @click="choose('hero',$event)">
      <small v-if="layout.sponsor">{{ tr('Sponsored by','Sponsorizat de','Patrocina','Sponsorisé par') }} {{ layout.sponsor }} · </small>
      <small v-else>{{ tr('New release','Lansare nouă','Nuevo lanzamiento','Nouvelle sortie') }} · </small>
      {{ banner.title }} <ArrowUpRight :size="17" />
    </a>
    <nav>
      <b><AudioLines :size="23" /> {{ profile.name }}</b>
      <a v-for="b in visible.filter(b=>!['hero','cta','city'].includes(b.kind))" :key="b.kind" :href="'#'+b.kind"
        @click="choose(b.kind,$event)">{{ names[b.kind] }}</a>
    </nav>
    <section v-for="b in visible" :key="b.kind" :id="b.kind" :class="{chosen:editing && selected===b.kind}" @click="choose(b.kind,$event)">
      <template v-if="b.kind==='hero'">
        <video v-if="featured && layout.template!=='minimal'" :key="featured.url" class="film" :src="featured.url+'/preview#t=12.4'"
          playsinline preload="metadata" muted aria-hidden="true" />
        <div class="headline">
          <small v-if="featured">{{ featured.type }} &nbsp; / &nbsp; {{ featured.title }}</small>
          <h1 :class="{long:(b.text || profile.name).length>17}">{{ b.text || profile.name }}</h1>
          <button v-if="featured && layout.action==='watch'" class="pill" @click="play(featured.url)"><Play fill="currentColor" :size="17" /> {{ tr('Watch','Vezi clipul','Ver','Regarder') }}</button>
          <a v-else-if="primary" class="pill" :href="primary.url">{{ primary.label }} <ArrowUpRight :size="18" /></a>
        </div>
      </template>
      <template v-else-if="b.kind==='cta' && featured">
        <a class="pill" :href="featured.url">{{ b.text || names.cta }} <ArrowUpRight :size="18" /></a>
      </template>
      <template v-else>
        <h2>{{ b.kind==='bio' ? names.bio : b.text || names[b.kind] }}</h2>
        <template v-if="b.kind==='music'">
          <div class="line" v-for="r in catalog" :key="r.url">
            <button class="play" :aria-label="'Play '+r.title" @click="play(r.url)"><Play fill="currentColor" :size="17" /></button>
            <a :href="r.url"><strong>{{ r.title }}</strong><small>{{ r.type }}</small><ArrowUpRight /></a>
          </div>
        </template>
        <p v-if="b.kind==='bio'" class="bio">{{ bio }}</p>
        <template v-if="b.kind==='events'">
          <label v-if="events.length>2" class="line"><Search aria-hidden="true" /><input type="search" v-model="query" :aria-label="showSearchLabel" :placeholder="showSearchLabel" /></label>
          <a class="line" v-for="event in shows" :key="event.url" :href="event.url">
            <time>{{ date.format(new Date(event.date)) }}</time>
            <span><strong>{{ event.title }}</strong><br>{{ event.city }} · {{ event.venue }}</span><ArrowUpRight />
          </a>
          <p v-if="!shows.length">{{ tr('No results','Niciun rezultat','Sin resultados','Aucun résultat') }}</p>
        </template>
        <template v-if="b.kind==='merch'">
          <div class="grid-products">
            <figure v-for="p in products" :key="p.id">
              <img :src="p.image" :alt="p.title+' '+p.kind" loading="lazy">
              <figcaption>{{ p.title }} · {{ p.kind==='shirt' ? tr('T-shirt','Tricou','Camiseta','T-shirt') : 'Poster' }} <b>€{{ p.price }}</b></figcaption>
              <small v-if="p.pickup"><MapPin :size="15" /> {{ tr('Concert pickup','Ridicare la concert','Recogida en concierto','Retrait au concert') }}</small>
            </figure>
          </div>
          <a v-if="shop" :href="shop" class="pill" target="_blank" rel="noopener noreferrer"><ShoppingBag :size="17" /> {{ tr('Visit shop','Magazin','Tienda','Boutique') }}</a>
        </template>
        <template v-if="b.kind==='city'">
          <p v-if="sent" role="status">{{ tr('Request saved','Cerere salvată','Solicitud guardada','Demande enregistrée') }}</p>
          <form v-else @submit.prevent="vote">
            <input v-model="city" maxlength="80" required :aria-label="cityLabel" :placeholder="cityLabel" autocomplete="address-level2" />
            <input v-model="email" maxlength="200" required type="email" aria-label="Email" placeholder="Email" autocomplete="email" />
            <button class="pill" :disabled="!cityUrl || pending">{{ tr('Send','Trimite','Enviar','Envoyer') }} <ArrowRight :size="16" /></button>
            <p>{{ tr('Your email only prevents duplicate votes.','Folosim emailul doar pentru a evita voturile duble.','El correo evita votos duplicados.','L’e-mail évite les doublons.') }}</p>
            <p v-if="error" role="alert">{{ error }}</p>
          </form>
        </template>
      </template>
    </section>
    <footer><b>{{ profile.name }}</b><a href="/" @click="choose('hero',$event)">sleeve.</a></footer>
  </div>
</template>

<style scoped>
.artist-canvas{color:var(--ink);background:var(--paper);container-type:inline-size;overflow-wrap:anywhere;isolation:isolate;line-height:1.45;letter-spacing:0}
.public-site{display:flex;flex-direction:column;min-height:100svh}
.public-site footer{margin-top:auto}
.public-site #hero:only-of-type{flex:1}
nav,footer,.line,.line a,nav b,form,.pill,.banner,figcaption{display:flex;align-items:center;gap:16px}
nav,footer{padding:18px 6%;font-size:13px;flex-wrap:wrap;font-weight:700}
nav b,footer b{margin-right:auto;font-size:17px;gap:8px}
nav svg,.play,small svg{color:var(--highlight)}
.banner,.pill{background:var(--signal);color:var(--on-signal);font-size:14px;justify-content:center;font-weight:800;padding:12px 20px}
.banner{flex-wrap:wrap;gap:6px}
.pill{width:fit-content;border-radius:50px;min-height:44px;gap:10px}
section{position:relative;padding:42px 6%;border-bottom:1px solid #ffffff30}
.editing section{cursor:pointer}
.editing section:hover,.chosen{outline:2px solid #5ca9ff;outline-offset:-2px}
#hero{display:flex;align-items:flex-end;min-height:clamp(320px,53cqi,66svh);isolation:isolate;background:#102341 url('../assets/concert.webp') center 48%/cover;overflow:hidden;padding:7% 6%}
.film,#hero::after{position:absolute;inset:0;width:100%;height:100%;object-fit:cover;z-index:-2}
#hero::after{content:'';z-index:-1;background:#05071274;box-shadow:inset 0 -100px 110px #02020a52}
.vinyl #hero{background-image:url('../assets/coast.webp');align-items:center;justify-content:center;text-align:center}
.vinyl .pill{margin:auto}
.minimal #hero{background:var(--signal);color:var(--on-signal)}
.minimal #hero::after{display:none}
.minimal .pill{background:var(--on-signal);color:var(--signal)}
.headline{width:100%;text-wrap:balance;overflow-wrap:anywhere}
h1,h2{font-family:var(--display);font-weight:var(--weight);font-style:var(--slant);letter-spacing:0;line-height:1.05}
h1{font-size:104px;margin:12px 0 28px}
h1.long{font-size:60px}
h2{font-size:38px;margin-bottom:22px}
small,time{font:600 12px/1.45 ui-monospace,monospace;text-transform:uppercase}
small svg{display:inline}
.line{border-top:1px solid #ffffff38;padding:18px 0;flex-wrap:wrap}
.line a{flex:1;min-width:0;flex-wrap:wrap}
.line span,.line strong{margin-right:auto;flex:1}
strong{font-size:21px}
.play{background:transparent;border:1px solid;border-radius:50%;height:44px;width:44px;display:grid;place-items:center}
.bio{font-size:19px;white-space:pre-line;max-width:62ch}
.artist-canvas p{color:inherit}
.grid-products{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,205px),1fr));gap:22px;margin-bottom:16px}
figure{max-width:440px}
figcaption{margin:12px 0 4px;justify-content:space-between}
figure img{width:100%;aspect-ratio:1;object-fit:contain;background:#e6e6e3}
form{flex-wrap:wrap}
form p{flex-basis:100%;font-size:13px}
input{min-width:0;border-bottom:1px solid #aaa;flex:1 1 170px;padding:12px;color:inherit}
footer a{font-size:21px;font-weight:900}
dialog{margin:auto;width:min(92%,560px);background:#0c0d10;color:white;padding:45px 22px 22px}
dialog video{max-height:72svh;margin:auto}
dialog::backdrop{background:#000b}
dialog button{position:absolute;right:12px;top:12px}
a:hover,button:hover{text-decoration:underline}
@container (max-width:850px){h1{font-size:72px}h1.long{font-size:46px}}
@container (max-width:560px){h1{font-size:48px}h1.long{font-size:34px}h2{font-size:30px}nav{gap:10px}nav b{width:100%}section{padding:28px 6%}.line{gap:9px}.line small{display:none}strong{font-size:17px}time{width:100%}#hero{min-height:350px;padding-bottom:40px}}
</style>
