<script setup lang="ts">
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import { locale, tr } from '@/lib/i18n';
import { WandSparkles } from '@lucide/vue';
import { request } from '@/lib/session';

type Track = {
  source_asset_id: number; title: string; primary_artist: string; featuring: string;
  credits: string; explicit: boolean; language: string; territories: string; isrc: string;
};
const props = defineProps<{
  releaseId: number; sourceIds: number[]; releaseTitle: string; artistName: string;
  draftVersion: number; disabled?: boolean;
}>();
const emit = defineEmits<{ saved: [version: number] }>();
const tracks = ref<Track[]>([]);
const baseline = ref('[]');
// Suggested rows still require saving for distribution, but can be rebuilt on navigation.
const suggested = ref('[]');
const edited = computed(() => suggested.value !== JSON.stringify(tracks.value));
const loading = ref(false);
const saving = ref(false);
const error = ref('');
const notice = ref('');
let generation = 0;
const dirty = computed(() => baseline.value !== JSON.stringify(tracks.value));
defineExpose({ isDirty: () => edited.value });
const busy = computed(() => loading.value || saving.value || props.disabled);
const sourceKey = computed(() => props.sourceIds.join(','));
function blank(id: number, position: number): Track {
  return { source_asset_id: id, title: props.sourceIds.length === 1 ? props.releaseTitle : `${props.releaseTitle} ${position}`,
    primary_artist: props.artistName, featuring: '', credits: props.artistName, explicit: false, language: '', territories: '', isrc: '' };
}
const codes = 'af am ar az be bg bn bs ca cs cy da de el en en-GB en-US es es-MX et eu fa fi fr fr-CA ga gl gu he hi hr hu hy id is it ja ka kk km kn ko ku la lt lv mk ml mn mr ms mul my ne nl no pa pl pt pt-BR pt-PT ro ru sk sl sq sr sv sw ta te th tr uk ur uz vi yi zh zxx'.split(' ');
const languages = computed(() => {
  const names = new Intl.DisplayNames(locale.value, { type: 'language' });
  return codes.map(code => ({ code, label: names.of(code) ?? code }))
    .sort((a, b) => a.label.localeCompare(b.label, locale.value));
});
const custom = ref(new Set<number>());
function customLanguage(track: Track) {
  return custom.value.has(track.source_asset_id) || (!!track.language && !codes.includes(track.language));
}
function selectLanguage(track: Track, event: Event) {
  const code = (event.target as HTMLSelectElement).value;
  if (code === 'other') custom.value.add(track.source_asset_id);
  else custom.value.delete(track.source_asset_id);
  track.language = code === 'other' ? '' : code;
}
function generateIsrc(track: Track) {
  if (track.isrc) return;
  const used = new Set(tracks.value.map(item => item.isrc));
  const year = String(new Date().getFullYear()).slice(-2);
  let serial = crypto.getRandomValues(new Uint32Array(1))[0] % 99999;
  do {
    serial = serial % 99999 + 1;
    track.isrc = 'ZZSLV' + year + String(serial).padStart(5, '0');
  } while (used.has(track.isrc));
}
function sync(ids: number[]) {
  const allowed = new Set(ids);
  const kept = tracks.value.filter(track => allowed.has(track.source_asset_id));
  const known = new Set(kept.map(track => track.source_asset_id));
  tracks.value = [...kept, ...ids.filter(id => !known.has(id)).map((id, index) => blank(id, kept.length + index + 1))];
}
async function load() {
  const version = ++generation;
  loading.value = true;
  error.value = '';
  notice.value = '';
  try {
    const data = await request<{ tracks: (Track & { position: number })[] }>(`/api/v1/releases/${props.releaseId}/tracklist`);
    if (version !== generation) return;
    tracks.value = data.tracks.map(item => ({
      source_asset_id: item.source_asset_id, title: item.title, primary_artist: item.primary_artist,
      featuring: item.featuring ?? '', credits: item.credits ?? '', explicit: !!item.explicit,
      language: item.language ?? '', territories: item.territories ?? '', isrc: item.isrc ?? '',
    }));
    // Keep the persisted state as baseline. Newly discovered originals require an explicit save.
    baseline.value = JSON.stringify(tracks.value);
    sync(props.sourceIds);
    suggested.value = JSON.stringify(tracks.value);
  } catch (e) {
    if (version === generation) error.value = e instanceof Error ? e.message : 'Tracklist unavailable.';
  } finally {
    if (version === generation) loading.value = false;
  }
}
function reorder(index: number, direction: -1 | 1) {
  const next = index + direction;
  if (next < 0 || next >= tracks.value.length) return;
  const copy = [...tracks.value];
  [copy[index], copy[next]] = [copy[next], copy[index]];
  tracks.value = copy;
  notice.value = '';
}
async function save() {
  if (!dirty.value || busy.value || !tracks.value.length) return;
  saving.value = true;
  error.value = '';
  notice.value = '';
  try {
    const result = await request<{ draft_version: number }>(`/api/v1/releases/${props.releaseId}/tracklist`, 'PUT', {
      draft_version: props.draftVersion,
      tracks: tracks.value.map(item => ({ ...item, featuring: item.featuring || null,
        credits: item.credits || null, language: item.language || null,
        territories: item.territories || null, isrc: item.isrc || null })),
    });
    baseline.value = JSON.stringify(tracks.value);
    suggested.value = baseline.value;
    emit('saved', result.draft_version);
    notice.value = tr('Tracklist saved.', 'Tracklist salvat.', 'Lista guardada.', 'Liste enregistrée.');
  } catch (e) {
    error.value = e instanceof Error ? e.message : 'Could not save tracklist.';
  } finally {
    saving.value = false;
  }
}
function guard(event: BeforeUnloadEvent) {
  if (!edited.value) return;
  event.preventDefault();
  event.returnValue = '';
}
watch(() => props.releaseId, load, { immediate: true });
watch(sourceKey, () => { if (!edited.value) void load(); else sync(props.sourceIds); });
if (typeof window !== 'undefined') window.addEventListener('beforeunload', guard);
onBeforeUnmount(() => window.removeEventListener('beforeunload', guard));
</script>

