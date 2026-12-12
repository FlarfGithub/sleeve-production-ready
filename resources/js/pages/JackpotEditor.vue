<script setup lang="ts">
import { tr } from '@/lib/i18n';
import { computed, nextTick, onBeforeUnmount, ref, watch } from 'vue';
import {
  Check,
  Clapperboard,
  ImagePlus,
  Music2,
  Pause,
  Play,
  Redo2,
  RotateCcw,
  Save,
  SkipBack,
  Undo2,
  Volume2,
  VolumeX,
} from '@lucide/vue';
import {
  createEditor,
  cueLimit,
  frameAt,
  layouts,
  palettes,
  type Design,
  type JackpotDraft,
  type Variant,
} from '../lib/jackpotEditor';
import { request } from '../lib/session';

const props = defineProps<{
  masterId: number | null;
  coverId: number | null;
  releaseId: number;
  disabled: boolean;
}>();
const emit = defineEmits<{
  generate: [payload: { cue: number; design: Design }];
  'update:masterId': [id: number];
  'update:coverId': [id: number];
}>();
const editor = createEditor();
const direction = ref('');
const proposal = ref<Partial<Design> | null>(null);
const directionError = ref(false);

function proposeDirection() {
  proposal.value = null;
  directionError.value = false;
  // Each clause must map to an existing renderer control; never silently apply a partial brief.
  const controls: Partial<Design> = {};
  for (const clause of direction.value.toLowerCase().trim().split(/\s*[,;]\s*/)) {
    if (layouts.some((value) => value === clause)) {
      controls.layout = clause as Design['layout'];
    } else if (Object.hasOwn(palettes, clause)) {
      controls.palette = clause as Design['palette'];
    } else {
      const zoom = /^zoom\s+(\d{2,3})%?$/.exec(clause);
      const value = Number(zoom?.[1]);
      if (!zoom || value < 100 || value > 140) {
        directionError.value = true;
        return;
      }
      controls.zoom = value;
    }
  }
  proposal.value = controls;
}

function applyDirection() {
  if (props.disabled || !proposal.value) return;
  choose(proposal.value);
  proposal.value = null;
}

watch([direction, () => props.releaseId], () => {
  proposal.value = null;
  directionError.value = false;
});
const variants = ['A', 'B'] as const;
const variant = ref<Variant>('A');
const elapsed = ref(0);
const playing = ref(false);
const muted = ref(false);
const audio = ref<HTMLAudioElement>();
const coverFailed = ref(false);
const audioFailed = ref(false);
const duration = ref(0);
const maxCue = computed(() => cueLimit(duration.value));
const assets = computed(() => `/api/v1/releases/${props.releaseId}/assets`);
const cover = computed(() =>
  props.coverId && !coverFailed.value ? `${assets.value}/${props.coverId}/preview` : undefined,
);
const master = computed(() => (props.masterId ? `${assets.value}/${props.masterId}/preview` : undefined));
const frame = computed(() => frameAt(elapsed.value, variant.value));
const scale = computed(
  () => ((frame.value.scale * editor.value.zoom) / 100) * (editor.value.layout === 'inset' ? 0.8 : 1),
);
const ready = computed(
  () => !props.disabled && !!props.masterId && !!props.coverId && editor.value.cue <= maxCue.value,
);
const layoutNames = computed(() => ({
  inset: tr('inset', 'cu margini', 'con margen', 'encadré'),
  fit: tr('fit', 'încadrează', 'ajustar', 'ajuster'),
  fill: tr('fill', 'umple', 'rellenar', 'remplir'),
}));
const paletteNames = computed(() => ({
  ink: tr('ink', 'cerneală', 'tinta', 'encre'),
  mint: tr('mint', 'mentă', 'menta', 'menthe'),
  ice: tr('ice', 'gheață', 'hielo', 'glace'),
  rose: tr('rose', 'roz', 'rosa', 'rose'),
}));
const undoLabel = computed(() => tr('Undo', 'Anulează', 'Deshacer', 'Annuler'));
const redoLabel = computed(() => tr('Redo', 'Refă', 'Rehacer', 'Rétablir'));
const restartLabel = computed(() =>
  tr('Back to start', 'Înapoi la început', 'Volver al inicio', 'Revenir au début'),
);
const playLabel = computed(() =>
  playing.value ? tr('Pause', 'Pauză', 'Pausar', 'Pause') : tr('Play', 'Redă', 'Reproducir', 'Lire'),
);
const soundLabel = computed(() =>
  muted.value
    ? tr('Unmute', 'Activează sunetul', 'Activar sonido', 'Réactiver le son')
    : tr('Mute', 'Dezactivează sunetul', 'Silenciar', 'Couper le son'),
);
const scenes = computed(() => [
  { name: tr('Hook', 'Intro', 'Inicio', 'Intro'), start: 0, end: 3 },
  { name: tr('Shared motion', 'Mișcare comună', 'Movimiento común', 'Mouvement commun'), start: 3, end: 12 },
  { name: tr('Outro', 'Final', 'Final', 'Fin'), start: 12, end: 15 },
]);

