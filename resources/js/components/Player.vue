<script setup lang="ts">
import { tr } from "@/lib/i18n";
import { ref, onDeactivated } from "vue";
import { Play, Pause } from "@lucide/vue";
import { toast } from "vue-sonner";
import { time } from "@/lib/release";
defineProps<{ src: string; title: string; seek?: boolean }>();
const playing = defineModel<boolean>("playing", { default: false });
const audio = ref<HTMLAudioElement>(),
  current = ref(0),
  duration = ref(0);
function toggle() {
  const el = audio.value!;
  if (!el.paused) el.pause();
  else
    el.play().catch(() =>
      toast.error(tr(
        'Audio playback failed. Check the track in Studio.',
        'Redarea audio a eșuat. Verifică piesa din Studio.',
        'No se pudo reproducir el audio. Revisa la pista en Studio.',
        'Échec de la lecture audio. Vérifiez le morceau dans Studio.',
      )),
    );
}
onDeactivated(() => audio.value?.pause());
</script>
<template>
  <audio
    ref="audio"
    :src="src"
    preload="metadata"
    @play="playing = true"
    @pause="playing = false"
    @emptied="
      playing = false;
      current = 0;
      duration = 0;
    "
    @timeupdate="
      current = ($event.currentTarget as HTMLAudioElement).currentTime
    "
    @loadedmetadata="
      duration = ($event.currentTarget as HTMLAudioElement).duration
    "
  ></audio>
  <button
    class="play shrink-0"
    :aria-label="(playing ? tr('Pause', 'Pauză', 'Pausar', 'Pause') : tr('Play', 'Redă', 'Reproducir', 'Lire')) + ' ' + title"
    @click="toggle"
  >
    <Pause v-if="playing" /><Play v-else />
  </button>
  <template v-if="seek">
    <input
      type="range"
      min="0"
      :max="duration"
      step="0.1"
      :value="current"
      :aria-label="tr('Track position', 'Poziție în piesă', 'Posición en la pista', 'Position dans le morceau')"
      class="min-w-0 flex-1 accent-chart-1"
      @input="
        audio!.currentTime = Number(($event.target as HTMLInputElement).value)
      "
    />
    <span class="text-xs tabular-nums"
      >{{ time(current) }} / {{ time(duration) }}</span
    >
  </template>
</template>
