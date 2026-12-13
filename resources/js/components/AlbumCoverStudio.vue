<script setup lang="ts">
import { watch, computed, onMounted, onBeforeUnmount, ref, shallowRef, watchEffect } from 'vue';
import {
  AlignCenter,
  AlignLeft,
  AlignRight,
  Bookmark,
  Check,
  Download,
  Eye,
  EyeOff,
  Grid2X2,
  ImagePlus,
  Layers,
  LayoutGrid,
  Lock,
  Maximize,
  Minus,
  Plus,
  Redo2,
  Save,
  Search,
  SlidersHorizontal,
  Sparkles,
  Trash2,
  Type,
  Undo2,
  X,
} from '@lucide/vue';
import {
  draw,
  fontWeight,
  isCoverPreset,
  outputSize,
  preset,
  genres,
  templateCatalog,
  coverFonts,
  coverBoxes,
  effectColor,
  clampCoverRect,
  type Genre,
  type Preset,
  type CoverDocument,
  type CoverDraft,
  type Design,
  type CoverRect,
} from '@/lib/coverDesign';
import '../../fonts/covers/fonts.css';
import CoverAssistant from './CoverAssistant.vue';
import { decodeLayer, downloadLayer, type CoverImage } from '@/lib/coverImage';
import CoverTile from './CoverTile.vue';

const props = defineProps<{
  endpoint: string;
  title: string;
  artist: string;
  disabled: boolean;
  saved?: CoverDocument | null;
}>();
const emit = defineEmits<{ save: [Blob, CoverDraft]; changed: [boolean] }>();
const names: Record<string, string> = {
  portrait: 'Documentary portrait',
  flyer: 'Photocopied flyer',
  type: 'Typography-led',
  blank: 'Blank canvas',
};
const tabs = {
  Templates: LayoutGrid,
  Create: Sparkles,
  Text: Type,
  Photo: ImagePlus,
  Style: SlidersHorizontal,
  Saved: Bookmark,
};
const tab = ref<keyof typeof tabs>('Templates');
const zoom = ref(100);
const showGrid = ref(false);
const expanded = ref(false);
const fontsReady = ref(false);
const genre = ref<Genre | 'All'>('All');
const search = ref('');
const featured = ['6-0', '8-0', '10-7', '2-1', '5-2', '0-5', '1-4', '7-6', '4-8', '3-9', '9-3'];
const rank = (id: string) => (featured.includes(id) ? featured.indexOf(id) : featured.length);
const shelf = [...templateCatalog].sort((a, b) => rank(a.id) - rank(b.id));
const visibleTemplates = computed(() =>
  shelf.filter(
    (item) =>
      (genre.value === 'All' || item.genre === genre.value) &&
      (item.name + ' ' + coverFonts[item.font].label).toLowerCase().includes(search.value.trim().toLowerCase()),
  ),
);
const drawer = ref<HTMLDivElement>();
watch(tab, () => {
  if (drawer.value) drawer.value.scrollTop = 0;
});
const selectedTemplate = computed(() => templateCatalog.find((item) => item.id === design.value.grid));
const design = ref<Design>(props.saved ? { ...props.saved.layout } : preset('6-0'));
type LayerName = 'title' | 'artist' | 'image';
type LocalTemplate = { id: string; name: string; design: Design };
const localKey = 'sleeve:cover-templates:v1';
const personalTemplates = ref<LocalTemplate[]>([]);
const customName = ref('My cover');
const activeLayer = ref<LayerName>('title');
const textLayer = computed(() => (activeLayer.value === 'artist' ? 'artist' : 'title'));
const fontQuery = ref('');
const fontList = computed(() =>
  (Object.keys(coverFonts) as Array<keyof typeof coverFonts>).filter((key) =>
    coverFonts[key].label.toLowerCase().includes(fontQuery.value.trim().toLowerCase()),
  ),
);
const fontKey = computed(() => (textLayer.value === 'artist' ? 'artistFont' : 'fontId'));
const trackingKey = computed(() => (textLayer.value === 'artist' ? 'artistTracking' : 'titleTracking'));
const upperKey = computed(() => (textLayer.value === 'artist' ? 'artistUpper' : 'titleUpper'));
const effectColorKey = computed(() => (textLayer.value === 'artist' ? 'artistEffectColor' : 'titleEffectColor'));
const effectKey = computed(() => (textLayer.value === 'artist' ? 'artistEffect' : 'titleEffect'));
const fontSample = computed(() => {
  const sample =
    textLayer.value === 'title' ? design.value.titleText || props.title : design.value.artistText || props.artist;
  return design.value[upperKey.value] ? sample.toUpperCase() : sample;
});
const showSelection = ref(false);
const layerNames = ['image', 'title', 'artist'] as const;
const layerVisible = (name: LayerName) =>
  name === 'image' || (design.value.showType && !(name === 'title' ? design.value.hideTitle : design.value.hideArtist));
function selectLayer(name: LayerName) {
  activeLayer.value = name;
  showSelection.value = true;
  tab.value = name === 'image' ? 'Photo' : 'Text';
}
function toggleLayer(name: 'artist' | 'title') {
  const d = design.value;
  if (!d.showType) {
    d.showType = true;
    d.hideTitle = d.hideArtist = true;
  }
  if (name === 'title') d.hideTitle = !d.hideTitle;
  else d.hideArtist = !d.hideArtist;
}
const boxes = computed(() => coverBoxes(design.value));
function frameStyle(layer: LayerName) {
  const [x, y, w, h] = boxes.value[layer];
  return { left: x * 100 + '%', top: y * 100 + '%', width: w * 100 + '%', height: h * 100 + '%' };
}
const generation = ref('');
const hasPreview = ref(false);
function updateGeneration(value: string) {
  if (value && !generation.value && tab.value === 'Create' && window.matchMedia('(max-width: 730px)').matches) {
    artwork.value?.scrollIntoView({
      block: 'center',
      behavior: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'instant' : 'smooth',
    });
  }
  generation.value = value;
}
const currentBox = computed(() => boxes.value[activeLayer.value]);
const drag = ref<{ layer: LayerName; x: number; y: number; box: CoverRect; resize: boolean }>();
const artwork = ref<HTMLDivElement>();