const draftBusy = ref(false);
const draftStatus = ref<'saved' | 'restored' | 'empty' | 'saveError' | 'restoreError' | null>(null);
const draftMessages = computed(() => ({
  saved: tr('Draft saved.', 'Schiță salvată.', 'Borrador guardado.', 'Brouillon enregistré.'),
  restored: tr('Draft restored.', 'Schiță restaurată.', 'Borrador restaurado.', 'Brouillon restauré.'),
  empty: tr('No saved draft.', 'Nu există o schiță salvată.', 'No hay borrador guardado.', 'Aucun brouillon enregistré.'),
  saveError: tr('Could not save the draft.', 'Nu am putut salva schița.', 'No se pudo guardar el borrador.', 'Enregistrement du brouillon impossible.'),
  restoreError: tr('Could not restore the draft. Check the files.', 'Nu am putut restaura schița. Verifică fișierele.', 'No se pudo restaurar el borrador. Revisa los archivos.', 'Restauration du brouillon impossible. Vérifiez les fichiers.'),
}));
watch([() => editor.value, variant], () => { draftStatus.value = null; }, { flush: 'sync' });

let draftRequest = 0;
async function handleDraft(action: 'save' | 'restore') {
  if (props.disabled || draftBusy.value) return;
  const { releaseId, masterId, coverId } = props;
  const saving = action === 'save';
  if (saving && (!ready.value || !masterId || !coverId)) return;
  const url = `/api/v1/releases/${releaseId}/jackpot/draft`;
  const token = ++draftRequest;
  pause();
  draftBusy.value = true;
  draftStatus.value = null;
  try {
    if (saving && masterId && coverId) {
      await request(url, 'PUT', editor.draft(variant.value, masterId, coverId));
      if (token === draftRequest) draftStatus.value = 'saved';
      return;
    }
    const { draft } = await request<{ draft: JackpotDraft | null }>(url);
    if (token !== draftRequest || props.disabled) return;
    if (!draft) {
      draftStatus.value = 'empty';
      return;
    }
    const { master, cover } = draft.asset_selections;
    emit('update:masterId', master.id);
    emit('update:coverId', cover.id);
    // Apply the edit after the parent's selection and the asset reset watcher have settled.
    await nextTick();
    if (props.releaseId !== releaseId || props.masterId !== master.id || props.coverId !== cover.id) {
      draftStatus.value = 'restoreError';
      return;
    }
    switchHook(editor.restore(draft).variant);
    draftStatus.value = 'restored';
  } catch {
    if (token === draftRequest) draftStatus.value = saving ? 'saveError' : 'restoreError';
  } finally {
    if (token === draftRequest) draftBusy.value = false;
  }
}

function clock(t: number) {
  return `${Math.floor(t / 60)}:${String(Math.floor(t % 60)).padStart(2, '0')}`;
}
function numberAt(event: Event) {
  return (event.target as HTMLInputElement).valueAsNumber;
}
function choose(change: Partial<Design>) {
  editor.update(change);
  editor.commit();
}
function setCue(event: Event) {
  const input = event.target as HTMLInputElement;
  const cue = Math.min(maxCue.value, Math.max(0, Math.round((input.valueAsNumber || 0) * 100) / 100));
  input.value = String(cue);
  editor.update({ cue });
  if (event.type === 'change') editor.commit();
}

