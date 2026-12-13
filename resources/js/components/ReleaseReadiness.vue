<script setup lang="ts">
import { ref, watch } from 'vue';
import { tr } from '@/lib/i18n';
import { request } from '@/lib/session';

const props = defineProps<{ releaseId: number; coverAssetId?: number | null; refreshKey?: number }>();
const emit = defineEmits<{ status: [ready: boolean] }>();
type Readiness = { ready: boolean; issues: string[]; tracks: number; cover_asset_id: number | null };
const state = ref<Readiness | null>(null);
const loading = ref(false);
const error = ref('');
let generation = 0;
async function refresh() {
  const version = ++generation;
  loading.value = true;
  error.value = '';
  const query = props.coverAssetId ? `?cover_asset_id=${props.coverAssetId}` : '';
  try {
    const result = await request<Readiness>(`/api/v1/releases/${props.releaseId}/readiness${query}`);
    if (version === generation) {
      state.value = result;
      emit('status', result.ready);
    }
  } catch (e) {
    if (version === generation) {
      state.value = null;
      emit('status', false);
      error.value = e instanceof Error ? e.message : 'Readiness unavailable.';
    }
  } finally {
    if (version === generation) loading.value = false;
  }
}
watch(() => [props.releaseId, props.coverAssetId, props.refreshKey], refresh, { immediate: true });
</script>

<template>
  <section class="readiness" aria-label="Release readiness" aria-live="polite">
    <div class="readiness-heading"><strong>{{ tr('Release readiness', 'Pregătirea lansării', 'Preparación del lanzamiento', 'Préparation de la sortie') }}</strong><button type="button" @click="refresh" :disabled="loading">↻ {{ tr('Recheck', 'Verifică din nou', 'Volver a comprobar', 'Revérifier') }}</button></div>
    <p v-if="loading">{{ tr('Checking private sources…', 'Se verifică fișierele private…', 'Comprobando archivos…', 'Vérification des fichiers…') }}</p>
    <p v-else-if="error" role="alert">{{ error }}</p>
    <template v-else-if="state">
      <p v-if="state.ready" class="ready">✓ {{ tr('Audio, approved masters and artwork are available.', 'Fișierele audio, masterele aprobate și coperta sunt disponibile.', 'Audio y portada disponibles.', 'Audio et pochette disponibles.') }} ({{ state.tracks }})</p>
      <template v-else><p class="needs-work">{{ tr('Complete these steps before submitting:', 'Completează acești pași înainte de trimitere:', 'Completa estos pasos:', 'Terminez ces étapes :') }}</p><ul><li v-for="issue in state.issues" :key="issue">{{ issue }}</li></ul></template>
      <a :href="`/workspace/albums?release=${releaseId}#release-media`">{{ tr('Fix in Release Studio', 'Repară în Release Studio', 'Corregir en Studio', 'Corriger dans Studio') }} ↗</a>
    </template>
  </section>
</template>

<style scoped>
.readiness{border:1px solid var(--border);background:var(--muted);border-radius:12px;padding:17px;margin:18px 0;color:var(--foreground)}.readiness-heading{display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap}.readiness-heading strong{font-size:15px}.readiness p{margin:10px 0;font-size:13px}.readiness .ready{color:var(--success)}.readiness .needs-work{color:var(--warning)}.readiness ul{padding-left:22px;margin:8px 0 15px;line-height:1.55;font-size:13px}.readiness li+li{margin-top:5px}.readiness button{font:inherit;font-size:12px;padding:7px 10px;border:1px solid var(--border);background: var(--card);color:var(--foreground);border-radius:7px;cursor:pointer}.readiness a{font-size:13px;font-weight:750;color:var(--deep-blue)}
</style>
