<script setup lang="ts">
import { ChevronDown, Globe2 } from "@lucide/vue";
import { languages, locale, setLocale, tr } from "@/lib/i18n";
</script>

<template>
  <label class="language-picker" :title="languages[locale]">
    <Globe2 :size="15" aria-hidden="true" />
    <span aria-hidden="true">{{ locale.toUpperCase() }}</span>
    <ChevronDown :size="12" aria-hidden="true" />
    <select :value="locale" :aria-label="tr('Language', 'Limbă', 'Idioma', 'Langue')"
      @change="setLocale(($event.target as HTMLSelectElement).value)">
      <option v-for="(name, code) in languages" :key="code" :value="code" :lang="code">{{ name }}</option>
    </select>
  </label>
</template>

<style scoped>
label.language-picker {
  color: inherit; position: relative; display: inline-flex; align-items: center; justify-content: center;
  gap: 4px; width: 70px; height: 34px; flex: none; margin: 0; padding: 0; border-radius: 7px;
  font: 750 12px/1 var(--font-sans, sans-serif); letter-spacing: 0; cursor: pointer;
  transition: background-color .18s;
}
.language-picker:hover { background-color: color-mix(in srgb,currentColor 9%, transparent); }
.language-picker:focus-within { outline: 2px solid currentColor; outline-offset: 2px; }
.language-picker select { position: absolute; inset: 0; width: 100%; height: 100%; min-width: 0; opacity: 0; cursor: pointer; padding: 0; font-size: 16px; }
</style>