let animation = 0;
let origin = 0;
function pause() {
  playing.value = false;
  cancelAnimationFrame(animation);
  audio.value?.pause();
}
function seek(time: number) {
  elapsed.value = time;
  origin = performance.now() - time * 1000;
  if (playing.value && audio.value && !audioFailed.value) audio.value.currentTime = editor.value.cue + time;
  if (time >= 15) pause();
}
function checkEnd() {
  if (playing.value && audio.value && audio.value.currentTime >= editor.value.cue + 15) finish();
}
function finish() {
  pause();
  elapsed.value = 15;
}
function tick() {
  if (!playing.value) return;
  const time =
    audio.value && !audioFailed.value
      ? audio.value.currentTime - editor.value.cue
      : (performance.now() - origin) / 1000;
  if (time >= 15) return finish();
  elapsed.value = Math.max(0, time);
  animation = requestAnimationFrame(tick);
}
function toggle() {
  if (playing.value) return pause();
  if (elapsed.value >= 15) seek(0);
  playing.value = true;
  origin = performance.now() - elapsed.value * 1000;
  const player = audio.value;
  if (player && !audioFailed.value) {
    player.currentTime = editor.value.cue + elapsed.value;
    player.play().catch((error) => {
      if (player === audio.value && error.name !== 'AbortError') silentPreview();
    });
  }
  tick();
}
function silentPreview() {
  audioFailed.value = true;
  origin = performance.now() - elapsed.value * 1000;
}
function switchHook(next: Variant) {
  variant.value = next;
  seek(0);
}
function shortcut(event: KeyboardEvent) {
  if (draftBusy.value || props.disabled || (event.target as HTMLElement).matches('input[type="number"]')) return;
  if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 'z') {
    event.preventDefault();
    if (event.shiftKey) editor.redo();
    else editor.undo();
  }
}
function generate() {
  if (!ready.value) return;
  pause();
  emit('generate', editor.payload());
}
watch(
  () => editor.value.cue,
  () => {
    pause();
    seek(0);
  },
  { flush: 'sync' },
);
watch(
  () => props.disabled,
  (disabled) => {
    if (disabled) pause();
  },
);
watch(
  () => [props.releaseId, props.masterId, props.coverId],
  () => {
    pause();
    seek(0);
    draftRequest++;
    draftBusy.value = false;
    draftStatus.value = null;
    editor.reset();
    variant.value = 'A';
    coverFailed.value = false;
  },
  { flush: 'pre' },
);
// Master metadata from ingest is authoritative, including for browsers without WAV playback.
watch(
  master,
  async (url, _, onCleanup) => {
    duration.value = 0;
    audioFailed.value = false;
    if (!url) return;
    let stale = false;
    onCleanup(() => {
      stale = true;
    });
    try {
      const result = await request<{ assets: { id: number; duration_ms: number | null }[] }>(assets.value);
      const ms = result.assets.find((asset) => asset.id === props.masterId)?.duration_ms;
      if (!stale && ms) duration.value = ms / 1000;
    } catch {
      // Fall back to native metadata when the list cannot be refreshed.
      if (!stale && audio.value?.duration) duration.value = audio.value.duration;
    }
  },
  { immediate: true },
);
onBeforeUnmount(() => {
  draftRequest++;
  pause();
});
</script>

