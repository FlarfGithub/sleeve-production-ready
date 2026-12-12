<script setup lang="ts">
import LanguagePicker from '@/components/LanguagePicker.vue';
import { tr } from '@/lib/i18n';
import { computed, nextTick, onMounted, onBeforeUnmount, ref } from 'vue';
import { AudioLines, Clapperboard, Globe, LayoutGrid } from '@lucide/vue';
import { request, navigate } from '../lib/session';
import WorkspaceAi from '@/components/WorkspaceAi.vue';
import ReleaseReadiness from '@/components/ReleaseReadiness.vue';
import ReleaseTracklist from '@/components/ReleaseTracklist.vue';
import HubPanel from './HubPanel.vue';
import ReleaseOverview from './ReleaseOverview.vue';
import JackpotEditor from './JackpotEditor.vue';
import AlbumImport from './AlbumImport.vue';
import MasteringPanel from './MasteringPanel.vue';
import type { Design } from '../lib/jackpotEditor';
import type { Distribution } from '../lib/distribution';
type Release = {
  id: number;
  title: string;
  release_type: string;
  created_at: string;
  release_date?: string | null;
  draft_version: number;
  distribution: Distribution;
};
type Asset = { id: number; role: string; mime_type: string; duration_ms: number | null };
type Variant = {
  job_id: number;
  variant_id: string;
  status: string;
  progress_percent: number;
  export_url?: string | null;
};
type Project = { project_id: number; status: string; variants: Variant[] };
const releaseTypes = computed<Record<string, string>>(() => ({
  single: tr('Single', 'Single', 'Sencillo', 'Single'),
  ep: 'EP',
  album: tr('Album', 'Album', 'Álbum', 'Album'),
}));
const assetRoles = computed<Record<string, string>>(() => ({
  master: tr('master', 'master', 'máster', 'master'),
  cover: tr('cover', 'copertă', 'portada', 'pochette'),
  phone_clip: tr('opening clip', 'clip de început', 'clip de apertura', 'clip d’ouverture'),
}));
const renderStatuses = computed<Record<string, string>>(() => ({
  queued: tr('queued', 'în așteptare', 'en cola', 'en attente'),
  running: tr('running', 'în curs', 'en proceso', 'en cours'),
  completed: tr('completed', 'finalizat', 'completado', 'terminé'),
  failed: tr('failed', 'eșuat', 'fallido', 'échec'),
}));
const props = defineProps<{ name: string; userId: number; uploadMaxBytes: number }>();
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
  openingClip = ref<number | null>(null),
  jackpotMode = ref<'automatic' | 'manual'>('automatic'),
  error = ref(''),
  selectionNotice = ref(false),
  busy = ref(false),
  loading = ref(true),
  fileInput = ref<HTMLInputElement | null>(null);
