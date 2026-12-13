<script setup lang="ts">
import ActivityPulse from './ActivityPulse.vue';
import { computed, onBeforeUnmount, ref } from 'vue';
import { ArrowDown, AudioLines, Clapperboard, Image, Play, Trash2, Upload, X } from '@lucide/vue';
import { tr } from '@/lib/i18n';
import { request } from '@/lib/session';
import { clock } from '@/lib/album';

type Asset = { id: number; role: string; mime_type: string; duration_ms: number | null };
const props = defineProps<{
  releaseId: number; title: string; assets: Asset[]; maxBytes: number;
  disabled: boolean; editing: boolean; refresh: () => Promise<void>;
}>();
const emit=defineEmits<{change:[];editVideo:[number]}>();
const base = `/api/v1/releases/${props.releaseId}/assets`;
let disposed = false;
onBeforeUnmount(() => { disposed = true; });
const labels = computed<Record<string, string>>(() => ({
  phone_clip: tr('Phone footage', 'Filmări de telefon', 'Vídeo de móvil', 'Vidéo mobile'),
  bts: tr('Behind the scenes', 'Din culise', 'Entre bastidores', 'Coulisses'),
  music_video: tr('Music video', 'Videoclip', 'Videoclip', 'Clip musical'),
  voice_note: tr('Voice note', 'Notă vocală', 'Nota de voz', 'Note vocale'),
  early_demo: tr('Early demo', 'Demo inițial', 'Primera demo', 'Première démo'),
  stem: 'Stem', instrumental: 'Instrumental',
  mockup: tr('Merch photo','Foto merch','Foto de producto','Photo produit'),
}));
const files = computed(() => props.assets.filter(a => Object.hasOwn(labels.value, a.role)));
const ready = computed(() => props.assets.some(a => ['master','mastered'].includes(a.role) && (a.duration_ms ?? 0) >= 15000)
  && props.assets.some(a => a.role === 'cover'));
const role = ref('phone_clip');
const accept = computed(() => role.value === 'mockup' ? '.png,.jpg,.jpeg'
  : ['phone_clip','music_video','bts'].includes(role.value) ? '.mp4,.mov' : '.mp3,.wav');
const selected = ref<File[]>([]);
const consent = ref(false);
const pending = ref(false);
defineExpose({pending});
const locked = computed(() => pending.value || props.disabled);
const preview = ref<number>();
const message = ref('');
const error = ref('');
const oversize = computed(() => selected.value.find(file => file.size > props.maxBytes));
function discard(index: number) {
  if (locked.value) return;
  selected.value.splice(index, 1);
  consent.value = false;
  error.value = message.value = '';
}
function choose(event?: Event) {
  const input = event?.target as HTMLInputElement | undefined;
  selected.value = Array.from(input?.files ?? []);
  if (input) input.value = '';
  consent.value = false;
  message.value = error.value = '';
}
async function upload() {
  if (locked.value || !consent.value || oversize.value || !selected.value.length) return;
  pending.value = true;
  error.value = '';
  const count = selected.value.length;
  try {
    while (selected.value.length && !disposed) {
      const file = selected.value[0];
      message.value = `${count - selected.value.length + 1} / ${count} · ${file.name}`;
      const data = new FormData();
      data.set('role', role.value);
      data.set('file', file);
      data.set('rights_consent', '1');
      await request(base, 'POST', data);
      selected.value.shift();
    }
    consent.value = false;
    message.value = tr('Files saved', 'Fișiere salvate', 'Archivos guardados', 'Fichiers enregistrés');
  } catch (e) {
    message.value = '';
    error.value = e instanceof Error ? e.message : 'Upload failed';
  } finally {
    try {
      if (!disposed) {
        await props.refresh();
        if(!disposed&&ready.value&&!error.value)emit('change');
      }
    } catch { error.value = tr('Reload the library.', 'Reîncarcă biblioteca.', 'Recarga la biblioteca.', 'Rechargez la bibliothèque.'); }
    pending.value = false;
  }
}
async function remove(asset: Asset) {
  if (locked.value) return;
  message.value = error.value = '';
  if (props.editing) {
    error.value = tr('Save your edit first.', 'Salvează întâi montajul.', 'Guarda el montaje primero.', 'Enregistrez le montage.');
    return;
  }
  if (!confirm(`${tr('Delete permanently?', 'Ștergi definitiv?', '¿Eliminar definitivamente?', 'Supprimer définitivement ?')} ${labels.value[asset.role]} #${asset.id} · ${props.title}`)) return;
  pending.value = true;
  try {
    await request(`${base}/${asset.id}`, 'DELETE');
    if (disposed) return;
    if (preview.value === asset.id) preview.value = undefined;
    await props.refresh();
    message.value = tr('File removed.', 'Fișier șters.', 'Archivo eliminado.', 'Fichier supprimé.');
  } catch (e) {
    error.value = e instanceof Error && e.message.includes('saved Jackpot')
      ? tr('Used in a saved edit or export.', 'Fișier folosit într-un montaj salvat sau exportat.', 'En uso en un montaje o exportación.', 'Utilisé par un montage ou un export.')
      : e instanceof Error ? e.message : 'Delete failed';
  } finally { pending.value = false; }
}
</script>

