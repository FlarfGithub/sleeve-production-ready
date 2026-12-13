import { computed, reactive, toRefs, watch } from 'vue';
import type { TimedWord } from './captions';
import { AiCreditError } from './session.ts';

export const providers = { brief: 'Gemini', 'cover-draft': 'fal', transcribe: 'Groq' } as const;
type Action = keyof typeof providers;
export type AiOptions = { mode: 'live' | 'mock'; actions: Record<Action, boolean>; coverId?: string };
export type AiResult = {
  provider: 'mock' | 'gemini' | 'groq' | 'fal';
  status: 'IN_QUEUE' | 'IN_PROGRESS' | 'COMPLETED' | 'FAILED';
  requestId?: string;
  text?: string;
  words?: TimedWord[];
  url?: string;
};

export function useWorkspaceAi(options: AiOptions, post: (path: string, data: FormData) => Promise<AiResult>) {
  const live = options.mode === 'live';
  const state = reactive({
    action: (Object.keys(providers) as Action[]).find(key => options.actions[key]) ?? 'brief',
    prompt: '',
    audio: null as File | null,
    consent: false,
    busy: false,
    failed: false,
    creditError: '',
    result: null as AiResult | null,
    coverId: options.coverId,
  });
  const checking = computed(() => state.action === 'cover-draft' && !!state.coverId);
  const ready = computed(() => {
    if (state.busy || !options.actions[state.action] || (live && !state.consent)) return false;
    if (checking.value) return true;
    if (state.action === 'transcribe') return !!state.audio?.size && state.audio.size <= 2929 * 1024;
    return !!state.prompt.trim() && state.prompt.length <= 2000;
  });
  function reset() {
    state.failed = false;
    state.creditError = '';
    state.result = null;
    state.consent = false;
  }
  watch(() => state.action, () => {
    state.prompt = '';
    state.audio = null;
    reset();
  }, { flush: 'sync' });
  watch(() => [state.prompt, state.audio, state.coverId], reset, { flush: 'sync' });

  async function send() {
    if (!ready.value) return;
    const body = new FormData();
    let path: string = state.action;
    if (checking.value) path += '/' + state.coverId;
    else if (state.action === 'transcribe') body.append('audio', state.audio!);
    else body.append('prompt', state.prompt.trim());
    if (live) body.append('consent', '1');
    reset();
    state.busy = true;
    try {
      const response = await post(path, body);
      if (response.requestId) state.coverId = response.requestId;
      state.result = response;
      state.failed = response.status === 'FAILED';
    } catch (error) {
      if (error instanceof AiCreditError) state.creditError = error.message;
      state.failed = true;
    } finally {
      state.busy = false;
    }
  }
  return reactive({ ...toRefs(state), live, actions: options.actions, checking, ready, send });
}
