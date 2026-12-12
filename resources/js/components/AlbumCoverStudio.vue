<script setup lang="ts">
import { computed, onMounted, onBeforeUnmount, ref, shallowRef, watchEffect } from 'vue';
import { Download, Save, Sparkles, Undo2 } from '@lucide/vue';
import { draw, outputSize, preset, genres, templateCatalog, coverFonts, coverBoxes, clampCoverRect, type Genre, type Preset, type CoverDocument, type CoverDraft, type Design, type CoverRect } from '@/lib/coverDesign';
import { request } from '@/lib/session';
import type { AiOptions, AiResult } from '@/lib/workspaceAi';

const props = defineProps<{ endpoint: string; title: string; artist: string; disabled: boolean; saved?: CoverDocument | null }>();
const emit = defineEmits<{ save: [Blob, CoverDraft] }>();
const names: Record<string, string> = { portrait: 'Documentary portrait', flyer: 'Photocopied flyer', type: 'Typography-led', blank: 'Blank canvas' };
const genre = ref<Genre | 'All'>('All');
const search = ref('');
const visibleTemplates = computed(() => templateCatalog.filter(item =>
  (genre.value === 'All' || item.genre === genre.value) &&
  item.name.toLowerCase().includes(search.value.trim().toLowerCase()),
));
const selectedTemplate = computed(() => templateCatalog.find(item => item.id === design.value.grid));
const mood = ref('cinematic, atmospheric');
const story = ref('');
const paletteNote = computed(() => `${design.value.background} background, ${design.value.ink} typography`);
const design = ref(props.saved ? { ...props.saved.layout } : preset('portrait'));
type LayerName = 'title' | 'artist' | 'image';
type LocalTemplate = { id: string; name: string; design: Design };
const localKey = 'sleeve:cover-templates:v1';
const personalTemplates = ref<LocalTemplate[]>([]);
const customName = ref('My cover');
const activeLayer = ref<LayerName>('title');
const boxes = computed(() => coverBoxes(design.value));
const currentBox = computed(() => boxes.value[activeLayer.value]);
const drag = ref<{ layer: LayerName; x: number; y: number; box: CoverRect }>();
const artwork = ref<HTMLDivElement>();
const editing = ref(false);
function updateBox(layer: LayerName, rect: CoverRect) {
  design.value = { ...design.value, [`${layer}Box`]: clampCoverRect(rect), titleOffset: layer === 'title' ? 0 : design.value.titleOffset };
}
function updateCoordinate(index: number, value: number) {
  const next = [...currentBox.value] as CoverRect;
  next[index] = Number.isFinite(value) ? value / 100 : next[index];
  updateBox(activeLayer.value, next);
}
function pointerDown(event: PointerEvent, layer: LayerName) {
  if (props.disabled || loading.value || exporting.value || restoreFailed.value) return;
  activeLayer.value = layer;
  const element = artwork.value;
  if (!element) return;
  const bounds = element.getBoundingClientRect();
  drag.value = { layer, x: (event.clientX - bounds.left) / bounds.width, y: (event.clientY - bounds.top) / bounds.height, box: [...boxes.value[layer]] as CoverRect };
  (event.currentTarget as HTMLElement).setPointerCapture(event.pointerId);
  event.preventDefault();
}
function pointerMove(event: PointerEvent) {
  if (!drag.value || !artwork.value) return;
  const bounds = artwork.value.getBoundingClientRect();
  const dx = (event.clientX - bounds.left) / bounds.width - drag.value.x;
  const dy = (event.clientY - bounds.top) / bounds.height - drag.value.y;
  const [x,y,w,h] = drag.value.box;
  updateBox(drag.value.layer, [x + dx, y + dy, w, h]);
}
function pointerEnd() { drag.value = undefined; }
function moveActive(event: KeyboardEvent) {
  const shifts: Record<string, [number, number]> = { ArrowLeft: [-1,0], ArrowRight: [1,0], ArrowUp: [0,-1], ArrowDown: [0,1] };
  const shift = shifts[event.key];
  if (!shift) return;
  event.preventDefault();
  const [x,y,w,h] = currentBox.value;
  const step = event.shiftKey ? .05 : .01;
  updateBox(activeLayer.value, [x + shift[0]*step, y + shift[1]*step, w, h]);
}
function saveTemplate() {
  const name = customName.value.trim().slice(0, 60);
  if (!name || personalTemplates.value.length >= 30) return;
  const next = [...personalTemplates.value, { id: crypto.randomUUID(), name, design: structuredClone(design.value) }];
  try { localStorage.setItem(localKey, JSON.stringify(next)); personalTemplates.value = next; }
  catch { error.value = 'Custom template could not be saved in this browser.'; }
}
function useTemplate(item: LocalTemplate) {
  undo.value = { ...design.value };
  design.value = structuredClone(item.design);
}
function deleteTemplate(id: string) {
  const next = personalTemplates.value.filter(item => item.id !== id);
  try { localStorage.setItem(localKey, JSON.stringify(next)); personalTemplates.value = next; }
  catch { error.value = 'Could not remove the template.'; }
}
const layers: Pick<CoverDraft, 'photo' | 'logo'> = {};
const restoreFailed = ref(false);
const undo = shallowRef<typeof design.value>();
const photo = shallowRef<HTMLImageElement>();
const logo = shallowRef<HTMLImageElement>();
const proof = ref<HTMLCanvasElement>();
const thumbnail = ref<HTMLCanvasElement>();
const report = ref({ fits: true, lowResolution: false });
const error = ref('');
const exporting = ref(false);
const loading = ref(false);
const ai = ref<AiOptions>();
const aiError = ref('');
const prompt = ref('');
const consent = ref(false);
const aiBusy = ref(false);
const job = ref<string>();
const candidate = ref('');
const aiStatus = ref('');
const canExport = computed(() => !props.disabled && !restoreFailed.value && !loading.value && !exporting.value && report.value.fits && (design.value.showType || photo.value || logo.value));
let alive = true;
onBeforeUnmount(() => { alive = false; });