const uploadNotice = ref<'saved' | 'reused' | null>(null);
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
  if (!draftDirty.value) return;
  event.preventDefault();
  event.returnValue = '';
}
function canLeaveDraft() {
  return (!draftDirty.value && !tracklistEditor.value?.isDirty()) || window.confirm(tr(
    'Discard unsaved release or track changes?', 'Renunți la modificările nesalvate ale lansării sau pieselor?',
    '¿Descartar los cambios sin guardar?', 'Abandonner les modifications non enregistrées ?',
  ));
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
  covers = computed(() => assets.value.filter((a) => a.role === 'cover')),
  openingClips = computed(() => assets.value.filter((a) => a.role === 'phone_clip'));
const rendering = computed(() => projects.value.some(p => p.variants.some(v => ['queued', 'running'].includes(v.status))));
const previewRevision = computed(() =>
  projects.value
    .flatMap((p) => p.variants)
    .filter((v) => v.status === 'completed')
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
async function loadReleases() {
  releases.value = (await request<{ releases: Release[] }>('/api/v1/releases')).releases;
}
async function refreshAssets(id: number, version: number) {
  const result = await request<{ assets: Asset[] }>(`/api/v1/releases/${id}/assets`);
  if (version !== epoch) return;
  assets.value = result.assets;
  if (!masters.value.some((a) => a.id === master.value)) master.value = masters.value[0]?.id ?? null;
  if (!covers.value.some((a) => a.id === cover.value)) cover.value = covers.value[0]?.id ?? null;
}
async function refreshProjects(id: number, version: number) {
  const result = await request<{ projects: Project[] }>(`/api/v1/releases/${id}/projects`);
  if (version !== epoch || stopped) return;
  projects.value = result.projects.slice(0, 6);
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
  }, 15000);
}
function writeSelection(id: number, push: boolean) {
  const url = new URL(location.href);
  if (url.searchParams.get('release') === String(id)) return;
  url.searchParams.set('release', String(id));
  if (push) history.pushState(history.state, '', url);
  else history.replaceState(history.state, '', url);
}
async function select(item: Release, push = false) {
  if (release.value?.id !== item.id && !canLeaveDraft()) return;
  if (push) selectionNotice.value = false;
  writeSelection(item.id, push);
  clearTimeout(timer);
  const version = ++epoch;
  release.value = item;
  draftTitle.value = item.title;
  draftType.value = item.release_type;
  draftDate.value = item.release_date?.slice(0, 10) ?? '';
  draftNotice.value = '';
  assets.value = [];
  projects.value = [];
  master.value = null;
  cover.value = null;
  openingClip.value = null;
  file.value = null;
  consent.value = false;
  uploadNotice.value = null;
  if (fileInput.value) fileInput.value.value = '';
  await Promise.all([refreshAssets(item.id, version), refreshProjects(item.id, version)]);
  if (version === epoch) schedule();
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
  });
}
async function masterApproved(assetId: number) {
  if (!release.value) return;
  const id = release.value.id, version = epoch;
  await perform(async () => {
    await refreshAssets(id, version);
    readinessRevision.value++;
    if (version === epoch && masters.value.some(a => a.id === assetId)) master.value = assetId;
  });
}
async function focusRelease() {
  await nextTick();
  document.getElementById('release-heading')?.focus({ preventScroll: false });
}
async function create() {
  await perform(async () => {
    const name = title.value.trim();
    if (!name) return;
    const intent = creation?.title === name && creation.release_type === releaseType.value
      ? creation : { request_id: crypto.randomUUID(), title: name, release_type: releaseType.value };
    rememberCreation(intent);
    const result = await request<{ id: number; distribution: Distribution }>('/api/v1/releases', 'POST', intent);
    rememberCreation(null);
    title.value = '';
    writeSelection(result.id, true);
    await loadReleases();
    const item = releases.value.find((r) => r.id === result.id);
    if (item) {
      await select(item);
      await focusRelease();
    }
  });
}
async function distribute() {
  if (!release.value) return;
  location.assign(`/workspace/distribution?release=${release.value.id}`);
}
function chooseFile(e: Event) {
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
  if (!release.value || !file.value || !consent.value || oversize.value) return;
  const id = release.value.id,
    version = epoch;
  await perform(async () => {
    uploadNotice.value = null;
    const body = new FormData();
    body.append('file', file.value!);
    body.append('role', role.value);
    body.append('rights_consent', '1');
    const result = await request<{ existed: boolean }>(`/api/v1/releases/${id}/assets`, 'POST', body);
    if (version !== epoch) return;
    uploadNotice.value = result.existed ? 'reused' : 'saved';
    file.value = null;
    consent.value = false;
    if (fileInput.value) fileInput.value.value = '';
    await refreshAssets(id, version);
    readinessRevision.value++;
  });
}
async function generate({ cue, design }: { cue: number; design: Design }) {
  if (!release.value || master.value === null || cover.value === null) return;
  const id = release.value.id,
    version = epoch;
  await perform(async () => {
    await request(`/api/v1/releases/${id}/jackpot`, 'POST', {
      recipe_type: 'moving_sleeve',
      asset_selections: { master: { id: master.value }, cover: { id: cover.value },
        ...(openingClip.value !== null ? { phone_clip: { id: openingClip.value } } : {}) },
      design,
      music_cues: { chorus_start_ms: Math.round(cue * 1000) },
    });
    await refreshProjects(id, version);
    schedule();
  });
}
async function generateAutomatically() {
  if (!release.value || (release.value.distribution.revision === null && (!masters.value.length || !covers.value.length))) return;
  const id = release.value.id, version = epoch;
  await perform(async () => {
    await request(`/api/v1/releases/${id}/jackpot`, 'POST', { recipe_type: 'moving_sleeve', mode: 'automatic' });
    await refreshProjects(id, version);
    schedule();
  });
}
onMounted(async () => {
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
      <a class="rail-link active" href="/workspace" aria-current="page">
        <LayoutGrid :size="18" aria-hidden="true" />
        {{ tr('Overview', 'Prezentare generală', 'Vista general', 'Vue d’ensemble') }}
      </a>
      <template v-if="release">
        <a class="rail-link" href="#release-media">
          <AudioLines :size="18" aria-hidden="true" />
          Release Studio
        </a>
        <a class="rail-link" href="#release-jackpot">
          <Clapperboard :size="18" aria-hidden="true" />
          Jackpot
        </a>
        <a class="rail-link" href="#release-hub">
          <Globe :size="18" aria-hidden="true" />
          Artist Hub
        </a>
      </template>
      <a class="rail-link" href="/workspace/albums">Album Engine</a>
      <a class="rail-link" href="/workspace/distribution">↗ &nbsp; {{ tr('Distribution', 'Distribuție', 'Distribución', 'Distribution') }}</a>
      <a class="rail-link" href="/workspace/site">Site builder</a>
      <a class="rail-link" href="/workspace/merch">Merch studio</a>
      <a class="rail-link" href="/workspace/shows">Shows / VIP</a>
      <a class="rail-link" href="/workspace/artist">{{
        tr('Artist website', 'Site-ul artistului', 'Web del artista', 'Site de l’artiste')
      }}</a>
      <a class="rail-link" href="/workspace/tickets"
        >◈ &nbsp; {{ tr('Tickets', 'Bilete', 'Entradas', 'Billets') }}</a
      ><a class="rail-link" href="/account"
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
      <header>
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
          <p>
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
        <a class="outline" href="/workspace/albums"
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
      <div v-if="loading" role="status">
        {{
          tr(
            'Loading your releases…',
            'Se încarcă lansările…',
            'Cargando tus lanzamientos…',
            'Chargement de vos sorties…',
          )
        }}
      </div>
      <div v-else class="grid">
        <section class="card library">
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
            <p v-if="!releases.length">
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
              :disabled="busy"
              @click="perform(() => select(r, true))"
            >
              <span class="disc">◎</span
              ><span
                ><b>{{ r.title }}</b
                ><small
                  >{{ releaseTypes[r.release_type] ?? r.release_type }} ·
                  {{
                    r.distribution.status === 'distributed'
                      ? tr('Live (demo)', 'Live (demo)', 'En vivo (demo)', 'En ligne (démo)')
                      : r.distribution.status === 'needs_correction'
                        ? tr('Needs correction', 'Necesită corecție', 'Requiere corrección', 'Correction requise')
                        : r.distribution.status === 'queued'
                          ? tr('In distribution (demo)', 'În distribuție (demo)', 'En distribución (demo)', 'En distribution (démo)')
                          : tr('Draft', 'Ciornă', 'Borrador', 'Brouillon')
                  }}</small
                ></span
              ><span>↗</span>
            </button>
          </div>
        </section>
        <div class="content" v-if="release">
          <ReleaseReadiness :release-id="release.id" :refresh-key="readinessRevision" />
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
            :has-previews="previewRevision.length > 0"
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
                  <option value="phone_clip">{{ tr('Opening clip (MP4 / MOV)', 'Clip de început (MP4 / MOV)', 'Clip de apertura (MP4 / MOV)', 'Clip d’ouverture (MP4 / MOV)') }}</option>
                </select></label
              ><label
                >{{ tr('Choose file', 'Alege fișierul', 'Elegir archivo', 'Choisir un fichier')
                }}<input
                  ref="fileInput"
                  type="file"
                  :accept="role === 'master' ? 'audio/mpeg,audio/wav,.wav,.mp3' : role === 'phone_clip' ? 'video/mp4,video/quicktime,.mp4,.mov' : 'image/png,image/jpeg'"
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
              <button :disabled="busy || !file || !consent || oversize">
                {{ tr('Upload media', 'Încarcă fișierul', 'Subir archivo', 'Importer le fichier') }} ↗
              </button>
              <p v-if="uploadNotice" role="status">{{ uploadNotice === 'saved'
                ? tr('Private asset saved.', 'Fișierul a fost salvat privat.', 'Archivo privado guardado.', 'Fichier privé enregistré.')
                : tr('Existing private asset is available.', 'Fișierul privat existent este disponibil.', 'El archivo privado existente está disponible.', 'Le fichier privé existant est disponible.') }}</p>
            </form>
            <AlbumImport
              :request-error="requestError"
              :key="'album-' + release.id"
              :release-id="release.id"
              :disabled="busy"
              @imported="imported"
            />
            <div class="assets">
              <div v-for="a in assets" :key="a.id">
                <b>{{ assetRoles[a.role] ?? a.role }}</b><span
                  >{{ a.mime_type }} · #{{ a.id
                  }}<template v-if="a.duration_ms"> · {{ Math.round(a.duration_ms / 1000) }}s</template></span
                >
              </div>
            </div>
          </section>
          <ReleaseTracklist :key="release.id" ref="tracklistEditor" :release-id="release.id" :source-ids="originalMasters.map(a => a.id)" :release-title="release.title" :artist-name="props.name" :draft-version="release.draft_version" :disabled="busy || draftDirty" @saved="version => { if (release) release.draft_version = version; readinessRevision++ }" />
          <MasteringPanel :key="'mastering-' + release.id" :release-id="release.id" :sources="originalMasters" :disabled="busy" @approved="masterApproved" />
          <WorkspaceAi :key="'ai-' + release.id" :release-id="release.id" />
          <section id="release-jackpot" class="card jackpot">
            <div class="eyebrow">03 / JACKPOT</div>
            <h2>{{ tr('Make it move.', 'Dă-i viață.', 'Dale movimiento.', 'Animez votre pochette.') }}</h2>
            <div class="jackpot-modes" role="group" aria-label="Jackpot mode">
              <button type="button" :aria-pressed="jackpotMode === 'automatic'" @click="jackpotMode = 'automatic'">{{ tr('Automatic', 'Automat', 'Automático', 'Automatique') }}</button>
              <button type="button" :aria-pressed="jackpotMode === 'manual'" @click="jackpotMode = 'manual'">{{ tr('Manual', 'Manual', 'Manual', 'Manuel') }}</button>
            </div>
            <p v-if="jackpotMode === 'automatic' && release.distribution.revision !== null">
              {{ tr('Uses the first approved master and cover from revision', 'Folosește primul master aprobat și coperta din revizia', 'Usa el primer máster aprobado y la portada de la revisión', 'Utilise le premier master approuvé et la pochette de la révision') }} {{ release.distribution.revision }}.
            </p>
            <button v-if="jackpotMode === 'automatic'" type="button" :disabled="busy || rendering || (release.distribution.revision === null && (!masters.length || !covers.length))" @click="generateAutomatically">
              {{ tr('Generate 3 drafts', 'Generează 3 variante', 'Generar 3 borradores', 'Générer 3 brouillons') }}
            </button>
            <div v-show="jackpotMode === 'manual'" class="form">
              <label
                >{{
                  tr(
                    'Master (15 seconds minimum)',
                    'Master (minimum 15 secunde)',
                    'Máster (mínimo 15 segundos)',
                    'Master (15 secondes minimum)',
                  )
                }}<select v-model="master" required :disabled="busy">
                  <option :value="null" disabled>
                    {{
                      tr('Choose audio', 'Alege fișierul audio', 'Elegir audio', 'Choisir le fichier audio')
                    }}
                  </option>
                  <option v-for="a in masters" :key="a.id" :value="a.id">
                    {{ tr('Master #', 'Master nr. ', 'Máster n.º ', 'Master n° ') }}{{ a.id }} ·
                    {{ Math.round((a.duration_ms ?? 0) / 1000) }}s
                  </option>
                </select></label
              ><label
                >{{ tr('Cover artwork', 'Copertă', 'Portada', 'Pochette')
                }}<select v-model="cover" required :disabled="busy">
                  <option :value="null" disabled>
                    {{ tr('Choose cover', 'Alege coperta', 'Elegir portada', 'Choisir la pochette') }}
                  </option>
                  <option v-for="a in covers" :key="a.id" :value="a.id">
                    {{ tr('Artwork #', 'Copertă nr. ', 'Portada n.º ', 'Pochette n° ') }}{{ a.id }}
                  </option>
                </select></label
              >
            </div>
            <label v-if="jackpotMode === 'manual' && openingClips.length">
              {{ tr('Opening B footage', 'Filmarea pentru începutul B', 'Vídeo de apertura B', 'Vidéo d’ouverture B') }}
              <select v-model="openingClip" :disabled="busy">
                <option :value="null">{{ tr('Animated artwork', 'Copertă animată', 'Portada animada', 'Pochette animée') }}</option>
                <option v-for="clip in openingClips" :key="clip.id" :value="clip.id">MP4/MOV #{{ clip.id }}</option>
              </select>
            </label>
            <video v-if="jackpotMode === 'manual' && openingClip" class="opening-clip" :src="`/api/v1/releases/${release.id}/assets/${openingClip}/preview`" controls muted playsinline preload="metadata" />
            <JackpotEditor v-if="jackpotMode === 'manual'"
              :key="release.id"
              :release-id="release.id"
              :master-id="master"
              :cover-id="cover"
              :disabled="busy || rendering"
              @update:masterId="master = $event"
              @update:coverId="cover = $event"
              @generate="generate"
            />
            <div v-if="projects.length" class="projects">
              <article v-for="p in projects" :key="p.project_id">
                <h3>
                  {{ tr('Project #', 'Proiect nr. ', 'Proyecto n.º ', 'Projet n° ') }}{{ p.project_id }}
                </h3>
                <div class="variants">
                  <div v-for="v in p.variants" :key="v.job_id || v.variant_id" class="variant">
                    <b>{{ tr('Variant', 'Varianta', 'Variante', 'Variante') }} {{ v.variant_id }}</b
                    ><span>{{ renderStatuses[v.status] ?? v.status }}</span
                    ><progress
                      v-if="['queued', 'running'].includes(v.status)"
                      :value="v.progress_percent"
                      max="100"
                      :aria-label="
                        tr(
                          'Render progress',
                          'Progresul randării',
                          'Progreso de renderizado',
                          'Progression du rendu',
                        ) +
                        ' ' +
                        v.variant_id
                      "
                    ></progress
                    ><video
                      v-if="v.status === 'completed' && v.export_url"
                      :src="v.export_url"
                      controls
                      preload="metadata"
                      playsinline
                    ></video
                    ><a v-if="v.status === 'completed' && v.export_url" :href="v.export_url" download
                      >{{ tr('Download MP4', 'Descarcă MP4', 'Descargar MP4', 'Télécharger le MP4') }} ↓</a
                    >
                  </div>
                </div>
              </article>
            </div>
          </section>
          <HubPanel
            :request-error="requestError"
            id="release-hub"
            :key="release.id"
            :release-id="release.id"
            :preview-revision="previewRevision"
          />
        </div>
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
      </div>
    </main>
  </div>