function updateBox(layer: LayerName, rect: CoverRect) {
  design.value = {
    ...design.value,
    [`${layer}Box`]: clampCoverRect(rect),
    titleOffset: layer === 'title' ? 0 : design.value.titleOffset,
  };
}
function updateCoordinate(index: number, value: number) {
  const next = [...currentBox.value] as CoverRect;
  next[index] = Number.isFinite(value) ? value / 100 : next[index];
  updateBox(activeLayer.value, next);
}
function switchTab(name: keyof typeof tabs) {
  tab.value = name;
  if (name === 'Text') selectLayer(textLayer.value);
  else if (name === 'Photo') selectLayer('image');
  else showSelection.value = false;
}
function pointerDown(event: PointerEvent, layer: LayerName) {
  if (blocked.value || !event.isPrimary || event.button !== 0) return;
  selectLayer(layer);
  const element = artwork.value;
  if (!element) return;
  const bounds = element.getBoundingClientRect();
  drag.value = {
    resize: (event.target as HTMLElement).classList.contains('resize'),
    layer,
    x: (event.clientX - bounds.left) / bounds.width,
    y: (event.clientY - bounds.top) / bounds.height,
    box: [...boxes.value[layer]] as CoverRect,
  };
  (event.currentTarget as HTMLElement).setPointerCapture(event.pointerId);
  (event.currentTarget as HTMLElement).focus({ preventScroll: true });
  event.preventDefault();
}
function pointerMove(event: PointerEvent) {
  if (!drag.value || !artwork.value) return;
  const bounds = artwork.value.getBoundingClientRect();
  const dx = (event.clientX - bounds.left) / bounds.width - drag.value.x;
  const dy = (event.clientY - bounds.top) / bounds.height - drag.value.y;
  const [x, y, w, h] = drag.value.box;
  if (drag.value.resize) updateBox(drag.value.layer, [x, y, Math.min(w + dx, 1 - x), Math.min(h + dy, 1 - y)]);
  else updateBox(drag.value.layer, [x + dx, y + dy, w, h]);
}
function pointerEnd() {
  drag.value = undefined;
  commit();
}
function moveActive(event: KeyboardEvent) {
  const shifts: Record<string, [number, number]> = {
    ArrowLeft: [-1, 0],
    ArrowRight: [1, 0],
    ArrowUp: [0, -1],
    ArrowDown: [0, 1],
  };
  const shift = shifts[event.key];
  if (!shift) return;
  event.preventDefault();
  const [x, y, w, h] = currentBox.value;
  const step = event.shiftKey ? 0.05 : 0.01;
  updateBox(activeLayer.value, [x + shift[0] * step, y + shift[1] * step, w, h]);
}
function saveTemplate() {
  const name = customName.value.trim().slice(0, 60);
  if (!name || personalTemplates.value.length >= 30) return;
  const { titleText, artistText, ...layout } = snapshot().design;
  const next = [...personalTemplates.value, { id: crypto.randomUUID(), name, design: layout }];
  try {
    localStorage.setItem(localKey, JSON.stringify(next));
    personalTemplates.value = next;
  } catch {
    error.value = 'Custom template could not be saved in this browser.';
  }
}
function useTemplate(item: LocalTemplate) {
  design.value = JSON.parse(JSON.stringify(item.design));
  showSelection.value = false;
}
function deleteTemplate(id: string) {
  const next = personalTemplates.value.filter((item) => item.id !== id);
  try {
    localStorage.setItem(localKey, JSON.stringify(next));
    personalTemplates.value = next;
  } catch {
    error.value = 'Could not remove the template.';
  }
}
const layers: Pick<CoverDraft, 'photo' | 'logo'> = {};
const restoreFailed = ref(false);

const photo = shallowRef<HTMLImageElement>();
const logo = shallowRef<HTMLImageElement>();
const proof = ref<HTMLCanvasElement>();
const thumbnail = ref<HTMLCanvasElement>();
const report = ref({ fits: true, lowResolution: false });
const error = ref('');
const exporting = ref(false);
const loading = ref(false);
const blocked = computed(() => props.disabled || loading.value || exporting.value || restoreFailed.value);
const canExport = computed(
  () =>
    !blocked.value &&
    !generation.value &&
    fontsReady.value &&
    report.value.fits &&
    (layerVisible('title') || layerVisible('artist') || design.value.illustration || photo.value || logo.value),
);
let alive = true;
onBeforeUnmount(() => {
  alive = false;
  document.body.classList.remove('in-cover-studio');
});

function expand(value: boolean) {
  expanded.value = value;
  document.body.classList.toggle('in-cover-studio', value);
}

function snapshot() {
  return {
    design: JSON.parse(JSON.stringify(design.value)) as Design,
    photo: photo.value,
    logo: logo.value,
    files: { ...layers },
  };
}
type Snapshot = ReturnType<typeof snapshot>;
const past = shallowRef<Snapshot[]>([]);
const future = shallowRef<Snapshot[]>([]);
let previous = snapshot();
let initial = previous;
function commit() {
  if (drag.value || !alive) return;
  const current = snapshot();
  if (
    current.photo === previous.photo &&
    current.logo === previous.logo &&
    JSON.stringify(current.design) === JSON.stringify(previous.design)
  )
    return;
  past.value = [...past.value.slice(-29), previous];
  previous = current;
  emit('changed', true);
  future.value = [];
}
// Commit continuous controls at change/pointerup, not once per input frame.
let adjusting = false;
watch(
  design,
  () => {
    if (!adjusting) commit();
  },
  { deep: true },
);
function onInput(event: Event) {
  const input = event.target as HTMLInputElement;
  adjusting = input.type === 'range' || input.type === 'color' || input.type === 'text';
}
function onChange() {
  adjusting = false;
  commit();
}
function travel(redo = false) {
  if (blocked.value || drag.value) return;
  commit();
  const [from, to] = redo ? [future, past] : [past, future];
  const target = from.value.at(-1);
  if (!target) return;
  from.value = from.value.slice(0, -1);
  to.value = [...to.value, previous];
  design.value = JSON.parse(JSON.stringify(target.design));
  photo.value = target.photo;
  logo.value = target.logo;
  layers.photo = target.files.photo;
  layers.logo = target.files.logo;
  previous = target;
  emit('changed', target !== initial);
}
function shortcut(e: KeyboardEvent) {
  if (e.key === 'Escape') {
    expand(false);
    showSelection.value = false;
  }
  if (!(e.metaKey || e.ctrlKey) || e.key.toLowerCase() !== 'z' || (e.target as Element).matches('input,textarea'))
    return;
  e.preventDefault();
  travel(e.shiftKey);
}
function choose(id: Preset) {
  design.value = preset(id, design.value);
  showSelection.value = false;
  activeLayer.value = 'title';
}
function render(canvas: HTMLCanvasElement) {
  const ctx = canvas.getContext('2d');
  if (!ctx) throw new Error('Canvas is unavailable.');
  return draw(ctx, design.value, props.title, props.artist, photo.value, logo.value);
}
watchEffect(
  () => {
    if (!proof.value || !thumbnail.value || !fontsReady.value) return;
    report.value = render(proof.value);
    thumbnail.value.getContext('2d')?.drawImage(proof.value, 0, 0, 64, 64);
  },
  { flush: 'post' },
);