function choose(id: Preset) {
  undo.value = { ...design.value };
  design.value = preset(id);
  editing.value = false;
}
function suggestDirection() {
  const selection = selectedTemplate.value;
  const subject = story.value.trim() || `an original visual interpretation of ${props.title}`;
  prompt.value = `${selection?.genre ?? (genre.value === 'All' ? 'Contemporary' : genre.value)} album artwork. ${selection?.direction ?? 'Editorial'} art direction. ${subject}. Mood: ${mood.value.trim() || 'expressive'}. Palette: ${paletteNote.value}. Rich visual hierarchy, distinctive artistic composition, print-quality textures, square composition, intentional negative space for title overlay. No text, letters, logos, watermarks or artist likenesses.`.slice(0, 1900);
  consent.value = false;
}
function restore() {
  if (undo.value) design.value = undo.value;
  undo.value = undefined;
}
function render(canvas: HTMLCanvasElement) {
  const ctx = canvas.getContext('2d');
  if (!ctx) throw new Error('Canvas is unavailable.');
  return draw(ctx, design.value, props.title, props.artist, photo.value, logo.value);
}
watchEffect(() => {
  if (!proof.value || !thumbnail.value) return;
  report.value = render(proof.value);
  render(thumbnail.value);
}, { flush: 'post' });

async function localImage(event: Event, layer: 'photo' | 'logo') {
  const input = event.target as HTMLInputElement;
  const file = input.files?.[0];
  input.value = '';
  if (!file || loading.value) return;
  error.value = '';
  if (!['image/png','image/jpeg'].includes(file.type) || file.size > 10 * 1024 * 1024) {
    error.value = 'Choose a JPG or PNG up to 10 MB.';
    return;
  }
  loading.value = true;
  try { await installLayer(file, layer); }
  catch { error.value = 'Could not read the layer. The current design is unchanged.'; }
  finally { loading.value = false; }
}

async function installLayer(blob: Blob, layer: 'photo' | 'logo') {
  if (!['image/png','image/jpeg','image/webp'].includes(blob.type) || blob.size > 10 * 1024 * 1024) throw new Error('Invalid layer.');
  const url = URL.createObjectURL(blob);
  try {
    const image = new Image();
    image.src = url;
    await image.decode();
    if (Math.max(image.naturalWidth,image.naturalHeight) > 6000) throw new Error('Image dimensions exceed 6000 px.');
    if (!alive) return;
    layers[layer] = blob;
    (layer === 'photo' ? photo : logo).value = image;
  } finally { URL.revokeObjectURL(url); }
}

