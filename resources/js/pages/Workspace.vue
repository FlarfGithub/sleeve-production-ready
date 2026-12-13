<script setup lang="ts">
import LanguagePicker from '@/components/LanguagePicker.vue';
import { tr } from '@/lib/i18n';
import { defineAsyncComponent, computed, nextTick, onMounted, onBeforeUnmount, ref } from 'vue';
import { AudioLines, Clapperboard, Globe, LayoutGrid, Play, Trash2, X } from '@lucide/vue';
import ActivityPulse from '@/components/ActivityPulse.vue';
import { request, navigate } from '../lib/session';
import WorkspaceAi from '@/components/WorkspaceAi.vue';
import ReleaseReadiness from '@/components/ReleaseReadiness.vue';
import ReleaseTracklist from '@/components/ReleaseTracklist.vue';
import HubPanel from './HubPanel.vue';
import ReleaseOverview from './ReleaseOverview.vue';
import AlbumImport from './AlbumImport.vue';
import JackpotGallery from '@/components/JackpotGallery.vue';
import JackpotMaterials from '@/components/JackpotMaterials.vue';
import type { Summary } from '@/lib/album';
import MasteringPanel from './MasteringPanel.vue';
import type { RenderProject as Project } from '../lib/jackpotStudio';
import type { Distribution } from '../lib/distribution';
const JackpotEditor=defineAsyncComponent(()=>import('./JackpotEditor.vue'));
type Release = {
  source_album_id: number | null;
  id: number;
  title: string;
  release_type: string;
  created_at: string;
  release_date?: string | null;
  draft_version: number;
  distribution: Distribution;
};
type Asset = { id: number; role: string; mime_type: string; duration_ms: number | null };
const releaseTypes = computed<Record<string, string>>(() => ({
  single: tr('Single', 'Single', 'Sencillo', 'Single'),
  ep: 'EP',
  album: tr('Album', 'Album', 'Álbum', 'Album'),
}));
const assetRoles = computed<Record<string, string>>(() => ({
  master: tr('master', 'master', 'máster', 'master'),
  cover: tr('cover', 'copertă', 'portada', 'pochette'),
  ai_insert:'B-roll · fal AI',voice_note:'Voice note', early_demo:'Early demo', music_video:'Music video', bts:'Behind the scenes',
  phone_clip: tr('opening clip', 'clip de început', 'clip de apertura', 'clip d’ouverture'),
}));
const props = defineProps<{ name: string; artistName: string; userId: number; uploadMaxBytes: number }>();
const studio=location.pathname==='/workspace/jackpot';
const dashboard=computed(()=>release.value?'/workspace?release='+release.value.id:'/workspace');
const editorUrl=computed(()=>'/workspace/jackpot?release='+release.value?.id);
const pairReady=ref(false);
function switchStudio(event:Event){
  const field=event.target as HTMLSelectElement;
  const id=field.value;
  field.value=String(release.value?.id);
  location.assign('/workspace/jackpot?release='+id);
}
function openVideo(id:number){location.assign(editorUrl.value+'&video='+id)}
const creationStorageKey = `sleeve:release-create:${props.userId}`;
type PendingCreation = { request_id: string; title: string; release_type: string };
let creation: PendingCreation | null = null;
function rememberCreation(value: PendingCreation | null) {
  creation = value;
  try {
    if (value) sessionStorage.setItem(creationStorageKey, JSON.stringify(value));
    else sessionStorage.removeItem(creationStorageKey);
  } catch {
    // The pending request can still be reused while this page is open.
  }
}
const releases = ref<Release[]>([]),
  release = ref<Release | null>(null),
  assets = ref<Asset[]>([]),
  projects = ref<Project[]>([]);
const title = ref(''),
  releaseType = ref('single'),
  role = ref('master'),
  file = ref<File | null>(null),
  consent = ref(false),
  master = ref<number | null>(null),
  cover = ref<number | null>(null),
  error = ref(''),
  selectionNotice = ref(false),
  busy = ref(false),
  loading = ref(true),
  fileInput = ref<HTMLInputElement | null>(null);
