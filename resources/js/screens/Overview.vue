<script setup lang="ts">
import { tr } from "@/lib/i18n";
import {
  ArrowUpRight,
  ArrowRight,
  AudioLines,
  Clapperboard,
  Users,
  Ticket,
  CheckCircle2,
  Info,
} from "@lucide/vue";
import { Card, CardContent } from "@/components/ui/card";
import { Button } from "@/components/ui/button";
import { Badge } from "@/components/ui/badge";
import {
  Tooltip,
  TooltipTrigger,
  TooltipContent,
} from "@/components/ui/tooltip";
import { computed, ref } from "vue";
import type { State } from "../data";
import Cover from "../Cover.vue";
import { amounts } from "@/lib/tickets";
import { euro } from "@/lib/demoCopy";
import Player from "@/components/Player.vue";
import { useRelease } from "@/lib/release";
const props = defineProps<{ data: State }>();
const emit = defineEmits<{ go: [number] }>();
const draft = useRelease(),
  playing = ref(false);
const funded = computed(() => amounts(props.data.event).percent);
const cityCount = computed(() => Object.keys(props.data.demands).length);
const demand = computed(() =>
  Object.values(props.data.demands).reduce((a, b) => a + b, 0),
);
const best = computed(
  () => [...props.data.variants].sort((a, b) => b.retained - a.retained)[0],
);
const steps = computed(() => [
  { title: "Release Studio", description: tr('Prepare your release', 'Pregătește lansarea', 'Prepara tu lanzamiento', 'Préparez votre sortie') },
  { title: "Jackpot AI", description: tr('Create videos', 'Creează clipuri', 'Crea vídeos', 'Créez des vidéos') },
  { title: "Artist Hub", description: tr('View your page', 'Vezi pagina ta', 'Ver tu página', 'Voir votre page') },
  { title: "Sleeve Tickets", description: tr('Manage tickets', 'Gestionează biletele', 'Gestionar entradas', 'Gérer les billets') },
]);
</script>