function removeLayer(layer: 'photo' | 'logo') {
  delete layers[layer];
  (layer === 'photo' ? photo : logo).value = undefined;
}

async function downloadLayer(url: string, layer: 'photo' | 'logo') {
  const response = await fetch(url, { credentials: 'same-origin', redirect: 'error', cache: 'no-store', referrerPolicy: 'no-referrer', signal: AbortSignal.timeout(15000) });
  if (!response.ok) throw new Error('Layer unavailable.');
  if (Number(response.headers.get('Content-Length')) > 10 * 1024 * 1024) throw new Error('Layer exceeds 10 MB.');
  await installLayer(await response.blob(), layer);
}

async function restoreLayers() {
  if (!props.saved || loading.value) return;
  loading.value = true;
  restoreFailed.value = false;
  try {
    for (const layer of ['photo', 'logo'] as const) {
      if (props.saved[`has_${layer}`]) await downloadLayer(`${props.endpoint}/cover/layers/${layer}`, layer);
    }
  } catch { restoreFailed.value = true; }
  finally { loading.value = false; }
}

async function useCandidate() {
  if (loading.value || !job.value) return;
  loading.value = true;
  error.value = '';
  try { await downloadLayer(`${props.endpoint}/ai/cover-draft/${job.value}/image`, 'photo'); }
  catch { error.value = 'Could not load the fal image. The current design is unchanged.'; }
  finally { loading.value = false; }
}

async function exportPng(save: boolean) {
  if (!canExport.value) return;
  exporting.value = true;
  error.value = '';
  try {
    await document.fonts.ready;
    if (!alive) return;
    const canvas = document.createElement('canvas');
    canvas.width = canvas.height = outputSize;
    if (!render(canvas).fits) throw new Error('The title does not fit. Choose another typography option.');
    const blob = await new Promise<Blob | null>(resolve => canvas.toBlob(resolve, 'image/png'));
    if (!blob) throw new Error('PNG export failed.');
    if (!alive) return;
    if (save) emit('save', blob, { layout: { ...design.value, version: 1 }, ...layers });
    else {
      const url = URL.createObjectURL(blob);
      const a = document.createElement('a');
      a.href = url; a.download = 'sleeve-cover.png'; a.click();
      setTimeout(() => URL.revokeObjectURL(url), 30000);
    }
  } catch (e) { error.value = e instanceof Error ? e.message : 'PNG export failed.'; }
  finally { exporting.value = false; }
}

async function options() {
  aiError.value = '';
  try {
    ai.value = await request<AiOptions>(`${props.endpoint}/ai`);
    job.value = ai.value.coverId;
  } catch { aiError.value = 'AI settings unavailable. Local editing still works.'; }
}
onMounted(() => {
  try {
    const stored: unknown = JSON.parse(localStorage.getItem(localKey) ?? '[]');
    if (Array.isArray(stored)) personalTemplates.value = stored.filter((item): item is LocalTemplate =>
      !!item && typeof item.id === 'string' && typeof item.name === 'string' && typeof item.design?.grid === 'string',
    ).slice(0, 30);
  } catch { /* Local templates are optional. */ }
  void options(); void restoreLayers();
});
async function callAi() {
  if (aiBusy.value || ai.value?.mode !== 'live' || !ai.value.actions['cover-draft'] || !consent.value) return;
  if (!job.value && !prompt.value.trim()) return;
  const checking = !!job.value;
  aiBusy.value = true;
  consent.value = false;
  aiError.value = '';
  try {
    const response = await request<AiResult>(`${props.endpoint}/ai/cover-draft${checking ? `/${job.value}` : ''}`, 'POST',
      checking ? {consent:true} : {consent:true, prompt: `${prompt.value.trim()}\nSquare album illustration. No text, typography or logo.`});
    if (response.requestId) job.value = response.requestId;
    aiStatus.value = ({ IN_QUEUE: 'Queued', IN_PROGRESS: 'Generating', FAILED: 'Generation failed', COMPLETED: 'Candidate ready' })[response.status];
    if (response.url) candidate.value = response.url;
  } catch { aiError.value = checking ? 'Could not check the job. Try again or start a new draft.' : 'Submission not confirmed. Check fal history before retrying to avoid duplicate charges.'; }
  finally { aiBusy.value = false; }
}
</script>