<template>
  <section id="release-materials" aria-labelledby="materials-heading">
    <header>
      <div><small>JACKPOT · {{ title }}</small>
        <h2 id="materials-heading">{{ tr('Source library', 'Materiale Jackpot', 'Materiales', 'Médias') }} <span>{{ files.length }}</span></h2>
      </div>
      <a v-if="ready" href="#release-ads">{{tr('View ads','Vezi reclamele','Ver anuncios','Voir les annonces')}}</a>
      <a :href="ready ? '/workspace/jackpot?release='+releaseId : '#release-media'">
        {{ ready ? tr('Open editor', 'Deschide editorul', 'Abrir editor', 'Ouvrir le montage') : tr('Master & artwork', 'Master și copertă', 'Máster y portada', 'Master et pochette') }}
        <ArrowDown :size="16" />
      </a>
    </header>
    <form @submit.prevent="upload">
      <select v-model="role" :disabled="locked" :aria-label="tr('Source type','Tip material','Tipo','Type')" @change="choose()">
        <option v-for="(label, key) in labels" :value="key" :key="key">{{ label }}</option>
      </select>
      <label class="picker">
        <Upload :size="17" />{{ tr('Choose files', 'Alege fișiere', 'Elegir archivos', 'Choisir des fichiers') }}
        <input type="file" multiple :accept="accept" :disabled="locked" @change="choose" />
      </label>
      <small>{{ accept.replaceAll('.', '').replaceAll(',', ' / ').toUpperCase() }} · {{ Math.floor(maxBytes / 1048576) }} MiB {{ role === 'mockup' ? '' : '· min. 3 s' }}</small>
      <div v-if="selected.length" class="batch">
        <div v-for="(file,i) in selected" :key="i" class="queued">
          <span>{{ file.name }} · {{ (file.size/1048576).toFixed(1) }} MiB</span>
          <button type="button" :disabled="locked" :title="tr('Remove','Elimină','Eliminar','Retirer')+' '+file.name" @click="discard(i)"><X :size="18" /></button>
        </div>
        <label><input type="checkbox" v-model="consent" :disabled="locked" />
          {{ tr('I have rights to these files.', 'Dețin drepturile asupra acestor fișiere.', 'Tengo derechos sobre estos archivos.', 'Je détiens les droits sur ces fichiers.') }}</label>
        <button class="save" :disabled="locked || !consent || !!oversize"><Upload :size="16" />{{ tr('Upload','Încarcă','Subir','Importer') }} ({{ selected.length }})</button>
      </div>
    </form>
    <p v-if="oversize || error" role="alert">{{ oversize ? tr('File too large', 'Fișier prea mare', 'Archivo demasiado grande', 'Fichier trop volumineux') + ' · ' + oversize.name : error }}</p>
    <ActivityPulse v-if="pending">{{ message || tr('Updating…','Se actualizează…','Actualizando…','Mise à jour…') }}</ActivityPulse>
    <p v-else-if="message" role="status">{{ message }}</p>
    <div v-for="a in files" :key="a.id" class="source">
      <div class="row">
        <component :is="a.mime_type.startsWith('audio') ? AudioLines : a.role === 'mockup' ? Image : Clapperboard" :size="19" />
        <b>{{ labels[a.role] }} <small>#{{ a.id }}</small></b>
        <small v-if="a.duration_ms">{{ clock(a.duration_ms) }}</small>
        <button :aria-expanded="preview === a.id" :title="tr('Preview','Previzualizare','Vista previa','Aperçu')" @click="preview = preview === a.id ? undefined : a.id">
          <X v-if="preview === a.id" :size="17" /><Play v-else :size="17" />
        </button>
        <button class="delete" :disabled="locked" :title="tr('Delete','Șterge','Eliminar','Supprimer')" @click="remove(a)"><Trash2 :size="17" /></button>
      </div>
      <button v-if="a.role==='music_video'&&ready&&(a.duration_ms??0)>=12000" class="edit-video" :disabled="locked" @click="preview=undefined;emit('editVideo',a.id)">
        <Clapperboard :size="16"/>{{tr('Edit music video','Editează videoclipul','Editar videoclip','Monter le clip')}}
      </button>
      <template v-if="preview === a.id">
        <img v-if="a.role === 'mockup'" :src="`${base}/${a.id}/preview`" :alt="labels[a.role]" />
        <audio v-else-if="a.mime_type.startsWith('audio')" :src="`${base}/${a.id}/preview`" controls />
        <video v-else :src="`${base}/${a.id}/preview`" playsinline controls />
      </template>
    </div>
  </section>
