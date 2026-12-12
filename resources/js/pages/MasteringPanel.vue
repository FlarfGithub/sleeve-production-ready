<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { tr } from '@/lib/i18n';
import { request } from '@/lib/session';

type Source = { id: number; duration_ms: number | null };
type Run = { id: number; source_asset_id: number; status: string; error_message: string | null };
type Candidate = {
  id: number; run_id: number; source_asset_id: number; asset_id: number;
  profile: 'reference' | 'warm' | 'clear';
  measurements: { input_lufs: number; output_lufs: number; output_true_peak_db: number; loudness_range_lu: number };
};
type Approval = { source_asset_id: number; candidate_id: number; asset_id: number; approved_at: string };
type State = { runs: Run[]; candidates: Candidate[]; approvals: Approval[] };

const props = defineProps<{ releaseId: number; sources: Source[]; disabled: boolean }>();
const emit = defineEmits<{ approved: [assetId: number] }>();
const state = ref<State>({ runs: [], candidates: [], approvals: [] });
const chosen = ref<number | null>(null);
const busy = ref(false);
const error = ref('');
let timer: ReturnType<typeof setTimeout> | undefined;
let generation = 0;

const sourceIds = computed(() => props.sources.map(s => s.id));
const run = computed(() => state.value.runs.find(r => r.source_asset_id === chosen.value));
const candidates = computed(() =>
  state.value.candidates.filter(c => c.run_id === run.value?.id)
    .sort((a, b) => ['reference', 'warm', 'clear'].indexOf(a.profile) - ['reference', 'warm', 'clear'].indexOf(b.profile)),
);
const approval = computed(() => state.value.approvals.find(a => a.source_asset_id === chosen.value));
const label = (profile: string) => profile === 'reference'
  ? tr('Reference · level matched', 'Referință · volum egalizat', 'Referencia · volumen igualado', 'Référence · niveau égalisé')
  : profile === 'warm'
    ? tr('Warm · softer presence', 'Warm · prezență delicată', 'Cálido · presencia suave', 'Chaud · présence douce')
    : tr('Clear · more presence', 'Clear · prezență accentuată', 'Claro · más presencia', 'Clair · présence accrue');

async function load(): Promise<void> {
  const id = props.releaseId, version = generation;
  try {
    const data = await request<State>(`/api/v1/releases/${id}/mastering`);
    if (version !== generation) return;
    state.value = data;
    if (!sourceIds.value.includes(chosen.value ?? -1)) chosen.value = sourceIds.value[0] ?? null;
    clearTimeout(timer);
    if (data.runs.some(r => ['queued', 'running'].includes(r.status))) {
      timer = setTimeout(load, 12000);
    }
  } catch (e) {
    if (version === generation) error.value = e instanceof Error ? e.message : 'Mastering unavailable.';
  }
}
async function act(task: () => Promise<void>): Promise<void> {
  if (busy.value || props.disabled) return;
  busy.value = true; error.value = '';
  try { await task(); } catch (e) { error.value = e instanceof Error ? e.message : 'Request failed.'; }
  finally { busy.value = false; }
}
function start() {
  if (chosen.value === null) return;
  act(async () => {
    state.value = await request<State>(`/api/v1/releases/${props.releaseId}/mastering`, 'POST', { source_asset_id: chosen.value });
    await load();
  });
}
function approve(candidate: Candidate) {
  act(async () => {
    state.value = await request<State>(`/api/v1/releases/${props.releaseId}/mastering/approve`, 'POST', { candidate_id: candidate.id });
    emit('approved', candidate.asset_id);
  });
}
watch(() => props.releaseId, () => {
  generation++; clearTimeout(timer);
  state.value = { runs: [], candidates: [], approvals: [] };
  chosen.value = sourceIds.value[0] ?? null;
  void load();
});
watch(sourceIds, ids => {
  if (!ids.includes(chosen.value ?? -1)) chosen.value = ids[0] ?? null;
});
onMounted(() => { chosen.value = sourceIds.value[0] ?? null; void load(); });
onBeforeUnmount(() => { generation++; clearTimeout(timer); });
</script>

