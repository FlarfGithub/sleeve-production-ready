<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { tr } from '@/lib/i18n';
import { request } from '@/lib/session';

type Source = { id: number; duration_ms: number | null };
type Run = { id: number; source_asset_id: number; status: string; error_message: string | null };
type Candidate = {
  id: number; run_id: number; source_asset_id: number; asset_id: number;
  profile: 'reference' | 'warm' | 'clear' | 'automatic';
  measurements: { input_lufs: number; output_lufs: number; output_true_peak_db: number; loudness_range_lu: number };
};
type Approval = { source_asset_id: number; candidate_id: number; asset_id: number; approved_at: string };
type State = { runs: Run[]; candidates: Candidate[]; approvals: Approval[] };

const props = defineProps<{ releaseId: number; sources: Source[]; disabled: boolean }>();
const emit = defineEmits<{ approved: [assetId: number] }>();
const state = ref<State>({ runs: [], candidates: [], approvals: [] });
const chosen = ref<number | null>(null);
const profile = ref<Candidate['profile']>('reference');
const player = ref<HTMLAudioElement | null>(null);
const busy = ref(false);
const error = ref('');
const audioUnavailable = ref(false);
let timer: ReturnType<typeof setTimeout> | undefined;
let generation = 0;
let resumePlayback: { time: number; playing: boolean } | null = null;

const sourceIds = computed(() => props.sources.map(s => s.id));
const run = computed(() => state.value.runs.find(r => r.source_asset_id === chosen.value));
const candidates = computed(() =>
  state.value.candidates.filter(c => c.run_id === run.value?.id)
    .sort((a, b) => ['reference', 'warm', 'clear'].indexOf(a.profile) - ['reference', 'warm', 'clear'].indexOf(b.profile)),
);
const approval = computed(() => state.value.approvals.find(a => a.source_asset_id === chosen.value));
const automatic = computed(() => candidates.value.find(candidate => candidate.profile === 'automatic'));
const selected = computed(() => automatic.value ?? candidates.value.find(candidate => candidate.profile === profile.value));
const assetUrl = (candidate: Candidate) => `/api/v1/releases/${props.releaseId}/assets/${candidate.asset_id}/preview`;
const label = (profile: string) => profile === 'automatic' ? 'Auto Master · Album Engine' : profile === 'reference'
    ? tr('Reference', 'Referință', 'Referencia', 'Référence')
  : profile === 'warm'
    ? tr('Warm · softer presence', 'Warm · prezență delicată', 'Cálido · presencia suave', 'Chaud · présence douce')
    : tr('Clear · more presence', 'Clear · prezență accentuată', 'Claro · más presencia', 'Clair · présence accrue');

function scheduleRefresh() {
  clearTimeout(timer);
  if (state.value.runs.some(run => ['queued', 'running'].includes(run.status))) {
    timer = setTimeout(load, 12000);
  }
}

function selectProfile(candidate: Candidate) {
  if (candidate.profile === profile.value) return;
  if (player.value && player.value.readyState > 0) {
    resumePlayback = { time: player.value.currentTime, playing: !player.value.paused };
  }
  profile.value = candidate.profile;
}

function restorePlayback(event: Event) {
  if (!resumePlayback) return;
  const audio = event.currentTarget as HTMLAudioElement;
  const { time, playing } = resumePlayback;
  resumePlayback = null;
  audio.currentTime = Math.min(time, audio.duration);
  if (playing) void audio.play().catch(() => undefined);
}