<template>
  <fieldset
    class="jackpot-editor"
    :disabled="disabled || draftBusy"
    :aria-label="
      tr(
        'Moving sleeve editor',
        'Editor de coperți animate',
        'Editor de portadas animadas',
        'Éditeur de pochettes animées',
      )
    "
    @keydown="shortcut"
  >
    <audio
      v-if="master"
      :key="master"
      ref="audio"
      :src="master"
      preload="metadata"
      :muted="muted"
      @loadedmetadata="duration ||= audio?.duration || 0"
      @ended="finish"
      @error="silentPreview"
      @timeupdate="checkEnd"
    />
    <div class="tools">
      <strong>{{ tr('Moving sleeve', 'Copertă animată', 'Portada animada', 'Pochette animée') }}</strong>
      <small>{{ tr('9:16 / 30 fps', '9:16 / 30 cadre/s', '9:16 / 30 fps', '9:16 / 30 i/s') }}</small>
      <button
        type="button"
        :aria-label="undoLabel"
        :title="undoLabel"
        :disabled="!editor.canUndo"
        @click="editor.undo"
      >
        <Undo2 />
      </button>
      <button
        type="button"
        :aria-label="redoLabel"
        :title="redoLabel"
        :disabled="!editor.canRedo"
        @click="editor.redo"
      >
        <Redo2 />
      </button>
    </div>
    <div class="workbench">
      <div class="stage">
        <div class="canvas" :style="{ backgroundColor: palettes[editor.value.palette] }">
          <img
            v-if="cover"
            :key="cover"
            :src="cover"
            :alt="
              tr(
                'Selected release cover',
                'Coperta lansării selectate',
                'Portada del lanzamiento seleccionado',
                'Pochette de la sortie sélectionnée',
              )
            "
            draggable="false"
            @error="coverFailed = true"
            :style="{
              objectFit: editor.value.layout === 'fill' ? 'cover' : 'contain',
              transform: `scale(${scale})`,
            }"
          />
          <div v-else class="placeholder" :style="{ transform: `scale(${scale})` }">
            <ImagePlus :size="28" />{{
              coverFailed
                ? tr(
                    'Cover unavailable',
                    'Copertă indisponibilă',
                    'Portada no disponible',
                    'Pochette indisponible',
                  )
                : tr('Select a cover', 'Alege o copertă', 'Elige una portada', 'Choisissez une pochette')
            }}
          </div>
          <div v-if="frame.accent" class="accent" />
        </div>
      </div>
      <div class="inspector">
        <div>
          <div class="label">{{ tr('Opening', 'Intro', 'Inicio', 'Intro') }} <small>0:00 – 0:03</small></div>
          <div
            class="choices"
            role="group"
            :aria-label="
              tr(
                'Preview opening',
                'Previzualizează introducerea',
                'Vista previa del inicio',
                'Aperçu de l’intro',
              )
            "
          >
            <button
              v-for="v in variants"
              :key="v"
              type="button"
              :aria-pressed="variant === v"
              @click="switchHook(v)"
            >
              {{ v }} ·
              {{
                v === 'A'
                  ? tr('Push in', 'Apropiere', 'Acercar', 'Zoom avant')
                  : tr('Pull back', 'Depărtare', 'Alejar', 'Zoom arrière')
              }}
            </button>
          </div>
        </div>
        <div>
          <form @submit.prevent="proposeDirection">
            <label class="label" for="jackpot-direction">{{ tr('Manual direction', 'Direcție manuală', 'Dirección manual', 'Direction manuelle') }}</label>
            <input id="jackpot-direction" v-model="direction" placeholder="inset, mint, zoom 110%" maxlength="120" required :disabled="props.disabled" />
            <button type="submit" :disabled="props.disabled">{{ tr('Propose', 'Propune', 'Proponer', 'Proposer') }}</button>
            <p v-if="directionError" role="status">{{ tr('Local controls: inset, fit, fill; ink, mint, ice, rose; zoom 100–140%. Footage and text edits are not supported here.', 'Controale locale: inset, fit, fill; ink, mint, ice, rose; zoom 100–140%. Montajul de cadre și textul nu sunt disponibile aici.', 'Controles locales: inset, fit, fill; ink, mint, ice, rose; zoom 100–140%. No permite editar vídeo ni texto.', 'Commandes locales : inset, fit, fill ; ink, mint, ice, rose ; zoom 100–140 %. Pas de montage vidéo ni de texte.') }}</p>
            <div v-if="proposal">
              <output>{{ Object.entries(proposal).map(([key, value]) => `${key}: ${value}`).join(' · ') }}</output>
              <button type="button" :disabled="props.disabled" @click="applyDirection">{{ tr('Apply to preview', 'Aplică în previzualizare', 'Aplicar a la vista previa', 'Appliquer à l’aperçu') }}</button>
            </div>
          </form>
          <div class="label">{{ tr('Layout', 'Încadrare', 'Diseño', 'Cadrage') }}</div>
          <div
            class="choices layouts"
            role="group"
            :aria-label="
              tr('Cover layout', 'Încadrarea copertei', 'Diseño de portada', 'Cadrage de la pochette')
            "
          >
            <button
              v-for="layout in layouts"
              :key="layout"
              type="button"
              :aria-pressed="editor.value.layout === layout"
              @click="choose({ layout })"
            >
              <span class="mini" :class="layout"><span /></span>{{ layoutNames[layout] }}
            </button>
          </div>
        </div>
        <label>
          <span class="label"
            >{{ tr('Zoom', 'Zoom', 'Zoom', 'Zoom') }} <span>{{ editor.value.zoom }}%</span></span
          >
          <input
            type="range"
            :aria-label="tr('Zoom', 'Zoom', 'Zoom', 'Zoom')"
            min="100"
            max="140"
            :value="editor.value.zoom"
            @input="editor.update({ zoom: numberAt($event) })"
            @change="editor.commit"
          />
        </label>
        <div>
          <div class="label">
            {{ tr('Background', 'Fundal', 'Fondo', 'Arrière-plan') }}
            <small>{{
              editor.value.layout === 'fill'
                ? tr('Full bleed', 'Fără margini', 'Sin márgenes', 'Plein cadre')
                : paletteNames[editor.value.palette]
            }}</small>
          </div>
          <div
            class="swatches"
            role="group"
            :aria-label="tr('Background', 'Fundal', 'Fondo', 'Arrière-plan')"
          >
            <button
              v-for="(color, palette) in palettes"
              :key="palette"
              type="button"
              :aria-label="paletteNames[palette]"
              :title="paletteNames[palette]"
              :disabled="editor.value.layout === 'fill'"
              :aria-pressed="editor.value.palette === palette"
              :style="{ backgroundColor: color, color: palette === 'ink' ? 'white' : 'var(--navy)' }"
              @click="choose({ palette })"
            >
              <Check v-if="editor.value.palette === palette" />
            </button>
          </div>
        </div>
      </div>
    </div>
    <div class="timeline">
      <div class="transport">
        <button type="button" :aria-label="restartLabel" :title="restartLabel" @click="seek(0)">
          <SkipBack />
        </button>
        <button type="button" class="play" :aria-label="playLabel" :title="playLabel" @click="toggle">
          <Pause v-if="playing" /><Play v-else />
        </button>
        <span>{{ clock(elapsed) }} <small>/ 0:15</small></span>
        <button
          type="button"
          :aria-label="soundLabel"
          :title="soundLabel"
          :disabled="!master || audioFailed"
          @click="muted = !muted"
        >
          <VolumeX v-if="muted || audioFailed || !master" /><Volume2 v-else />
        </button>
      </div>
      <div class="track">
        <button
          v-for="scene in scenes"
          :key="scene.start"
          type="button"
          :class="{ active: elapsed >= scene.start && elapsed < scene.end }"
          :title="clock(scene.start)"
          @click="seek(scene.start)"
        >
          {{ scene.name }}{{ scene.start === 0 ? ` ${variant}` : '' }}
        </button>
        <span class="playhead" :style="{ left: `${(elapsed / 15) * 100}%` }" />
        <input
          type="range"
          :aria-label="
            tr(
              'Scrub preview',
              'Navighează în previzualizare',
              'Desplazarse por la vista previa',
              'Parcourir l’aperçu',
            )
          "
          min="0"
          max="15"
          step="0.01"
          :value="elapsed"
          @input="seek(numberAt($event))"
        />
      </div>
      <div class="cue">
        <Music2 /><span>{{ tr('Start', 'Început', 'Inicio', 'Début') }}</span>
        <input
          type="range"
          :aria-label="
            tr('Audio start', 'Începutul fragmentului audio', 'Inicio del audio', 'Début de l’audio')
          "
          :disabled="!maxCue"
          min="0"
          :max="maxCue"
          step="0.01"
          :value="editor.value.cue"
          @input="setCue"
          @change="setCue"
        />
        <input
          type="number"
          :aria-label="
            tr('Start in seconds', 'Început în secunde', 'Inicio en segundos', 'Début en secondes')
          "
          :disabled="!maxCue"
          min="0"
          :max="maxCue"
          step="0.01"
          :value="editor.value.cue"
          @change="setCue"
        />s
      </div>
      <small v-if="!master || !coverId" role="status">{{
        tr(
          'Select a master and cover to generate both videos.',
          'Alege un master și o copertă pentru a genera ambele videoclipuri.',
          'Elige un máster y una portada para generar ambos vídeos.',
          'Choisissez un master et une pochette pour générer les deux vidéos.',
        )
      }}</small>
      <small v-else-if="audioFailed || coverFailed" role="status"
        >{{
          audioFailed
            ? tr(
                'Audio preview unavailable.',
                'Previzualizarea audio nu este disponibilă.',
                'La vista previa de audio no está disponible.',
                'L’aperçu audio est indisponible.',
              )
            : ''
        }}
        {{
          coverFailed
            ? tr(
                'Cover preview unavailable.',
                'Previzualizarea copertei nu este disponibilă.',
                'La vista previa de la portada no está disponible.',
                'L’aperçu de la pochette est indisponible.',
              )
            : ''
        }}</small
      >
      <div class="draft-actions" :aria-busy="draftBusy">
        <button type="button" :disabled="!ready" @click="handleDraft('save')">
          <Save /> {{ tr('Save draft', 'Salvează schița', 'Guardar borrador', 'Enregistrer le brouillon') }}
        </button>
        <button type="button" @click="handleDraft('restore')">
          <RotateCcw /> {{ tr('Restore draft', 'Restaurează schița', 'Restaurar borrador', 'Restaurer le brouillon') }}
        </button>
      </div>
      <small v-if="draftStatus" role="status">{{ draftMessages[draftStatus] }}</small>
      <button type="button" class="generate" :disabled="!ready" @click="generate">
        <Clapperboard /> {{ tr('Generate A & B', 'Generează A și B', 'Generar A y B', 'Générer A et B') }}
      </button>
    </div>
  </fieldset>
