<script setup lang="ts">
import { locale, tr } from '@/lib/i18n';
import ThemeToggle from '@/components/ThemeToggle.vue';
import ReleaseHighlights from '@/components/ReleaseHighlights.vue';
import AppDownloads from '@/components/AppDownloads.vue';
import LanguagePicker from '@/components/LanguagePicker.vue';
import { computed, ref } from "vue";
import type { Catalog } from '@/lib/subscriptions';
import PlanPicker from '@/components/PlanPicker.vue';
import { ArrowUpRight } from "@lucide/vue";
import AccountMenu from "../components/auth/AccountMenu.vue";
const tokenEmailLink = /^#(verify-email|reset-password)\?/.test(
  window.location.hash,
);
import mira from "../assets/mira.webp";
import coast from "../assets/coast.webp";
import concert from "../assets/concert.webp";
import actions from "../assets/actions.webp";
const props = defineProps<{
  section: string; workspaceUrl: string | null; catalog?: Catalog;
  downloads?: {platform:'android' | 'linux' | 'windows' | 'linux-deb' | 'linux-rpm'; name:string; bytes:number; url:string}[];
  appVersion?: string;
}>();
const installed = /Sleeve(?:Android|Desktop)\//.test(navigator.userAgent);
const workspaceLabel = computed(() => props.workspaceUrl === '/verify-email'
  ? tr('Verify email', 'Verifică emailul', 'Verificar correo', 'Vérifier l’e-mail')
  : tr('Open workspace', 'Deschide spațiul de lucru', 'Abrir espacio de trabajo', 'Ouvrir l’espace de travail'));