async function localImage(event: Event, layer: 'photo' | 'logo') {
  const input = event.target as HTMLInputElement;
  const file = input.files?.[0];
  input.value = '';
  if (!file || loading.value) return;
  error.value = '';
  if (!['image/png', 'image/jpeg'].includes(file.type) || file.size > 10 * 1024 * 1024) {
    error.value = 'Choose a JPG or PNG up to 10 MB.';
    return;
  }
  loading.value = true;
  try {
    installLayer(await decodeLayer(file), layer);
    commit();
  } catch {
    error.value = 'Could not read the layer. The current design is unchanged.';
  } finally {
    loading.value = false;
  }
}

function installLayer(asset: CoverImage, layer: 'photo' | 'logo') {
  if (!alive) return;
  layers[layer] = asset.blob;
  (layer === 'photo' ? photo : logo).value = asset.image;
}

function removeLayer(layer: 'photo' | 'logo') {
  delete layers[layer];
  (layer === 'photo' ? photo : logo).value = undefined;
  commit();
}

async function restoreLayers() {
  if (!props.saved || loading.value) return;
  loading.value = true;
  restoreFailed.value = false;
  try {
    for (const layer of ['photo', 'logo'] as const) {
      if (props.saved[`has_${layer}`])
        installLayer(await downloadLayer(`${props.endpoint}/cover/layers/${layer}`), layer);
    }
    previous = initial = snapshot();
  } catch {
    restoreFailed.value = true;
  } finally {
    loading.value = false;
  }
}

function useCandidate(asset: CoverImage, templateId?: string) {
  if (blocked.value) return;
  installLayer(asset, 'photo');
  if (templateId && isCoverPreset(templateId)) choose(templateId);
  error.value = '';
  commit();
  showSelection.value = false;
}

async function prepareCover() {
  if (!canExport.value) return;
  exporting.value = true;
  error.value = '';
  try {
    await document.fonts.ready;
    if (!alive) return;
    const canvas = document.createElement('canvas');
    canvas.width = canvas.height = outputSize;
    if (!render(canvas).fits) throw new Error('The title does not fit. Choose another typography option.');
    const blob = await new Promise<Blob | null>((resolve) => canvas.toBlob(resolve, 'image/png'));
    if (!blob) throw new Error('PNG export failed.');
    if (!alive) return;
    const draft: CoverDraft = { layout: { ...design.value, version: 1 }, ...layers };
    return { blob, draft };
  } catch (e) {
    error.value = e instanceof Error ? e.message : 'PNG export failed.';
  } finally {
    exporting.value = false;
  }
}

defineExpose({ prepareCover });

async function exportPng(save: boolean) {
  const result = await prepareCover();
  if (!result) return;
  if (save) return emit('save', result.blob, result.draft);
  const url = URL.createObjectURL(result.blob);
  const a = document.createElement('a');
  a.href = url;
  a.download = 'sleeve-cover.png';
  a.click();
  setTimeout(() => URL.revokeObjectURL(url), 30000);
}