<template>
  <div class="overview enter">
    <Card class="release-hero">
      <CardContent class="hero-inner">
        <div class="hero-copy">
          <div class="eyebrow inline-label">
            <AudioLines :size="18" />{{ tr('Current release', 'Lansare curentă', 'Lanzamiento actual', 'Sortie en cours') }}
          </div>
          <div class="hero-title">{{ draft.title || data.title }}</div>
          <div class="meta">
            {{ draft.artist || data.artist }} <span>·</span> {{ tr('Single', 'Single', 'Sencillo', 'Single') }}
            <Badge class="hero-badge"
              ><span class="mini-dot"></span
              >{{ data.published ? tr(
                'Published in demo',
                'Publicat în demo',
                'Publicado en la demo',
                'Publié en démo',
              ) : tr('In progress', 'În lucru', 'En curso', 'En cours') }}</Badge
            >
          </div>
          <div class="controls">
            <Player
              v-model:playing="playing"
              :title="draft.title"
              :src="draft.audio"
            />
            <Button
              class="hero-cta"
              size="lg"
              @click="emit('go', data.published ? 1 : 0)"
              >{{ data.published ? tr(
                'Open Jackpot',
                'Deschide Jackpot',
                'Abrir Jackpot',
                'Ouvrir Jackpot',
              ) : tr('Continue in Studio', 'Continuă în Studio', 'Continuar en Studio', 'Continuer dans Studio') }}
              <ArrowRight class="size-[18px]"
            /></Button>
          </div>
        </div>
        <div class="hero-art" :class="{ playing }">
          <div class="vinyl"></div>
          <div class="sleeve">
            <Cover
              :title="draft.title || data.title"
              :artist="draft.artist || data.artist"
            />
          </div>
        </div>
      </CardContent>
    </Card>
    <div class="section-title">
      <h2>{{ tr('Activity', 'Activitate', 'Actividad', 'Activité') }}</h2>
      <Tooltip
        ><TooltipTrigger class="hint inline-label gap-1.5"
          >{{ tr('Demo data', 'Date demo', 'Datos de la demo', 'Données de démo') }} <Info :size="15"
        /></TooltipTrigger>
        <TooltipContent class="max-w-64"
          >{{ tr(
            'Retention and activity charts are simulated. Requests and funding update in the demo.',
            'Retenția și graficele de activitate sunt simulate. Cererile și finanțarea se actualizează în demo.',
            'La retención y los gráficos de actividad son simulados. Las solicitudes y la financiación se actualizan en la demo.',
            'La rétention et les graphiques d’activité sont simulés. Les demandes et le financement sont actualisés dans la démo.',
          ) }}</TooltipContent
        >
      </Tooltip>
    </div>
    <div class="stats-grid">
      <Card class="stat-card">
        <button @click="emit('go', 1)">
          <span class="stat-label"
            ><span class="icon-box"><Clapperboard /></span>{{ tr('Jackpot retention', 'Retenție Jackpot', 'Retención de Jackpot', 'Rétention Jackpot') }}
            <ArrowUpRight
          /></span>
          <strong>{{ best ? best.retained + "%" : "—" }}</strong><span
            class="hint"
            >{{
              best ? tr(
                'At 3 sec · Variant ',
                'La 3 sec. · Varianta ',
                'A los 3 s · Variante ',
                'À 3 s · Variante ',
              ) + best.label : tr('No variants', 'Nu există variante', 'Sin variantes', 'Aucune variante')
            }}</span
          >
          <svg
            v-if="best"
            class="spark"
            viewBox="0 0 124 58"
            aria-hidden="true"
          >
            <defs>
              <linearGradient id="wash" x1="0" x2="0" y1="0" y2="1">
                <stop stop-color="#6daaff" stop-opacity=".52" />
                <stop offset="1" stop-color="#92bdff" stop-opacity="0" />
              </linearGradient>
            </defs>
            <path
              d="M2 45C10 45 14 29 24 33S35 44 43 34S53 17 64 23S74 34 85 25S91 12 103 16S114 7 122 5V58H2Z"
              fill="url(#wash)"
            />
            <path
              d="M2 45C10 45 14 29 24 33S35 44 43 34S53 17 64 23S74 34 85 25S91 12 103 16S114 7 122 5"
              fill="none"
              stroke="currentColor"
              stroke-width="2.8"
              stroke-linecap="round"
            />
          </svg>
        </button>
      </Card>
      <Card class="stat-card">
        <button @click="emit('go', 3)">
          <span class="stat-label"
            ><span class="icon-box"><Users /></span>{{ tr('Concert requests', 'Cereri de concert', 'Solicitudes de conciertos', 'Demandes de concert') }}
            <ArrowUpRight
          /></span>
          <strong>{{ demand }}</strong><span class="hint"
            >{{ cityCount === 1 ? tr(
              '1 active city',
              '1 oraș activ',
              '1 ciudad activa',
              '1 ville active',
            ) : tr(`${cityCount} active cities`, `${cityCount} orașe active`, `${cityCount} ciudades activas`, `${cityCount} villes actives`) }}</span
          >
          <span v-if="demand" class="spark bars" aria-hidden="true"
            ><i
              v-for="(n, i) of [23, 45, 33, 63, 38, 77, 52, 68, 98, 72]"
              :key="i"
              :style="{ height: n + '%' }"
            ></i
          ></span>
        </button>
      </Card>
      <Card class="stat-card">
        <button @click="emit('go', 3)">
          <span class="stat-label"
            ><span class="icon-box"><Ticket /></span>{{ tr('Concert funding', 'Finanțare concert', 'Financiación del concierto', 'Financement du concert') }}
            <ArrowUpRight
          /></span>
          <strong>{{ funded }}%</strong
          ><span class="hint"
            >{{ euro(amounts(data.event).net) }} {{ tr('net of', 'net din', 'net de', 'net sur') }} {{ euro(data.event.target) }}</span
          >
          <svg
            viewBox="0 0 72 72"
            class="gauge"
            fill="none"
            stroke-width="8"
            aria-hidden="true"
          >
            <circle cx="36" cy="36" r="31" stroke="#e1eeff" />
            <circle
              cx="36"
              cy="36"
              r="31"
              pathLength="100"
              :stroke-dasharray="Math.min(funded, 100) + ' 100'"
              stroke="currentColor"
              stroke-linecap="round"
              transform="rotate(-90 36 36)"
            />
          </svg>
        </button>
      </Card>
    </div>
    <div class="section-title"><h2>{{ tr('Quick actions', 'Acțiuni rapide', 'Acciones rápidas', 'Actions rapides') }}</h2></div>
    <div class="quick-grid">
      <Card v-for="(step, i) in steps" :key="step.title" class="quick-card">
        <button class="quick-action" @click="emit('go', i)">
          <b>{{ step.title }}</b><span class="hint">{{
            step.description
          }}</span>
          <span class="quick-arrow"
            ><CheckCircle2 v-if="!i && data.published" /><ArrowUpRight v-else
          /></span>
          <span
            class="object"
            :style="{
              backgroundPosition:
                (i % 2 ? 'right' : 'left') + ' ' + (i < 2 ? 'top' : 'bottom'),
            }"
          ></span>
        </button>
      </Card>
    </div>
    <div class="section-title"><h2>{{ tr('Release progress', 'Progresul lansării', 'Progreso del lanzamiento', 'Avancement de la sortie') }}</h2></div>
    <button class="panel steps" @click="emit('go', 0)">
      <span
        v-for="(label, i) in ['Audio', tr('Artwork', 'Copertă', 'Portada', 'Pochette'), tr('Distribution', 'Distribuție', 'Distribución', 'Distribution')]"
        :key="i"
        class="inline-label"
        ><CheckCircle2
          v-if="[draft.audioReady, draft.artworkReady, data.published][i]"
          :size="18"
          class="text-chart-1"
        /><span v-else class="mini-dot text-muted-foreground"></span
        >{{ label }}</span
      >
      <ArrowUpRight :size="18" />
    </button>
  </div>