const pages = computed(() => [
  {
    id: "home",
    path: "/",
    name: tr('Home', 'Acasă', 'Inicio', 'Accueil'),
    eyebrow: tr('THE INDEPENDENT ARTIST WORKSPACE', 'SPAȚIUL DE LUCRU AL ARTIȘTILOR INDEPENDENȚI', 'EL ESPACIO DE TRABAJO DEL ARTISTA INDEPENDIENTE', 'L’ESPACE DE TRAVAIL DES ARTISTES INDÉPENDANTS'),
    title: tr('Your music.', 'Muzica ta.', 'Tu música.', 'Ta musique.'),
    accent: tr('Your move.', 'Tu decizi.', 'Tú decides.', 'À toi de jouer.'),
    description: tr('A space to shape your next release, build visuals around your sound and get closer to the people listening.', 'Un loc în care să pregătești următoarea lansare, să creezi imagini pe ritmul muzicii tale și să te apropii de cei care te ascultă.', 'Un espacio para dar forma a tu próximo lanzamiento, crear imágenes al ritmo de tu música y acercarte a quienes te escuchan.', 'Un espace pour préparer ta prochaine sortie, créer des visuels à l’image de ta musique et te rapprocher de ton public.'),
    image: mira,
    number: "01",
    feature: tr('One release. Endless possibilities.', 'O lansare. Posibilități nelimitate.', 'Un lanzamiento. Posibilidades infinitas.', 'Une sortie. Des possibilités infinies.'),
  },
  {
    id: "studio",
    path: "/studio",
    name: tr('Studio', 'Studio', 'Estudio', 'Studio'),
    eyebrow: tr('SLEEVE / STUDIO', 'SLEEVE / STUDIO', 'SLEEVE / ESTUDIO', 'SLEEVE / STUDIO'),
    title: tr('Start with', 'Începe cu', 'Empieza por', 'Tout part'),
    accent: tr('the sound.', 'sunetul.', 'el sonido.', 'du son.'),
    description: tr('Keep your masters, artwork and release plans together. Give your next record a home before it meets the world.', 'Păstrează în același loc masterele, grafica și planurile de lansare. Oferă-i următorului tău disc un loc al lui înainte să ajungă la public.', 'Reúne tus másteres, portadas y planes de lanzamiento. Dale un hogar a tu próximo disco antes de presentarlo al mundo.', 'Rassemble tes masters, tes pochettes et tes projets de sortie. Donne une place à ton prochain disque avant de le dévoiler au monde.'),
    image: coast,
    number: "02",
    feature: tr('Make space for your next idea.', 'Fă loc următoarei tale idei.', 'Haz sitio para tu próxima idea.', 'Fais de la place à ta prochaine idée.'),
  },
  {
    id: "jackpot",
    path: "/jackpot",
    name: "Jackpot",
    eyebrow: "SLEEVE / JACKPOT",
    title: tr('Make your', 'Dă viață', 'Dale vida', 'Anime'),
    accent: tr('music move.', 'muzicii tale.', 'a tu música.', 'ta musique.'),
    description: tr('Turn your artwork and track into short vertical video variations, ready to preview in your workspace.', 'Transformă coperta și piesa în mai multe clipuri verticale scurte, gata de previzualizat în spațiul tău de lucru.', 'Convierte tu portada y tu canción en varias versiones de un vídeo vertical corto y previsualízalas en tu espacio de trabajo.', 'Transforme ta pochette et ton morceau en plusieurs vidéos verticales courtes à prévisualiser dans ton espace de travail.'),
    image: actions,
    number: "03",
    feature: tr('The record is only the beginning.', 'Discul e doar începutul.', 'El disco es solo el principio.', 'Le disque n’est qu’un début.'),
  },
  {
    id: "tickets",
    path: "/tickets",
    name: tr('Tickets', 'Bilete', 'Entradas', 'Billets'),
    eyebrow: tr('SLEEVE / LIVE', 'SLEEVE / CONCERTE', 'SLEEVE / EN DIRECTO', 'SLEEVE / CONCERTS'),
    title: tr('Beyond', 'Dincolo', 'Más allá', 'Au-delà'),
    accent: tr('the record.', 'de disc.', 'del disco.', 'du disque.'),
    description: tr('A vision for connecting independent music with live audiences. Explore the next chapter of Sleeve.', 'Vrem să aducem muzica independentă mai aproape de publicul de la concerte. Descoperă următorul capitol Sleeve.', 'Imaginamos nuevas formas de acercar la música independiente al público en directo. Descubre el próximo capítulo de Sleeve.', 'Nous imaginons de nouvelles façons de rapprocher la musique indépendante du public en concert. Découvre le prochain chapitre de Sleeve.'),
    image: concert,
    number: "04",
    feature: tr('From the studio to the stage.', 'Din studio pe scenă.', 'Del estudio al escenario.', 'Du studio à la scène.'),
  },
  {
    id: "distribution",
    path: "/distribution",
    name: tr('Distribution', 'Distribuție', 'Distribución', 'Distribution'),
    eyebrow: "SLEEVE / DISTRIBUTION",
    title: tr('Your release.', 'Lansarea ta.', 'Tu lanzamiento.', 'Ta sortie.'),
    accent: tr('Every destination.', 'Fiecare platformă.', 'Cada plataforma.', 'Chaque plateforme.'),
    description: tr(
      'Prepare your masters, approve the artwork and select your music platforms. The demo simulates delivery and saves each status and correction in your workspace.',
      'Pregătește masterele, aprobă coperta și alege platformele muzicale. Demo-ul simulează livrarea și salvează în workspace fiecare stare și corecție.',
      'Prepara los másteres, aprueba la portada y elige las plataformas. La demo simula la distribución y guarda los estados y las correcciones.',
      'Préparez vos masters, approuvez la pochette et choisissez les plateformes. La démo simule la distribution et conserve les états et les corrections.',
    ),
    image: coast,
    number: "05",
    feature: tr('One release. A clear delivery history.', 'O lansare. Un istoric clar al distribuirii.', 'Un lanzamiento. Un historial claro.', 'Une sortie. Un suivi clair.'),
  },
]);
const page = computed(
  () => pages.value.find((p) => p.id === props.section) ?? pages.value[0]!,
);
const tilt = ref({ x: 0, y: 0 });
const hasHighlights = ref(false);
function move(e: PointerEvent) {
  if (
    e.pointerType === "touch" ||
    matchMedia("(prefers-reduced-motion: reduce)").matches
  )
    return;
  const r = (e.currentTarget as HTMLElement).getBoundingClientRect();
  tilt.value = {
    x: ((e.clientY - r.top) / r.height - 0.5) * -13,
    y: ((e.clientX - r.left) / r.width - 0.5) * 17,
  };
}
</script>
<template>
  <AccountMenu v-if="tokenEmailLink" />
  <div class="market" :lang="locale" :data-section="page.id">
    <header class="top">
      <a class="brand" href="/">sleeve<span>.</span></a>
      <nav :aria-label="tr('Main navigation', 'Navigare principală', 'Navegación principal', 'Navigation principale')">
        <a
          v-for="p in pages"
          :key="p.id"
          :href="p.path"
          :aria-current="section === p.id ? 'page' : undefined"
          >{{ p.name }}</a
        >
        <a href="/pricing" :aria-current="section === 'pricing' ? 'page' : undefined">{{ tr('Plans', 'Abonamente', 'Planes', 'Offres') }}</a>
      </nav>
      <div class="access">
        <LanguagePicker /><ThemeToggle />
        <a v-if="workspaceUrl" class="button small" :href="workspaceUrl">{{ workspaceLabel }} <ArrowUpRight :size="16" aria-hidden="true" /></a>
        <template v-else><a href="/login">{{ tr('Log in', 'Intră în cont', 'Acceder', 'Connexion') }}</a
        ><a class="button small" href="/register"
          >{{ tr('Get started', 'Începe', 'Empezar', 'Commencer') }} <ArrowUpRight :size="16" aria-hidden="true"
        /></a></template>
      </div>
    </header>
    <PlanPicker v-if="section === 'pricing' && catalog" :catalog="catalog" />
    <main v-else>
      <section class="hero" :key="page.id">
        <img
          class="backdrop"
          :src="coast"
          alt=""
        />
        <svg
          class="sea"
          aria-hidden="true"
          viewBox="0 0 1200 300"
          preserveAspectRatio="none"
          fill="none"
          stroke="currentColor"
        >
          <path
            v-for="i in 24"
            :key="i"
            :d="`M-40 ${170 + i * 4} C350 ${275 - i * 5},430 ${-180 + i * 15},750 ${140 + i * 3} S1100 ${320 - i * 10},1250 ${75 + i * 4}`"
          />
        </svg>
        <div class="copy">
          <div class="kicker">{{ page.eyebrow }}</div>
          <h1>
            {{ page.title }}<br /><em>{{ page.accent }}</em>
          </h1>
          <p>{{ page.description }}</p>
          <a class="button" :href="workspaceUrl ?? '/register'">
            {{ workspaceUrl ? workspaceLabel : tr('Create your workspace', 'Creează-ți spațiul de lucru', 'Crea tu espacio de trabajo', 'Crée ton espace de travail') }}
            <ArrowUpRight :size="18" aria-hidden="true" />
          </a>
          <a v-if="hasHighlights && section === 'home'" class="watch" href="#highlights">
            {{ tr('Watch new releases','Vezi lansările noi','Ver novedades','Voir les nouveautés') }} ↓
          </a>
          <AppDownloads v-if="!installed && section==='home' && downloads?.length" :packages="downloads" :version="appVersion" />
        </div>
        <div
          class="scene"
          @pointermove="move"
          @pointerleave="tilt = { x: 0, y: 0 }"
          :style="{ '--rx': tilt.x + 'deg', '--ry': tilt.y + 'deg' }"
          aria-hidden="true"
        >
          <div class="object">
            <div class="vinyl">
              <div class="label"><img :src="page.image" alt="" /></div>
            </div>
            <div class="cover">
              <img :src="page.image" alt="" />
              <div class="cover-caption">
                <span>{{ tr('SLEEVE RECORDS / ARTIST EDITION', 'SLEEVE RECORDS / EDIȚIE DE ARTIST', 'SLEEVE RECORDS / EDICIÓN DE ARTISTA', 'SLEEVE RECORDS / ÉDITION ARTISTE') }}</span
                ><strong>{{ tr('INDEPENDENT', 'INDEPENDENT', 'INDEPENDIENTE', 'INDÉPENDANT') }}<br />{{ tr('BY NATURE.', 'PRIN NATURĂ.', 'POR NATURALEZA.', 'PAR NATURE.') }}</strong>
              </div>
            </div>
          </div>
          <div class="note">
            <span>{{ tr('THE ARTIST COMES FIRST', 'ARTISTUL E PE PRIMUL LOC', 'EL ARTISTA ES LO PRIMERO', 'L’ARTISTE AVANT TOUT') }}</span>
            <span class="stops"
              ><i
                v-for="p in pages"
                :key="p.id"
                :class="{ current: p.id === page.id }"
            /></span>
            <b>{{ page.number }} / {{ String(pages.length).padStart(2, '0') }}</b>
          </div>
        </div>
      </section>
      <ReleaseHighlights v-if="section === 'home' || section === 'jackpot'" @available="hasHighlights=$event"/>
      <section class="lower">
        <div class="intro">
          <span class="kicker">{{ tr('YOUR CREATIVE UNIVERSE', 'UNIVERSUL TĂU CREATIV', 'TU UNIVERSO CREATIVO', 'TON UNIVERS CRÉATIF') }}</span>
          <h2>{{ page.feature }}</h2>
        </div>
        <div class="cards">
          <a v-for="p in pages.slice(1)" :key="p.id" :href="p.path" class="tile"
            ><img :src="p.image" alt="" loading="lazy" />
            <div>
              <span>{{ p.number }} / SLEEVE</span>
              <h3>{{ p.name }} <ArrowUpRight aria-hidden="true" /></h3></div
          ></a>
        </div>
      </section>
    </main>
    <footer>
      <a class="brand" href="/">sleeve<span>.</span></a
      ><span>{{ tr('Independent by nature.', 'Independent prin natură.', 'Independiente por naturaleza.', 'Indépendant par nature.') }}</span
      ><a :href="workspaceUrl ?? '/login'"
        >{{ workspaceUrl ? workspaceLabel : tr('Artist access', 'Acces artiști', 'Acceso para artistas', 'Accès artistes') }} <ArrowUpRight :size="16" aria-hidden="true"
      /></a>
    </footer>
  </div>