onMounted(() => {
  try {
    const stored: unknown = JSON.parse(localStorage.getItem(localKey) ?? '[]');
    if (Array.isArray(stored))
      personalTemplates.value = stored
        .filter(
          (item): item is LocalTemplate =>
            !!item &&
            typeof item.id === 'string' &&
            typeof item.name === 'string' &&
            typeof item.design?.grid === 'string' &&
            isCoverPreset(item.design.grid) &&
            isCoverPreset(item.design.typography) &&
            (!item.design.artistFont || Object.hasOwn(coverFonts, item.design.artistFont)) &&
            ['imageBox', 'titleBox', 'artistBox'].every(
              (key) =>
                item.design[key] === undefined ||
                (Array.isArray(item.design[key]) &&
                  item.design[key].length === 4 &&
                  item.design[key].every(Number.isFinite)),
            ),
        )
        .slice(0, 30);
  } catch {
    /* Local templates are optional. */
  }
  void restoreLayers();
  const text = props.title + props.artist + 'Șț';
  Promise.allSettled(
    Object.entries(coverFonts).map(([id, font]) =>
      document.fonts.load(`${fontWeight(id as keyof typeof coverFonts)} 40px ${font.css}`, text),
    ),
  ).then((results) => {
    fontsReady.value = true;
    if (results.some((result) => result.status === 'rejected'))
      error.value = 'Some typefaces could not load. Check the preview before exporting.';
  });
});
</script>
<template>
  <section class="studio" :class="{ expanded }" aria-label="Cover studio" @keydown="shortcut">
    <div class="topline">
      <strong>Cover studio</strong>
      <span class="divider"></span>
      <button title="Undo" aria-label="Undo" :disabled="blocked || !past.length" @click="travel()"><Undo2 /></button>
      <button title="Redo" aria-label="Redo" :disabled="blocked || !future.length" @click="travel(true)">
        <Redo2 />
      </button>
      <span class="spacer"></span>
      <button
        :title="expanded ? 'Exit full screen' : 'Full screen'"
        :aria-label="expanded ? 'Exit full screen' : 'Full screen'"
        @click="expand(!expanded)"
      >
        <X v-if="expanded" /><Maximize v-else />
      </button>
      <button class="outline" aria-label="Download PNG" :disabled="!canExport" @click="exportPng(false)">
        <Download /><span>PNG</span>
      </button>
      <button class="primary" aria-label="Save as album cover" :disabled="!canExport" @click="exportPng(true)">
        <Save />Save<span>as album cover</span>
      </button>
    </div>
    <div v-if="restoreFailed" role="alert">
      Could not reopen the saved layers. <button @click="restoreLayers">Retry</button>
    </div>
    <div v-if="disabled || loading || exporting" role="status">
      {{ loading ? 'Opening artwork…' : exporting ? 'Rendering PNG…' : 'Finish saving album changes to continue.' }}
    </div>
    <div v-if="error" role="alert">{{ error }}</div>
    <div v-if="!report.fits" role="alert">Title overflows. Increase the title box or shorten the text.</div>
    <fieldset class="workbench" :disabled="blocked" @input="onInput" @change="onChange">
      <nav class="toolrail" aria-label="Cover tools">
        <button v-for="(icon, name) in tabs" :key="name" :aria-pressed="tab === name" @click="switchTab(name)">
          <component :is="icon" />{{ name }}
          <span
            v-if="name === 'Create' && hasPreview && tab !== 'Create'"
            class="preview-dot"
            title="Preview ready"
            aria-hidden="true"
          ></span>
        </button>
      </nav>
      <div ref="drawer" class="drawer">
        <CoverAssistant
          v-show="tab === 'Create'"
          :endpoint="endpoint"
          :design="design"
          :title="title"
          :artist="artist"
          :logo="logo"
          :photo="photo"
          :blocked="blocked || !!drag"
          @progress="updateGeneration"
          @preview="hasPreview = $event"
          @apply="useCandidate"
          @choose="choose"
        />
        <div v-if="tab === 'Templates'" class="fields">
          <div class="line">
            <strong>Templates</strong><small>{{ visibleTemplates.length }} designs</small>
          </div>
          <button class="create" @click="tab = 'Create'"><Sparkles />Create from a prompt</button>
          <label class="search"
            ><Search /><input
              v-model="search"
              aria-label="Search templates"
              type="search"
              placeholder="Search styles or fonts"
          /></label>
          <select v-model="genre" aria-label="Genre">
            <option value="All">All genres</option>
            <option v-for="g in genres" :key="g">{{ g }}</option>
          </select>
          <div class="tiles">
            <button
              v-for="item in visibleTemplates"
              :key="item.id"
              class="tile"
              :aria-label="item.name"
              :aria-pressed="design.grid === item.id"
              @click="choose(item.id)"
            >
              <CoverTile :id="item.id" :title="title" :artist="artist" :fonts-ready="fontsReady" />
              <b>{{ item.genre }}</b><small>{{ item.direction }}</small>
              <Check v-if="design.grid === item.id" />
            </button>
          </div>
          <p v-if="!visibleTemplates.length">No matches. Try another genre or font.</p>
          <strong>Classic layouts</strong>
          <button
            v-for="(name, id) in names"
            :key="id"
            class="outline"
            :aria-pressed="id === design.grid"
            @click="choose(id)"
          >
            {{ name }}
          </button>
        </div>
        <div v-if="tab === 'Text'" class="fields">
          <strong>Typography</strong>
          <div class="segment">
            <button
              v-for="name in ['title', 'artist'] as const"
              :key="name"
              :aria-pressed="textLayer === name"
              @click="selectLayer(name)"
            >
              {{ name }}
            </button>
          </div>
          <button v-if="!layerVisible(textLayer)" class="outline" @click="toggleLayer(textLayer)">
            Show {{ textLayer }}
          </button>
          <label
            >Cover text
            <input v-if="textLayer === 'title'" v-model="design.titleText" maxlength="160" :placeholder="title" />
            <input v-else v-model="design.artistText" maxlength="160" :placeholder="artist" />
          </label>
          <label
            >Typeface
            <select v-model="design[fontKey]">
              <option :value="undefined">Default</option>
              <option v-for="(font, id) in coverFonts" :key="id" :value="id" :style="{ fontFamily: font.css }">
                {{ font.label }}
              </option>
            </select>
          </label>
          <details class="font-browser">
            <summary>Browse {{ Object.keys(coverFonts).length }} typefaces</summary>
            <input v-model="fontQuery" type="search" aria-label="Find a font" placeholder="Find a font" />
            <div class="font-list">
              <button
                v-for="id in fontList"
                :key="id"
                :aria-label="coverFonts[id].label"
                :aria-pressed="design[fontKey] === id"
                @click="design[fontKey] = id"
              >
                <small>{{ coverFonts[id].label }}</small>
                <span :style="{ fontFamily: coverFonts[id].css, fontWeight: fontWeight(id) }">{{ fontSample }}</span>
              </button>
              <small v-if="!fontList.length">No fonts found</small>
            </div>
          </details>
          <div class="line">
            <label class="effect-field"
              >Effect
              <select
                :value="design[effectKey] ?? 'plain'"
                @change="design[effectKey] = ($event.target as HTMLSelectElement).value as Design['titleEffect']"
              >
                <option v-for="effect in ['plain', 'shadow', 'outline', 'glow']" :key="effect" :value="effect">
                  {{ effect[0].toUpperCase() + effect.slice(1) }}
                </option>
              </select>
            </label>
            <input
              v-if="design[effectKey] && design[effectKey] !== 'plain'"
              type="color"
              aria-label="Effect color"
              title="Effect color"
              :value="effectColor(design, textLayer)"
              @input="design[effectColorKey] = ($event.target as HTMLInputElement).value"
            />
            <button
              class="outline"
              aria-label="Uppercase"
              title="Uppercase"
              :aria-pressed="!!design[upperKey]"
              @click="design[upperKey] = !design[upperKey]"
            >
              AA
            </button>
          </div>
          <label
            >Letter spacing · {{ design[trackingKey] ?? 0 }} px
            <input
              type="range"
              min="-4"
              max="24"
              :value="design[trackingKey] ?? 0"
              @input="design[trackingKey] = Number(($event.target as HTMLInputElement).value)"
            />
          </label>
          <label v-if="textLayer === 'title'"
            >Title size · {{ Math.round((design.titleScale ?? 1) * 100) }}%
            <input
              type="range"
              min=".5"
              max="2"
              step=".05"
              :value="design.titleScale ?? 1"
              @input="design.titleScale = Number(($event.target as HTMLInputElement).value)"
            />
          </label>
          <label v-else
            >Artist size · {{ Math.round((design.artistScale ?? 1) * 100) }}%
            <input
              type="range"
              min=".5"
              max="2"
              step=".05"
              :value="design.artistScale ?? 1"
              @input="design.artistScale = Number(($event.target as HTMLInputElement).value)"
            />
          </label>
          <strong>Alignment</strong>
          <div class="segment">
            <button
              v-for="(icon, a) in { left: AlignLeft, center: AlignCenter, right: AlignRight }"
              :key="a"
              :aria-label="'Align ' + a"
              :aria-pressed="(design.textAlign ?? 'left') === a"
              @click="design.textAlign = a"
            >
              <component :is="icon" />
            </button>
          </div>
          <label
            >Type layout
            <select
              v-model="design.typography"
              @change="
                design.titleBox = preset(design.typography).titleBox;
                design.titleOffset = 0;
              "
            >
              <option v-for="(name, id) in names" :key="id" :value="id">{{ name }}</option>
              <option v-for="item in templateCatalog" :key="item.id" :value="item.id">{{ item.name }}</option>
            </select>
          </label>
          <p>Text edits only affect the cover.</p>
        </div>
        <div v-if="tab === 'Photo'" class="fields">
          <strong>Photo</strong>
          <label class="drop"
            ><ImagePlus />{{ photo ? 'Replace image' : 'Upload image'
            }}<input type="file" accept="image/jpeg,image/png" @change="localImage($event, 'photo')"
          /></label>
          <small>JPG or PNG · up to 10 MB</small>
          <button class="outline" @click="updateBox('image', [0, 0, 1, 1])">Fill canvas</button>
          <button class="outline" @click="design.imageBox = preset(design.grid).imageBox">Fit to template</button>
          <template v-if="photo">
            <label
              >Crop zoom · {{ (design.zoom ?? 1).toFixed(2) }}×
              <input
                type="range"
                min="1"
                max="4"
                step=".05"
                :value="design.zoom ?? 1"
                @input="design.zoom = Number(($event.target as HTMLInputElement).value)"
              />
            </label>
            <label
              >Horizontal crop<input type="range" min="0" max="1" step=".01" v-model.number="design.focalX"
            /></label>
            <label>Vertical crop<input type="range" min="0" max="1" step=".01" v-model.number="design.focalY" /></label>
            <label v-for="key in ['brightness', 'contrast', 'saturation'] as const" :key="key"
              >{{ key }} · {{ design[key] ?? 100 }}%
              <input
                type="range"
                min="0"
                max="200"
                :value="design[key] ?? 100"
                @input="design[key] = Number(($event.target as HTMLInputElement).value)"
              />
            </label>
            <button
              class="outline"
              @click="
                Object.assign(design, {
                  brightness: 100,
                  contrast: 100,
                  saturation: 100,
                  zoom: 1,
                  focalX: 0.5,
                  focalY: 0.5,
                })
              "
            >
              Reset photo
            </button>
            <button @click="removeLayer('photo')"><Trash2 />Remove image</button>
          </template>
          <strong>Logo</strong>
          <label class="drop"
            ><Lock />{{ logo ? 'Replace logo' : 'Upload logo'
            }}<input type="file" accept="image/jpeg,image/png" @change="localImage($event, 'logo')"
          /></label>
          <small>Locked at bottom right, above all effects.</small>
          <button v-if="logo" @click="removeLayer('logo')"><Trash2 />Remove logo</button>
        </div>
        <div v-if="tab === 'Style'" class="fields">
          <strong>Color & texture</strong>
          <label v-for="key in ['ink', 'background'] as const" :key="key" class="line"
            >{{ key }}<small>{{ design[key] }}</small
            ><input type="color" v-model="design[key]"
          /></label>
          <button class="outline" @click="[design.background, design.ink] = [design.ink, design.background]">
            Swap colors
          </button>
          <label>Grain · {{ design.grain }}<input type="range" min="0" max="70" v-model.number="design.grain" /></label>
          <label
            >Background tint · {{ design.shade ?? 0 }}%<input
              type="range"
              min="0"
              max="100"
              :value="design.shade ?? 0"
              @input="design.shade = Number(($event.target as HTMLInputElement).value)"
          /></label>
          <button class="outline" @click="choose(design.grid)">Reset to template</button>
        </div>
        <div v-if="tab === 'Saved'" class="fields">
          <strong>My templates · {{ personalTemplates.length }}/30</strong>
          <label>Template name<input v-model="customName" maxlength="60" /></label>
          <button
            class="primary"
            :disabled="!customName.trim() || personalTemplates.length >= 30"
            @click="saveTemplate"
          >
            Save template
          </button>
          <p>
            Styles and positions are shared in this browser profile. Photos, logos and custom text stay out of the
            template.
          </p>
          <div v-for="item in personalTemplates" :key="item.id" class="line">
            <button class="outline" @click="useTemplate(item)">{{ item.name }}</button><button
              :aria-label="'Delete ' + item.name"
              @click="deleteTemplate(item.id)"
            >
              <Trash2 />
            </button>
          </div>
        </div>
      </div>
      <div class="stage">
        <div class="viewport" @pointerdown.self="showSelection = false">
          <div class="artwork" ref="artwork" :class="{ guides: showGrid }" :style="{ '--zoom': zoom / 100 }">
            <canvas ref="proof" :width="outputSize" :height="outputSize" aria-label="Square cover proof" role="img" />
            <Transition name="reveal">
              <div v-if="generation" class="generation" :style="frameStyle('image')" aria-hidden="true">
                <div class="frame-stack">
                  <span><Sparkles /></span>
                </div>
                <b>{{ generation }}</b>
              </div>
            </Transition>
            <template v-for="layer in layerNames" :key="layer">
              <button
                v-if="layerVisible(layer)"
                class="handle"
                :aria-label="'Move ' + layer"
                :class="{ chosen: showSelection && activeLayer === layer }"
                :style="frameStyle(layer)"
                @pointerdown="pointerDown($event, layer)"
                @pointermove="pointerMove"
                @pointerup="pointerEnd"
                @pointercancel="pointerEnd"
                @lostpointercapture="pointerEnd"
                @keydown="
                  activeLayer = layer;
                  showSelection = true;
                  moveActive($event);
                "
              >
                <span v-if="showSelection && activeLayer === layer" class="resize"></span>
              </button>
            </template>
          </div>
        </div>
        <div class="zoom">
          <button aria-label="Show guides" :aria-pressed="showGrid" @click="showGrid = !showGrid"><Grid2X2 /></button>
          <button aria-label="Zoom out" :disabled="zoom <= 50" @click="zoom -= 25"><Minus /></button>
          <button title="Fit to view" @click="zoom = 100">{{ zoom }}%</button>
          <button aria-label="Zoom in" :disabled="zoom >= 250" @click="zoom += 25"><Plus /></button>
        </div>
      </div>
      <aside>
        <div class="line">
          <strong><Layers />Layers</strong><small>1600 × 1600</small>
        </div>
        <div v-if="logo" class="line">
          <button @click="tab = 'Photo'"><Lock />Logo</button><small>Locked</small>
        </div>
        <div
          v-for="layer in ['title', 'artist', 'image'] as const"
          :key="layer"
          class="line layer"
          :class="{ selected: activeLayer === layer }"
        >
          <button @click="selectLayer(layer)"><ImagePlus v-if="layer === 'image'" /><Type v-else />{{ layer }}</button>
          <button
            v-if="layer !== 'image'"
            :aria-label="(layerVisible(layer) ? 'Hide ' : 'Show ') + layer"
            @click="toggleLayer(layer)"
          >
            <Eye v-if="layerVisible(layer)" /><EyeOff v-else />
          </button>
          <small v-else>{{ photo ? 'Photo' : 'Template' }}</small>
        </div>
        <hr />
        <strong>Position & size</strong>
        <div class="coords">
          <label v-for="(field, i) in ['X', 'Y', 'W', 'H']" :key="field"
            >{{ field
            }}<input
              type="number"
              min="0"
              max="100"
              :value="Math.round(currentBox[i] * 100)"
              @change="updateCoordinate(i, Number(($event.target as HTMLInputElement).value))"
            />%</label
          >
        </div>
        <small>Drag to move. Resize from the corner or nudge with arrow keys.</small>
        <hr />
        <div class="line">
          <strong>Palette</strong> <input type="color" v-model="design.background" aria-label="Background" /><input
            type="color"
            v-model="design.ink"
            aria-label="Ink"
          />
        </div>
        <div class="proof">
          <canvas ref="thumbnail" width="64" height="64" aria-label="64 pixel thumbnail" role="img" />
          <div>
            <b>{{ selectedTemplate?.name ?? names[design.grid] }}</b><small>64 px preview</small>
          </div>
        </div>
        <small v-if="report.lowResolution" role="status">Image will be enlarged for export.</small>
      </aside>
    </fieldset>
  </section>