<template>
  <section class="studio" aria-label="Make it with Sleeve">
    <div class="proofs">
      <div ref="artwork" class="artwork" :class="{ 'editing-art': editing }">
        <canvas ref="proof" width="480" height="480" aria-label="Square cover proof" role="img" />
        <div v-if="editing && !disabled" class="art-overlays" aria-label="Move elements on the cover">
          <button v-for="layer in (['image','title','artist'] as const)" :key="layer" type="button"
            class="art-layer" :class="{ active: activeLayer === layer }" :aria-label="`Move ${layer} layer. Use arrow keys for precise placement.`"
            :style="{ left: `${boxes[layer][0]*100}%`, top: `${boxes[layer][1]*100}%`, width: `${boxes[layer][2]*100}%`, height: `${boxes[layer][3]*100}%` }"
            @pointerdown="pointerDown($event, layer)" @pointermove="pointerMove" @pointerup="pointerEnd" @pointercancel="pointerEnd"
            @keydown="activeLayer = layer; moveActive($event)"><span>{{ layer }}</span></button>
        </div>
      </div>
      <div class="proof-side"><span class="proof-label">LIVE COVER</span><canvas ref="thumbnail" width="64" height="64" aria-label="64 pixel thumbnail" role="img" /><small>64 px check</small>
        <button type="button" class="edit-toggle" :aria-pressed="editing" @click="editing = !editing">{{ editing ? 'Finish placement' : 'Move on canvas' }}</button>
      </div>
    </div>
    <p v-if="restoreFailed" role="alert">Could not reopen the saved layers. <button type="button" @click="restoreLayers">Retry</button></p>
    <fieldset :disabled="disabled || exporting || loading || restoreFailed">
      <legend>Art direction · 100 genre templates</legend>
      <p class="studio-intro">Choose a visual direction, refine the cover, then export a 1600 × 1600 PNG. All templates render locally.</p>
      <div class="template-toolbar">
        <label>Genre <select v-model="genre"><option value="All">All genres · 100</option><option v-for="item in genres" :key="item">{{ item }}</option></select></label>
        <label>Find a direction <input v-model="search" type="search" placeholder="Neon, analog, minimal…" /></label>
      </div>
      <div class="template-gallery" aria-label="Cover template gallery">
        <button v-for="item in visibleTemplates" :key="item.id" type="button" class="template-card" :aria-pressed="design.grid === item.id" @click="choose(item.id)">
          <span class="template-art" :style="{ background: item.background, color: item.ink }"><span class="template-mark">{{ item.direction }}</span><span class="template-mini" :style="{ fontFamily: coverFonts[item.font].css, left: `${item.titleBox[0]*100}%`, top: `${item.titleBox[1]*100}%`, width: `${item.titleBox[2]*100}%` }">{{ title }}</span></span>
          <span class="template-label">{{ item.direction }} <small>{{ item.genre }}</small></span>
        </button>
        <p v-if="!visibleTemplates.length">No matching directions. Try another search.</p>
      </div>
      <div class="actions legacy">
        <span>Classic:</span><button v-for="(name, key) in names" :key="key" type="button" :aria-pressed="design.grid === key" @click="choose(key)">{{ name }}</button>
        <button type="button" title="Undo preset change" aria-label="Undo preset change" :disabled="!undo" @click="restore"><Undo2 :size="16" /></button>
      </div>
      <p class="selection" aria-live="polite">Selected: <strong>{{ selectedTemplate?.name ?? names[design.grid] ?? 'Custom cover' }}</strong></p>
      <section class="design-inspector" aria-label="Custom layout editor">
        <div class="inspector-heading"><strong>Custom studio</strong><small>Choose fonts, drag layers, or adjust exact positions.</small></div>
        <div class="inspector-fields">
          <label>Typeface <select v-model="design.fontId"><option :value="undefined">Preset default</option><option v-for="(font, id) in coverFonts" :key="id" :value="id">{{ font.label }}</option></select></label>
          <label>Text alignment <select v-model="design.textAlign"><option value="left">Left</option><option value="center">Center</option><option value="right">Right</option></select></label>
          <label>Title scale <input type="range" min="0.5" max="2" step="0.05" :value="design.titleScale ?? 1" @input="design.titleScale = Number(($event.target as HTMLInputElement).value)" />{{ Math.round((design.titleScale ?? 1)*100) }}%</label>
          <label>Active layer <select v-model="activeLayer"><option value="title">Title</option><option value="artist">Artist</option><option value="image">Photo / artwork</option></select></label>
        </div>
        <div class="coordinate-grid">
          <label v-for="(field, index) in ['X','Y','Width','Height']" :key="field">{{ field }} %
            <input type="number" min="0" max="100" step="1" :value="Math.round(currentBox[index]*100)" @change="updateCoordinate(index, Number(($event.target as HTMLInputElement).value))" />
          </label>
        </div>
        <p class="helper">Enable “Move on canvas” and drag Title, Artist or Photo. Arrow keys move by 1%; Shift + arrow by 5%. Coordinates and dimensions stay within the square cover.</p>
        <div class="template-saver"><label>Save as reusable browser template<input v-model="customName" maxlength="60" placeholder="My cover style" /></label><button type="button" :disabled="!customName.trim() || personalTemplates.length >= 30" @click="saveTemplate">Save template</button></div>
        <div v-if="personalTemplates.length" class="my-templates"><strong>My templates ({{ personalTemplates.length }}/30)</strong><div v-for="item in personalTemplates" :key="item.id" class="saved-template"><button type="button" @click="useTemplate(item)">{{ item.name }}</button><button type="button" :aria-label="`Delete ${item.name}`" @click="deleteTemplate(item.id)">×</button></div></div>
      </section>
      <div class="controls">
        <label>Typography <select v-model="design.typography"><option v-for="(name, key) in names" :key="key" :value="key">{{ name }}</option><option v-for="item in templateCatalog" :key="item.id" :value="item.id">{{ item.name }}</option></select></label>
        <label><input type="checkbox" v-model="design.showType" /> Title and artist</label>
        <label>Background <input type="color" v-model="design.background" /></label>
        <label>Ink <input type="color" v-model="design.ink" /></label>
        <label>Grain <input type="range" min="0" max="70" v-model.number="design.grain" /></label>
        <label>Photo / illustration <input type="file" accept="image/jpeg,image/png" :disabled="loading" @change="localImage($event, 'photo')" /></label>
        <label>Logo layer (locked placement) <input type="file" accept="image/jpeg,image/png" :disabled="loading" @change="localImage($event, 'logo')" /></label>
        <label v-if="photo">Horizontal crop <input type="range" min="0" max="1" step=".01" v-model.number="design.focalX" /></label>
        <label v-if="photo">Vertical crop <input type="range" min="0" max="1" step=".01" v-model.number="design.focalY" /></label>
      </div>
      <div class="actions">
        <button v-if="photo" type="button" :disabled="loading" @click="removeLayer('photo')">Remove image</button>
        <button v-if="logo" type="button" :disabled="loading" @click="removeLayer('logo')">Remove logo</button>
      </div>
      <details open class="ai-director">
        <summary><Sparkles :size="16" /> AI art director · template interaction</summary>
        <p>Describe the release. Sleeve combines your template, mood and palette into a detailed brief locally. Review and edit the result before requesting a background from fal.</p>
        <div class="ai-fields">
          <label>Artistic concept <textarea v-model="story" maxlength="600" rows="2" placeholder="Night drive through an imaginary city…" /></label>
          <label>Mood / texture <input v-model="mood" maxlength="160" placeholder="Ethereal, dreamy, film grain…" /></label>
        </div>
        <div class="actions"><button type="button" @click="suggestDirection"><Sparkles :size="16" /> Build AI brief from template</button></div>
        <label>Editable creative brief <textarea v-model="prompt" maxlength="1900" rows="4" @input="consent = false" /></label>
        <p v-if="aiError" role="alert">{{ aiError }}</p>
        <p v-if="ai?.mode === 'mock'">Offline mode: template and AI brief preparation are available; no image is generated or sent.</p>
        <p v-else-if="ai && !ai.actions['cover-draft']">fal is not enabled on this server.</p>
        <template v-else-if="ai">
          <label v-if="!candidate"><input type="checkbox" v-model="consent" :disabled="aiBusy" /> {{ job ? 'I agree to check this request with fal.' : 'I have the rights to this brief and agree to send its text to fal. Charges may apply.' }}</label>
          <div class="actions">
            <button v-if="!candidate" type="button" :disabled="!consent || aiBusy || (!job && !prompt.trim())" @click="callAi">{{ aiBusy ? 'Working…' : job ? 'Check result' : 'Generate background' }}</button>
            <button v-if="job" type="button" :disabled="aiBusy" @click="job = undefined; candidate = ''; aiStatus = ''; consent = false">New request</button>
          </div>
          <p v-if="aiStatus" role="status">{{ aiStatus }}</p>
          <template v-if="candidate">
            <img class="candidate" :src="candidate" alt="fal candidate background" referrerpolicy="no-referrer" />
            <button type="button" :disabled="loading" @click="useCandidate">Use background</button>
          </template>
        </template>
        <button v-else-if="aiError" type="button" @click="options">Retry AI settings</button>
      </details>
      <p v-if="!report.fits" role="alert">Title overflows. Choose a different typography option.</p>
      <p v-if="report.lowResolution" role="status">The source image is smaller than its placement on the export.</p>
      <p v-if="error" role="alert">{{ error }}</p>
      <div class="actions">
        <button type="button" :disabled="!canExport" @click="exportPng(false)"><Download :size="16" /> Download PNG</button>
        <button type="button" :disabled="!canExport" @click="exportPng(true)"><Save :size="16" /> Save as album cover</button>
      </div>
    </fieldset>

  </section>
