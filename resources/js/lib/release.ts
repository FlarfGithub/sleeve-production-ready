import { inject, onUnmounted, provide, reactive, type InjectionKey } from "vue";
import demoAudio from "@/demo.mp3";
import portrait from "@/assets/mira.webp";
import type { State } from "@/data";

export const sample = { audio: demoAudio, image: portrait };
export const stores = ["Spotify", "Apple Music", "YouTube Music", "Deezer"];
function createRelease(data: State) {
  return reactive({
    audio: demoAudio,
    filename: "unde-scurte.mp3",
    image: portrait,
    artMode: "photo" as "photo" | "poster" | "lines" | "upload",
    alternate: false,
    locked: true,
    position: "bottom",
    showTitle: true,
    title: data.title,
    artist: data.artist,
    genre: "Alternative",
    date: "",
    destinations: stores.slice(),
    audioReady: true,
    artworkReady: true,
    step: "audio",
  });
}
const key: InjectionKey<ReturnType<typeof createRelease>> = Symbol("release");
export function provideRelease(data: State) {
  const draft = createRelease(data);
  provide(key, draft);
  onUnmounted(() => {
    revoke(draft.audio);
    revoke(draft.image);
  });
  return draft;
}
export function useRelease() {
  return inject(key)!;
}
export function revoke(url: string) {
  if (url.startsWith("blob:")) URL.revokeObjectURL(url);
}
export function time(s: number) {
  return Math.floor(s / 60) + ":" + String(Math.floor(s % 60)).padStart(2, "0");
}