<template>
  <section class="tracklist card" aria-labelledby="tracklist-heading">
    <div class="eyebrow">{{ tr('RELEASE TRACKLIST', 'LISTA PIESELOR', 'LISTA DE PISTAS', 'LISTE DES TITRES') }}</div>
    <h2 id="tracklist-heading">{{ tr('Tracks & credits', 'Piese și credite', 'Pistas y créditos', 'Titres et crédits') }}</h2>
    <p>{{ tr('Each uploaded original gets its own title, position and catalog details. Save before distributing.', 'Fiecare fișier audio original primește titlu, poziție și date de catalog. Salvează înainte de distribuție.', 'Ordena y acredita cada pista.', 'Ordonnez et créditez chaque titre.') }}</p>
    <p v-if="loading" role="status">{{ tr('Loading…', 'Se încarcă…', 'Cargando…', 'Chargement…') }}</p>
    <p v-if="error" role="alert" class="tracklist-error">{{ error }}</p>
    <p v-if="!tracks.length && !loading">{{ tr('Upload or import an audio original first.', 'Încarcă sau importă mai întâi un fișier audio original.', 'Importa primero un audio.', 'Importez un fichier audio.') }}</p>
    <form v-else class="tracklist-form" @submit.prevent="save">
      <fieldset v-for="(track, index) in tracks" :key="track.source_asset_id" :disabled="busy" class="track-entry">
        <legend>{{ index + 1 }}. {{ tr('Original', 'Original', 'Original', 'Original') }} #{{ track.source_asset_id }}</legend>
        <div class="track-order"><button type="button" :disabled="busy || index === 0" :aria-label="`Move track ${index + 1} up`" @click="reorder(index,-1)">↑</button><button type="button" :disabled="busy || index === tracks.length - 1" :aria-label="`Move track ${index + 1} down`" @click="reorder(index,1)">↓</button></div>
        <div class="track-fields">
          <label>{{ tr('Track title', 'Titlul piesei', 'Título', 'Titre') }}<input v-model="track.title" maxlength="180" required /></label>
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
            <label :for="'isrc-'+track.source_asset_id">ISRC</label>
            <div class="isrc-row">
              <input :id="'isrc-'+track.source_asset_id" v-model="track.isrc" pattern="[A-Z]{2}[A-Z0-9]{3}[0-9]{7}" maxlength="12" placeholder="ROXXX2600001" />
              <button type="button" :disabled="!!track.isrc" @click="generateIsrc(track)">
                <WandSparkles :size="15" aria-hidden="true" />{{ tr('Generate ISRC', 'Generează ISRC', 'Generar ISRC', 'Générer ISRC') }}
              </button>
            </div>
            <small v-if="!track.isrc || track.isrc.startsWith('ZZSLV')">{{ tr('Generated codes are for demos only.', 'Codurile generate sunt doar pentru demo.', 'Códigos generados solo para demos.', 'Codes générés pour la démo uniquement.') }}</small>
          </div>
          <label class="track-explicit"><input v-model="track.explicit" type="checkbox" /> {{ tr('Explicit lyrics', 'Versuri explicite', 'Letra explícita', 'Paroles explicites') }}</label>
        </div>
      </fieldset>
      <div class="track-actions"><button type="submit" :disabled="busy || !dirty">{{ tr('Save tracklist', 'Salvează lista', 'Guardar lista', 'Enregistrer la liste') }} ↗</button><span v-if="dirty" role="status">{{ tr('Unsaved track changes', 'Modificări nesalvate', 'Cambios sin guardar', 'Modifications non enregistrées') }}</span><span v-else-if="notice" role="status">{{ notice }}</span></div>
    </form>
  </section>