</template>
<style scoped>
.release-hero {
  position: relative;
  isolation: isolate;
  overflow: hidden;
  padding: 0;
  border: none;
  color: white;
  background:
    linear-gradient(90deg, #06162ec9, #0e22562f 60%, transparent),
    url(../assets/coast.webp) center 55% / cover;
  border-radius: 22px;
}
.hero-inner {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 12px;
  padding: clamp(28px, 2.7vw, 46px) 9% clamp(28px, 2.7vw, 46px) 4%;
  min-height: clamp(274px, 22vw, 350px);
}
.hero-copy {
  min-width: 0;
  max-width: 57%;
}
.eyebrow {
  color: #d7eaff;
  letter-spacing: 0.16em;
}
.eyebrow svg {
  color: #96c9ff;
}
.hero-title {
  font-size: clamp(42px, 4.35vw, 76px);
  letter-spacing: -0.06em;
  line-height: 1.13;
  font-weight: 800;
  margin: 14px 0 10px;
  overflow-wrap: anywhere;
}
.meta {
  display: flex;
  align-items: center;
  gap: 10px;
  font-size: 16px;
  font-weight: 600;
  flex-wrap: wrap;
  overflow-wrap: anywhere;
}
.hero-badge {
  background: #ffffff1a;
  border: 1px solid #ffffff3d;
  padding: 4px 10px;
  gap: 6px;
  margin-left: 4px;
  color: white;
  font-size: 12px;
  font-weight: 650;
}
.hero-badge .mini-dot {
  background: var(--light-blue);
  width: 6px;
  height: 6px;
}
.controls {
  display: flex;
  align-items: center;
  gap: 13px;
  margin-top: clamp(24px, 2.1vw, 38px);
}
.hero-cta {
  height: 44px;
  background: white;
  color: var(--navy);
  padding: 0 20px;
  gap: 14px;
  font-weight: 800;
}
.hero-cta:hover {
  background: var(--accent);
}
.controls :deep(.play) {
  color: white;
  border: 1px solid #ffffff88;
  background: #ffffff20;
}
.hero-art {
  position: relative;
  width: clamp(190px, 15.8vw, 256px);
  margin-right: 13%;
  flex: none;
  filter: drop-shadow(0 14px 16px #02091680);
}
.sleeve {
  border-radius: 6px;
  transform: rotate(-6deg);
  box-shadow: 0 4px 12px #02091a99;
  transition: transform 0.35s;
}
.hero-art:hover .sleeve {
  transform: translateX(-4%) rotate(-8deg);
}
.vinyl {
  position: absolute;
  inset: 1% -57% 1% 59%;
  border-radius: 100%;
  border: 3px solid #101015;
  background:
    radial-gradient(
      circle,
      #111622 2%,
      #678fcf 2.5%,
      #8fbaf2 31%,
      #151722 32%,
      #0a0c11 36%,
      transparent 37%
    ),
    repeating-radial-gradient(circle, #03040a88 0 1px, #02051926 1.3px 2px),
    conic-gradient(
      from 6deg,
      #11121a,
      #444957 12%,
      #15161b 22%,
      #080b10 33%,
      #656b76 45%,
      #11121a 53%,
      #444957 65%,
      #131519 71%,
      #111318 82%,
      #606879 93%,
      #101219
    );
  animation: spin 6s linear infinite paused;
}
.playing .vinyl {
  animation-play-state: running;
}
@keyframes spin {
  to {
    transform: rotate(360deg);
  }
}
.stat-card,
.quick-card {
  padding: 0;
  position: relative;
  overflow: hidden;
  transition:
    transform 0.22s,
    border-color 0.2s,
    box-shadow 0.22s;
}
.stat-card:hover,
.quick-card:hover {
  transform: translateY(-3px);
  border-color: #b9d1f6;
  box-shadow: 0 8px 26px #173f7912;
}
.stat-card button,
.quick-action {
  display: block;
  text-align: left;
  padding: clamp(16px, 1.55vw, 26px);
  border-radius: inherit;
  width: 100%;
}
button:focus-visible {
  outline-offset: -3px;
}
.stat-label {
  display: flex;
  gap: 10px;
  align-items: center;
  font-size: 15px;
  letter-spacing: -0.024em;
  font-weight: 750;
}
.stat-label > svg {
  margin-left: auto;
  color: var(--muted-foreground);
  width: 17px;
}
.stat-card strong {
  display: block;
  font-size: clamp(32px, 2.75vw, 44px);
  line-height: 1.15;
  letter-spacing: -0.06em;
  margin: 15px 0 5px;
}
.spark,
.gauge {
  position: absolute;
  bottom: 18%;
  right: 7%;
  width: 34%;
  color: var(--chart-1);
}
.gauge {
  width: 20%;
  bottom: 14%;
  right: 9%;
}
.bars {
  height: 33%;
  display: flex;
  align-items: end;
  justify-content: space-between;
}
.bars i {
  background: var(--chart-2);
  width: 7%;
  border-radius: 6px;
}
.bars i:nth-child(even),
.bars i:nth-child(9) {
  background: var(--chart-1);
}
.quick-card {
  background: linear-gradient(125deg, var(--card) 22%, var(--muted));
}
.quick-grid {
  align-items: stretch;
}
.quick-action {
  flex: 1;
  display: flex;
  flex-direction: column;
  align-items: start;
}
.quick-action b {
  font-size: 17px;
  display: block;
  letter-spacing: -0.035em;
  margin-bottom: 3px;
}
.quick-action .hint {
  padding-bottom: 30px;
}
.quick-arrow {
  display: grid;
  place-items: center;
  width: 32px;
  height: 32px;
  background: var(--ice-blue);
  border-radius: 50%;
  margin-top: auto;
}
.quick-arrow svg {
  width: 17px;
}
.object {
  position: absolute;
  bottom: -16%;
  right: -6%;
  width: 49%;
  max-width: 143px;
  aspect-ratio: 1;
  background: url(../assets/actions.webp) 0 0 / 200% 200%;
  mix-blend-mode: multiply;
  transition: transform 0.35s;
}
.quick-action:hover .object {
  transform: translate(-3%, -5%) rotate(-5deg);
}
.steps {
  display: flex;
  align-items: center;
  width: 100%;
  gap: 20px;
  font-weight: 750;
}
.steps span.inline-label {
  flex: 1;
}
@media (min-width: 961px) and (max-height: 820px) {
  .hero-inner {
    min-height: 248px;
    padding-block: 26px;
  }
  .hero-art {
    width: min(185px, 17vw);
  }
  .hero-title {
    font-size: min(54px, 4.35vw);
  }
  .controls {
    margin-top: 20px;
  }
  .stat-card button {
    padding-block: 16px;
  }
  .section-title {
    margin: 20px 0 12px;
  }
  .quick-action {
    padding-block: 16px;
  }
  .quick-action .hint {
    padding-bottom: 22px;
  }
  .object {
    max-width: 112px;
  }
}
@media (min-width: 761px) and (max-width: 1180px) {
  .stat-label {
    font-size: 13px;
    gap: 7px;
  }
  .icon-box {
    width: 32px;
    height: 32px;
  }
  .stat-label > svg {
    display: none;
  }
  .spark {
    width: 30%;
    bottom: 30%;
  }
  .hint {
    font-size: 12px;
  }
  .hero-art {
    width: 175px;
  }
}
@media (max-width: 760px) {
  .hero-inner {
    padding: 28px 8% 28px 5%;
    min-height: 240px;
  }
  .hero-title {
    font-size: 38px;
  }
  .hero-art {
    width: 27%;
  }
  .meta {
    gap: 7px;
    font-size: 14px;
  }
  .stat-card button {
    display: grid;
    gap: 4px 12px;
    align-items: center;
    grid-template-columns: 1fr auto;
  }
  .stat-label {
    grid-column: 1/-1;
    font-size: 14px;
  }
  .stat-card strong {
    margin: 6px 0 0;
  }
  .spark,
  .gauge {
    position: absolute;
    right: 6%;
    width: 25%;
    max-width: 110px;
    bottom: 15%;
  }
  .stat-card .hint {
    grid-column: 1;
    line-height: 1.15;
  }
  .gauge {
    width: 50px;
  }
  .steps {
    font-size: 12px;
    gap: 6px;
    padding: 15px 10px;
  }
  .steps .inline-label {
    gap: 4px;
  }
}
@media (max-width: 580px) {
  .hero-inner {
    display: block;
    padding: 24px 20px;
  }
  .hero-copy {
    max-width: none;
  }
  .hero-title {
    font-size: clamp(30px, 7vw, 39px);
    max-width: 60%;
    margin: 16px 0 7px;
  }
  .meta {
    max-width: 55%;
  }
  .eyebrow {
    font-size: 10px;
    gap: 7px;
  }
  .hero-art {
    width: 26%;
    position: absolute;
    top: 21%;
    right: 0;
    margin-right: 14%;
  }
  .hero-badge {
    margin: 0;
    padding: 2px 7px;
  }
  .hero-cta {
    font-size: 13px;
    padding: 0 14px;
    gap: 9px;
  }
  .quick-action {
    padding: 14px;
  }
  .quick-action b {
    font-size: 15px;
  }
  .quick-action .hint {
    font-size: 12px;
  }
  .object {
    width: 57%;
    bottom: -10%;
  }
  .quick-action .hint {
    padding-bottom: 36px;
  }
}
</style>
