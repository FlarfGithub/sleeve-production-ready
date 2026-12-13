<script setup lang="ts">
import ActivityPulse from './ActivityPulse.vue';
import { computed, onMounted, ref, shallowRef, watch, watchEffect, onBeforeUnmount } from 'vue';
import { ArrowUp, Sparkles, Pause } from '@lucide/vue';
import { AiCreditError, request } from '@/lib/session';
import { downloadLayer, type CoverImage } from '@/lib/coverImage';
import { pollCover } from '@/lib/coverGeneration';
import { draw, preset, matchConcept, templateCatalog, type Design } from '@/lib/coverDesign';
import type { AiResult } from '@/lib/workspaceAi';

type Options = {
  mode: 'live' | 'mock';
  actions: { 'cover-design': boolean; 'cover-draft': boolean };
  coverId?: string;
  coverStatus?: AiResult['status'];
  templateId?: string;
};
const props = defineProps<{
  endpoint: string;
  design: Design;
  title: string;
  artist: string;
  logo?: HTMLImageElement;
  photo?: HTMLImageElement;
  blocked: boolean;
}>();
const emit = defineEmits<{ apply: [CoverImage, string?]; choose: [string]; progress: [string]; preview: [boolean] }>();
const options = ref<Options>();
const examples = [
  'Heavy metal · A ruined cathedral beneath a red eclipse, woodcut shadows',
  'Experimental · A glass figure dissolving into a neon green glitch',
  'Jazz · Blue velvet curtains, a lone brass instrument, analog film',
];
const prompt = ref('');
const auto = ref(true);
const job = ref<string>();
const templateId = ref<string>();
const phase = ref('');
const busy = computed(() => !!phase.value);
const message = ref('');
const error = ref('');
const candidate = shallowRef<CoverImage>();
const preview = ref<HTMLCanvasElement>();
const lifetime = new AbortController();
let pending: AbortController | undefined;
let edited = false;
onBeforeUnmount(() => {
  lifetime.abort();
  pending?.abort();
});
watch(candidate, (value) => emit('preview', !!value));
watch(phase, (value) => emit('progress', value));
watch(
  () => [props.design, props.logo, props.photo, props.title, props.artist],
  () => {
    if (busy.value || job.value) edited = true;
  },
  { deep: true },
);
const live = computed(() => options.value?.mode === 'live' && options.value.actions['cover-draft']);
const canDesign = computed(() => live.value && options.value?.actions['cover-design']);
const selection = computed(() => templateCatalog.find((item) => item.id === props.design.grid));
const suggested = computed(() => templateCatalog.find((item) => item.id === templateId.value));
const manualBrief = computed(
  () =>
    `${prompt.value.trim()}. ${selection.value?.name ?? 'Original'} album artwork, palette ${props.design.background} and ${props.design.ink}. Square composition, centered subject. No letters, typography or logo.`,
);
watchEffect(() => {
  const ctx = preview.value?.getContext('2d');
  if (!ctx || !candidate.value) return;
  const design = suggested.value ? preset(suggested.value.id, props.design) : props.design;
  draw(ctx, design, props.title, props.artist, candidate.value.image, props.logo);
});

const api = props.endpoint + '/ai';
async function loadOptions() {
  error.value = '';
  try {
    const settings = await request<Options>(
      api,
      'GET',
      undefined,
      AbortSignal.any([lifetime.signal, AbortSignal.timeout(15000)]),
    );
    if (lifetime.signal.aborted) return;
    options.value = settings;
    auto.value = !!canDesign.value;
    if (!live.value || !settings.coverId || settings.coverStatus === 'FAILED') return;
    if (settings.coverStatus === 'COMPLETED') return;
    job.value = settings.coverId;
    templateId.value = settings.templateId;
    void follow();
  } catch {
    error.value = 'AI settings unavailable. Local editing still works.';
  }
}
onMounted(loadOptions);

function apply(asset: CoverImage) {
  emit('apply', asset, suggested.value?.id);
  candidate.value = undefined;
  message.value = 'On canvas · Undo to restore the previous design.';
}

function dismiss() {
  job.value = undefined;
  templateId.value = undefined;
  candidate.value = undefined;
  message.value = error.value = '';
}

async function generate() {
  if (
    busy.value ||
    job.value ||
    !live.value ||
    props.blocked ||
    !prompt.value.trim() ||
    (auto.value && !canDesign.value)
  )
    return;
  dismiss();
  edited = false;
  phase.value = auto.value ? 'Choosing a layout…' : 'Preparing artwork…';
  try {
    const path = auto.value ? 'cover-design' : 'cover-draft';
    const body = { prompt: auto.value ? prompt.value.trim() : manualBrief.value };
    const response = await request<AiResult & { templateId?: string }>(
      api + '/' + path,
      'POST',
      body,
      AbortSignal.any([lifetime.signal, AbortSignal.timeout(100000)]),
    );
    if (!response.requestId || lifetime.signal.aborted) throw new Error();
    job.value = response.requestId;
    templateId.value = response.templateId;
    if (options.value) options.value.coverStatus = response.status;
  } catch (cause) {
    phase.value = '';
    error.value = cause instanceof AiCreditError ? cause.message : 'Submission not confirmed. Reload to recover any queued request before trying again.';
    return;
  }
  await follow();
}

