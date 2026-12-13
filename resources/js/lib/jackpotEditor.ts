import { shallowRef } from "vue";

export const palettes = { ink: "#101f3e", mint: "#a2eed8", ice: "#d8eaff", rose: "#ffc5c3" };
export const layouts = ["inset", "fit", "fill"] as const;
export type Variant = "A" | "B";
export type Design = { layout: typeof layouts[number]; palette: keyof typeof palettes; zoom: number };
export type JackpotDraft = {
  variant: Variant;
  design: Design;
  music_cues: { chorus_start_ms: number };
  asset_selections: { master: { id: number }; cover: { id: number }; phone_clip?: { id: number } };
};
type Edit = Design & { cue: number };
const initial: Edit = { layout: "inset", palette: "ink", zoom: 100, cue: 0 };

export function cueLimit(duration: number) {
  return Number.isFinite(duration) ? Math.max(0, Math.floor((duration - 15) * 100 + 1e-6) / 100) : 0;
}

// Sample the same 30 fps clock and short-side offsets as CoverAnimation::filters.
export function frameAt(seconds: number, variant: Variant | 'C') {
  const frame = Math.min(449, Math.max(0, Math.floor(seconds * 30)));
  const t = frame / 30;
  const panels = frame < 90 && variant === 'A' ? Array.from({length: 6}, (_, i) => {
    const progress = Math.max(0, Math.min(1, (t - .14 * i) / 1.25));
    return (i % 2 ? 1 : -1) * .14 * (1 + Math.cos(Math.PI * progress));
  }) : [];
  const reveal = frame < 90 ? Math.sin(Math.PI * (.2 + .8 * t / 3)) : -Math.sin(Math.PI * (t - 3) / 6);
  const sway = Math.sin(Math.PI * t / 3);
  return { panels, x: .06 * sway, y: .29 * reveal, tilt: .065 * sway, rotation: Math.PI * .52 * t };
}

// Input updates the canvas immediately; change commits one snapshot per gesture.
export function createEditor<T extends Edit = Edit>(seed: T = initial as T) {
  const current = shallowRef<T>(seed);
  const past = shallowRef<T[]>([]);
  const future = shallowRef<T[]>([]);
  let saved = seed;
  function reset(edit: T = seed) {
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
    if (JSON.stringify(next) === JSON.stringify(saved)) return;
    past.value = [...past.value.slice(-49), saved];
    saved = next;
    future.value = [];
  }
  return {
    get value(): T { return current.value; },
    get canUndo() { return !!past.value.length; },
    get canRedo() { return !!future.value.length; },
    update(patch: Partial<T>) { current.value = { ...current.value, ...patch }; },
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
      reset({ ...seed, ...draft.design, cue: draft.music_cues.chorus_start_ms / 1000 });
      const { master, cover } = draft.asset_selections;
      return { variant: draft.variant, masterId: master.id, coverId: cover.id };
    },
  };
}