</template>

<style scoped>
.tracklist{min-width:0}.tracklist-form{display:grid;gap:15px;margin-top:18px}.track-entry{min-width:0;border:1px solid var(--border);border-radius:12px;padding:18px;background:var(--muted)}.track-entry legend{padding:0 6px;font-weight:800;font-size:13px}.track-order{display:flex;gap:7px;margin-bottom:12px}.track-order button{min-width:40px;min-height:36px;border:1px solid var(--border);border-radius:7px;background: var(--card);color:var(--foreground)}.track-fields{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:13px}.track-fields label{align-content:start;min-width:0;display:grid;gap:6px;font-size:12px;font-weight:750}.track-fields select,.track-fields input:not([type=checkbox]){width:100%;min-width:0;padding:10px;border:1px solid var(--border);border-radius:8px;background: var(--card);color:var(--foreground)}.track-fields .track-explicit{display:flex;align-items:center;gap:10px}.track-explicit input{width:18px;height:18px}.track-actions{display:flex;flex-wrap:wrap;gap:12px;align-items:center}.track-actions button{background:#10243d;color:white;border:0;border-radius:8px;padding:12px 18px;font-weight:750}.track-actions span{font-size:13px;color:var(--muted-foreground)}.tracklist-error{color:var(--destructive)}@media(max-width:600px){.track-fields{grid-template-columns:1fr}.track-entry{padding:12px}}
.metadata{display:grid;align-content:start;gap:6px;min-width:0}
.metadata small{font-size:12px;color:var(--muted-foreground)}
.isrc-row{display:flex;gap:6px;flex-wrap:wrap}
.isrc-row input{flex:1 1 145px}
.isrc-row button{display:flex;align-items:center;justify-content:center;gap:6px;padding:9px;font-size:12px;font-weight:700;border:1px solid var(--border);background:var(--card);color:var(--foreground);border-radius:8px}
.isrc-row button:disabled{opacity:.55}
</style>
