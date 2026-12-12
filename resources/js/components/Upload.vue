<script setup lang="ts">
import { ref } from "vue";
import { UploadCloud } from "@lucide/vue";
defineProps<{
  accept: string;
  label: string;
  hint: string;
  disabled?: boolean;
}>();
const emit = defineEmits<{ file: [File] }>();
const dragging = ref(false);
function browse(e: Event) {
  const input = e.target as HTMLInputElement;
  const file = input.files?.[0];
  if (file) emit("file", file);
  input.value = "";
}
</script>
<template>
  <label
    class="upload"
    :class="{ dragging, 'opacity-60': disabled }"
    @dragover.prevent="dragging = !disabled"
    @dragleave.prevent="dragging = false"
    @drop.prevent="
      dragging = false;
      if (!disabled && $event.dataTransfer?.files[0])
        emit('file', $event.dataTransfer.files[0]);
    "
  >
    <UploadCloud class="pointer-events-none" />
    <span class="pointer-events-none">{{ label }}</span>
    <span class="hint pointer-events-none">{{ hint }}</span>
    <input
      class="sr-only"
      type="file"
      :disabled="disabled"
      :accept="accept"
      :aria-label="label"
      @change="browse"
    />
  </label>
</template>