async function load(): Promise<void> {
  const id = props.releaseId, version = ++generation;
  try {
    const data = await request<State>(`/api/v1/releases/${id}/mastering`);
    if (version !== generation) return;
    state.value = data;
    if (!sourceIds.value.includes(chosen.value ?? -1)) chosen.value = sourceIds.value[0] ?? null;
    scheduleRefresh();
  } catch (e) {
    if (version === generation) {
      error.value = e instanceof Error ? e.message : 'Mastering unavailable.';
      scheduleRefresh();
    }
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
    audioUnavailable.value = false;
    scheduleRefresh();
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
watch(sourceIds, (ids, previous) => {
  if (!ids.includes(chosen.value ?? -1)) chosen.value = ids[0] ?? null;
  if (ids.some(id => !previous.includes(id))) void load();
});
watch(chosen, () => {
  profile.value = 'reference';
  resumePlayback = null;
  audioUnavailable.value = false;
});
onMounted(() => { chosen.value = sourceIds.value[0] ?? null; void load(); });
onBeforeUnmount(() => { generation++; clearTimeout(timer); });
</script>

<template>
  <section class="mastering card" id="release-mastering">
    <h2>Mastering</h2>
    <p v-if="!automatic">{{ tr('Compare three private 24-bit WAVs at a target of −14 LUFS and a peak ceiling of −1 dBTP.', 'Compară trei WAV-uri private pe 24 de biți, cu țintă de −14 LUFS și plafon de vârf de −1 dBTP.', 'Compara tres WAV privados de 24 bits con un objetivo de −14 LUFS y un límite de pico de −1 dBTP.', 'Comparez trois WAV privés 24 bits avec une cible de −14 LUFS et un plafond de crête de −1 dBTP.') }}</p>
    <div class="controls">
      <label>{{ tr('Original audio', 'Audio original', 'Audio original', 'Audio original') }}
        <select v-model="chosen" :disabled="busy || disabled">
          <option v-for="source in sources" :key="source.id" :value="source.id">
            #{{ source.id }} · {{ Math.round((source.duration_ms ?? 0) / 1000) }}s
            {{ state.approvals.some(a => a.source_asset_id === source.id) ? '✓' : '' }}
          </option>
        </select>
      </label>
      <button v-if="!automatic && (run?.status !== 'completed' || audioUnavailable)" type="button" :disabled="busy || disabled || chosen === null || ['queued', 'running'].includes(run?.status ?? '')" @click="start">
        {{ run?.status === 'failed' || audioUnavailable ? tr('Retry mastering', 'Reia masteringul', 'Reintentar masterización', 'Relancer le mastering') : tr('Generate masters', 'Generează masterele', 'Generar másters', 'Générer les masters') }} ↗
      </button>
    </div>
    <p v-if="!sources.length" class="hint">{{ tr('Upload an MP3 or WAV first.', 'Încarcă întâi un MP3 sau WAV.', 'Sube primero un MP3 o WAV.', 'Importez d’abord un MP3 ou WAV.') }}</p>
    <p v-if="run && ['queued', 'running'].includes(run.status)" role="status" class="hint">
      {{ tr('Processing locally with FFmpeg. The queue worker must be running.', 'Procesare locală cu FFmpeg. Workerul de coadă trebuie pornit.', 'Procesando con FFmpeg. Se necesita el worker.', 'Traitement FFmpeg. Le worker est nécessaire.') }} · {{ run.status }}
    </p>
    <div v-if="run?.status === 'failed'" role="alert" class="error">{{ run.error_message }}</div>
    <div v-if="error" role="alert" class="error">{{ error }}</div>
    <div v-if="run?.status === 'completed' && selected" class="audition">
      <div class="presets" role="group" :aria-label="tr('Compare masters', 'Compară masterele', 'Comparar másters', 'Comparer les masters')">
        <button v-for="candidate in candidates" :key="candidate.id" type="button" :aria-pressed="selected.id === candidate.id" @click="selectProfile(candidate)">
          {{ label(candidate.profile) }}
          <span v-if="approval?.candidate_id === candidate.id">✓ {{ tr('Approved', 'Aprobat', 'Aprobado', 'Approuvé') }}</span>
        </button>
      </div>
      <audio :key="selected.run_id" ref="player" controls :preload="resumePlayback ? 'metadata' : 'none'" :src="assetUrl(selected)" :aria-label="label(selected.profile)" @loadedmetadata="restorePlayback" @error="audioUnavailable = true" />
      <p class="measurement">{{ selected.measurements.output_lufs.toFixed(1) }} LUFS · {{ selected.measurements.output_true_peak_db.toFixed(1) }} dBTP · {{ selected.measurements.loudness_range_lu.toFixed(1) }} LU</p>
      <div class="actions">
        <a :href="assetUrl(selected)" :download="`sleeve-${selected.profile}.wav`">
          {{ tr('Download WAV', 'Descarcă WAV', 'Descargar WAV', 'Télécharger WAV') }} ↓
        </a>
        <button v-if="selected.profile !== 'reference' && approval?.candidate_id !== selected.id" type="button" :disabled="busy || disabled" @click="approve(selected)">
          {{ tr('Approve master', 'Aprobă masterul', 'Aprobar máster', 'Approuver le master') }}
        </button>
      </div>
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
.audition { display: grid; gap: 15px; border: 1px solid #42648e; background: linear-gradient(145deg, #17345b, var(--navy)); color: white; border-radius: 16px; padding: clamp(14px, 2vw, 22px); }
.presets { display: flex; gap: 8px; flex-wrap: wrap; }
.presets button { border: 1px solid #597aa1; border-radius: 8px; padding: 8px 11px; background: #193958; color: white; text-align: left; font-size: 13px; font-weight: 750; }
.presets button[aria-pressed="true"], .audition .actions button { background: var(--stage-blue); color: var(--stage-ink); border-color: var(--stage-blue); }
.presets button span { display: block; font-size: 11px; }
.audition audio { width: 100%; }
.audition .measurement { font-size: 12px; font-variant-numeric: tabular-nums; color: #c0d7f4; }
.actions { display: flex; flex-wrap: wrap; gap: 9px; align-items: center; justify-content: space-between; }
.actions a { color: #d3eaff; font-weight: 800; font-size: 12px; }
.hint { font-size: 12px; color: var(--muted-foreground); }
.error { background: var(--error-bg); color: var(--destructive); border-radius: 8px; padding: 10px; font-size: 12px; }
</style>
