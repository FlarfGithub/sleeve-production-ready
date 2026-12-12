import { ref, watch } from "vue";

type AudioClock = EventTarget & Pick<HTMLAudioElement, "duration" | "currentTime">;

export function useAlbumTimeline(player: () => AudioClock | undefined) {
  const duration = ref(0);
  const position = ref(0);
  const events = ["loadedmetadata", "durationchange", "timeupdate", "seeked", "emptied"];

  watch(player, (audio, _, cleanup) => {
    function sync() {
      duration.value = audio && Number.isFinite(audio.duration) ? audio.duration : 0;
      position.value = Math.min(duration.value, audio?.currentTime || 0);
    }
    sync();
    if (!audio) return;
    for (const event of events) audio.addEventListener(event, sync);
    cleanup(() => {
      for (const event of events) audio.removeEventListener(event, sync);
    });
  }, { immediate: true, flush: "sync" });

  function seek(seconds: number) {
    const audio = player();
    if (!audio || !duration.value || !Number.isFinite(seconds)) return;
    audio.currentTime = Math.max(0, Math.min(duration.value, seconds));
    position.value = audio.currentTime;
  }

  return { duration, position, seek };
}

export function useAlbumWaveform(endpoint: () => string) {
  const peaks = ref<number[]>();
  watch(endpoint, async (url, _, cleanup) => {
    peaks.value = undefined;
    const controller = new AbortController();
    cleanup(() => controller.abort());
    const { signal } = controller;
    try {
      const response = await fetch(url, {
        mode: "same-origin", redirect: "error", signal, headers: { Accept: "application/json" },
      });
      const values = response.ok ? (await response.json()).peaks : null;
      if (signal.aborted) return;
      peaks.value = Array.isArray(values) && values.length <= 240 &&
        values.every(n => Number.isFinite(n) && n >= 0 && n <= 1) ? values : [];
    } catch {
      if (!signal.aborted) peaks.value = [];
    }
  }, { immediate: true });
  return peaks;
}