</template>
<style scoped>
.studio {
  --studio-height: clamp(516px, calc(100dvh - 310px), 810px);
  display: flex;
  flex-direction: column;
  min-width: 0;
  color: var(--foreground);
  background: var(--card);
  border: 1px solid var(--border);
  border-radius: 16px;
  overflow: hidden;
  font-size: 13px;
  box-shadow:
    0 6px 25px #0f172a08,
    0 1px 3px #0f172a08;
}
:global(body.in-cover-studio) {
  overflow: hidden;
}
.studio.expanded {
  position: fixed;
  inset: 0;
  z-index: 100;
  border-radius: 0;
  overflow: auto;
  --studio-height: calc(100dvh - 65px);
}
.topline,
.line,
.zoom,
.segment,
strong,
.proof {
  display: flex;
  align-items: center;
  gap: 6px;
}
.topline {
  padding: 11px 16px;
  border-bottom: 1px solid var(--border);
  min-height: 62px;
}
.topline strong {
  font-size: 15px;
  letter-spacing: -0.03em;
}
.spacer,
.line > strong,
.line > button:first-child {
  flex: 1;
}
.divider {
  height: 20px;
  width: 1px;
  background: var(--border);
  margin-inline: 8px;
}
.studio :deep(button),
.drop {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  gap: 6px;
  min-height: 34px;
  padding: 7px 9px;
  border-radius: 8px;
  font-size: 12px;
  font-weight: 700;
  line-height: 1.35;
  transition:
    background 0.15s,
    color 0.15s;
}
.studio :deep(button:disabled) {
  opacity: 0.42;
}
.studio :deep(button:hover:not(:disabled)),
.drop:hover {
  background: var(--muted);
}
.studio :deep(button[aria-pressed='true']:not(.tile)),
.selected {
  background: var(--accent);
  color: var(--accent-foreground);
}
.studio :deep(.primary) {
  background: var(--primary);
  color: var(--primary-foreground);
  padding-inline: 13px;
}
.studio :deep(.primary:hover:not(:disabled)) {
  background: color-mix(in srgb, var(--primary) 88%, var(--card));
}
.studio :deep(.outline) {
  border: 1px solid var(--border);
  overflow-wrap: anywhere;
  min-width: 0;
}
.studio :deep(svg) {
  width: 16px;
  height: 16px;
  stroke-width: 1.8;
}
.studio :deep([role='alert']),
.studio > [role='status'] {
  padding: 8px 14px;
  background: var(--muted);
}
.studio :deep([role='alert']) {
  background: var(--error-bg);
  color: var(--destructive);
}
.workbench {
  display: grid;
  grid-template-columns: 74px clamp(238px, 21vw, 310px) minmax(0, 1fr) clamp(215px, 18vw, 265px);
  height: var(--studio-height);
  min-width: 0;
  flex: none;
  grid-template-rows: minmax(0, 1fr);
}
.toolrail,
.drawer,
aside {
  overflow: auto;
  scrollbar-width: thin;
  padding: 16px;
  min-width: 0;
  scrollbar-color: var(--input) transparent;
}
.toolrail,
.drawer {
  border-right: 1px solid var(--border);
}
.toolrail {
  display: flex;
  flex-direction: column;
  gap: 7px;
  padding: 12px 5px;
}
.toolrail button {
  position: relative;
}
.preview-dot {
  position: absolute;
  top: 5px;
  right: 6px;
  width: 8px;
  height: 8px;
  background: var(--primary);
  border-radius: 50%;
}
.toolrail button {
  flex-direction: column;
  font-size: 10px;
  min-height: 57px;
  padding: 5px 0;
  color: var(--muted-foreground);
}
.toolrail svg {
  width: 20px;
  height: 20px;
}
.fields,
aside {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  align-content: start;
  gap: 13px;
}
.studio :deep(label:not(.drop, .line)),
small {
  font-size: 12px;
  font-weight: 650;
  color: var(--muted-foreground);
}
small {
  font-weight: 550;
  font-size: 11px;
  display: block;
  line-height: 1.55;
}
.fields > label:not(.line, .drop),
.drawer :deep(.assistant label) {
  display: grid;
  gap: 7px;
}
.fields > label:first-letter,
.layer button:first-letter {
  text-transform: uppercase;
}
.drawer :deep(select),
.drawer input:not([type='range'], [type='file'], [type='color']),
.coords label {
  min-width: 0;
  width: 100%;
  border: 1px solid var(--input);
  background: var(--card);
  border-radius: 8px;
  padding: 9px;
  color: var(--foreground);
  font-size: 12px;
  font-weight: 600;
}
.drawer input[type='range'] {
  width: 100%;
  cursor: pointer;
}
.drawer label.search {
  position: relative;
}
.search svg {
  position: absolute;
  left: 10px;
  top: 10px;
}
.drawer .search input[type='search'] {
  padding-left: 32px;
}
button.create {
  background: var(--secondary);
  color: var(--secondary-foreground);
  min-height: 40px;
}
.tiles,
.coords {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 14px 12px;
}
.tiles .tile {
  display: block;
  text-align: left;
  padding: 0;
  position: relative;
}
.tiles .tile:hover:not(:disabled) {
  background: transparent;
}
.tile canvas {
  width: 100%;
  aspect-ratio: 1;
  border-radius: 6px;
  background: var(--muted);
  margin-bottom: 6px;
}
.tile:is(:hover, [aria-pressed='true']) canvas {
  outline: 2px solid var(--ring);
  outline-offset: 2px;
}
.tile svg {
  position: absolute;
  top: 5px;
  right: 5px;
  background: var(--primary);
  color: var(--primary-foreground);
  border-radius: 50%;
  padding: 2px;
  stroke-width: 3;
}
.tile b {
  font-size: 11px;
}
.segment {
  background: var(--muted);
  border-radius: 9px;
  padding: 3px;
  gap: 3px;
}
.segment button {
  flex: 1;
  text-transform: capitalize;
}
.segment button[aria-pressed='true']:not(.tile) {
  background: var(--card);
  color: var(--foreground);
  box-shadow: 0 1px 4px #0001;
}
.drop {
  position: relative;
  cursor: pointer;
  border: 1px dashed var(--input);
  background: var(--muted);
  min-height: 72px;
}
.drop:focus-within {
  outline: 2px solid var(--ring);
}
.drop input {
  position: absolute;
  inset: 0;
  width: 100%;
  height: 100%;
  opacity: 0;
  cursor: pointer;
}
.stage {
  min-width: 0;
  display: grid;
  grid-template-rows: minmax(0, 1fr) auto;
  justify-items: center;
  gap: 10px;
  padding: 14px;
  background:
    radial-gradient(var(--input) 0.8px, transparent 1px) 0 0/17px 17px,
    var(--muted);
}
.viewport {
  display: flex;
  width: 100%;
  height: 100%;
  overflow: auto;
  container-type: size;
}
.artwork {
  flex: none;
  position: relative;
  margin: auto;
  width: calc((min(100cqw, 100cqh) - 36px) * var(--zoom));
  aspect-ratio: 1;
  box-shadow:
    0 14px 24px #08163022,
    0 2px 6px #05102018;
}
.artwork canvas {
  width: 100%;
  display: block;
}
.font-browser summary {
  font-weight: 650;
  font-size: 12px;
  padding: 5px 0;
  cursor: pointer;
}
.font-list {
  max-height: 214px;
  overflow: auto;
  scrollbar-width: thin;
  margin-top: 6px;
}
.font-list button {
  flex-direction: column;
  align-items: flex-start;
  width: 100%;
  gap: 2px;
}
.font-list button span {
  font-size: 22px;
  overflow: hidden;
  max-width: 100%;
  white-space: nowrap;
  text-overflow: ellipsis;
}
.effect-field {
  flex: 1;
  display: grid;
  gap: 7px;
}
.effect-field ~ input,
.effect-field ~ button {
  align-self: flex-end;
  height: 38px;
  min-width: 42px;
}
.generation {
  position: absolute;
  pointer-events: none;
  display: flex;
  flex-direction: column;
  align-items: center;
  justify-content: center;
  gap: 18px;
  overflow: hidden;
  container-type: size;
  isolation: isolate;
  background: linear-gradient(115deg, #0f1226de, #20172dd6 60%, #101423df);
  backdrop-filter: blur(8px);
  color: #fff;
  box-shadow: inset 0 0 0 1px #ffffff38;
}
.generation::before {
  content: '';
  position: absolute;
  inset: -25% 0;
  background: linear-gradient(108deg, transparent 15%, #87b6ff33 40%, #e0c3ff40 50%, #92fff616 64%, transparent 84%);
  animation: sweep 3.2s ease-in-out infinite;
  z-index: -1;
}
.generation b {
  font-size: 12px;
  letter-spacing: 0.015em;
}
.frame-stack {
  position: relative;
  width: min(24cqw, 26cqh, 84px);
  aspect-ratio: 1;
  margin: 5px 0;
}
.frame-stack::before,
.frame-stack::after,
.frame-stack span {
  content: '';
  position: absolute;
  inset: 0;
  border-radius: 17%;
  border: 1px solid #ffffff94;
  background: linear-gradient(145deg, #9ab9ff6e, #b695fa33);
  animation: slide-frame 3.2s ease-in-out infinite;
}
.frame-stack::before {
  animation-delay: -0.48s;
  opacity: 0.35;
}
.frame-stack::after {
  animation-delay: -0.24s;
  opacity: 0.65;
}
.frame-stack span {
  display: grid;
  place-items: center;
  z-index: 1;
  box-shadow:
    0 10px 24px #15103f57,
    inset 0 0 16px #fff3;
  background: linear-gradient(135deg, #7999da, #805cba 65%, #ad73c1);
}
.frame-stack span svg {
  width: 48%;
  height: 48%;
}
@keyframes slide-frame {
  0%,
  100% {
    transform: translateX(-44%) rotate(-9deg);
  }
  50% {
    transform: translateX(44%) rotate(9deg);
  }
}
@keyframes sweep {
  from {
    transform: translateX(-105%);
  }
  to {
    transform: translateX(105%);
  }
}
@container (height < 110px) or (width < 155px) {
  .generation b {
    display: none;
  }
}
.reveal-leave-active {
  transition:
    opacity 0.42s ease,
    clip-path 0.42s ease;
  clip-path: inset(0);
}
.reveal-leave-to {
  opacity: 0;
  clip-path: inset(0 0 0 100%);
}
@media (prefers-reduced-motion: reduce) {
  .generation::before,
  .frame-stack::before,
  .frame-stack::after,
  .frame-stack span {
    animation: none;
  }
  .reveal-leave-active {
    transition: none;
  }
}
.artwork.guides:after {
  content: '';
  position: absolute;
  inset: 0;
  background:
    linear-gradient(to right, #fff9 1px, transparent 1px) 0 0/33.333% 100%,
    linear-gradient(#fff9 1px, transparent 1px) 0 0/100% 33.333%;
  pointer-events: none;
}
.artwork .handle {
  position: absolute;
  display: block;
  padding: 0;
  min-height: 0;
  border-radius: 0;
  cursor: move;
  touch-action: none;
}
.artwork .handle:is(.chosen, :hover:not(:disabled)) {
  background: transparent;
  outline: 2px solid #4779ff;
  outline-offset: 0;
  box-shadow: inset 0 0 0 1px white;
}
.resize {
  position: absolute;
  bottom: -6px;
  right: -6px;
  background: white;
  width: 13px;
  height: 13px;
  border-radius: 50%;
  border: 2px solid #4779ff;
  cursor: nwse-resize;
  z-index: 2;
}
.zoom {
  border-radius: 11px;
  background: var(--card);
  padding: 3px;
  box-shadow: 0 1px 5px #11182715;
  border: 1px solid var(--border);
}
.zoom button {
  min-height: 28px;
  padding: 6px;
}
aside {
  border-left: 1px solid var(--border);
  gap: 9px;
}
.line {
  justify-content: space-between;
}
.layer {
  border-radius: 8px;
  text-transform: capitalize;
  padding-right: 4px;
}
.layer button:first-child {
  justify-content: start;
  text-transform: capitalize;
}
.layer small {
  margin-right: 5px;
}
.studio :deep(.agreement input) {
  width: 16px;
  flex-shrink: 0;
}
hr {
  margin-block: 5px;
  border-color: var(--border);
}
.coords {
  gap: 6px;
}
.coords label {
  display: flex;
  align-items: center;
  padding: 6px;
  gap: 5px;
}
.coords input {
  width: 100%;
  min-width: 0;
  color: var(--foreground);
}
input[type='color'] {
  width: 34px;
  height: 30px;
  cursor: pointer;
  background: var(--card);
  border-radius: 7px;
  border: 1px solid var(--input);
  padding: 2px;
}
input[type='color']::-webkit-color-swatch-wrapper {
  padding: 0;
}
input[type='color']::-webkit-color-swatch {
  border-radius: 4px;
  border: none;
}
.proof {
  gap: 10px;
  margin-top: 8px;
  font-size: 11px;
}
.proof canvas {
  border-radius: 5px;
}
@media (max-width: 1040px) {
  .workbench {
    grid-template-columns: 68px 230px minmax(0, 1fr);
    height: auto;
    grid-template-rows: var(--studio-height) auto;
  }
  aside {
    grid-column: 1/-1;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    align-items: center;
    border-left: 0;
    border-top: 1px solid var(--border);
  }
  aside hr {
    display: none;
  }
  .coords {
    grid-column: span 2;
    grid-template-columns: repeat(4, minmax(0, 1fr));
  }
  .proof {
    grid-column: span 2;
  }
  .expanded .workbench {
    --studio-height: 65dvh;
  }
}
@media (max-width: 730px) {
  .studio {
    border-radius: 11px;
  }
  .workbench {
    grid-template-columns: minmax(0, 1fr);
    grid-template-rows: min(95vw, 52dvh) auto auto auto;
  }
  .stage {
    grid-row: 1;
    padding: 5px 8px;
    gap: 0;
  }
  .toolrail {
    flex-direction: row;
    padding: 5px 2px;
    gap: 0;
    border: 0;
    border-bottom: 1px solid var(--border);
  }
  .toolrail button {
    flex: 1;
    min-width: 46px;
    font-size: 9px;
  }
  .drawer {
    max-height: 365px;
    border: 0;
  }
  .tiles {
    grid-template-columns: repeat(3, minmax(0, 1fr));
  }
  aside {
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }
  .topline {
    padding: 5px;
    gap: 2px;
    min-height: 48px;
  }
  .topline strong {
    font-size: 12px;
    margin-left: 4px;
  }
  .topline button,
  .topline button.primary {
    padding: 6px;
  }
  .topline button span,
  .divider {
    display: none;
  }
  .coords {
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }
}
@media (max-width: 390px) {
  .topline strong {
    display: none;
  }
  .topline .spacer {
    flex: 1;
  }
}
</style>
