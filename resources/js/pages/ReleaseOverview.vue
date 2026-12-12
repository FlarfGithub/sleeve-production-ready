<script setup lang="ts">
import { tr } from '@/lib/i18n';
import { computed } from 'vue';

import Destinations from './Destinations.vue';
import type { Distribution } from '../lib/distribution';
const props = defineProps<{
  title: string;
  releaseType: string;
  distribution: Distribution;
  busy: boolean;
  hasMaster: boolean;
  hasCover: boolean;
  hasPreviews: boolean;
}>();
const emit = defineEmits<{ distribute: [] }>();
const released = computed(() => props.distribution.status === 'distributed');
const statusLabel = computed(() => {
  switch (props.distribution.status) {
    case 'distributed': return tr('Live · Demo', 'Live · Demo', 'En vivo · Demo', 'En ligne · Démo');
    case 'needs_correction': return tr('Correction needed · Demo', 'Corecție necesară · Demo', 'Corrección pendiente · Demo', 'Correction requise · Démo');
    case 'queued': return tr('In progress · Demo', 'În curs · Demo', 'En curso · Demo', 'En cours · Démo');
    default: return tr('Draft · Demo', 'Ciornă · Demo', 'Borrador · Demo', 'Brouillon · Démo');
  }
});
</script>

<template>
  <section class="release-overview" aria-labelledby="release-heading">
    <div class="hero">
      <div class="hero-copy">
        <div class="kicker">
          {{
            tr('RELEASE CONTROL', 'GESTIONAREA LANSĂRII', 'GESTIÓN DEL LANZAMIENTO', 'GESTION DE LA SORTIE')
          }}
          &nbsp; / &nbsp;
          {{
            releaseType === 'single'
              ? tr('Single', 'Single', 'Sencillo', 'Single')
              : releaseType === 'album'
                ? tr('Album', 'Album', 'Álbum', 'Album')
                : releaseType === 'ep'
                  ? 'EP'
                  : releaseType
          }}
        </div>
        <div class="status" :class="{ ready: released }">
          <span aria-hidden="true">{{ released ? '✓' : '○' }}</span>
          {{ statusLabel }}
        </div>
        <h2 id="release-heading" tabindex="-1">{{ title }}<span>.</span></h2>
        <p v-if="released">
          {{
            tr(
              'Your simulation is complete.',
              'Simularea s-a încheiat.',
              'La simulación ha terminado.',
              'Votre simulation est terminée.',
            )
          }}
        </p>
        <p v-else>
          {{
            tr(
              'Complete the audio and artwork, approve your masters, then choose distribution destinations.',
              'Completează audio și coperta, aprobă masterele, apoi alege destinațiile de distribuție.',
              'Completa el audio y la portada, aprueba los másters y elige destinos.',
              'Finalisez les pistes et la pochette, approuvez les masters, puis choisissez les destinations.',
            )
          }}
        </p>
      </div>
      <div class="record" aria-hidden="true">
        <div class="record-disc">
          <div class="record-label">s<span>.</span></div>
        </div>
      </div>
    </div>
    <div class="body">
      <div class="distribution">
        <div>
          <h3>{{ tr('Distribution', 'Distribuție', 'Distribución', 'Distribution') }}</h3>
          <p class="muted">
            {{
              tr(
                'Demo simulation only. No music or data is sent to streaming services.',
                'Este doar o simulare. Nu se trimit fișiere audio sau date către serviciile de streaming.',
                'Solo es una simulación. No se envían música ni datos a los servicios de streaming.',
                'Simulation uniquement. Aucune musique ni donnée n’est envoyée aux services de streaming.',
              )
            }}
          </p>
        </div>
        <button
          type="button"
          class="distribute"
          :disabled="busy"
          @click="emit('distribute')"
        >
          {{
            tr(
              'Manage distribution',
              'Gestionează distribuția',
              'Gestionar distribución',
              'Gérer la distribution',
            )
          }}
          ↗
        </button>
      </div>
      <Destinations :key="title" :distribution="distribution" />
      <div class="next">
        <div class="kicker">
          {{
            tr(
              'YOUR POST-RELEASE TOOLKIT',
              'INSTRUMENTE DUPĂ LANSARE',
              'HERRAMIENTAS PARA DESPUÉS DEL LANZAMIENTO',
              'VOS OUTILS APRÈS LA SORTIE',
            )
          }}
        </div>
        <h3>{{ tr('What comes next?', 'Ce urmează?', '¿Qué sigue?', 'Et ensuite ?') }}</h3>
        <div class="tool-grid">
          <a href="#release-media"
            ><span class="number">01</span><strong>Studio</strong
            ><small>{{
              hasMaster && hasCover
                ? tr('Media ready', 'Fișiere pregătite', 'Archivos listos', 'Fichiers prêts')
                : tr(
                    'Upload master and artwork',
                    'Încarcă masterul și coperta',
                    'Sube el máster y la portada',
                    'Importez le master et la pochette',
                  )
            }}</small
            ><span class="arrow" aria-hidden="true">↗</span></a
          >
          <a href="#release-jackpot"
            ><span class="number">02</span><strong>Jackpot</strong
            ><small>{{
              hasPreviews
                ? tr(
                    'Preview ready to share',
                    'Previzualizare gata de partajat',
                    'Vista previa lista para compartir',
                    'Aperçu prêt à partager',
                  )
                : tr(
                    'Create A/B video previews',
                    'Creează previzualizări video A/B',
                    'Crea vistas previas de vídeo A/B',
                    'Créez des aperçus vidéo A/B',
                  )
            }}</small
            ><span class="arrow" aria-hidden="true">↗</span></a
          >
          <a href="#release-hub"
            ><span class="number">03</span><strong>Hub</strong
            ><small>{{
              tr(
                'Publish your page and track visits',
                'Publică pagina și urmărește vizitele',
                'Publica tu página y consulta las visitas',
                'Publiez votre page et suivez les visites',
              )
            }}</small
            ><span class="arrow" aria-hidden="true">↗</span></a
          >
          <a href="/workspace/tickets"
            ><span class="number">04</span
            ><strong>{{ tr('Tickets', 'Bilete', 'Entradas', 'Billets') }}</strong
            ><small>{{
              tr(
                'Manage artist events',
                'Gestionează evenimentele artistului',
                'Gestiona los eventos del artista',
                'Gérez les événements de l’artiste',
              )
            }}</small
            ><span class="arrow" aria-hidden="true">↗</span></a
          >
        </div>
      </div>
    </div>
  </section>