</template>
<style scoped>
.watch { margin:8px 14px;font-size:14px;font-weight:750;text-decoration:underline;text-underline-offset:5px }
.market {
  min-height: 100vh;
  background: var(--stage-ink);
  color: #f6f9ff;
  --ring: var(--stage-blue);
  overflow: hidden;
}
.top {
  position: relative;
  z-index: 1;
  max-width: 1450px;
  margin: auto;
  padding: 18px clamp(18px, 6vw, 88px);
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 25px;
  flex-wrap: wrap;
  border-bottom: 1px solid #ffffff16;
}
.market a:not(.tile) {
  display: inline-flex;
  align-items: center;
  gap: 8px;
  min-height: 44px;
}
.market a.brand {
  gap: 0;
  font-size: 35px;
  font-weight: 850;
  letter-spacing: -0.09em;
  line-height: 1;
  text-decoration: none;
}
.brand span {
  color: var(--light-blue);
}
nav,
.access {
  display: flex;
  align-items: center;
  gap: clamp(12px, 2.4vw, 36px);
}
nav a,
.access > a:not(.button) {
  font-size: 13px;
  color: #b9c9e2;
  text-decoration: none;
  white-space: nowrap;
}
nav a {
  position: relative;
  justify-content: center;
  min-width: 44px;
}
nav a::after {
  content: "";
  position: absolute;
  bottom: 2px;
  width: 1.4em;
  height: 2px;
  border-radius: 2px;
  background: var(--stage-blue);
  box-shadow: 0 0 10px var(--stage-blue);
  transform: scaleX(0);
}
nav a:is([aria-current], :hover, :focus-visible)::after {
  transform: none;
}
nav a:is(:hover, :focus-visible),
.access a:not(.button):hover {
  color: white;
}
nav a[aria-current="page"] {
  color: white;
  font-weight: 800;
}
.button {
  display: inline-flex;
  justify-content: center;
  align-items: center;
  background: var(--light-blue);
  color: var(--navy);
  border-radius: 8px;
  padding: 17px 23px;
  font-weight: 850;
  text-decoration: none;
  transition:
    background 0.2s,
    transform 0.2s;
}
.button:hover {
  background: #d2e6ff;
}
.small {
  padding: 10px 15px;
  font-size: 12px;
  white-space: nowrap;
}
.hero {
  max-width: 1450px;
  margin: auto;
  position: relative;
  isolation: isolate;
  min-height: min(74svh, 780px);
  display: grid;
  grid-template-columns: 1fr 1fr;
  align-items: center;
  padding: clamp(32px, 5svh, 80px) clamp(22px, 6vw, 88px);
  gap: 35px;
}
.backdrop,
.sea,
.hero::before {
  position: absolute;
  width: 100vw;
  left: calc(50% - 50vw);
  pointer-events: none;
}
.backdrop {
  top: 0;
  height: 100%;
  object-fit: cover;
  opacity: 0.38;
  z-index: -3;
}
[data-section="tickets"] .backdrop {
  opacity: 0.84;
}
.hero::before {
  content: "";
  inset-block: 0;
  z-index: -2;
  background:
    linear-gradient(105deg, #060e20 12%, #0b1835e6 44%, #08153040 88%),
    linear-gradient(transparent 55%, #071127);
}
.sea {
  bottom: 0;
  height: 45%;
  color: #8dcaff38;
  mask-image: linear-gradient(90deg, transparent 12%, black 65%);
  z-index: -1;
}
.copy {
  min-width: 0;
  position: relative;
  z-index: 2;
}
.kicker {
  display: flex;
  align-items: center;
  gap: 9px;
  font-size: 10px;
  font-weight: 850;
  letter-spacing: 0.18em;
  color: var(--light-blue);
}
.kicker::before {
  content: "";
  width: 2.6em;
  height: 2px;
  background: currentColor;
  box-shadow: 0 0 15px currentColor;
}
.hero h1 {
  overflow-wrap: anywhere;
  font-size: 5.25rem;
  font-weight: 850;
  letter-spacing: -0.085em;
  line-height: 0.98;
  margin: 25px 0;
}
.hero h1 em {
  font-family: Allison, cursive;
  font-size: 1.13em;
  font-weight: 400;
  letter-spacing: -0.025em;
  color: var(--light-blue);
  font-style: normal;
}
.copy p {
  font-size: 17px;
  line-height: 1.65;
  color: #c0cfe4;
  max-width: 440px;
  margin: 0 0 30px;
}
.scene {
  position: relative;
  aspect-ratio: 1.03;
  display: grid;
  place-items: center;
  perspective: 1050px;
  isolation: isolate;
}
.scene::before {
  content: "";
  position: absolute;
  inset: -20%;
  z-index: -1;
  pointer-events: none;
  background: radial-gradient(ellipse, #245799 0%, transparent 68%);
}
.object {
  width: 92%;
  aspect-ratio: 1;
  position: relative;
  transform-style: preserve-3d;
  transform: rotateX(var(--rx)) rotateY(var(--ry)) rotate(-9deg);
  transition: transform 0.28s ease-out;
}
.cover {
  position: absolute;
  inset: 17% auto auto 0;
  width: 66%;
  aspect-ratio: 1;
  transform: translateZ(30px);
  box-shadow: 10px 25px 55px #0009;
  border: 1px solid #e9f2ff35;
  border-radius: 3px;
  overflow: hidden;
}
.cover img {
  width: 100%;
  height: 100%;
  object-fit: cover;
}
.cover-caption {
  position: absolute;
  inset: auto 0 0;
  padding: 16px;
  background: linear-gradient(transparent, #101f3edc);
  color: white;
}
.cover-caption span {
  font-size: 7px;
  letter-spacing: 0.12em;
}
.cover-caption strong {
  display: block;
  font-size: 1.4rem;
  line-height: 1.05;
  letter-spacing: -0.05em;
}
.vinyl {
  position: absolute;
  width: 64%;
  aspect-ratio: 1;
  right: 0;
  top: 18%;
  border-radius: 50%;
  background:
    repeating-radial-gradient(circle, #ffffff1c 0 0.5px, transparent 0.8px 3px),
    conic-gradient(
      from -18deg,
      #040818,
      #375681 9%,
      #080d20 15%,
      #010419 30%,
      #152b4d 39%,
      #030613 45%,
      #294570 57%,
      #050820 66%,
      #101636 90%,
      #040818
    );
  box-shadow:
    inset 0 0 0 4px #010619,
    0 0 0 1px #8bc7ff66,
    0 24px 60px #01061a55;
  display: grid;
  place-items: center;
}
.vinyl::before {
  content: "";
  position: absolute;
  inset: 4%;
  border-radius: 50%;
  border: 1px solid #fff3;
  background: conic-gradient(
    transparent 8%,
    #acd9ff35 14%,
    transparent 18% 58%,
    #acd9ff35 64%,
    transparent 68%
  );
}
.label {
  width: 34%;
  aspect-ratio: 1;
  border-radius: 50%;
  overflow: hidden;
  position: relative;
}
.label img {
  width: 100%;
  height: 100%;
  object-fit: cover;
}
.label:after {
  content: "";
  position: absolute;
  top: 48%;
  left: 48%;
  width: 4%;
  aspect-ratio: 1;
  border-radius: 50%;
  background: #111;
}
.note {
  position: absolute;
  bottom: 2%;
  right: 0;
  display: flex;
  align-items: center;
  color: #c0d7f4;
  gap: 14px;
  font-size: 10px;
  letter-spacing: 0.1em;
}
.stops {
  display: flex;
  align-items: center;
  gap: 12px;
}
.stops i {
  width: 5px;
  height: 5px;
  border-radius: 50%;
  background: #7393bb;
}
.stops .current {
  background: #aff6ff;
  box-shadow: 0 0 10px #76d2ff;
  outline: 1px solid #aff6ff;
  outline-offset: 3px;
}
.note b {
  color: var(--stage-blue);
  font-variant-numeric: tabular-nums;
}
.lower {
  background: var(--background);
  color: var(--foreground);
  padding: 75px clamp(22px, 6vw, 88px) 90px;
}
.lower .kicker {
  color: var(--deep-blue);
}
.intro,
.cards {
  max-width: 1274px;
  margin: auto;
}
.intro h2 {
  font-size: 3.25rem;
  letter-spacing: -0.07em;
  font-weight: 850;
  margin: 10px 0 30px;
}
.cards {
  display: grid;
  grid-template-columns: repeat(4, minmax(0, 1fr));
  gap: 20px;
}
.tile {
  display: block;
  position: relative;
  overflow: hidden;
  aspect-ratio: 1.28;
  border-radius: 14px;
  color: #fff;
  background: var(--navy);
  text-decoration: none;
}
.tile img {
  width: 100%;
  height: 100%;
  object-fit: cover;
  transition: transform 0.45s;
}
.lower {
  --ring: var(--deep-blue);
}
.tile div {
  position: absolute;
  inset: auto 0 0;
  padding: clamp(14px, 1.8vw, 24px);
  background: linear-gradient(transparent, #101f3ee8);
}
.tile span {
  font-size: 10px;
  letter-spacing: 0.14em;
}
.tile h3 {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 6px;
  overflow-wrap: anywhere;
  font-size: clamp(19px, 2vw, 28px);
  font-weight: 800;
}
.tile h3 svg { flex: none; }
footer {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 20px;
  flex-wrap: wrap;
  padding: 35px clamp(22px, 6vw, 88px);
  color: #b6c6df;
}
footer .brand {
  color: white;
}
@media (prefers-reduced-motion: no-preference) {
  nav a[aria-current]::after {
    view-transition-name: market-cursor;
  }
  .top {
    view-transition-name: market-header;
  }
  nav a::after,
  .market a svg {
    transition: transform 0.36s var(--sleeve-ease);
  }
  .button:hover,
  .button:focus-visible {
    transform: translateY(-2px);
  }
  .market a:is(:hover, :focus-visible) svg {
    transform: translate(2px, -2px);
  }
  .tile:is(:hover, :focus-visible) img {
    transform: scale(1.05);
  }
  .copy > * {
    animation: sleeve-rise 0.6s var(--sleeve-ease) backwards;
  }
  .copy h1 {
    animation-delay: 55ms;
  }
  .copy p {
    animation-delay: 110ms;
  }
  .copy > .button {
    animation-delay: 165ms;
  }
  .copy > #downloads { animation-delay:220ms }
  .object {
    animation: frame-in 0.8s var(--sleeve-ease) backwards;
  }
  .vinyl {
    animation: slide-out 0.92s 0.14s var(--sleeve-move) backwards;
  }
  .vinyl::before {
    animation: spin 3s 0.4s var(--sleeve-ease) backwards;
  }
  .sea {
    animation: tide 4s var(--sleeve-ease);
  }
  .note {
    animation: sleeve-rise 0.55s 0.45s var(--sleeve-ease) backwards;
  }
}
@keyframes slide-out {
  from {
    translate: -49% 0;
  }
}
@keyframes frame-in {
  from {
    opacity: 0;
    scale: 0.85;
    rotate: y -24deg;
  }
}
@keyframes spin {
  from {
    transform: rotate(-230deg);
  }
}
@keyframes tide {
  from {
    opacity: 0;
    transform: scale(1.18) translateY(9%);
  }
}
@media (min-width: 1250px) {
  .hero h1 {
    font-size: 6.4rem;
  }
}
@media (min-width:851px) and (max-width:1100px) {
  .top { padding-block:10px;gap:8px }
  .top nav { order:3;width:100%;justify-content:space-evenly }
  .market[data-section="home"] .hero { padding-block:24px }
  .market[data-section="home"] .copy p { margin-bottom:15px }
  .market[data-section="home"] #downloads { margin-top:15px }
}
@media (max-width: 1040px) {
  .hero h1 {
    font-size: 4.25rem;
  }
  .cards {
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }
}
@media (max-width: 850px) {
  .top {
    gap: 8px;
    padding-block: 12px 8px;
  }
  .top nav {
    order: 3;
    width: 100%;
    justify-content: space-evenly;
  }
  .hero {
    grid-template-columns: minmax(0, 1fr);
    min-height: 0;
    gap: 6px;
    padding-block: 32px;
  }
  .hero h1 {
    font-size: 3.75rem;
    margin: 14px 0;
  }
  .copy p {
    font-size: 1rem;
    margin-bottom: 18px;
  }
  .scene {
    max-width: 380px;
    width: 100%;
    margin: auto;
    aspect-ratio: 1.16;
  }
  .note {
    bottom: -3%;
    font-size: 9px;
    gap: 10px;
  }
  .sea {
    mask-image: none;
  }
  .tile {
    aspect-ratio: 1.8;
  }
  .intro h2 {
    font-size: 2.25rem;
  }
  .lower {
    padding-block: 40px;
  }
  .cover-caption strong {
    font-size: 1rem;
  }
  .cover-caption {
    padding: 10px;
  }
  footer {
    gap: 8px;
  }
  footer > span {
    order: 3;
    width: 100%;
  }
}
@media (max-width: 640px) {
  .cards {
    grid-template-columns: 1fr;
  }
}
@media (max-width: 480px) {
  .top {
    padding-inline: 12px;
    gap: 4px;
  }
  .access {
    gap: 6px;
    flex-wrap: wrap;
  }
  .top nav {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 0;
  }
  .small {
    padding: 8px;
  }
  .small svg {
    display: none;
  }
  .market a.brand {
    font-size: 28px;
  }
  .note {
    max-width: 100%;
  }
  .note b {
    white-space: nowrap;
  }
}
@media (max-width: 380px) {
  .access { margin-left:auto }
  .access :deep(.language-picker) { width:42px }
  .access :deep(.language-picker svg:first-child) { display:none }
  .access .small { padding:6px }
  .market[data-section="home"] .hero { padding-block:18px }
  .market[data-section="home"] .copy p { margin-bottom:12px;line-height:1.45 }
  .market[data-section="home"] #downloads { margin-top:16px }
  .market[data-section="home"] nav a { min-height:38px }
  .access .small { white-space:normal;max-width:155px;text-align:center }
  .hero h1 {
    font-size: 3.25rem;
  }
  .kicker {
    font-size: 9px;
    letter-spacing: 0.1em;
  }
}
@media (prefers-reduced-motion: reduce) {
  .object {
    transform: rotate(-9deg);
  }
}

[data-theme="light"] .market {
  background:var(--card);
  color:var(--foreground);
  --ring:var(--deep-blue);
}
[data-theme="light"] .top { border-color:var(--border); }
[data-theme="light"] .market :is(nav a,.access>a:not(.button),.copy p,.note,footer) {color:var(--muted-foreground)}
[data-theme="light"] .market :is(.brand,.top a[aria-current],.top a:not(.button):hover,footer .brand) {color:var(--foreground)}
[data-theme="light"] .market :is(.kicker,.hero h1 em,.note b,.brand span) {color:var(--deep-blue)}
[data-theme="light"] .hero:before {
  background:linear-gradient(105deg,#f8fbff 8%,#f0f6ffed 42%,#c4deff50 100%),linear-gradient(transparent 65%,#f6f7fa);
}
[data-theme="light"] .market .button {background:var(--primary);color:var(--primary-foreground)}
[data-theme="light"] .sea {color:#31558644}
[data-theme="light"] .note {background:#f6f7faee;padding:6px;border-radius:8px}
.access :deep(.sleeve-theme-toggle) { width:34px; padding:7px; border:0; }
.access :deep(.sleeve-theme-toggle span) { display:none; }
</style>