async function follow(previous = false) {
  if (pending || lifetime.signal.aborted) return;
  if (previous) {
    job.value = options.value?.coverId;
    templateId.value = options.value?.templateId;
    edited = true;
  }
  if (!job.value) return;
  const path = api + '/cover-draft/' + encodeURIComponent(job.value);
  pending = new AbortController();
  const { signal } = pending;
  message.value = error.value = '';
  try {
    if (options.value?.coverStatus !== 'COMPLETED') {
      phase.value = 'In queue…';
      const status = await pollCover(
        signal,
        async () => {
          const response = await request<AiResult>(
            path,
            'POST',
            {},
            AbortSignal.any([signal, AbortSignal.timeout(65000)]),
          );
          return response.status;
        },
        (value) => (phase.value = value),
      );
      if (status === 'FAILED') {
        dismiss();
        error.value = 'Generation failed. Try another prompt.';
        return;
      }
    }
    if (options.value)
      Object.assign(options.value, { coverStatus: 'COMPLETED', coverId: job.value, templateId: templateId.value });
    phase.value = 'Finishing artwork…';
    const asset = await downloadLayer(path + '/image', signal);
    signal.throwIfAborted();
    job.value = undefined;
    if (edited || props.blocked) {
      candidate.value = asset;
      message.value = 'Ready to preview. Your canvas is unchanged.';
    } else apply(asset);
  } catch {
    if (signal.aborted) message.value = 'Updates paused. The provider can still finish this request.';
    else error.value = 'Could not load the artwork yet. Resume to retry this request without generating again.';
  } finally {
    pending = undefined;
    phase.value = '';
  }
}
</script>

<template>
  <div class="assistant">
    <strong><Sparkles :size="17" /> Create with Sleeve</strong>
    <p>Describe the scene, mood and genre. Your album title and artist stay editable.</p>
    <label v-if="canDesign"
      >Art direction
      <select v-model="auto" :disabled="busy || !!job">
        <option :value="true">Auto · Gemini + fal</option>
        <option :value="false">Keep layout · fal</option>
      </select>
    </label>
    <div class="composer">
      <textarea
        v-model="prompt"
        :disabled="busy || !!job"
        maxlength="1600"
        rows="5"
        aria-label="Cover concept"
        @keydown.ctrl.enter.prevent="generate"
        @keydown.meta.enter.prevent="generate"
        placeholder="Heavy metal, a ruined cathedral beneath a red eclipse, woodcut shadows…"
      />
      <button
        v-if="live && (!job || busy)"
        type="button"
        class="primary"
        :disabled="busy || !prompt.trim()"
        @click="generate"
      >
        {{ busy ? phase : auto ? 'Generate cover' : 'Generate background' }}
        <ArrowUp v-if="!busy" :size="16" />
      </button>
      <button v-else-if="job" type="button" class="primary" @click="follow()">Resume request</button>
      <button
        v-else
        type="button"
        class="outline"
        :disabled="!prompt.trim()"
        @click="emit('choose', matchConcept(prompt))"
      >
        Match template locally
      </button>
    </div>
    <small v-if="live">LIVE · {{ auto ? 'Gemini + fal' : 'fal' }} · Generation may incur charges.
      <a href="/workspace/subscription" target="_blank" rel="noopener">AI credits</a>
    </small>
    <p v-else-if="options">Local matching uses keywords. No prompt is sent or photo generated.</p>
    <p v-if="error" role="alert">{{ error }}</p>
    <ActivityPulse v-if="busy">{{ phase }}</ActivityPulse>
    <p v-else role="status" :class="{ 'sr-only': !message }">{{ message }}</p>
    <button v-if="error && !options" type="button" @click="loadOptions">Retry AI settings</button>
    <button v-if="busy && job" type="button" class="outline" @click="pending?.abort()"><Pause /> Pause updates</button>
    <button v-else-if="job" type="button" class="outline" @click="dismiss">Start a new prompt</button>
    <template v-if="candidate">
      <strong v-if="suggested">{{ suggested.name }}</strong>
      <canvas ref="preview" width="520" height="520" role="img" aria-label="Proposed cover" />
      <button type="button" class="primary" @click="apply(candidate)">
        {{ suggested ? 'Apply cover design' : 'Use background' }}
      </button>
      <button type="button" @click="dismiss">Dismiss preview</button>
    </template>
    <template v-if="!job && !busy">
      <button
        v-if="live"
        type="button"
        class="outline"
        :disabled="!prompt.trim()"
        @click="emit('choose', matchConcept(prompt))"
      >
        Match template locally
      </button>
      <button v-if="!candidate && options?.coverStatus === 'COMPLETED'" type="button" @click="follow(true)">
        Preview last result
      </button>
      <details v-if="live && !auto">
        <summary>Background brief for fal</summary>
        <p>{{ manualBrief }}</p>
      </details>
      <div v-if="!prompt && !candidate" class="examples">
        <button v-for="example in examples" :key="example" type="button" class="outline" @click="prompt = example">
          {{ example }}
        </button>
      </div>
    </template>
  </div>
</template>
<style scoped>
.assistant {
  display: grid;
  gap: 14px;
  overflow-wrap: anywhere;
}
strong {
  display: flex;
  align-items: center;
  gap: 8px;
}
small {
  font-size: 11px;
  color: var(--muted-foreground);
}
.composer button {
  width: 100%;
}
.composer {
  border: 1px solid var(--input);
  border-radius: 16px;
  padding: 12px;
  box-shadow: 0 3px 12px #0f172a09;
}
.composer textarea {
  width: 100%;
  resize: vertical;
  min-height: 84px;
  line-height: 1.6;
  margin-bottom: 8px;
}
.composer:focus-within {
  border-color: var(--ring);
}
textarea:focus {
  outline: none;
}
.examples {
  display: grid;
  gap: 6px;
}
.examples button.outline {
  font-weight: 500;
  line-height: 1.55;
  text-align: left;
}
canvas {
  width: 100%;
  border-radius: 8px;
}
</style>