</template>

<style scoped>
.release-overview {
  overflow: hidden;
  background: var(--card);
  border: 1px solid var(--border);
  border-radius: 14px;
  color: var(--foreground);
  min-width: 0;
}
.hero {
  position: relative;
  display: grid;
  grid-template-columns: minmax(0, 1fr) 150px;
  align-items: center;
  gap: 12px;
  padding: 28px 24px;
  min-height: 210px;
  background: radial-gradient(ellipse at 86% 54%, #284f83 0%, var(--navy) 62%);
  color: var(--sidebar-foreground);
  isolation: isolate;
  overflow: hidden;
}
.hero-copy {
  position: relative;
  z-index: 1;
  min-width: 0;
}
.kicker {
  font-size: 10px;
  font-weight: 850;
  letter-spacing: 0.13em;
  text-transform: uppercase;
  color: var(--deep-blue);
}
.hero .kicker {
  color: var(--light-blue);
}
.status {
  display: inline-flex;
  align-items: center;
  gap: 5px;
  font-weight: 800;
  font-size: 11px;
  padding: 5px 9px;
  border: 1px solid #6f86a5;
  border-radius: 20px;
  margin-top: 14px;
  color: #d0def0;
}
.status.ready {
  background: #d7eaff;
  color: var(--navy);
  border-color: #d7eaff;
}
.hero h2 {
  margin: 10px 0 8px;
  font-size: clamp(28px, 4.2vw, 52px);
  font-weight: 850;
  letter-spacing: -0.06em;
  line-height: 1.04;
  overflow-wrap: anywhere;
  color: white;
}
.hero h2:focus-visible {
  outline: 2px solid var(--light-blue);
  outline-offset: 3px;
}
.hero h2 span,
.record-label span {
  color: var(--light-blue);
}
.hero p {
  color: #c3d6ef;
  font-size: 14px;
  line-height: 1.5;
  margin: 0;
}
.record {
  perspective: 500px;
  display: grid;
  place-items: center;
  pointer-events: none;
}
.record-disc {
  width: 136px;
  aspect-ratio: 1;
  border-radius: 50%;
  display: grid;
  place-items: center;
  box-shadow: 0 12px 30px #030e245e;
  background: repeating-radial-gradient(circle, #172b4c 0 2px, #111f37 3px 4px);
  border: 1px solid #5b7ca9;
  transform: rotateX(14deg) rotateY(-26deg);
  animation: float-record 6s ease-in-out infinite alternate;
}
.record-label {
  width: 43%;
  aspect-ratio: 1;
  border: 1px solid #a7cdfa;
  border-radius: 50%;
  display: grid;
  place-content: center;
  grid-auto-flow: column;
  background: #2c5794;
  color: white;
  font-size: 30px;
  font-weight: 850;
  letter-spacing: -0.1em;
}
.body {
  padding: 22px 24px;
}
.distribution {
  display: flex;
  justify-content: space-between;
  align-items: center;
  gap: 12px;
}
.distribution h3,
.next h3 {
  margin: 0 0 5px;
  font-size: 19px;
  font-weight: 850;
  letter-spacing: -0.035em;
}
.muted {
  color: var(--muted-foreground);
  font-size: 12px;
  line-height: 1.5;
  margin: 0;
}
.approval {
  font-weight: 800;
  font-size: 11px;
  color: var(--success);
  white-space: nowrap;
}
.distribute {
  background: var(--navy);
  color: white;
  border-radius: 8px;
  font-size: 12px;
  font-weight: 800;
  padding: 11px 14px;
  white-space: nowrap;
}
.distribute:disabled {
  opacity: 0.55;
  cursor: not-allowed;
}
.platforms,
.tool-grid {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 9px;
  margin-top: 16px;
}
.platform {
  display: flex;
  align-items: center;
  gap: 9px;
  padding: 12px 10px;
  border: 1px solid var(--border);
  border-radius: 9px;
  min-width: 0;
  background: var(--background);
}
.mark {
  display: grid;
  place-items: center;
  flex: 0 0 30px;
  width: 30px;
  height: 30px;
  border-radius: 50%;
  background: var(--navy);
  color: var(--light-blue);
  font-weight: 850;
}
.platform div {
  min-width: 0;
  flex: 1;
}
.platform strong,
.tool-grid strong {
  display: block;
  font-size: 13px;
  font-weight: 850;
  overflow-wrap: anywhere;
}
.platform small,
.tool-grid small {
  display: block;
  font-size: 11px;
  line-height: 1.4;
  color: var(--muted-foreground);
  overflow-wrap: anywhere;
}
.tick {
  font-size: 14px;
  color: var(--deep-blue);
  font-weight: 850;
}
.next {
  border-top: 1px solid var(--border);
  padding-top: 22px;
  margin-top: 22px;
}
.next h3 {
  margin-top: 7px;
}
.tool-grid a {
  position: relative;
  display: grid;
  gap: 5px;
  border: 1px solid var(--border);
  padding: 12px 28px 12px 12px;
  border-radius: 9px;
  color: var(--foreground);
  transition:
    background 0.2s,
    border-color 0.2s,
    transform 0.2s;
}
.tool-grid a:hover,
.tool-grid a:focus-visible {
  background: var(--ice-blue);
  border-color: var(--light-blue);
  transform: translateY(-2px);
}
.number {
  font-size: 10px;
  color: var(--deep-blue);
  font-weight: 850;
}
.arrow {
  position: absolute;
  right: 12px;
  top: 12px;
  color: var(--deep-blue);
  font-weight: 800;
}
@keyframes float-record {
  to {
    transform: translateY(-7px) rotateX(5deg) rotateY(-12deg);
  }
}
@media (max-width: 500px) {
  .hero {
    grid-template-columns: minmax(0, 1fr) 70px;
    padding: 22px 18px;
  }
  .record-disc {
    width: 75px;
  }
  .record-label {
    font-size: 20px;
  }
  .body {
    padding: 18px;
  }
  .distribution {
    align-items: flex-start;
    flex-direction: column;
  }
  .platforms {
    grid-template-columns: 1fr;
  }
  .tool-grid {
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }
}
@media (prefers-reduced-motion: reduce) {
  .record-disc {
    animation: none;
  }
  .tool-grid a {
    transition: none;
    transform: none;
  }
}
</style>