const uploadNotice = ref<'saved' | 'reused' | null>(null);
const materials=ref<InstanceType<typeof JackpotMaterials>>();
const previewAsset = ref<number>();
const mediaError = ref('');
const uploading = ref(false);
const importedPair = ref<{master:number;cover:number}>();
const gallery=ref<InstanceType<typeof JackpotGallery>>();
const hubPanel=ref<InstanceType<typeof HubPanel>>();
const jackpot=ref<InstanceType<typeof JackpotEditor>>();
const readinessRevision = ref(0);
const draftTitle = ref('');
const draftType = ref('single');
const draftDate = ref('');
const draftNotice = ref('');
const tracklistEditor = ref<{ isDirty: () => boolean } | null>(null);
const draftDirty = computed(() => !!release.value && (
  draftTitle.value !== release.value.title || draftType.value !== release.value.release_type
  || draftDate.value !== (release.value.release_date?.slice(0, 10) ?? '')
));
function guardUnsaved(event: BeforeUnloadEvent) {
  if (!draftDirty.value && !jackpot.value?.isDirty() && !materials.value?.pending && !tracklistEditor.value?.isDirty()) return;
  event.preventDefault();
  event.returnValue = '';
}
function canLeaveDraft() {
  return !materials.value?.pending && ((!draftDirty.value && !tracklistEditor.value?.isDirty() && !jackpot.value?.isDirty()) || window.confirm(tr(
    'Discard unsaved release, track or Jackpot changes?', 'Renunți la modificările nesalvate ale lansării, pieselor sau montajului Jackpot?',
    '¿Descartar los cambios sin guardar?', 'Abandonner les modifications non enregistrées ?',
  )));
}
async function saveDraft() {
  if (!release.value || !draftDirty.value) return;
  const selected = release.value;
  await perform(async () => {
    const response = await request<{ release: Pick<Release, 'id' | 'title' | 'release_type' | 'release_date' | 'draft_version'> }>(
      `/api/v1/releases/${selected.id}`, 'PATCH', {
        title: draftTitle.value.trim(), release_type: draftType.value,
        release_date: draftDate.value || null, draft_version: selected.draft_version,
      },
    );
    Object.assign(selected, response.release);
    draftTitle.value = selected.title;
    draftType.value = selected.release_type;
    draftDate.value = selected.release_date?.slice(0, 10) ?? '';
    draftNotice.value = tr('Draft saved.', 'Ciornă salvată.', 'Borrador guardado.', 'Brouillon enregistré.');
  });
}
const oversize = computed(() => (file.value?.size ?? 0) > props.uploadMaxBytes);
const uploadLimit = computed(() => new Intl.NumberFormat(undefined, { maximumFractionDigits: 2 }).format(props.uploadMaxBytes / (1024 * 1024)));
function requestError(message: string) {
  switch (message) {
    case 'This file belongs to a mastering run.':
      return tr('Used in mastering. Keep this original.', 'Păstrează originalul folosit la mastering.', 'Original usado en masterización.', 'Original utilisé pour le mastering.');
    case 'This file belongs to a distribution revision.':
      return tr('Used in a distribution revision.', 'Fișier folosit într-o revizie de distribuție.', 'Archivo utilizado en distribución.', 'Fichier utilisé pour la distribution.');
    case 'This file belongs to a saved Jackpot edit or export.':
      return tr(message, 'Fișier folosit într-un montaj salvat sau exportat.', 'En uso en un montaje o exportación.', 'Utilisé par un montage ou un export.');
    case 'Reload the release before deleting this file.':
      return tr(message, 'Reîncarcă lansarea înainte să ștergi fișierul.', 'Recarga el lanzamiento antes de borrar.', 'Rechargez la sortie avant de supprimer.');
    case 'Unable to refresh.':
      return tr(
        'Unable to refresh.',
        'Nu s-au putut actualiza datele.',
        'No se pudo actualizar.',
        'Actualisation impossible.',
      );
    case 'Unable to load workspace.':
      return tr(
        'Unable to load workspace.',
        'Nu s-a putut încărca spațiul de lucru.',
        'No se pudo cargar el espacio de trabajo.',
        'Impossible de charger l’espace de travail.',
      );
    case 'Request failed.':
      return tr('Request failed.', 'Cererea a eșuat.', 'La solicitud falló.', 'La demande a échoué.');
    case 'Session unavailable. Reload the page.':
      return tr(
        'Session unavailable. Reload the page.',
        'Sesiunea nu este disponibilă. Reîncarcă pagina.',
        'Sesión no disponible. Recarga la página.',
        'Session indisponible. Rechargez la page.',
      );
    case 'Session expired. Reload the page.':
      return tr(
        'Session expired. Reload the page.',
        'Sesiunea a expirat. Reîncarcă pagina.',
        'La sesión ha caducado. Recarga la página.',
        'La session a expiré. Rechargez la page.',
      );
    case 'Sign in again.':
      return tr('Sign in again.', 'Autentifică-te din nou.', 'Vuelve a iniciar sesión.', 'Reconnectez-vous.');
    case 'Too many requests. Try again later.':
      return tr(
        'Too many requests. Try again later.',
        'Prea multe cereri. Încearcă mai târziu.',
        'Demasiadas solicitudes. Inténtalo más tarde.',
        'Trop de demandes. Réessayez plus tard.',
      );
    case 'Service temporarily unavailable.':
      return tr(
        'Service temporarily unavailable.',
        'Serviciul este temporar indisponibil.',
        'Servicio temporalmente no disponible.',
        'Service temporairement indisponible.',
      );
    case 'Could not load album.':
      return tr(
        'Could not load album.',
        'Nu s-a putut încărca albumul.',
        'No se pudo cargar el álbum.',
        'Impossible de charger l’album.',
      );
    case 'Failed to fetch':
      return tr(
        'Failed to fetch',
        'Conexiune eșuată. Verifică rețeaua.',
        'Error de conexión. Comprueba la red.',
        'Échec de la connexion. Vérifiez votre réseau.',
      );
    default:
      return message;
  }
}
let timer: ReturnType<typeof setTimeout> | undefined,
  epoch = 0,
  stopped = false;
const masters = computed(() =>
    assets.value.filter((a) => ['master', 'mastered'].includes(a.role) && a.duration_ms !== null && a.duration_ms >= 15000),
  ),
  originalMasters = computed(() => masters.value.filter((a) => a.role === 'master')),
  covers = computed(() => assets.value.filter((a) => a.role === 'cover'));
const rendering = computed(() => projects.value.some(p => p.variants.some(v => ['queued', 'running'].includes(v.status))));
const previewRevision = computed(() =>
  projects.value
    .flatMap((p) => p.variants)
    .filter((v) => v.status === 'completed' && v.duration_ms === 15000)
    .map((v) => v.job_id)
    .join(','),
);

async function perform(fn: () => Promise<void>) {
  if (busy.value) return;
  busy.value = true;
  error.value = '';
  try {
    await fn();
  } catch (e) {
    error.value = e instanceof Error ? e.message : 'Request failed.';
  } finally {
    busy.value = false;
  }
}
const approvedAlbums = ref<Summary[]>([]);
const unlinked = computed(() => approvedAlbums.value.filter(album =>
  !releases.value.some(item => item.source_album_id === album.id)));
