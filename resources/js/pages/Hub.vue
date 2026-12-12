<script setup lang="ts">
import { computed, ref } from 'vue';
import { theme, type Identity } from '../lib/artist';
import { tr } from '@/lib/i18n';
import LanguagePicker from '@/components/LanguagePicker.vue';
type Platform='spotify'|'apple_music'|'youtube_music';
const props = defineProps<{ identity?: Identity | null; title: string; artist: string; artistUrl: string | null; eventUrl: string | null; eventKind: 'free' | 'ticketed' | null; releaseType: string; previewUrl: string; streamingLinks: Partial<Record<Platform,string>> }>();
const platforms:{key:Platform;label:string;initial:string}[]=[{key:'spotify',label:'Spotify',initial:'S'},{key:'apple_music',label:'Apple Music',initial:'♪'},{key:'youtube_music',label:'YouTube Music',initial:'▶'}];
const destinations=computed(()=>platforms.filter(p=>props.streamingLinks?.[p.key]).map(p=>({...p,url:props.streamingLinks[p.key]})));
const video = ref<HTMLVideoElement | null>(null);
const playing = ref(false);
const error = ref(false);
function toggle(){ if(!video.value)return; if(video.value.paused) void video.value.play().catch(()=>error.value=true); else video.value.pause(); }

function releaseLabel(type: string) {
  if (type === 'single') return tr('single', 'single', 'sencillo', 'single');
  if (type === 'album') return tr('album', 'album', 'álbum', 'album');
  return type;
}
</script>

<template>
  <main class="hub" :style="theme(props.identity)" :class="{ themed: props.identity }">
    <header>
      <a class="brand" href="/">sleeve<span>.</span></a>
      <span>{{ tr('THE RELEASE ROOM', 'SALA LANSĂRILOR', 'SALA DE LANZAMIENTOS', 'ESPACE DES SORTIES') }}</span>
      <LanguagePicker />
    </header>
    <section class="stage">
      <div class="halo" aria-hidden="true"></div>
      <div class="copy">
        <div class="eyebrow">
          {{ releaseLabel(props.releaseType) }} /
          <a v-if="props.artistUrl" class="artist-link" :href="props.artistUrl">{{ props.artist }} ↗</a>
          <template v-else>{{ props.artist }}</template>
        </div>
        <h1>{{ props.title }}<span>.</span></h1>
        <p>{{ tr(`A moment from the record, shared by ${props.artist}.`, `Un fragment din înregistrare, oferit de ${props.artist}.`, `Un fragmento del disco que comparte ${props.artist}.`, `Un extrait du disque partagé par ${props.artist}.`) }}</p>
        <button class="play" type="button" @click="toggle">
          {{ playing ? tr('Ⅱ  Pause', 'Ⅱ  Pauză', 'Ⅱ  Pausar', 'Ⅱ  Pause')
            : tr('▶  Play preview', '▶  Redă fragmentul', '▶  Reproducir avance', '▶  Écouter l’extrait') }}
          <span>{{ tr('15s', '15 s', '15 s', '15 s') }}</span>
        </button>
        <p v-if="error" role="alert">{{ tr('The preview could not be played. Try refreshing.', 'Fragmentul nu a putut fi redat. Reîncarcă pagina.', 'No se pudo reproducir el avance. Recarga la página.', 'Impossible de lire l’extrait. Rechargez la page.') }}</p>
        <p v-if="props.eventUrl">
          <a class="artist-link" :href="props.eventUrl">{{ props.eventKind === 'ticketed'
            ? tr('See tickets for the next show', 'Vezi biletele pentru următorul concert', 'Ver entradas para el próximo concierto', 'Voir les billets pour le prochain concert')
            : tr('Reserve a free place at the next show', 'Rezervă un loc gratuit la următorul concert', 'Reserva una plaza gratuita para el próximo concierto', 'Réservez une place gratuite au prochain concert') }} ↗</a>
        </p>
        <nav v-if="destinations.length" class="destinations" :aria-label="tr('Streaming platforms', 'Platforme de streaming', 'Plataformas de streaming', 'Plateformes de streaming')">
          <div class="eyebrow">{{ tr('LISTEN ON YOUR PLATFORM', 'ASCULTĂ PE PLATFORMA TA', 'ESCUCHA EN TU PLATAFORMA', 'ÉCOUTEZ SUR VOTRE PLATEFORME') }}</div>
          <a v-for="p in destinations" :key="p.key" :href="p.url" target="_blank" rel="noopener noreferrer">
            <span class="platform-mark" aria-hidden="true">{{ p.initial }}</span>
            <span>{{ p.label }}</span><span aria-hidden="true">↗</span>
          </a>
        </nav>
      </div>
      <div class="sleeve">
        <video ref="video" :src="props.previewUrl" preload="metadata" playsinline controls
          @play="playing=true" @pause="playing=false" @ended="playing=false" @error="error=true"
          :aria-label="tr('Release video preview', 'Fragment video al lansării', 'Avance en vídeo del lanzamiento', 'Extrait vidéo de la sortie')"></video>
        <div class="caption">01 — {{ tr('RELEASE PREVIEW', 'FRAGMENT DIN LANSARE', 'AVANCE DEL LANZAMIENTO', 'EXTRAIT DE LA SORTIE') }} <span>JACKPOT / SLEEVE</span></div>
      </div>
    </section>
    <footer>
      <span>{{ tr('Music starts here.', 'Muzica începe aici.', 'La música empieza aquí.', 'La musique commence ici.') }}</span>
      <a href="/">{{ tr('Made with sleeve', 'Creat cu sleeve', 'Hecho con sleeve', 'Créé avec sleeve') }} ↗</a>
    </footer>
  </main>
