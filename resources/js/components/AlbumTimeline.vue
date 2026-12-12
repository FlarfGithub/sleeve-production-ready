<script setup lang="ts">
import { computed } from "vue";
import { clock } from "../lib/album";
import { useAlbumTimeline, useAlbumWaveform } from "../lib/albumTimeline";
import { tr } from "../lib/i18n";

const props = defineProps<{ player?: HTMLAudioElement; endpoint: string; title: string }>();
const { duration, position, seek } = useAlbumTimeline(() => props.player);
const peaks = useAlbumWaveform(() => props.endpoint);
const progress = computed(() => duration.value ? 100 * position.value / duration.value : 0);
const times = computed(() => `${clock(position.value * 1000)} / ${clock(duration.value * 1000)}`);
const waveform = computed(() => peaks.value?.map((peak, i) => {
  const half = Math.max(1, peak * 24);
  return `M${i + 0.5} ${24 - half}v${2 * half}`;
}).join(" "));
</script>

<template>
  <div class="timeline">
    <div class="strip" :style="{ '--progress': `${progress}%` }">
      <svg v-if="peaks?.length" :viewBox="`0 0 ${peaks.length} 48`" preserveAspectRatio="none" aria-hidden="true">
        <path :d="waveform" />
        <path :d="waveform" class="elapsed" />
      </svg>
      <input
        type="range" min="0" :max="duration" step="0.1" :value="position" :disabled="!duration"
        :aria-label="`${tr('Seek', 'Schimbă poziția', 'Buscar posición', 'Changer la position')} · ${title}`"
        :aria-valuetext="times"
        @input="seek(($event.target as HTMLInputElement).valueAsNumber)"
        @keydown.left.prevent="seek(position - 5)"
        @keydown.right.prevent="seek(position + 5)"
      />
    </div>
    <small>
      <span role="status">
        <template v-if="!peaks">{{ tr('Loading waveform…', 'Se încarcă forma de undă…', 'Cargando forma de onda…', 'Chargement de la forme d’onde…') }}</template>
        <template v-else-if="!peaks.length">{{ tr('Waveform unavailable', 'Forma de undă nu este disponibilă', 'Forma de onda no disponible', 'Forme d’onde indisponible') }}</template>
      </span>
      <span>{{ times }}</span>
    </small>
  </div>
</template>

<style scoped>
.timeline { width: 100%; min-width: 0; }
.strip {
  position: relative;
  height: 56px;
  border-radius: 7px;
  overflow: hidden;
  background: var(--ice-blue);
}
.strip:focus-within { outline: 2px solid var(--deep-blue); outline-offset: 2px; }
.strip::before, .strip::after { content: ""; position: absolute; }
.strip::before {
  inset: 50% 0 auto;
  height: 2px;
  background: linear-gradient(to right, var(--deep-blue) var(--progress), #758eab var(--progress));
}
.strip::after {
  inset: 0 auto 0 clamp(0px, var(--progress), 100% - 2px);
  width: 2px;
  background: var(--navy);
  pointer-events: none;
}
svg { position: absolute; top: 4px; width: 100%; height: 48px; stroke: #758eab; stroke-width: 0.75; }
.elapsed { stroke: var(--deep-blue); clip-path: inset(0 calc(100% - var(--progress)) 0 0); }
input { position: absolute; inset: 0; width: 100%; height: 100%; margin: 0; cursor: pointer; opacity: 0; }
input:disabled { cursor: default; }
small { display: flex; justify-content: space-between; gap: 8px; margin-top: 4px; font-size: 12px; color: var(--muted-foreground); font-weight: 600; }
small span:last-child { white-space: nowrap; font-variant-numeric: tabular-nums; }
</style>