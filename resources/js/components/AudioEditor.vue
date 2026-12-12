<script setup lang="ts">
import { tr } from "@/lib/i18n";
import { ref, onMounted, onBeforeUnmount, onDeactivated, watch } from "vue";
import { Play, Pause, AudioLines, RotateCcw } from "@lucide/vue";
import WaveSurfer from "wavesurfer.js";
import { Tabs, TabsList, TabsTrigger } from "@/components/ui/tabs";
import { Button } from "@/components/ui/button";
import { Skeleton } from "@/components/ui/skeleton";
import Upload from "./Upload.vue";
import { useRelease, time, sample, revoke } from "@/lib/release";
const draft = useRelease();
const mode = ref("original"),
  wave = ref<HTMLElement>(),
  playing = ref(false),
  duration = ref(0),
  progress = ref(0),
  loading = ref(true),
  error = ref<() => string>();
let player: WaveSurfer;
onMounted(() => {
  player = WaveSurfer.create({
    container: wave.value!,
    waveColor: "#89bdfb",
    progressColor: "#245fc0",
    cursorColor: "#173f79",
    barWidth: 3,
    barGap: 2,
    barRadius: 2,
    height: 110,
    normalize: true,
  });
  player.on("play", () => (playing.value = true));
  player.on("pause", () => (playing.value = false));
  player.on("timeupdate", (s) => (progress.value = s));
  player.on("ready", (s) => {
    duration.value = s;
    loading.value = false;
    draft.audioReady = true;
  });
  player.on("error", fail);
  player.setVolume(0.76);
  void load();
});
watch(mode, (m) => player.setVolume(m === "original" ? 0.76 : 1));
onDeactivated(() => player.pause());
onBeforeUnmount(() => player.destroy());
function fail() {
  error.value = () =>
    tr(
      'Cannot play this file. Choose another file or return to the demo track.',
      'Fișierul nu poate fi redat. Alege alt fișier sau revino la piesa demo.',
      'No se puede reproducir el archivo. Elige otro o vuelve a la pista de la demo.',
      'Lecture impossible. Choisissez un autre fichier ou revenez au morceau de démo.',
    );
  loading.value = false;
  draft.audioReady = false;
}
async function load(file?: File) {
  if (
    file &&
    !file.type.startsWith("audio/") &&
    !/\.(wav|mp3)$/i.test(file.name)
  ) {
    error.value = () => tr(
      'Choose a WAV or MP3 audio file.',
      'Alege un fișier audio WAV sau MP3.',
      'Elige un archivo de audio WAV o MP3.',
      'Choisissez un fichier audio WAV ou MP3.',
    );
    return;
  }
  loading.value = true;
  draft.audioReady = false;
  player.pause();
  error.value = undefined;
  progress.value = duration.value = 0;
  try {
    if (file) {
      await player.loadBlob(file);
      revoke(draft.audio);
      draft.audio = URL.createObjectURL(file);
      draft.filename = file.name;
    } else await player.load(draft.audio);
  } catch {
    fail();
  }
}
function reset() {
  revoke(draft.audio);
  draft.audio = sample.audio;
  draft.filename = "unde-scurte.mp3";
  void load();
}
</script>
<template>
  <div class="stack">
    <div class="between flex-wrap">
      <h2><AudioLines /> {{ tr('Audio track', 'Piesă audio', 'Pista de audio', 'Piste audio') }}</h2>
      <Tabs v-model="mode">
        <TabsList :aria-label="tr('Audio version', 'Versiune audio', 'Versión de audio', 'Version audio')"
          ><TabsTrigger value="original">{{ tr('Original', 'Original', 'Original', 'Originale') }}</TabsTrigger
          ><TabsTrigger value="mastered">{{ tr('Mastered · demo', 'Masterizat · demo', 'Masterizada · demo', 'Masterisée · démo') }}</TabsTrigger></TabsList
        >
      </Tabs>
    </div>
    <div class="track">
      <div class="inline-label gap-4">
        <button
          class="play shrink-0 bg-navy text-white"
          :disabled="!draft.audioReady"
          :aria-label="playing ? tr('Pause', 'Pauză', 'Pausar', 'Pause') : tr('Play', 'Redă', 'Reproducir', 'Lire')"
          @click="player.playPause().catch(fail)"
        >
          <Pause v-if="playing" /><Play v-else />
        </button>
        <div class="min-w-0">
          <b class="truncate block text-lg">{{ draft.title }}</b>
          <p class="truncate hint">{{ draft.filename }}</p>
        </div>
      </div>
      <div class="relative mt-5 mb-2">
        <Skeleton class="absolute inset-0 z-10" v-if="loading" />
        <div ref="wave"></div>
      </div>
      <div class="between text-xs font-bold tabular-nums">
        <span>{{ time(progress) }}</span
        ><span>{{ time(duration) }}</span>
      </div>
    </div>
    <p class="hint">
      {{ tr(
        'Simulated mastering · Only the local playback volume changes.',
        'Mastering simulat · Comparația schimbă doar volumul redării locale.',
        'Masterización simulada · Solo cambia el volumen de reproducción local.',
        'Mastering simulé · Seul le volume de lecture local change.',
      ) }}
    </p>
    <Upload
      accept="audio/*,.wav,.mp3"
      :label="tr('Upload another track', 'Încarcă altă piesă', 'Subir otra pista', 'Importer un autre morceau')"
      :hint="tr(
        'Drop a WAV or MP3 here · Only on this device',
        'Trage aici un WAV sau MP3 · Doar pe acest dispozitiv',
        'Arrastra aquí un WAV o MP3 · Solo en este dispositivo',
        'Déposez un WAV ou MP3 ici · Sur cet appareil uniquement',
      )"
      :disabled="loading"
      @file="load"
    />
    <p class="problem" role="alert" v-if="error">{{ error() }}</p>
    <Button
      v-if="error || draft.audio !== sample.audio"
      :disabled="loading"
      variant="outline"
      @click="reset"
      ><RotateCcw /> {{ tr('Restore demo track', 'Revino la piesa demo', 'Volver a la pista de la demo', 'Revenir au morceau de démo') }}</Button
    >
  </div>
</template>
<style scoped>
.track {
  background: linear-gradient(130deg, var(--card), var(--muted));
  border-radius: 16px;
  padding: 20px;
  min-width: 0;
}
</style>