</template>

<style scoped>
.jackpot-editor {
  display: block;
  width: 100%;
  min-width: 0;
  margin: 16px 0 0;
  padding: 0;
  border: 1px solid var(--border);
  border-radius: 10px;
  background: white;
  overflow: hidden;
  color: var(--navy);
  font-size: 12px;
  font-weight: 700;
  font-variant-numeric: tabular-nums;
  container: jackpot / inline-size;
}
button {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  gap: 6px;
  min-width: 32px;
  height: 34px;
  padding: 0 6px;
  border-radius: 6px;
  cursor: pointer;
  font-weight: 750;
  transition:
    background-color 0.15s,
    box-shadow 0.15s;
}
button:hover:enabled {
  background: var(--ice-blue);
}
button:disabled,
input:disabled {
  cursor: not-allowed;
  opacity: 0.45;
}
button:focus-visible,
input:focus-visible {
  outline: 2px solid var(--ring);
  outline-offset: 1px;
}
svg {
  width: 17px;
  height: 17px;
  flex: none;
}
small {
  font-size: 11px;
  font-weight: 600;
  color: var(--muted-foreground);
}
.tools,
.transport,
.cue,
.swatches,
.label {
  display: flex;
  gap: 6px;
  align-items: center;
}
.tools {
  padding: 8px 10px 8px 16px;
  border-bottom: 1px solid var(--border);
}
.tools strong {
  font-size: 15px;
  font-weight: 850;
  margin-right: auto;
}
.tools small {
  margin-right: 8px;
}
.workbench {
  display: grid;
  grid-template-columns: minmax(0, 1fr) minmax(222px, 42%);
}
.stage {
  display: grid;
  place-items: center;
  padding: 20px;
  background-color: #edf2f8;
  background-image: radial-gradient(#cedaea 1px, transparent 1px);
  background-size: 14px 14px;
}
.canvas {
  width: min(100%, 206px);
  aspect-ratio: 9 / 16;
  position: relative;
  overflow: hidden;
  display: grid;
  place-items: center;
  box-shadow:
    0 8px 20px #101f3e26,
    0 1px 3px #101f3e26;
  container-type: inline-size;
}
.canvas img,
.accent {
  position: absolute;
  inset: 0;
  width: 100%;
  height: 100%;
}
.accent {
  box-shadow:
    inset 0 0 0 1.4815cqw #45dcc2,
    inset 0 0 0 1.8519cqw #101f3e;
}
.placeholder {
  display: grid;
  place-content: center;
  justify-items: center;
  gap: 8px;
  width: 100%;
  aspect-ratio: 1;
  background: var(--ice-blue);
}
.inspector {
  display: grid;
  align-content: center;
  gap: 20px;
  padding: 18px 16px;
  border-left: 1px solid var(--border);
}
.label {
  margin-bottom: 8px;
  justify-content: space-between;
  font-weight: 800;
}
.label small,
.layouts {
  text-transform: capitalize;
}
.draft-actions {
  display: flex;
  flex-wrap: wrap;
  gap: 6px;
}
.draft-actions button {
  flex: 1 1 165px;
  border: 1px solid var(--input);
}
.choices {
  display: flex;
  gap: 5px;
}
.choices button {
  flex: 1;
  border: 1px solid var(--input);
  font-size: 11px;
  padding: 0 3px;
}
.choices button[aria-pressed='true'] {
  background: var(--ice-blue);
  border-color: var(--deep-blue);
  color: var(--deep-blue);
}
.layouts button {
  flex-direction: column;
  height: 68px;
  text-transform: inherit;
}
.mini {
  display: grid;
  place-items: center;
  background: var(--navy);
  width: 18px;
  height: 32px;
  border-radius: 2px;
}
.mini span {
  width: 100%;
  aspect-ratio: 1;
  background: #90d8cd;
}
.mini.inset span {
  width: 80%;
}
.mini.fill span {
  height: 100%;
  box-shadow: inset 0 0 0 1px #101f3e55;
}
.swatches {
  gap: 12px;
  padding: 2px;
}
.swatches button {
  width: 30px;
  min-width: 30px;
  height: 30px;
  border-radius: 50%;
  box-shadow: inset 0 0 0 1px #101f3e1a;
}
.swatches button[aria-pressed='true'] {
  box-shadow:
    0 0 0 2px white,
    0 0 0 3px var(--deep-blue);
}
input[type='range'] {
  display: block;
  width: 100%;
  min-width: 0;
  height: 20px;
  accent-color: var(--deep-blue);
  cursor: pointer;
}
.timeline {
  display: grid;
  gap: 14px;
  padding: 14px 16px 16px;
  border-top: 1px solid var(--border);
}
.transport {
  justify-content: center;
}
.transport span {
  margin: 0 4px;
}
.play,
.generate {
  background: var(--navy);
  color: white;
}
.play {
  border-radius: 50%;
  width: 34px;
}
.play:hover:enabled,
.generate:hover:enabled {
  background: var(--deep-blue);
}
.track {
  position: relative;
  display: grid;
  grid-template-columns: 1fr 3fr 1fr;
  gap: 2px;
  min-width: 0;
}
.track button {
  color: var(--deep-blue);
  background: var(--ice-blue);
  font-size: 11px;
  min-width: 0;
  padding: 0 1px;
}
.track .active {
  background: #a2eed8;
  color: #104e49;
}
.track input {
  grid-column: 1 / -1;
}
.playhead {
  position: absolute;
  top: -3px;
  height: 40px;
  width: 2px;
  background: var(--deep-blue);
  pointer-events: none;
}
.cue input[type='range'] {
  flex: 1;
  margin: 0 5px;
}
.cue input[type='number'] {
  width: 83px;
  padding: 6px;
  border-radius: 6px;
  border: 1px solid var(--input);
}
.generate {
  gap: 8px;
  height: 42px;
  font-size: 13px;
}
@container jackpot (max-width: 436px) {
  .workbench {
    grid-template-columns: 1fr;
  }
  .stage {
    padding: 14px;
  }
  .canvas {
    width: min(100%, 145px);
  }
  .inspector {
    gap: 14px;
    border: none;
    padding: 14px;
  }
  .tools small {
    display: none;
  }
  .timeline {
    padding: 12px;
  }
  .track button {
    font-size: 10px;
  }
}
</style>
