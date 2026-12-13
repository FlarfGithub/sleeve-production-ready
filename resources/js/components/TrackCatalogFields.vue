<script setup lang="ts">
import { computed, ref } from 'vue';
import { locale, tr } from '@/lib/i18n';
import { WandSparkles } from '@lucide/vue';
import type { TrackFields } from '@/lib/album';

const props = defineProps<{ track: TrackFields; used: (string | null | undefined)[]; titleLimit: number; fieldId: string }>();
const codes = 'af am ar az be bg bn bs ca cs cy da de el en en-GB en-US es es-MX et eu fa fi fr fr-CA ga gl gu he hi hr hu hy id is it ja ka kk km kn ko ku la lt lv mk ml mn mr ms mul my ne nl no pa pl pt pt-BR pt-PT ro ru sk sl sq sr sv sw ta te th tr uk ur uz vi yi zh zxx'.split(' ');
const languages = computed(() => {
  const names = new Intl.DisplayNames(locale.value, { type: 'language' });
  return codes.map(code => ({ code, label: names.of(code) ?? code }))
    .sort((a, b) => a.label.localeCompare(b.label, locale.value));
});
const custom = ref(false);
function customLanguage(track: TrackFields) {
  return custom.value || (!!track.language && !codes.includes(track.language));
}
function selectLanguage(track: TrackFields, event: Event) {
  const code = (event.target as HTMLSelectElement).value;
  custom.value = code === 'other';
  track.language = code === 'other' ? '' : code;
}
function generateIsrc(track: TrackFields) {
  if (track.isrc) return;
  const used = new Set(props.used);
  const year = String(new Date().getFullYear()).slice(-2);
  let serial = crypto.getRandomValues(new Uint32Array(1))[0] % 99999;
  do {
    serial = serial % 99999 + 1;
    track.isrc = 'ZZSLV' + year + String(serial).padStart(5, '0');
  } while (used.has(track.isrc));
}

</script>

<template>
  <div class="track-fields">
    <label>{{ tr('Track title', 'Titlul piesei', 'Título', 'Titre') }}<input v-model="track.title" :maxlength="titleLimit" required /></label>
    <label>{{ tr('Primary artist', 'Artist principal', 'Artista principal', 'Artiste principal') }}<input v-model="track.primary_artist" maxlength="180" required /></label>
    <label>{{ tr('Featuring', 'Invitați', 'Colaboraciones', 'Invités') }}<input v-model="track.featuring" maxlength="500" /></label>
    <label>{{ tr('Credits', 'Credite', 'Créditos', 'Crédits') }}<input v-model="track.credits" maxlength="1000" :placeholder="tr('Writers, producers…', 'Autori, producători…', 'Autores, productores…', 'Auteurs, producteurs…')" /></label>
    <div class="metadata">
      <label>{{ tr('Language code', 'Cod limbă', 'Código de idioma', 'Code langue') }}
        <select :value="customLanguage(track) ? 'other' : track.language" @change="selectLanguage(track, $event)">
          <option value="">{{ tr('Select language', 'Alege limba', 'Elegir idioma', 'Choisir la langue') }}</option>
          <option v-for="lang in languages" :key="lang.code" :value="lang.code">{{ lang.label }} ({{ lang.code }})</option>
          <option value="other">{{ tr('Other code', 'Alt cod', 'Otro código', 'Autre code') }}</option>
        </select>
      </label>
      <input v-if="customLanguage(track)" v-model="track.language" pattern="[a-z]{2,3}(-[A-Z]{2})?" maxlength="6" placeholder="en-AU" :aria-label="tr('Custom code', 'Cod personalizat', 'Código personalizado', 'Code personnalisé')" />
    </div>
    <label>{{ tr('Territories', 'Teritorii', 'Territorios', 'Territoires') }}<input v-model="track.territories" maxlength="500" placeholder="Worldwide / RO, DE, FR" /></label>
    <div class="metadata">
      <label :for="'isrc-'+fieldId">ISRC</label>
      <div class="isrc-row">
        <input :id="'isrc-'+fieldId" v-model="track.isrc" pattern="[A-Z]{2}[A-Z0-9]{3}[0-9]{7}" maxlength="12" placeholder="ROXXX2600001" />
        <button type="button" :disabled="!!track.isrc" @click="generateIsrc(track)">
          <WandSparkles :size="15" aria-hidden="true" />{{ tr('Generate ISRC', 'Generează ISRC', 'Generar ISRC', 'Générer ISRC') }}
        </button>
      </div>
      <small v-if="!track.isrc || track.isrc.startsWith('ZZSLV')">{{ tr('Generated codes are for demos only.', 'Codurile generate sunt doar pentru demo.', 'Códigos generados solo para demos.', 'Codes générés pour la démo uniquement.') }}</small>
    </div>
    <label class="track-explicit"><input v-model="track.explicit" type="checkbox" /> {{ tr('Explicit lyrics', 'Versuri explicite', 'Letra explícita', 'Paroles explicites') }}</label>
  </div>
</template>

<style scoped>
.track-fields{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,220px),1fr));gap:13px}
.track-fields label{align-content:start;min-width:0;display:grid;gap:6px;font-size:12px;font-weight:750}
.track-fields select,.track-fields input:not([type=checkbox]){width:100%;min-width:0;font-size:15px;font-weight:400;padding:10px;border:1px solid var(--border);border-radius:8px;background: var(--card);color:var(--foreground)}
.track-fields .track-explicit{display:flex;align-items:center;gap:10px}
.track-explicit input{width:18px;height:18px}
.metadata{display:grid;align-content:start;gap:6px;min-width:0}
.metadata small{font-size:12px;color:var(--muted-foreground)}
.isrc-row{align-items:center;display:flex;gap:6px;flex-wrap:wrap}
.isrc-row input{flex:1 1 145px}
.isrc-row button{display:flex;align-items:center;justify-content:center;gap:6px;padding:9px;font-size:12px;font-weight:700;border:1px solid var(--border);background:var(--card);color:var(--foreground);border-radius:8px}
.isrc-row button:disabled{opacity:.55}

</style>