async function loadReleases() {
  releases.value = (await request<{ releases: Release[] }>('/api/v1/releases')).releases;
}
function openAlbum(album: Summary) {
  if (!canLeaveDraft()) return;
  return perform(async () => {
    const result = await request<{ id: number }>(`/api/v1/releases/from-album/${album.id}`, 'POST');
    await loadReleases();
    const item = releases.value.find(row => row.id === result.id);
    if (!item) return;
    await select(item, true, true);
    await nextTick();
    document.getElementById('release-import')?.scrollIntoView({ block: 'center' });
  });
}
let assetRequest=0;
async function refreshAssets(id:number, version:number) {
  const seq=++assetRequest;
  const result=await request<{assets:Asset[]; approvedMasterId?:number}>(`/api/v1/releases/${id}/assets`);
  if (version!==epoch || seq!==assetRequest || stopped) return;
  assets.value=result.assets;
  if (importedPair.value && (!masters.value.some(a => a.id === importedPair.value?.master)
    || !covers.value.some(a => a.id === importedPair.value?.cover))) importedPair.value = undefined;
  master.value=importedPair.value?.master ?? masters.value.find(a=>a.id===result.approvedMasterId)?.id ?? originalMasters.value[0]?.id ?? null;
  cover.value=importedPair.value?.cover ?? covers.value[0]?.id ?? null;
}
async function materialsChanged() {
  if (!release.value) return;
  await refreshAssets(release.value.id,epoch);
}
async function refreshProjects(id: number, version: number) {
  const result = await request<{ projects: Project[] }>(`/api/v1/releases/${id}/projects`);
  if (version !== epoch || stopped) return;
  projects.value = result.projects;
}
function schedule() {
  clearTimeout(timer);
  if (
    stopped ||
    !release.value ||
    !projects.value.some((p) => p.variants.some((v) => ['queued', 'running'].includes(v.status)))
  )
    return;
  const id = release.value.id,
    v = epoch;
  timer = setTimeout(async () => {
    try {
      await refreshProjects(id, v);
    } catch (e) {
      if (v === epoch) error.value = e instanceof Error ? e.message : 'Unable to refresh.';
    }
    if (v === epoch) schedule();
  }, 4500);
}
function writeSelection(id: number, push: boolean) {
  const url = new URL(location.href);
  if (url.searchParams.get('release') === String(id)) return;
  url.searchParams.set('release', String(id));
  url.searchParams.delete('master');
  url.searchParams.delete('cover');
  if (push) history.pushState(history.state, '', url);
  else history.replaceState(history.state, '', url);
}
async function select(item: Release, push = false, confirmed = false) {
  if (release.value?.id === item.id) return focusRelease();
  if (!confirmed && !canLeaveDraft()) {
    if (release.value) writeSelection(release.value.id,false);
    return;
  }
  if (push) selectionNotice.value = false;
  writeSelection(item.id, push);
  clearTimeout(timer);
  const version = ++epoch;
  pairReady.value=false;
  release.value = item;
  draftTitle.value = item.title;
  draftType.value = item.release_type;
  draftDate.value = item.release_date?.slice(0, 10) ?? '';
  draftNotice.value = '';
  role.value = 'master';
  previewAsset.value = undefined;
  mediaError.value = '';
  const params = new URLSearchParams(location.search);
  importedPair.value = params.has('master') && params.has('cover')
    ? {master: Number(params.get('master')), cover: Number(params.get('cover'))} : undefined;
  if (importedPair.value) {
    params.delete('master');
    params.delete('cover');
    history.replaceState(history.state, '', location.pathname+'?'+params+location.hash);
  }
  assets.value = [];
  projects.value = [];
  master.value = null;
  cover.value = null;
  file.value = null;
  consent.value = false;
  uploadNotice.value = null;
  if (fileInput.value) fileInput.value.value = '';
  await Promise.all([refreshAssets(item.id, version), refreshProjects(item.id, version)]);
  if (version === epoch) {
    schedule();
    if (push) await focusRelease();
  }
}
function requestedRelease(): Release | undefined {
  const search = new URLSearchParams(location.search);
  const requested = Number(search.get('release'));
  const match = releases.value.find(r => r.id === requested);
  selectionNotice.value = search.has('release') && !match;
  return match ?? releases.value[0];
}
async function restoreSelection() {
  const item = requestedRelease();
  if (!item || release.value?.id === item.id) return;
  try {
    await select(item);
  } catch (e) {
    error.value = e instanceof Error ? e.message : 'Unable to load workspace.';
  }
}
async function imported(id: number, masterId: number, coverId: number, draftVersion: number) {
  if (release.value?.id !== id) return;
  const version = epoch;
  await perform(async () => {
    await refreshAssets(id, version);
    readinessRevision.value++;
    if (version !== epoch) return;
    if (release.value) release.value.draft_version = draftVersion;
    const listed = releases.value.find(item => item.id === id);
    if (listed) listed.draft_version = draftVersion;
    master.value = masterId;
    cover.value = coverId;
    importedPair.value = {master:masterId,cover:coverId};
    await focusRelease();
  });
}
async function masterApproved(assetId: number) {
  if (!release.value) return;
  const id = release.value.id, version = epoch;
  await perform(async () => {
    await refreshAssets(id, version);
    readinessRevision.value++;
    if (version === epoch && masters.value.some(a => a.id === assetId)) {
      importedPair.value = undefined;
      master.value = assetId;
    }
  });
}
async function focusRelease() {
  await nextTick();
  document.getElementById('pair-heading')?.focus({preventScroll:true});
  document.getElementById('release-ads')?.scrollIntoView({block:'start'});
}
async function create() {
  if(!canLeaveDraft())return;
  await perform(async () => {
    const name = title.value.trim();
    if (!name) return;
    const intent = creation?.title === name && creation.release_type === releaseType.value
      ? creation : { request_id: crypto.randomUUID(), title: name, release_type: releaseType.value };
    rememberCreation(intent);
    const result = await request<{ id: number; distribution: Distribution }>('/api/v1/releases', 'POST', intent);
    rememberCreation(null);
    title.value = '';
    await loadReleases();
    const item = releases.value.find((r) => r.id === result.id);
    if (item) {
      await select(item, true, true);
    }
  });
}
async function distribute() {
  if (!release.value) return;
  location.assign(`/workspace/distribution?release=${release.value.id}`);
}
function chooseUpload(kind:'master'|'cover'){
  if(busy.value)return;
  if(role.value!==kind){role.value=kind;changeRole()}
  document.getElementById('release-media')?.scrollIntoView({block:'start'});
  fileInput.value?.focus({preventScroll:true});
}
function chooseFile(e: Event) {
  mediaError.value = '';
  consent.value = false;
  uploadNotice.value = null;
  file.value = (e.target as HTMLInputElement).files?.[0] ?? null;
}
function changeRole() {
  consent.value = false;
  uploadNotice.value = null;
  file.value = null;
  if (fileInput.value) fileInput.value.value = '';
}
async function upload() {
  if (!release.value || !file.value || !consent.value || oversize.value || busy.value || materials.value?.pending) return;
  mediaError.value = '';
  uploading.value = true;
  const id = release.value.id,
    version = epoch;
  await perform(async () => {
    uploadNotice.value = null;
    const body = new FormData();
    body.append('file', file.value!);
    body.append('role', role.value);
    body.append('rights_consent', '1');
    const result = await request<{ existed: boolean; asset_id: number }>(`/api/v1/releases/${id}/assets`, 'POST', body);
    if (version !== epoch) return;
    uploadNotice.value = result.existed ? 'reused' : 'saved';
    file.value = null;
    consent.value = false;
    if (fileInput.value) fileInput.value.value = '';
    await refreshAssets(id, version);
    if (version!==epoch) return;
    readinessRevision.value++;
    if(role.value==='cover') cover.value=result.asset_id;
    else master.value=result.asset_id;
    if(master.value && cover.value) {
      importedPair.value={master:master.value,cover:cover.value};
      await focusRelease();
    }
    else role.value=master.value?'cover':'master';
  });
  uploading.value = false;
  if (version === epoch) mediaError.value=error.value;
}
async function removePrimary(asset: Asset) {
  const item = release.value;
  if (!item || busy.value || materials.value?.pending) return;
  mediaError.value = '';
  uploadNotice.value = null;
  if (draftDirty.value || tracklistEditor.value?.isDirty() || jackpot.value?.isDirty()) {
    mediaError.value = tr('Save edits first.', 'Salvează întâi modificările.', 'Guarda los cambios.', 'Enregistrez vos modifications.');
    return;
  }
  const label = asset.role === 'master'
    ? tr('Remove audio and draft credits?', 'Ștergi fișierul audio și creditele piesei din ciornă?', '¿Eliminar audio y créditos?', 'Supprimer le son et les crédits ?')
    : tr('Delete artwork?', 'Ștergi coperta?', '¿Eliminar portada?', 'Supprimer la pochette ?');
  if (!window.confirm(label+' #'+asset.id+' · '+item.title)) return;
  const version = epoch;
  await perform(async () => {
    await request('/api/v1/releases/'+item.id+'/assets/'+asset.id,'DELETE',{ draft_version:item.draft_version });
    item.draft_version++;
    if (version!==epoch) return;
    previewAsset.value=undefined;
    assets.value=assets.value.filter(a=>a.id!==asset.id);
    readinessRevision.value++;
    await refreshAssets(item.id,version);
    if (!master.value || !cover.value) role.value=master.value?'cover':'master';
  });
  if (version===epoch) mediaError.value=error.value;
}
async function refreshRenders() {
  if (!release.value) return;
  await refreshProjects(release.value.id,epoch);
  schedule();
}
onMounted(async () => {
  if(!studio&&location.hash==='#release-jackpot'){
    location.replace('/workspace/jackpot'+location.search);
    return;
  }
  window.addEventListener('beforeunload', guardUnsaved);
  try {
    const pending = JSON.parse(sessionStorage.getItem(creationStorageKey) ?? 'null') as PendingCreation | null;
    if (pending && typeof pending.request_id === 'string' && typeof pending.title === 'string'
      && ['single', 'ep', 'album'].includes(pending.release_type)) {
      creation = pending;
      title.value = pending.title;
      releaseType.value = pending.release_type;
    }
  } catch {
    // Loading the workspace is independent of restoring a pending form.
  }
  window.addEventListener('popstate', restoreSelection);
  try {
    await loadReleases();
    const item = requestedRelease();
    if (item) await select(item);
    if(!studio)approvedAlbums.value = (await request<{ data: Summary[] }>('/api/workspace/albums')).data.filter(a => a.status === 'ready');
  } catch (e) {
    error.value = e instanceof Error ? e.message : 'Unable to load workspace.';
  } finally {
    loading.value = false;
    const anchor = location.hash.slice(1);
    if (anchor.startsWith('release-')) nextTick(() => document.getElementById(anchor)?.scrollIntoView());
  }
});
onBeforeUnmount(() => {
  window.removeEventListener('beforeunload', guardUnsaved);
  window.removeEventListener('popstate', restoreSelection);
  stopped = true;
  epoch++;
  clearTimeout(timer);
});
</script>
<template>
  <div class="workspace">
    <aside>
      <a class="brand" href="/">sleeve<span>.</span></a>
      <LanguagePicker />
      <div class="rail-label">
        {{ tr('YOUR WORKSPACE', 'SPAȚIUL TĂU DE LUCRU', 'TU ESPACIO DE TRABAJO', 'VOTRE ESPACE DE TRAVAIL') }}
      </div>
      <a :class="['rail-link',{active:!studio}]" :href="dashboard" :aria-current="!studio?'page':undefined">
        <LayoutGrid :size="18" aria-hidden="true" />
        {{ tr('Overview', 'Prezentare generală', 'Vista general', 'Vue d’ensemble') }}
      </a>
      <template v-if="release">
        <a class="rail-link" :href="dashboard+'#release-media'">
          <AudioLines :size="18" aria-hidden="true" />
          Release Studio
        </a>
        <a :class="['rail-link',{active:studio}]" :href="editorUrl" :aria-current="studio?'page':undefined">
          <Clapperboard :size="18" aria-hidden="true" />
          Jackpot
        </a>
        <a class="rail-link" :href="dashboard+'#release-hub'">
          <Globe :size="18" aria-hidden="true" />
          Artist Hub
        </a>
        <a class="rail-link" :href="'/workspace/pitch?release=' + release.id">Playlist Pitcher</a>
        <a class="rail-link" :href="'/workspace/marketing?release=' + release.id">Sleeve Marketing AI</a>
      </template>
      <a class="rail-link" href="/workspace/albums">Album Engine</a>
      <a class="rail-link" :href="release?'/workspace/distribution?release='+release.id:'/workspace/distribution'">↗ &nbsp; {{ tr('Distribution', 'Distribuție', 'Distribución', 'Distribution') }}</a>
      <a class="rail-link" href="/workspace/site">Site builder</a>
      <a class="rail-link" href="/workspace/merch">Merch studio</a>
      <a class="rail-link" href="/workspace/shows">Shows / VIP</a>
      <a class="rail-link" href="/workspace/artist">{{
        tr('Artist website', 'Site-ul artistului', 'Web del artista', 'Site de l’artiste')
      }}</a>
      <a class="rail-link" href="/workspace/tickets"
        >◈ &nbsp; {{ tr('Tickets', 'Bilete', 'Entradas', 'Billets') }}</a
      ><a class="rail-link" href="/workspace/subscription">{{ tr('Subscription', 'Abonament', 'Suscripción', 'Abonnement') }}</a>
      <a class="rail-link" href="/account"
        >◎ &nbsp;
        {{
          tr('Account security', 'Securitatea contului', 'Seguridad de la cuenta', 'Sécurité du compte')
        }}</a
      >
      <div class="rail-foot">
        <span>{{
          tr('Signed in as', 'Conectat ca', 'Sesión iniciada como', 'Connecté en tant que')
        }}</span><strong>{{ props.name }}</strong
        ><button
          @click="
            perform(async () => {
              const r = await request<{ redirect: string }>('/api/auth/logout', 'POST');
              navigate(r.redirect);
            })
          "
          :disabled="busy"
        >
          {{ tr('Sign out', 'Deconectare', 'Cerrar sesión', 'Se déconnecter') }} ↗
        </button>
      </div>
    </aside>
    <main>
      <header v-if="studio" class="compact studio-head">
        <h1>Jackpot Studio</h1>
        <select v-if="release" aria-label="Release" :value="release.id" @change="switchStudio">
          <option v-for="r in releases" :key="r.id" :value="r.id">{{r.title}}</option>
        </select>
        <a class="outline" :href="dashboard+'#release-ads'">← {{tr('Dashboard','Panou principal','Panel','Tableau de bord')}}</a>
      </header>
      <header v-else :class="{compact:release}">
        <div>
          <div class="eyebrow">
            {{
              tr(
                'YOUR CREATIVE WORKSPACE',
                'SPAȚIUL TĂU DE CREAȚIE',
                'TU ESPACIO CREATIVO',
                'VOTRE ESPACE DE CRÉATION',
              )
            }}
          </div>
          <h1>
            {{ tr('Good to see you,', 'Bine ai revenit,', 'Qué gusto verte,', 'Bonjour,') }}
            <em>{{ props.name }}.</em>
          </h1>
          <p v-if="!release">
            {{
              tr(
                'Your release is just the beginning. Manage its media, visuals, campaigns and live events in one place.',
                'Lansarea e doar începutul. Gestionează fișierele media, imaginile, campaniile și evenimentele live într-un singur loc.',
                'Tu lanzamiento es solo el principio. Gestiona archivos, imágenes, campañas y eventos en directo en un solo lugar.',
                'Votre sortie n’est que le début. Gérez vos médias, visuels, campagnes et concerts au même endroit.',
              )
            }}
          </p>
        </div>
        <a v-if="release" class="outline" href="#release-library">{{tr('Your releases','Lansările tale','Tus lanzamientos','Vos sorties')}} ↘</a>
        <a v-else class="outline" href="/workspace/albums"
          >{{
            tr('Open Album Engine', 'Deschide Album Engine', 'Abrir Album Engine', 'Ouvrir Album Engine')
          }}
          ↗</a
        >
      </header>
      <div v-if="error" class="alert" role="alert">{{ requestError(error) }}</div>
      <div v-if="selectionNotice" class="alert" role="status">{{ tr(
        'The requested release is unavailable. Showing your latest release.',
        'Lansarea cerută nu este disponibilă. Este afișată ultima ta lansare.',
        'El lanzamiento solicitado no está disponible. Se muestra el más reciente.',
        'La sortie demandée est indisponible. La plus récente est affichée.',
      ) }}</div>
      <ActivityPulse v-if="loading">
        {{
          tr(
            'Loading your releases…',
            'Se încarcă lansările…',
            'Cargando tus lanzamientos…',
            'Chargement de vos sorties…',
          )
        }}
      </ActivityPulse>
      <div v-else-if="studio" class="promotion">
        <template v-if="release">
          <JackpotEditor ref="jackpot" id="release-jackpot" :key="'jackpot-'+release.id"
            :release-id="release.id" :title="release.title" :master-id="master" :cover-id="cover" :prefer-selection="!!importedPair"
            :assets="assets" @refresh-assets="refreshAssets(release.id,epoch)" :projects="projects" :disabled="busy || !!materials?.pending" :rendering="rendering" :refresh="refreshRenders" />
        </template>
        <a v-else class="outline" href="/workspace#release-library">{{tr('Create a release','Creează o lansare','Crear lanzamiento','Créer une sortie')}} ↗</a>
      </div>
      <div v-else class="grid">
        <JackpotGallery v-if="release" ref="gallery" :key="'ads-'+release.id" :release-id="release.id"
          :title="release.title" :assets="assets" :projects="projects"
          :selection="{master:master??0,cover:cover??0}" :disabled="busy||!!materials?.pending"
          @upload="chooseUpload" @ready="pairReady=$event" @review="job=>hubPanel?.review(job)" />
        <section id="release-library" class="card library">
          <div class="eyebrow">
            {{ tr('01 / RELEASES', '01 / LANSĂRI', '01 / LANZAMIENTOS', '01 / SORTIES') }}
          </div>
          <h2>{{ tr('Your releases', 'Lansările tale', 'Tus lanzamientos', 'Vos sorties') }}</h2>
          <p>
            {{
              tr(
                'Create a release, upload media, approve mastering, then prepare distribution.',
                'Creează lansarea, încarcă fișierele, aprobă masteringul și pregătește distribuția.',
                'Crea el lanzamiento, sube los archivos, aprueba el mastering y prepara la distribución.',
                'Créez la sortie, importez vos fichiers, approuvez le mastering et préparez la distribution.',
              )
            }}
          </p>
          <form @submit.prevent="create" class="form">
            <label
              >{{ tr('Release title', 'Titlul lansării', 'Título del lanzamiento', 'Titre de la sortie')
              }}<input
                v-model="title"
                :placeholder="
                  tr('Your next record', 'Următorul tău disc', 'Tu próximo disco', 'Votre prochain disque')
                "
                required :disabled="busy"
                maxlength="180" /></label
            ><label
              >{{ tr('Release type', 'Tipul lansării', 'Tipo de lanzamiento', 'Type de sortie')
              }}<select v-model="releaseType" :disabled="busy">
                <option value="single">{{ releaseTypes.single }}</option>
                <option value="ep">{{ releaseTypes.ep }}</option>
                <option value="album">{{ releaseTypes.album }}</option>
              </select></label
            ><button :disabled="busy">
              {{
                tr(
                  'Create release',
                  'Creează lansare',
                  'Crear lanzamiento',
                  'Créer la sortie',
                )
              }}
              ↗</button
            ><small class="demo-note">{{
              tr(
                'Distribution is simulated after you approve your audio masters.',
                'Distribuția este simulată după aprobarea masterelor audio.',
                'La distribución se simula después de aprobar los másters.',
                'La distribution est simulée après l’approbation des masters.',
              )
            }}</small>
          </form>
          <div class="release-list">
            <button v-for="a in unlinked" :key="'approved-' + a.id" type="button" class="release approved-release"
              :disabled="busy" @click="openAlbum(a)">
              <img :src="`/api/workspace/albums/${a.id}/cover`" alt="" loading="lazy" />
              <span><b>{{ a.title }}</b><small>{{ releaseTypes[a.release_type] }} · {{ tr('Approved', 'Aprobat', 'Aprobado', 'Approuvé') }}</small>
                <small>{{ a.artist }} · {{ a.release_date }}</small></span>
              <Clapperboard :size="17" />
            </button>
            <p v-if="!releases.length && !unlinked.length">
              {{
                tr(
                  'Your first release starts here.',
                  'Prima ta lansare începe aici.',
                  'Tu primer lanzamiento empieza aquí.',
                  'Votre première sortie commence ici.',
                )
              }}
            </p>
            <button
              v-for="r in releases"
              :key="r.id"
              class="release"
              :class="{ selected: release?.id === r.id }"
              :disabled="busy || materials?.pending"
              @click="perform(() => select(r, true))"
            >
              <img v-if="r.source_album_id && approvedAlbums.some(a => a.id === r.source_album_id)" :src="`/api/workspace/albums/${r.source_album_id}/cover`" alt="" loading="lazy" />
              <span v-else class="disc">◎</span
              ><span
                ><b>{{ r.title }}</b
                ><small
                  >{{ releaseTypes[r.release_type] ?? r.release_type }} ·
                  <template v-if="r.source_album_id && approvedAlbums.some(a => a.id === r.source_album_id)">{{ tr('Approved privately','Aprobat privat','Aprobado en privado','Approuvé en privé') }} · </template>
                  {{
                    r.distribution.status === 'distributed'
                      ? tr('Live (demo)', 'Live (demo)', 'En vivo (demo)', 'En ligne (démo)')
                      : r.distribution.status === 'needs_correction'
                        ? tr('Needs correction', 'Necesită corecție', 'Requiere corrección', 'Correction requise')
                        : r.distribution.status === 'queued'
                          ? tr('In distribution (demo)', 'În distribuție (demo)', 'En distribución (demo)', 'En distribution (démo)')
                          : r.source_album_id ? tr('Distribution draft','Distribuție în ciornă','Distribución en borrador','Distribution en brouillon')
                            : tr('Draft', 'Ciornă', 'Borrador', 'Brouillon')
                  }}</small
                ></span
              ><span>↗</span>
            </button>
          </div>
        </section>
        <div class="content" v-if="release">
          <ReleaseReadiness :release-id="release.id" :refresh-key="readinessRevision" />
          <AlbumImport v-if="release.source_album_id" id="release-import" class="card"
            :key="'linked-' + release.id" :source-id="release.source_album_id" :release-id="release.id"
            :disabled="busy" @imported="imported" />
          <section class="card draft-editor" aria-labelledby="draft-editor-title">
            <div class="eyebrow">{{ tr('RELEASE DRAFT', 'CIORNA LANSĂRII', 'BORRADOR', 'BROUILLON') }}</div>
            <h2 id="draft-editor-title">{{ tr('Edit release details', 'Editează detaliile lansării', 'Editar lanzamiento', 'Modifier la sortie') }}</h2>
            <p>{{ tr('Save details before distribution. Previous approved revisions are kept.', 'Salvează detaliile înainte de distribuție. Reviziile aprobate anterior se păstrează.', 'Guarda los detalles antes de distribuir.', 'Enregistre les détails avant distribution.') }}</p>
            <form class="form" @submit.prevent="saveDraft">
              <label>{{ tr('Title', 'Titlu', 'Título', 'Titre') }}<input v-model="draftTitle" required maxlength="180" :disabled="busy" @input="draftNotice = ''" /></label>
              <label>{{ tr('Release type', 'Tip lansare', 'Tipo', 'Type') }}<select v-model="draftType" :disabled="busy" @change="draftNotice = ''"><option value="single">Single</option><option value="ep">EP</option><option value="album">Album</option></select></label>
              <label>{{ tr('Planned release date', 'Data planificată', 'Fecha prevista', 'Date prévue') }}<input v-model="draftDate" type="date" :disabled="busy" @input="draftNotice = ''" /></label>
              <button type="submit" :disabled="busy || !draftDirty || !draftTitle.trim()">{{ tr('Save draft', 'Salvează ciorna', 'Guardar borrador', 'Enregistrer le brouillon') }} ↗</button>
            </form>
            <p v-if="draftDirty" role="status">{{ tr('Unsaved changes', 'Modificări nesalvate', 'Cambios sin guardar', 'Modifications non enregistrées') }}</p>
            <p v-else-if="draftNotice" role="status">{{ draftNotice }}</p>
          </section>
          <ReleaseOverview
            :title="release.title"
            :release-type="release.release_type"
            :distribution="release.distribution"
            :busy="busy"
            :has-master="masters.length > 0"
            :has-cover="covers.length > 0"
            :has-previews="pairReady||previewRevision.length > 0"
            @distribute="distribute"
          />
          <section id="release-media" class="card">
            <div class="eyebrow">
              {{
                tr(
                  '02 / STUDIO · MEDIA',
                  '02 / STUDIO · FIȘIERE MEDIA',
                  '02 / STUDIO · MULTIMEDIA',
                  '02 / STUDIO · MÉDIAS',
                )
              }}
            </div>
            <h2>{{ release.title }}</h2>
            <p>
              {{
                tr(
                  'Upload an audio master and cover artwork. Files remain private to your workspace.',
                  'Încarcă masterul audio și coperta. Fișierele rămân private în spațiul tău de lucru.',
                  'Sube un máster de audio y una portada. Los archivos seguirán siendo privados en tu espacio de trabajo.',
                  'Importez un master audio et une pochette. Les fichiers restent privés dans votre espace de travail.',
                )
              }}
            </p>
            <form class="form upload" @submit.prevent="upload">
              <label
                >{{ tr('Media type', 'Tipul fișierului', 'Tipo de archivo', 'Type de fichier')
                }}<select
                  v-model="role"
                  :disabled="busy"
                  @change="changeRole"
                >
                  <option value="master">
                    {{
                      tr(
                        'Audio master (MP3 / WAV)',
                        'Master audio (MP3 / WAV)',
                        'Máster de audio (MP3 / WAV)',
                        'Master audio (MP3 / WAV)',
                      )
                    }}
                  </option>
                  <option value="cover">
                    {{
                      tr(
                        'Cover artwork (PNG / JPEG)',
                        'Copertă (PNG / JPEG)',
                        'Portada (PNG / JPEG)',
                        'Pochette (PNG / JPEG)',
                      )
                    }}
                  </option>
                </select></label
              ><label
                >{{ tr('Choose file', 'Alege fișierul', 'Elegir archivo', 'Choisir un fichier')
                }}<input
                  ref="fileInput"
                  type="file"
                  :accept="role==='master' ? 'audio/mpeg,audio/wav,.wav,.mp3' : 'image/png,image/jpeg'"
                  :disabled="busy"
                  @change="chooseFile"
                  required /></label
              ><label class="check"
                ><input type="checkbox" v-model="consent" :disabled="busy || !file || oversize" required />
                {{
                  tr(
                    'I have the rights to use this file.',
                    'Am dreptul să folosesc acest fișier.',
                    'Tengo derecho a usar este archivo.',
                    'J’ai le droit d’utiliser ce fichier.',
                  )
                }}</label>
              <small>{{ tr('Upload limit on this server', 'Limită de upload pe acest server', 'Límite de carga en este servidor', 'Limite de téléversement sur ce serveur') }} · {{ uploadLimit }} MiB</small>
              <small v-if="oversize" role="alert">{{ tr('This file exceeds the upload limit.', 'Fișierul depășește limita de upload.', 'El archivo supera el límite de carga.', 'Le fichier dépasse la limite de téléversement.') }}</small>
              <button :disabled="busy || materials?.pending || !file || !consent || oversize">
                {{ tr('Upload media', 'Încarcă fișierul', 'Subir archivo', 'Importer le fichier') }} ↗
              </button>
              <p v-if="uploadNotice" role="status">{{ uploadNotice === 'saved'
                ? tr('Private asset saved.', 'Fișierul a fost salvat privat.', 'Archivo privado guardado.', 'Fichier privé enregistré.')
                : tr('Existing private asset is available.', 'Fișierul privat existent este disponibil.', 'El archivo privado existente está disponible.', 'Le fichier privé existant est disponible.') }}</p>
            </form>
            <AlbumImport
              v-if="!release.source_album_id"
              :request-error="requestError"
              :key="'album-' + release.id"
              :release-id="release.id"
              :disabled="busy"
              @imported="imported"
            />
            <ActivityPulse v-if="uploading">{{tr('Checking media…','Se verifică fișierul…','Verificando…','Vérification…')}}</ActivityPulse>
            <p v-if="mediaError" class="error" role="alert">{{requestError(mediaError)}}</p>
            <div class="assets">
              <div v-for="a in assets.filter(a => ['master','mastered','cover'].includes(a.role))" :key="a.id">
                <b>{{ assetRoles[a.role] ?? a.role }}</b><span
                  >{{ a.mime_type }} · #{{ a.id
                  }}<template v-if="a.duration_ms"> · {{ Math.round(a.duration_ms / 1000) }}s</template></span
                >
                <button type="button" :title="tr('Preview','Previzualizare','Vista previa','Aperçu')"
                  :aria-expanded="previewAsset === a.id" @click="previewAsset=previewAsset===a.id?undefined:a.id">
                  <X v-if="previewAsset===a.id" :size="17"/><Play v-else :size="17"/>
                </button>
                <button v-if="a.role !== 'mastered'" class="delete" type="button" :disabled="busy || materials?.pending"
                  :title="tr('Remove','Șterge','Eliminar','Supprimer')" @click="removePrimary(a)"><Trash2 :size="17"/></button>
                <template v-if="previewAsset===a.id">
                  <img v-if="a.role==='cover'" :src="'/api/v1/releases/'+release.id+'/assets/'+a.id+'/preview'" :alt="release.title"/>
                  <audio v-else :src="'/api/v1/releases/'+release.id+'/assets/'+a.id+'/preview'" controls @play="gallery?.pause()"/>
                </template>
              </div>
            </div>
          </section>
          <JackpotMaterials ref="materials" :key="'materials-' + release.id" :release-id="release.id" :title="release.title"
            :assets="assets" :max-bytes="uploadMaxBytes" :disabled="busy" :editing="!!jackpot?.isDirty()"
            :refresh="materialsChanged" @edit-video="openVideo($event)" @change="focusRelease" />
          <ReleaseTracklist :key="release.id" ref="tracklistEditor" :release-id="release.id" :source-ids="originalMasters.map(a => a.id)" :release-title="release.title" :artist-name="props.artistName" :draft-version="release.draft_version" :disabled="busy || draftDirty" @saved="version => { if (release) release.draft_version = version; readinessRevision++ }" />
          <MasteringPanel :key="'mastering-' + release.id" :release-id="release.id" :sources="originalMasters" :disabled="busy" @approved="masterApproved" />
          <WorkspaceAi :key="'ai-' + release.id" :release-id="release.id" />
        </div>
        <section v-else-if="unlinked.length" class="card empty">
          <img class="approved-art" :src="`/api/workspace/albums/${unlinked[0].id}/cover`" alt="" />
          <h2>{{ unlinked[0].title }}</h2>
          <p>{{ unlinked[0].artist }} · {{ releaseTypes[unlinked[0].release_type] }} · {{ unlinked[0].release_date }}</p>
          <button type="button" :disabled="busy" @click="openAlbum(unlinked[0])">
            <Clapperboard :size="17" /> {{ tr('Open in Studio', 'Deschide în Studio', 'Abrir en Studio', 'Ouvrir dans Studio') }}
          </button>
        </section>
        <section v-else class="card empty">
          <div class="disc big">◎</div>
          <h2>
            {{
              tr(
                'Your next record starts here.',
                'Următorul tău disc începe aici.',
                'Tu próximo disco empieza aquí.',
                'Votre prochain disque commence ici.',
              )
            }}
          </h2>
          <p>
            {{
              tr(
                'Start in Studio, finish the masters, then prepare your demo distribution.',
                'Începe în Studio, finalizează masterele, apoi pregătește distribuția demo.',
                'Empieza en Studio, finaliza los másters y prepara la distribución demo.',
                'Commencez dans Studio, finalisez les masters, puis préparez la distribution démo.',
              )
            }}
          </p>
        </section>
        <div v-if="release" class="promotion">
          <HubPanel
            ref="hubPanel"
            :request-error="requestError"
            id="release-hub"
            :key="release.id"
            :release-id="release.id"
            :preview-revision="previewRevision"
          />
        </div>
      </div>
    </main>
  </div>
