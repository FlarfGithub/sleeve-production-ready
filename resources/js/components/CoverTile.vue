<script setup lang="ts">
import { onMounted, onBeforeUnmount, ref, watchEffect } from 'vue';
import { draw, preset } from '@/lib/coverDesign';

const props = defineProps<{ id: string; title: string; artist: string; fontsReady: boolean; size?: number }>();
const canvas = ref<HTMLCanvasElement>();
const visible = ref(false);
let observer: IntersectionObserver;
onMounted(() => {
  observer = new IntersectionObserver(
    ([entry]) => {
      if (entry.isIntersecting) {
        visible.value = true;
        observer.disconnect();
      }
    },
    { rootMargin: '140px' },
  );
  observer.observe(canvas.value!);
});
onBeforeUnmount(() => observer.disconnect());
watchEffect(() => {
  const ctx = canvas.value?.getContext('2d');
  if (ctx && visible.value && props.fontsReady) draw(ctx, preset(props.id), props.title, props.artist);
});
</script>

<template>
  <canvas ref="canvas" :width="size ?? 260" :height="size ?? 260" aria-hidden="true" />
</template>