</template>

<style scoped>
.hub.themed { --navy:var(--paper); --light-blue:var(--highlight); --ice-blue:var(--ink); --hub-text:var(--ink) }
.themed .copy h1 { font-family:var(--display);font-style:var(--slant);font-weight:var(--weight);letter-spacing:0 }
.themed .halo { background:color-mix(in srgb,var(--signal) 12%,transparent);inset:0 -100%;animation:none }
.themed .destinations a {background:#171717;border-color:var(--highlight)}
.themed .play {background:var(--signal);color:var(--on-signal)}

header, footer { flex-wrap:wrap; }
@media (max-width:520px) {
  header > span { order:1; width:100%; }
}

.artist-link { text-decoration: underline; text-underline-offset: 4px; padding-block: 12px; }
.artist-link:hover, .artist-link:focus-visible { color: white; }
.hub{min-height:100svh;background:var(--navy);color: var(--hub-text, var(--sidebar-foreground));display:grid;grid-template-rows:auto 1fr auto;padding:clamp(20px,5vw,70px);overflow:hidden}.hub header,.hub footer{display:flex;justify-content:space-between;align-items:center;gap:12px;position:relative;z-index:1}.brand{font-size:clamp(28px,4vw,48px);font-weight:850;letter-spacing:-.09em;color:white}.brand span,.copy h1 span{color:var(--light-blue)}header>span,.eyebrow,.caption,footer{font-size:11px;letter-spacing:.15em;font-weight:800;color:var(--light-blue)}.stage{position:relative;display:grid;grid-template-columns:1.2fr 1fr;gap:clamp(30px,7vw,100px);align-items:center;max-width:1180px;width:100%;margin:auto;padding:45px 0;isolation:isolate}.halo{position:absolute;inset:10% -15%;z-index:-1;background:radial-gradient(ellipse at 75% 50%,#3664a7 0%,transparent 55%);animation:breathe 9s ease-in-out infinite alternate;pointer-events:none}.copy{min-width:0}.eyebrow{text-transform:uppercase;overflow-wrap:anywhere}.copy h1{font-size:clamp(48px,8vw,118px);line-height:.98;font-weight:850;letter-spacing:-.08em;margin:24px 0;overflow-wrap:anywhere;color:white}.copy p{font-size:clamp(15px,2vw,20px);color:#c4d6ef;overflow-wrap:anywhere}.play{margin-top:30px;background:var(--light-blue);color:var(--navy);border:0;border-radius:99px;padding:15px 20px;display:inline-flex;gap:25px;align-items:center;font-weight:850}.play span{font-size:11px}.destinations{display:grid;gap:9px;max-width:330px;margin-top:30px}.destinations .eyebrow{margin-bottom:4px}.destinations a{display:grid;grid-template-columns:30px 1fr auto;align-items:center;gap:10px;padding:10px 14px;border:1px solid #89bdfb50;border-radius:10px;color:white;background:#193254;transition:background .2s,transform .2s;font-weight:750}.destinations a:hover,.destinations a:focus-visible{background:#274d7d;transform:translateX(4px)}.platform-mark{width:28px;height:28px;border-radius:50%;display:grid;place-items:center;background:var(--light-blue);color:var(--navy);font-weight:850}.sleeve{width:min(100%,360px);margin:auto;min-width:0;transform:rotate(2deg);transition:transform .4s ease;filter:drop-shadow(0 30px 60px #060e2590)}.sleeve:hover,.sleeve:focus-within{transform:rotate(0)}video{display:block;width:100%;aspect-ratio:9/16;max-height:65svh;background:#0b1528;border:1px solid #89bdfb50;border-radius:12px;object-fit:contain}.caption{display:flex;justify-content:space-between;gap:10px;font-size:9px;margin-top:12px;letter-spacing:.08em}footer a{color:inherit}@keyframes breathe{from{opacity:.5;transform:scale(.92)}to{opacity:1;transform:scale(1.05)}}@media(max-width:720px){.stage{grid-template-columns:1fr;padding:40px 0}.sleeve{transform:none;width:min(100%,330px)}.hub footer{font-size:9px}.copy h1{font-size:clamp(44px,12vw,80px)}}@media(prefers-reduced-motion:reduce){.halo{animation:none}.destinations a{transition:none;transform:none}.sleeve{transition:none;transform:none}}
</style>