</template>

<style scoped>
.studio, fieldset { display:grid; gap:12px; min-width:0; }
.proofs { display:flex; gap:14px; align-items:start; }
.artwork { position:relative; flex:1; min-width:0; max-width:480px; aspect-ratio:1; box-shadow:0 12px 35px #0e162a30; border-radius:4px; overflow:hidden; }
.artwork canvas { width:100%; height:100%; display:block; }
.proof-side { display:grid; justify-items:start; align-content:start; gap:9px; max-width:115px; }
.proof-side canvas { width:64px; height:64px; }
.proof-label { letter-spacing:.1em; font-size:.65rem; font-weight:800; }
.edit-toggle { font-size:.72rem; }
.art-overlays { position:absolute; inset:0; pointer-events:none; }
.art-layer { position:absolute; display:block; padding:0; background:#fff1; border:1px dashed #fff8; border-radius:0; color:white; text-align:left; pointer-events:auto; touch-action:none; cursor:move; }
.art-layer:hover,.art-layer.active { background:#60a5fa18; border:2px solid #60a5fa; color:white; }
.art-layer span { position:absolute; top:0; left:0; background:#10243de8; color:white; font-size:10px; padding:2px 4px; text-transform:uppercase; }
.actions { display:flex; flex-wrap:wrap; gap:6px; }
.controls { display:grid; grid-template-columns:repeat(auto-fit,minmax(min(100%, 136px),1fr)); gap:8px; }
label { display:block; font-size:.85rem; }
select, input:not([type=checkbox]), textarea { display:block; width:100%; min-width:0; }
input[type=file] { font-size:.75rem; }
input[type=color] { max-width:60px; }
button { display:inline-flex; align-items:center; gap:5px; border:1px solid #c6c5be; border-radius:6px; padding:6px 9px; }
button[aria-pressed=true] { background:#242822; color:white; }
button:disabled { opacity:.45; }
summary { cursor:pointer; }
summary svg { display:inline-block; vertical-align:middle; }
.candidate { width:120px; display:block; margin-block:6px; }
.studio-intro { margin:0; color:#67685f; font-size:.86rem; }
.template-toolbar { display:grid; grid-template-columns: minmax(0, 1fr) minmax(0, 1.4fr); gap:10px; }
.template-gallery { display:grid; grid-template-columns:repeat(auto-fill,minmax(104px,1fr)); gap:10px; max-height:380px; overflow:auto; padding:4px; background:#f4f2ee; border-radius:12px; }
.template-card { flex-direction:column; text-align:left; padding:5px; background:#fff; border:2px solid transparent; border-radius:10px; min-width:0; }
.template-card[aria-pressed=true] { border-color:#3a6853; background:#e5f1e7; color:#182f22; }
.template-art { width:100%; aspect-ratio:1; display:flex; flex-direction:column; justify-content:space-between; padding:12px 9px; overflow:hidden; border-radius:6px; }
.template-art { position:relative; }
.template-mark { font-size:.62rem; text-transform:uppercase; letter-spacing:.14em; opacity:.72; }
.template-mini { position:absolute; font-size:clamp(.65rem,1.3vw,1.05rem); font-weight:800; overflow-wrap:anywhere; line-height:1.04; max-height:50%; overflow:hidden; }
.template-label { display:flex; flex-direction:column; width:100%; font-size:.78rem; font-weight:700; padding:4px; }
.template-label small { font-size:.68rem; font-weight:400; opacity:.72; }
.legacy { align-items:center; }
.selection { margin:0; font-size:.84rem; }
.ai-director { border:1px solid #abc8bd; border-radius:12px; padding:14px; background:#f2f8f5; }
.ai-director p { font-size:.82rem; }
.ai-fields { display:grid; grid-template-columns:repeat(auto-fit,minmax(170px,1fr)); gap:10px; margin-block:10px; }
.design-inspector { display:grid; gap:12px; padding:15px; border:1px solid var(--border,#d4d7d9); background:var(--card,#fff); color:var(--foreground,#182027); border-radius:12px; }
.inspector-heading { display:grid; gap:4px; }.inspector-heading strong { font-size:1.04rem; }.inspector-heading small { opacity:.75; }
.inspector-fields { display:grid; grid-template-columns:repeat(2,minmax(0,1fr)); gap:10px; }
.coordinate-grid { display:grid; grid-template-columns:repeat(4,minmax(0,1fr)); gap:8px; }
.coordinate-grid input { padding:7px; }
.helper { font-size:.75rem; margin:0; }
.template-saver { display:flex; flex-wrap:wrap; align-items:end; gap:10px; }.template-saver label { flex:1; min-width:140px; }
.my-templates { display:grid; gap:6px; }.saved-template { display:flex; gap:5px; }.saved-template button:first-child { flex:1; justify-content:start; }
:global([data-theme="dark"]) .studio { color:var(--foreground); }
:global([data-theme="dark"]) .studio-intro,:global([data-theme="dark"]) .helper { color:var(--muted-foreground); }
:global([data-theme="dark"]) .template-gallery { background:#111c2c; }
:global([data-theme="dark"]) .template-card { background:#202f43; color:#e7f1fd; }
:global([data-theme="dark"]) .template-card[aria-pressed=true] { border-color:#9bd3f4; background:#2c4a60; }
:global([data-theme="dark"]) .ai-director { background:#172e32; border-color:#3d706b; }
:global([data-theme="dark"]) .studio button:not(.template-card):not(.art-layer) { background:var(--card); color:var(--foreground); border-color:var(--border); }
:global([data-theme="dark"]) .studio button[aria-pressed=true] { background:#24577b; color:#fff; }
:global([data-theme="dark"]) .studio :is(select,input:not([type=checkbox]),textarea) { background:var(--muted); color:var(--foreground); border:1px solid var(--border); border-radius:6px; }
@media (max-width:520px) { .template-toolbar { grid-template-columns:1fr; } .template-gallery { grid-template-columns:repeat(3,minmax(0,1fr)); } }
@media (max-width:450px) { .proofs { flex-direction:column; }.proof-side { display:flex; align-items:center; max-width:none; }.inspector-fields { grid-template-columns:1fr; } }
</style>