</template>
<style scoped>
.jackpot-modes { display: flex; gap: .5rem; margin-block: .75rem; }
.jackpot-modes button[aria-pressed=true] { background: var(--accent); color: var(--foreground); }
.opening-clip { display: block; width: min(100%, 320px); margin-block: .75rem; }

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
.workspace .content > section,
.workspace .projects article {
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
  display: flex;
  justify-content: space-between;
  gap: 10px;
  border-bottom: 1px solid var(--border);
  padding: 10px 0;
  text-transform: capitalize;
}
.assets span {
  font-size: 11px;
  color: var(--muted-foreground);
}
.projects article {
  border-top: 1px solid var(--border);
  margin-top: 24px;
  padding-top: 16px;
}
.projects h3 {
  font-weight: 850;
}
.variants {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: 12px;
  margin-top: 10px;
}
.variant {
  display: grid;
  gap: 8px;
  background: var(--background);
  padding: 12px;
  border-radius: 9px;
  min-width: 0;
}
.variant span {
  text-transform: capitalize;
  color: var(--muted-foreground);
}
.variant progress {
  width: 100%;
  accent-color: var(--deep-blue);
}
.variant video {
  width: 100%;
  max-height: 350px;
  background: var(--navy);
  border-radius: 8px;
}
.variant a {
  color: var(--deep-blue);
  font-weight: 800;
}
.alert {
  background: var(--error-bg);
  color: var(--destructive);
  padding: 14px;
  border-radius: 9px;
  margin-bottom: 20px;
}
@media (max-width: 900px) {
  .workspace {
    grid-template-columns: 1fr;
  }
  aside {
    height: auto;
    position: static;
    flex-direction: row;
    align-items: center;
    flex-wrap: wrap;
    padding: 16px;
  }
  .brand {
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
    grid-template-columns: 1fr;
  }
}
@media (max-width: 500px) {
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