</template>

<style scoped>
section { padding: 22px 0; border-block: 1px solid var(--border); scroll-margin: 18px; font-size: 14px; overflow-wrap: anywhere }
header,form,.row,.batch,label,button,a { display:flex; align-items:center; gap:10px }
header,form,.batch { flex-wrap:wrap }
header { justify-content:space-between; margin-bottom:16px }
h2 { font-size:24px; font-weight:850; letter-spacing:0 }
small,h2 span { color:var(--muted-foreground); font-weight:650; font-size:12px }
button,select,.picker,a { min-height:42px; border-radius:8px; font-weight:750; cursor:pointer; padding:0 12px; color:var(--deep-blue); background:var(--ice-blue) }
select { background:var(--card); color:var(--foreground); border:1px solid var(--input); max-width:100% }
.picker { position:relative }
.picker input { position:absolute; inset:0; width:100%; height:100%; opacity:0; cursor:pointer }
.picker:focus-within { outline:2px solid var(--ring) }
.batch { width:100% }
.queued { display:flex;align-items:center;width:100%;gap:8px }
.queued span { min-width:0 }
.batch span { flex:1; min-width:120px }
.save { background:var(--primary); color:var(--primary-foreground) }
button:disabled { opacity:.5; cursor:default }
.source { border-top:1px solid var(--border); padding-block:6px }
form,p { margin-bottom:14px }
.row b { flex:1 }
.row button { background:transparent }
.row button:hover { background:var(--muted) }
.delete,[role=alert] { color:var(--destructive) }
[role=status] { color:var(--success) }
video,audio,img { display:block; max-height:320px; width:min(100%,520px); object-fit:contain; margin:6px auto }
@media(max-width:560px){select,.picker { width:100%;justify-content:center }.row {gap:5px}.row button {padding:0 9px}}
</style>
