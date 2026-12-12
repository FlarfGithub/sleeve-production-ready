<script setup lang="ts">
import { tr } from '@/lib/i18n';
import { computed, ref } from 'vue';
import { Check, Search, Clock3, ChevronDown } from '@lucide/vue';
import type { Distribution } from '../lib/distribution';
const props = defineProps<{ distribution: Distribution }>();
const query = ref('');
const selected = computed(() => props.distribution.status === 'draft'
  ? props.distribution.platforms : props.distribution.platforms.filter(item => item.status !== 'draft'));
const found = computed(() =>
  selected.value.filter((item) =>
    item.label.toLocaleLowerCase().includes(query.value.trim().toLocaleLowerCase()),
  ),
);
const sent = computed(() => props.distribution.status !== 'draft');
const statusText = (status: string) => {
  switch (status) {
    case 'queued': return tr('Queued', 'În așteptare', 'En cola', 'En attente');
    case 'review': return tr('In review', 'În revizuire', 'En revisión', 'En examen');
    case 'scheduled': return tr('Scheduled', 'Programat', 'Programado', 'Planifié');
    case 'live': case 'distributed': return tr('Live (demo)', 'Live (demo)', 'En vivo (demo)', 'En ligne (démo)');
    case 'needs_correction': return tr('Correction needed', 'Necesită corecție', 'Corrección necesaria', 'Correction requise');
    default: return tr('Available', 'Disponibil', 'Disponible', 'Disponible');
  }
};
</script>
<template>
  <details class="destinations">
    <summary>
      <span
        >{{
          sent
            ? tr('Sent to', 'Trimis la', 'Enviado a', 'Envoi vers')
            : tr('Preview', 'Previzualizare:', 'Vista previa:', 'Aperçu :')
        }}
        {{ selected.length }}
        {{
          selected.length === 1
            ? tr('destination', 'destinație', 'destino', 'destination')
            : tr(
                'destinations',
                selected.length >= 20 ? 'de destinații' : 'destinații',
                'destinos',
                'destinations',
              )
        }}
        · {{ tr('Simulation', 'Simulare', 'Simulación', 'Simulation') }}</span
      ><ChevronDown :size="17" />
    </summary>
    <label
      ><Search :size="16" /><input
        type="search"
        :aria-label="
          tr('Search destinations', 'Caută destinații', 'Buscar destinos', 'Rechercher des destinations')
        "
        v-model="query"
        :placeholder="
          tr('Search platforms', 'Caută platforme', 'Buscar plataformas', 'Rechercher des plateformes')
        "
    /></label>
    <ul
      :aria-label="
        tr(
          'Simulated distribution destinations',
          'Destinațiile distribuției simulate',
          'Destinos de la distribución simulada',
          'Destinations de la distribution simulée',
        )
      "
    >
      <li
        v-for="(item, n) in found"
        :key="item.platform"
        :style="{ animationDelay: Math.min(n, 8) * 32 + 'ms' }"
      >
        <Check v-if="['live', 'distributed'].includes(item.status)" :size="15" /><Clock3 v-else :size="15" />
        <strong>{{ item.label }}</strong><small>{{ statusText(item.status) }}</small>
      </li>
    </ul>
    <p v-if="!found.length" role="status">
      {{
        tr(
          'No matching destination.',
          'Nicio destinație găsită.',
          'No se encontraron destinos.',
          'Aucune destination trouvée.',
        )
      }}
    </p>
    <p>
      {{
        tr(
          'Simulation only. No music was sent to any platform.',
          'Doar o simulare. Nu s-a trimis muzică pe nicio platformă.',
          'Solo es una simulación. No se envió música a ninguna plataforma.',
          'Simulation uniquement. Aucune musique n’a été envoyée aux plateformes.',
        )
      }}
    </p>
  </details>
</template>
<style scoped>
.destinations {
  color: var(--foreground);
  margin-top: 16px;
  font-size: 13px;
  min-width: 0;
}
summary,
label,
li {
  display: flex;
  align-items: center;
  gap: 8px;
}
summary {
  cursor: pointer;
  font-weight: 800;
  justify-content: space-between;
  background: var(--ice-blue);
  padding: 13px;
  border-radius: 8px;
}
summary::-webkit-details-marker {
  display: none;
}
summary svg {
  transition: transform 0.2s;
}
details[open] summary svg {
  transform: rotate(180deg);
}
label {
  margin: 14px 0;
  border-bottom: 1px solid var(--input);
  padding: 8px;
}
input {
  min-width: 0;
  width: 100%;
  background: transparent;
}
ul {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(min(100%, 190px), 1fr));
  max-height: 285px;
  overflow: auto;
  gap: 0 16px;
}
li {
  padding: 10px 0;
  border-bottom: 1px solid var(--border);
  animation: sleeve-rise 0.28s var(--sleeve-ease) backwards;
  overflow-wrap: anywhere;
}
li svg {
  color: var(--success);
  flex: none;
}
small {
  margin-left: auto;
}
p {
  margin-top: 10px;
  color: var(--muted-foreground);
}
</style>