<template>
  <section class="mastering card" id="release-mastering">
    <div class="eyebrow">02B / MASTERING</div>
    <h2>{{ tr('Listen. Compare. Approve.', 'Ascultă. Compară. Aprobă.', 'Escucha. Compara. Aprueba.', 'Écoutez. Comparez. Approuvez.') }}</h2>
    <p>{{ tr('Three real private 24-bit WAV renders. The reference and both processing presets are matched to −14 LUFS / −1 dBTP for comparison.', 'Trei fișiere WAV reale, private, pe 24 de biți. Referința și cele două preseturi sunt aduse la −14 LUFS / −1 dBTP pentru comparație.', 'Tres archivos WAV privados de 24 bits, igualados a −14 LUFS / −1 dBTP.', 'Trois WAV privés 24 bits, alignés à −14 LUFS / −1 dBTP.') }}</p>
    <div class="controls">
      <label>{{ tr('Original audio', 'Audio original', 'Audio original', 'Audio original') }}
        <select v-model="chosen" :disabled="busy || disabled">
          <option v-for="source in sources" :key="source.id" :value="source.id">
            #{{ source.id }} · {{ Math.round((source.duration_ms ?? 0) / 1000) }}s
            {{ state.approvals.some(a => a.source_asset_id === source.id) ? '✓' : '' }}
          </option>
        </select>
      </label>
      <button type="button" :disabled="busy || disabled || chosen === null || ['queued', 'running'].includes(run?.status ?? '')" @click="start">
        {{ run?.status === 'completed' ? tr('Regenerate', 'Regenerează', 'Regenerar', 'Régénérer') : tr('Generate masters', 'Generează masterele', 'Generar másters', 'Générer les masters') }} ↗
      </button>
    </div>
    <p v-if="!sources.length" class="hint">{{ tr('Upload an MP3 or WAV first.', 'Încarcă întâi un MP3 sau WAV.', 'Sube primero un MP3 o WAV.', 'Importez d’abord un MP3 ou WAV.') }}</p>
    <p v-if="run && ['queued', 'running'].includes(run.status)" role="status" class="hint">
      {{ tr('Processing locally with FFmpeg. The queue worker must be running.', 'Procesare locală cu FFmpeg. Workerul de coadă trebuie pornit.', 'Procesando con FFmpeg. Se necesita el worker.', 'Traitement FFmpeg. Le worker est nécessaire.') }} · {{ run.status }}
    </p>
    <div v-if="run?.status === 'failed'" role="alert" class="error">{{ run.error_message }}</div>
    <div v-if="error" role="alert" class="error">{{ error }}</div>
    <div v-if="run?.status === 'completed'" class="comparisons">
      <article v-for="candidate in candidates" :key="candidate.id" class="candidate">
        <div class="candidate-top">
          <strong>{{ label(candidate.profile) }}</strong>
          <span v-if="approval?.candidate_id === candidate.id" class="approved">✓ {{ tr('Approved', 'Aprobat', 'Aprobado', 'Approuvé') }}</span>
        </div>
        <audio controls preload="none" :src="`/api/v1/releases/${releaseId}/assets/${candidate.asset_id}/preview`" :aria-label="label(candidate.profile)" />
        <p class="measurement">{{ candidate.measurements.output_lufs.toFixed(1) }} LUFS · {{ candidate.measurements.output_true_peak_db.toFixed(1) }} dBTP · {{ candidate.measurements.loudness_range_lu.toFixed(1) }} LU</p>
        <div class="actions">
          <a :href="`/api/v1/releases/${releaseId}/assets/${candidate.asset_id}/preview`" :download="`sleeve-${candidate.profile}.wav`">
            {{ tr('Download WAV', 'Descarcă WAV', 'Descargar WAV', 'Télécharger WAV') }} ↓
          </a>
          <button v-if="candidate.profile !== 'reference'" type="button" :disabled="busy || disabled || approval?.candidate_id === candidate.id" @click="approve(candidate)">
            {{ tr('Approve master', 'Aprobă masterul', 'Aprobar máster', 'Approuver le master') }}
          </button>
        </div>
      </article>
    </div>
    <p class="hint">{{ tr('Approve one candidate for each original track before simulated distribution. Mastering does not publish music.', 'Aprobă câte o variantă pentru fiecare piesă originală înainte de distribuirea simulată. Masteringul nu publică muzică.', 'Aprueba una versión por pista antes de la distribución simulada.', 'Approuvez une version par titre avant la distribution simulée.') }}</p>
  </section>
</template>

<style scoped>
.mastering { display: grid; gap: 12px; }
.mastering h2 { margin: 0; }
.mastering p { margin: 0; }
.controls { display: flex; gap: 12px; align-items: end; flex-wrap: wrap; }
.controls label { flex: 1 1 190px; }
.controls select { width: 100%; }
.controls button, .actions button { padding: 11px 15px; border-radius: 8px; background: var(--navy); color: white; font-size: 12px; font-weight: 800; }
button:disabled { opacity: .48; cursor: not-allowed; }
.comparisons { display: grid; gap: 10px; grid-template-columns: repeat(auto-fit, minmax(min(100%, 220px), 1fr)); }
.candidate { display: grid; align-content: start; gap: 13px; border: 1px solid var(--border); background: var(--background); border-radius: 10px; padding: 15px; min-width: 0; }
.candidate-top { display: flex; justify-content: space-between; gap: 10px; align-items: start; font-size: 13px; }
.candidate audio { width: 100%; }
.candidate .measurement { font-size: 11px; font-variant-numeric: tabular-nums; color: var(--deep-blue); }
.approved { color: #147253; font-size: 11px; font-weight: 800; }
.actions { display: flex; flex-wrap: wrap; gap: 9px; align-items: center; justify-content: space-between; }
.actions a { color: var(--deep-blue); font-weight: 800; font-size: 12px; }
.hint { font-size: 12px; color: #5e738e; }
.error { background: #ffe8e5; color: #8d302a; border-radius: 8px; padding: 10px; font-size: 12px; }
</style>