</template>
<style scoped>
.studio-head{gap:12px;flex-wrap:wrap}.studio-head select{width:auto;max-width:100%;margin-right:auto}
header.compact{align-items:center;padding-bottom:14px;margin-bottom:20px;border-bottom:1px solid var(--border)}
header.compact h1{font-size:26px;margin:0}
header.compact .eyebrow{display:none}
header.compact a{font-size:13px}
#release-library{scroll-margin-top:16px}
.promotion {grid-column:1/-1;min-width:0;display:grid;grid-template-columns:minmax(0,1fr);gap:20px}
.workspace .content {
  min-width: 0;
  grid-template-columns: minmax(0, 1fr);
}
.workspace .rail-link:hover {
  background: #223b64;
  color: white;
}
.workspace .release {
  overflow-wrap: anywhere;
  transition: translate 0.2s var(--sleeve-ease);
}
.workspace .release:hover {
  translate: 3px 0;
}
.workspace .content > section {
  animation: sleeve-rise 0.35s var(--sleeve-ease) backwards;
}
.workspace main {
  margin: 0 auto;
}
.workspace h1,
.workspace .card h2 {
  overflow-wrap: anywhere;
  letter-spacing: 0;
}

.workspace {
  min-height: 100vh;
  display: grid;
  grid-template-columns: var(--rail) 1fr;
  background: var(--background);
  color: var(--foreground);
}
aside {
  position: sticky;
  top: 0;
  height: 100vh;
  overflow-y: auto;
  padding: 28px 20px;
  display: flex;
  flex-direction: column;
  background: var(--navy);
  color: white;
  gap: 12px;
}
.brand {
  font-size: 39px;
  font-weight: 850;
  letter-spacing: -0.09em;
  margin-bottom: 35px;
}
.brand span {
  color: var(--light-blue);
}
.rail-label,
.eyebrow {
  font-size: 10px;
  font-weight: 850;
  letter-spacing: 0.13em;
  color: var(--light-blue);
}
.rail-link {
  display: flex;
  align-items: center;
  gap: 10px;
  padding: 13px;
  border-radius: 8px;
  color: #c1d0e7;
  font-weight: 700;
}
.rail-link.active {
  background: #223b64;
  box-shadow: inset 3px 0 var(--light-blue);
  color: white;
}
.rail-foot {
  margin-top: auto;
  display: grid;
  gap: 8px;
}
.rail-foot span {
  font-size: 11px;
  color: #a6bad7;
}
.rail-foot button {
  background: #223b64;
}
main {
  min-width: 0;
  padding: clamp(20px, 4vw, 48px);
  max-width: 1500px;
  width: 100%;
  margin: auto;
  align-self: start;
}
header {
  display: flex;
  align-items: flex-start;
  justify-content: space-between;
  gap: 15px;
  margin-bottom: 30px;
}
.eyebrow {
  color: var(--deep-blue);
}
h1 {
  font-size: clamp(35px, 4.7vw, 65px);
  font-weight: 850;
  letter-spacing: -0.07em;
  line-height: 1.04;
  margin: 12px 0;
}
h1 em {
  font-family: Allison, cursive;
  font-size: 1.2em;
  color: var(--deep-blue);
  font-weight: 400;
  letter-spacing: 0;
}
p {
  color: var(--muted-foreground);
  line-height: 1.6;
  margin: 8px 0 15px;
}
.grid {
  display: grid;
  grid-template-columns: minmax(230px, 1fr) minmax(0, 2fr);
  gap: 20px;
  align-items: start;
}
.content {
  display: grid;
  gap: 20px;
}
.card {
  background: var(--card);
  border: 1px solid var(--border);
  border-radius: 14px;
  padding: 24px;
  min-width: 0;
}
.card h2 {
  font-size: 26px;
  font-weight: 850;
  letter-spacing: -0.05em;
  margin: 8px 0;
}
.form {
  display: grid;
  gap: 12px;
  margin-top: 18px;
}
label {
  display: grid;
  gap: 6px;
  font-size: 12px;
  font-weight: 750;
}
input:not([type='checkbox']),
select {
  min-width: 0;
  width: 100%;
  border: 1px solid var(--input);
  border-radius: 8px;
  padding: 11px;
  background: var(--card);
  color: var(--foreground);
}
.check {
  display: flex;
  align-items: center;
  font-weight: 500;
  gap: 8px;
}
.check input {
  accent-color: var(--deep-blue);
}
button,
.outline {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  background: var(--navy);
  color: white;
  border-radius: 8px;
  padding: 11px 15px;
  font-weight: 750;
  border: 1px solid var(--navy);
}
button:disabled {
  opacity: 0.5;
  cursor: not-allowed;
}
.outline {
  background: transparent;
  color: var(--foreground);
  white-space: nowrap;
}
.demo-note {
  font-size: 11px;
  color: var(--muted-foreground);
  line-height: 1.45;
}
#release-media,
#release-jackpot,
#release-hub {
  scroll-margin-top: 20px;
}
.release-list {
  display: grid;
  gap: 8px;
  margin-top: 25px;
}
.release {
  display: flex;
  align-items: center;
  gap: 10px;
  text-align: left;
  background: var(--background);
  color: var(--foreground);
  border: 1px solid var(--border);
  justify-content: flex-start;
}
.release.selected {
  background: var(--ice-blue);
  border-color: var(--light-blue);
}
.release img { width: 44px; height: 44px; object-fit: cover; border-radius: 6px; flex: none }
.approved-release small:first-of-type { color: var(--success) }
.approved-art { display:block; width:min(220px,100%); aspect-ratio:1; margin:0 auto 18px; border-radius:8px }
.empty h2 { overflow-wrap:anywhere }
.empty button { display:inline-flex; gap:8px; align-items:center }
#release-import { scroll-margin: 24px }
.release span:nth-child(2) {
  flex: 1;
  min-width: 0;
  overflow-wrap: anywhere;
}
.release small {
  display: block;
  color: var(--muted-foreground);
  text-transform: capitalize;
}
.disc {
  display: grid;
  place-items: center;
  background: var(--navy);
  color: var(--light-blue);
  width: 35px;
  height: 35px;
  border-radius: 50%;
  font-size: 23px;
  flex-shrink: 0;
}
.big {
  width: 80px;
  height: 80px;
  font-size: 45px;
  margin: auto;
}
.empty {
  text-align: center;
  padding: 65px 20px;
}
.assets {
  display: grid;
  gap: 8px;
  margin-top: 18px;
}
.assets > div {
  flex-wrap:wrap;
  align-items:center;
  display: flex;
  justify-content: space-between;
  gap: 10px;
  border-bottom: 1px solid var(--border);
  padding: 10px 0;
  text-transform: capitalize;
}
.assets span {
  flex:1;
  overflow-wrap:anywhere;
  font-size: 11px;
  color: var(--muted-foreground);
}
.assets button { min-height:40px;min-width:40px;padding:6px;background:var(--muted);color:var(--foreground);display:grid;place-items:center }
.assets button.delete { color:var(--destructive) }
.assets img,.assets audio { width:100%;max-height:260px;object-fit:contain }
@media (max-width: 900px) {
  aside .brand,aside :deep(.language-picker),aside .rail-link.active { display:none }
  .workspace {
    grid-template-columns: minmax(0,1fr);
  }
  aside {
    height: auto;
    position: static;
    flex-direction: row;
    align-items: center;
    flex-wrap: nowrap;
    overflow-x:auto;
    white-space:nowrap;
    padding: 10px 16px;
  }
  .brand {
    font-size:30px;
    margin: 0 auto 0 0;
  }
  .rail-label,
  .rail-foot span,
  .rail-foot strong {
    display: none;
  }
  .rail-foot {
    margin: 0;
  }
  .grid {
    grid-template-columns: minmax(0,1fr);
  }
}
@media (max-width: 500px) {
  header.compact{justify-content:flex-end;margin-bottom:10px;padding-bottom:10px}
  header.compact>div{display:none}
  header.compact a{padding:6px 10px}
  header {
    flex-wrap: wrap;
  }
  .variants {
    grid-template-columns: 1fr;
  }
  .card {
    padding: 18px;
  }
}
</style>
