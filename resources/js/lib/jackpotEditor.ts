import { shallowRef } from "vue";

export const palettes = { ink: "#101f3e", mint: "#a2eed8", ice: "#d8eaff", rose: "#ffc5c3" };
export const layouts = ["inset", "fit", "fill"] as const;
export type Variant = "A" | "B";
export type Design = { layout: typeof layouts[number]; palette: keyof typeof palettes; zoom: number };
export type JackpotDraft = {
  variant: Variant;
  design: Design;
  music_cues: { chorus_start_ms: number };
  asset_selections: { master: { id: number }; cover: { id: number } };
};
type Edit = Design & { cue: number };
const initial: Edit = { layout: "inset", palette: "ink", zoom: 100, cue: 0 };

export function cueLimit(duration: number) {
  return Number.isFinite(duration) ? Math.max(0, Math.floor((duration - 15) * 100 + 1e-6) / 100) : 0;
}

// Same frame boundaries and cosine easing as VideoRenderService::sleeveFilters.
export function frameAt(seconds: number, variant: Variant) {
  const frame = Math.min(449, Math.max(0, Math.floor(seconds * 30)));
  const accent = frame < 90 && variant === "B";
  const [from, to, progress] = frame < 90 ? [accent ? 120 : 100, 108, frame / 89]
    : frame < 360 ? [108, 118, (frame - 90) / 269] : [118, 100, (frame - 360) / 89];
  const eased = (1 - Math.cos(Math.PI * progress)) / 2;
  return { scale: (from + (to - from) * eased) / 100, accent };
}

// Input updates the canvas immediately; change commits one snapshot per gesture.
export function createEditor() {
  const current = shallowRef(initial);
  const past = shallowRef<Edit[]>([]);
  const future = shallowRef<Edit[]>([]);
  let saved = initial;
  function reset(edit: Edit = initial) {
    current.value = saved = edit;
    past.value = [];
    future.value = [];
  }
  function payload() {
    const { cue, ...design } = current.value;
    return { cue, design };
  }
  function commit() {
    const next = current.value;
    if (next.cue === saved.cue && next.zoom === saved.zoom && next.layout === saved.layout && next.palette === saved.palette) return;
    past.value = [...past.value.slice(-49), saved];
    saved = next;
    future.value = [];
  }
  return {
    get value() { return current.value; },
    get canUndo() { return !!past.value.length; },
    get canRedo() { return !!future.value.length; },
    update(patch: Partial<Edit>) { current.value = { ...current.value, ...patch }; },
    commit,
    undo() {
      commit();
      if (!past.value.length) return;
      future.value = [saved, ...future.value];
      current.value = saved = past.value.at(-1)!;
      past.value = past.value.slice(0, -1);
    },
    redo() {
      commit();
      if (!future.value.length) return;
      past.value = [...past.value, saved];
      current.value = saved = future.value[0];
      future.value = future.value.slice(1);
    },
    reset,
    payload,
    draft(variant: Variant, masterId: number, coverId: number): JackpotDraft {
      const { cue, design } = payload();
      return {
        variant, design,
        music_cues: { chorus_start_ms: Math.round(cue * 1000) },
        asset_selections: { master: { id: masterId }, cover: { id: coverId } },
      };
    },
    restore(draft: JackpotDraft) {
      reset({ ...draft.design, cue: draft.music_cues.chorus_start_ms / 1000 });
      const { master, cover } = draft.asset_selections;
      return { variant: draft.variant, masterId: master.id, coverId: cover.id };
    },
  };
}