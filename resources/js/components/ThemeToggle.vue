<script setup lang="ts">
import { onMounted, onBeforeUnmount, ref } from 'vue';
import { Moon, Sun } from '@lucide/vue';
import { applyTheme, type ThemeMode } from '@/lib/themeMode';

const mode = ref<ThemeMode>('light');
function sync() { mode.value = document.documentElement.dataset.theme === 'dark' ? 'dark' : 'light'; }
function switchTheme() { applyTheme(mode.value === 'dark' ? 'light' : 'dark'); sync(); }
onMounted(() => { sync(); window.addEventListener('sleeve-theme', sync); });
onBeforeUnmount(() => window.removeEventListener('sleeve-theme', sync));
</script>

<template>
  <button type="button" class="sleeve-theme-toggle" :aria-label="mode === 'dark' ? 'Switch to light mode' : 'Switch to dark mode'" :title="mode === 'dark' ? 'Light mode' : 'Dark mode'" @click="switchTheme">
    <Sun v-if="mode === 'dark'" :size="17" /><Moon v-else :size="17" />
    <span>{{ mode === 'dark' ? 'Light' : 'Dark' }}</span>
  </button>
</template>

<style scoped>
.sleeve-theme-toggle { display:inline-flex; align-items:center; justify-content:center; gap:7px; padding:8px 11px; border:1px solid currentColor; border-radius:9px; color:inherit; background:transparent; font:inherit; font-size:12px; font-weight:700; cursor:pointer; }
.sleeve-theme-toggle:hover { background:#7ab9e224; }
.sleeve-theme-toggle svg { width:17px; height:17px; }
</style>
