<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from "vue";
import { Head } from "@inertiajs/vue3";
import {
  Sparkles,
  AudioLines,
  Download,
  ArrowDown,
  ArrowUp,
  Check,
  Upload,
  ArrowUpRight,
  ImagePlus,
  GripVertical,
  RotateCcw,
  Music2,
  Pencil,
  Play,
  Plus,
  Save,
  Trash2,
  X,
} from "@lucide/vue";
import { request } from "../lib/session";
import {
  clock,
  detailsChanged,
  fileTitle,
  formats,
  moveTrack,
  nextTrack,
  uploadBatch,
  uploadIssues,
  dropOrder,
  type Album,
  type Details,
  type Summary,
  type Track,
  type TrackFields,
} from "../lib/album";
import TrackCatalogFields from "@/components/TrackCatalogFields.vue";
import Destinations from "./Destinations.vue";
import ReleaseHandoff from "@/components/ReleaseHandoff.vue";

import type { CoverDraft } from "@/lib/coverDesign";
import CoverTile from "../components/CoverTile.vue";
import AlbumCoverStudio from "../components/AlbumCoverStudio.vue";
import AlbumTimeline from "../components/AlbumTimeline.vue";
import { tr } from "@/lib/i18n";
import { albumIssue } from "@/lib/albumCopy";

const props = defineProps<{ name: string }>();
const base = "/api/workspace/albums";
const library = ref<Summary[]>([]);
const album = ref<Album>();
const url = computed(() => `${base}/${album.value?.id}`);
const revision = ref(Date.now());
const coverChanged = ref(false);
const studio = ref<InstanceType<typeof AlbumCoverStudio>>();
const coverMode = ref<"upload" | "studio">("upload");
const busy = ref(false);
const consent = ref(false);
const attempted = ref(false);
const detailsForm = ref<HTMLFormElement>();
const error = ref("");
const message = ref<() => string>(() => "");

const blank = (): Details => ({ title: "", artist: props.name, release_date: null, release_type: "album" });
const form = ref(blank());
const maxTracks = computed(() => formats[form.value.release_type].max);
const minTracks = computed(() => formats[form.value.release_type].min);
const newRelease = computed(() => tr('New release', 'Lansare nouă', 'Nuevo lanzamiento', 'Nouvelle sortie'));
const editing = ref<number>();
const draft = ref<TrackFields>();
const initialTrack = ref("");
function editTrack(track: Track) {
  const c = track.catalog;
  editing.value = track.id;
  draft.value = {
    title: track.title, primary_artist: c?.primary_artist ?? form.value.artist,
    credits: c ? c.credits ?? "" : form.value.artist, featuring: c?.featuring ?? "",
    explicit: !!c?.explicit, language: c?.language ?? "", territories: c?.territories ?? "", isrc: c?.isrc ?? "",
  };
  initialTrack.value = JSON.stringify(draft.value);
}
function saveTrack() {
  if (!draft.value || !trackChanged.value || editing.value === undefined) return;
  const { title, ...catalog } = draft.value;
  return change(`/tracks/${editing.value}`, "PATCH", { title, catalog });
}
const dirty = computed(() => detailsChanged(form.value, album.value ?? blank()));
const trackChanged = computed(() => editing.value !== undefined && JSON.stringify(draft.value) !== initialTrack.value);
function guardTrack(event: BeforeUnloadEvent) {
  if (trackChanged.value || dirty.value || retry.value || coverChanged.value || importing.value) event.preventDefault();
}
onMounted(() => window.addEventListener("beforeunload", guardTrack));
onBeforeUnmount(() => window.removeEventListener("beforeunload", guardTrack));
const detailsLocked = computed(() => busy.value || editing.value !== undefined);
const locked = computed(() => detailsLocked.value || dirty.value);
const includeDesign = computed(() => coverMode.value === 'studio' &&
  (!album.value?.has_cover || coverChanged.value));
const checklist = computed(() => album.value ? uploadIssues(album.value, form.value, includeDesign.value) : {});

const current = ref<number>();
const player = ref<HTMLAudioElement>();
const playing = ref(false);
const active = computed(() => album.value?.tracks.find((t) => t.id === current.value));
const autoMaster = ref(false);
const version = ref<'original' | 'master'>('original');
const matched = ref(false);
const auditionGain = computed(() => {
  const m = active.value?.master_metrics;
  if (!matched.value || !m) return 1;
  const difference = m.output_lufs - m.input_lufs;
  return Math.min(1, 10 ** ((version.value === 'master' ? -difference : difference) / 20));
});
const originalLabel = computed(() => tr('Original', 'Original', 'Original', 'Original'));
const useOriginal = computed(() => tr('Use original', 'Folosește originalul', 'Usar original', 'Utiliser l’original'));
const refreshingFailed = ref(false);

watch([album, busy], ([record, saving], _, cleanup) => {
  if (!record || saving || !record.tracks.some(t => t.master_status === 'queued' || t.master_status === 'running')) {
    refreshingFailed.value = false;
    return;
  }
  let cancelled = false;
  let timer = setTimeout(refresh, 2500);
  cleanup(() => { cancelled = true; clearTimeout(timer); });
  async function refresh() {
    try {
      const data = await request<Album>(url.value);
      if (cancelled || album.value !== record || busy.value) return;
      refreshingFailed.value = false;
      // Preserve the form, cover draft, rights checkbox and ongoing audition.
      album.value = data;
    } catch {
      if (cancelled) return;
      refreshingFailed.value = true;
      timer = setTimeout(refresh, 8000);
    }
  }
});

function chooseAudio(track: Track, action: 'original' | 'master' | 'retry') {
  return act(async () => {
    album.value = await request<Album>(`${url.value}/tracks/${track.id}/mastering`, 'POST', { action });
    const index = library.value.findIndex(item => item.id === album.value?.id);
    if (index >= 0) library.value[index] = album.value;
    consent.value = false;
  });
}

async function act(task: () => Promise<void>) {
  if (busy.value) return;
  busy.value = true;
  error.value = "";
  message.value = () => "";
  try {
    await task();
  } catch (e) {
    error.value = e instanceof Error ? e.message : tr('Could not save changes.', 'Nu am putut salva modificările.', 'No se pudieron guardar los cambios.', 'Impossible d’enregistrer les modifications.');
    message.value = () => "";
  } finally {
    busy.value = false;
  }
}

function open(record?: Album) {
  const switched = album.value?.id !== record?.id;
  if (switched || !record?.tracks.some((track) => track.id === current.value)) stop();
  editing.value = undefined;
  consent.value = false;
  attempted.value = false;
  album.value = record;
  form.value = record
    ? { title: record.title, artist: record.artist, release_date: record.release_date ?? null, release_type: record.release_type ?? "album" }
    : blank();
  if (record) {
    const index = library.value.findIndex((item) => item.id === record.id);
    if (index === -1) library.value.unshift(record);
    else library.value[index] = record;
  }
  if (switched) {
    autoMaster.value = false;
    coverChanged.value = false;
    coverMode.value = "upload";
    retry.value = undefined;
    resetDrag();
    history.replaceState(
      history.state,
      "",
      "/workspace/albums" + (record ? `?album=${record.id}` : "?new=1"),
    );
  }
}

function select(id?: number) {
  if (busy.value || (id !== undefined && id === album.value?.id)) return;
  if ((coverChanged.value || dirty.value || trackChanged.value || retry.value) && !confirm(tr('Discard unsaved edits and pending uploads?', 'Renunți la modificările nesalvate și la fișierele în așteptare?', '¿Descartar cambios sin guardar y archivos pendientes?', 'Abandonner les modifications et les fichiers en attente ?'))) return;
  return act(async () =>
    open(id === undefined ? undefined : await request<Album>(`${base}/${id}`)),
  );
}

function selectFromLibrary(event: Event) {
  const input = event.target as HTMLSelectElement;
  const value = input.value;
  // Keep the committed selection until the request succeeds, even on cancel or failure.
  input.value = String(album.value?.id ?? "");
  return select(value === "" ? undefined : Number(value));
}

onMounted(() =>
  act(async () => {
    library.value = (await request<{ data: Summary[] }>(base)).data;
    const id = Number(new URLSearchParams(location.search).get("album"));
    const item = new URLSearchParams(location.search).has('new') ? undefined
      : library.value.find((a) => a.id === id) ?? library.value[0];
    if (item) open(await request<Album>(`${base}/${item.id}`));
  }),
);

function saveDetails() {
  const data = { ...form.value, release_date: form.value.release_date || null };
  return request<Album>(album.value ? url.value : base, album.value ? "PATCH" : "POST", data);
}

async function savePendingDetails() {
  if (!dirty.value) return;
  const saved = await saveDetails();
  const confirmed = consent.value;
  open(saved);
  consent.value = confirmed;
}

function save() {
  if (detailsLocked.value || (album.value && !dirty.value)) return;
  return act(async () => {
    const created = !album.value;
    open(await saveDetails());
    if (created) await nextTick(() => document.getElementById("artwork")?.scrollIntoView({block:"start"}));
    message.value = () => tr('Album saved.', 'Album salvat.', 'Álbum guardado.', 'Album enregistré.');
  });
}

function change(path: string, method = "POST", body?: object) {
  return act(async () => {
    const record = await request<Album>(url.value + path, method, body);
    open(record);
    message.value = () =>
      path === "/distribution"
        ? `${tr('Simulation only', 'Doar simulare', 'Solo simulación', 'Simulation uniquement')} · ${tr('Destinations', 'Destinații', 'Destinos', 'Destinations')}: ${record.distribution.platforms.length}`
        : tr('Changes saved.', 'Modificări salvate.', 'Cambios guardados.', 'Modifications enregistrées.');
  });
}

const retry = ref<ReturnType<typeof uploadBatch>>();
const importing = ref('');
function openWorkspace(trackId?: number, extra = false, all = false) {
  const record = album.value;
  if (!record || dirty.value || coverChanged.value || retry.value || editing.value !== undefined) return;
  return act(async () => {
    const result = await request<{ id: number }>(`/api/v1/releases/from-album/${record.id}`, 'POST');
    const target = new URL('/workspace/albums', location.origin);
    target.searchParams.set('release', String(result.id));
    target.hash = 'release-import';
    if (all) {
      try {
        for (const [i, track] of record.tracks.entries()) {
          importing.value = `${i+1} / ${record.tracks.length} · ${track.title}`;
          await request(`/api/v1/releases/${result.id}/album-track`, 'POST', {
            album_id: record.id, track_id: track.id, rights_consent: true,
          });
        }
      } catch (e) {
        throw new Error(importing.value + ' · ' + (e instanceof Error ? e.message : 'Import failed'));
      } finally {
        importing.value = '';
      }
      target.hash = 'release-mastering';
    } else if (trackId) {
      const copied = await request<{master_id:number;cover_id:number}>(`/api/v1/releases/${result.id}/album-track`, 'POST', {
        album_id: record.id, track_id: trackId, rights_consent: true,
      });
      target.searchParams.set('master', String(copied.master_id));
      target.searchParams.set('cover', String(copied.cover_id));
      target.hash = extra ? 'release-materials' : 'release-ads';
    }
    location.assign(target.href);
  });
}
function submitUpload() {
  if (busy.value || album.value?.status !== 'draft') return;
  attempted.value = true;
  if (editing.value !== undefined || retry.value || !consent.value ||
      Object.keys(checklist.value).length || !detailsForm.value?.reportValidity()) return;
  return act(async () => {
    // Start the export before busy disables the editor. Never approve a failed render.
    const artwork = includeDesign.value ? await studio.value?.prepareCover() : undefined;
    if (includeDesign.value && !artwork) {
      throw new Error(tr('Cover unavailable. Check the design or upload an image.', 'Coperta nu poate fi salvată. Verifică designul sau încarcă o imagine.', 'Revisa el diseño de portada o sube una imagen.', 'Vérifiez la pochette ou importez une image.'));
    }
    await savePendingDetails();
    if (artwork) {
      const confirmed = consent.value;
      await storeCover(artwork.blob, artwork.draft);
      consent.value = confirmed;
    }
    if (!album.value || Object.keys(album.value.issues).length) {
      attempted.value = true;
      return;
    }
    open(await request<Album>(url.value + '/ready', 'POST', { rights_consent: consent.value }));
    await nextTick();
    document.getElementById('release-next')?.scrollIntoView({block:'center'});
    message.value = () => tr('Upload complete · Private', 'Încărcare finalizată · Privat', 'Carga completada · Privado', 'Envoi terminé · Privé');
  });
}

function upload(event: Event, kind: "cover" | "audio") {
  const input = event.target as HTMLInputElement;
  const files = Array.from(input.files ?? []);
  input.value = "";
  if (!files.length || detailsLocked.value || !album.value) return;
  if (kind === "audio") {
    if (retry.value) return;
    if (files.some(file => file.size > 200 * 1024 ** 2)) {
      error.value = tr('Maximum track size is 200 MiB.', 'O piesă poate avea cel mult 200 MiB.', 'Máximo 200 MiB por pista.', '200 MiB maximum par piste.');
      return;
    }
    if (files.length > maxTracks.value - album.value.tracks.length) {
      error.value = `${formats[form.value.release_type].name} · ${tr('Track limit', 'Limită de piese', 'Límite de pistas', 'Limite de pistes')}: ${maxTracks.value}`;
      return;
    }
    return resume(files);
  }
  if (coverChanged.value && !confirm(tr('Replace the unsaved design?', 'Înlocuiești designul nesalvat?', '¿Reemplazar el diseño sin guardar?', 'Remplacer la création non enregistrée ?'))) return;
  return saveCover(files[0]);
}

async function storeCover(cover: Blob, draft?: CoverDraft) {
  const data = new FormData();
  data.set('cover', cover, cover instanceof File ? cover.name : 'sleeve-cover.png');
  if (draft) {
    data.set('design', JSON.stringify(draft.layout));
    for (const layer of ['photo', 'logo'] as const) {
      if (draft[layer]) data.set(layer, draft[layer], layer);
    }
  }
  open(await request<Album>(url.value + '/cover', 'POST', data));
  coverChanged.value = false;
  revision.value = Math.max(Date.now(), revision.value + 1);
}

function saveCover(cover: Blob, draft?: CoverDraft) {
  if (detailsLocked.value || !album.value || !detailsForm.value?.reportValidity()) return;
  return act(async () => {
    await savePendingDetails();
    await storeCover(cover, draft);
    message.value = () => tr('Cover saved.', 'Copertă salvată.', 'Portada guardada.', 'Pochette enregistrée.');
  });
}

function resume(files?: File[]) {
  if (detailsLocked.value || !album.value || !detailsForm.value?.reportValidity()) return;
  const endpoint = url.value + '/tracks';
  return act(async () => {
    if (files) retry.value = uploadBatch(files, autoMaster.value);
    const queue = retry.value;
    if (!queue) return;
    await savePendingDetails();
    await queue.run(async ({file, id, autoMaster}) => {
      const remaining = queue.pending.length;
      message.value = () => `${tr('Remaining', 'Rămase', 'Pendientes', 'Restantes')}: ${remaining} · ${file.name}`;
      open(await request<Album>(endpoint, 'PUT', file, undefined, {
        'X-Upload-Id': id,
        'X-Auto-Master': autoMaster ? '1' : '0',
        'X-Track-Title': encodeURIComponent(fileTitle(file.name)),
      }));
    });
    retry.value = undefined;
    message.value = () => tr('Upload complete.', 'Încărcare finalizată.', 'Carga completada.', 'Envoi terminé.');
  });
}

const dragged = ref<number>();
const over = ref<number>();
function resetDrag() { dragged.value = over.value = undefined; }
function startDrag(e: DragEvent, id: number) {
  if (locked.value || !e.dataTransfer) return e.preventDefault();
  dragged.value = id;
  e.dataTransfer.effectAllowed = 'move';
  e.dataTransfer.setData('text/plain', String(id));
}
function onDrop(id: number) {
  const source = dragged.value;
  resetDrag();
  if (locked.value || source === undefined || !album.value) return;
  const order = dropOrder(album.value.tracks.map(t => t.id), source, id);
  if (order) change('/tracks/order', 'PUT', {track_ids: order});
}

function move(from: number, to: number) {
  if (album.value)
    change("/tracks/order", "PUT", {
      track_ids: moveTrack(
        album.value.tracks.map((t) => t.id),
        from,
        to,
      ),
    });
}
function remove(track?: Track) {
  if (!confirm(`${tr('Delete permanently', 'Ștergi definitiv', 'Eliminar definitivamente', 'Supprimer définitivement')} «${track?.title ?? album.value?.title}»?`)) return;
  if (track) return change(`/tracks/${track.id}`, "DELETE");
  return act(async () => {
    await request(url.value, "DELETE");
    library.value = library.value.filter((a) => a.id !== album.value?.id);
    open();
    message.value = () => tr('Album deleted.', 'Album șters.', 'Álbum eliminado.', 'Album supprimé.');
  });
}

function stop() {
  player.value?.pause();
  current.value = undefined;
  playing.value = false;
}
onBeforeUnmount(stop);

async function play(track?: Track, audition?: 'original' | 'master') {
  if (!track) return stop();
  const same = current.value === track.id;
  const target = audition ?? (track.use_master ? 'master' : 'original');
  const seek = same && version.value !== target ? player.value?.currentTime : undefined;
  if (!same || version.value !== target) stop();
  version.value = target;
  current.value = track.id;
  await nextTick();
  const audio = player.value;
  if (!audio || current.value !== track.id) return;
  if (seek) audio.currentTime = seek;
  try {
    await audio.play();
  } catch (e) {
    if (
      audio !== player.value ||
      current.value !== track.id ||
      (e instanceof Error && e.name === "AbortError")
    )
      return;
    stop();
    error.value = tr('This track could not be played in this browser.', 'Browserul nu a putut reda piesa.', 'Este navegador no pudo reproducir la pista.', 'Ce navigateur n’a pas pu lire la piste.');
  }
}
</script>
<template>
  <Head title="Release Studio" />
  <main class="albums" :class="{ designing: album && coverMode === 'studio' }">
    <header>
      <h1>Release Studio<span>.</span></h1>
      <select
        :aria-label="tr('Album library', 'Bibliotecă de albume', 'Biblioteca de álbumes', 'Bibliothèque d’albums')"
        :value="album?.id ?? ''"
        :disabled="busy"
        @change="selectFromLibrary"
      >
        <option value="">{{ newRelease }}</option>
        <option v-for="a in library" :key="a.id" :value="a.id">
          {{ a.title }} · {{ formats[a.release_type ?? 'album'].name }} · {{ a.artist }}
        </option>
      </select>
      <button :disabled="busy" @click="select()"><Plus />{{ newRelease }}</button>
    </header>
    <div v-if="busy || error || message()" class="notice" aria-live="polite">
      <span v-if="error" role="alert">{{ error }}</span
      ><template v-else>{{ message() || (busy ? tr('Loading…', 'Se încarcă…', 'Cargando…', 'Chargement…') : "") }}</template>
    </div>
    <nav class="steps" aria-label="Release Studio">
      <a href="#details" :class="{complete:album}">01 {{tr('Details','Detalii','Detalles','Détails')}}</a>
      <a :href="album?'#artwork':undefined" :class="{complete:album?.has_cover}">02 {{tr('Artwork','Copertă','Portada','Pochette')}}</a>
      <a :href="album?'#audio':undefined" :class="{complete:album && album.tracks.length >= minTracks}">03 Audio</a>
      <a :href="album?'#approval':undefined" :class="{complete:album?.status==='ready'}">04 {{tr('Review','Verificare','Revisar','Vérification')}}</a>
      <a :href="album?.status==='ready'?'#release-next':undefined">05 Mastering · {{tr('Distribution','Distribuție','Distribución','Distribution')}}</a>
      <a :href="album?.status==='ready'?'#release-next':undefined">06 Jackpot · Hub</a>
    </nav>
    <div class="desk" :class="{ 'design-desk': coverMode === 'studio' && !!album }">
        <form id="details" ref="detailsForm" @submit.prevent="save">
          <h2>{{ album ? formats[form.release_type].name : newRelease }}</h2>
          <fieldset class="release-types" :disabled="detailsLocked || !!retry">
            <legend>{{ tr('Release type', 'Tipul lansării', 'Tipo de lanzamiento', 'Type de sortie') }}</legend>
            <div>
              <label v-for="(format, key) in formats" :key="key">
                <input type="radio" name="release_type" v-model="form.release_type" :value="key" :disabled="!!album && album.tracks.length > format.max" />
                <span class="format-option">
                  <strong><Check aria-hidden="true" />{{ format.name }}</strong>
                  <span>{{ format.min === format.max ? `1 ${tr('track', 'piesă', 'pista', 'piste')}` : `${format.min}–${format.max} ${tr('tracks', 'piese', 'pistas', 'pistes')}` }}</span>
                </span>
              </label>
            </div>
          </fieldset>
          <label
            >{{ tr('Title', 'Titlu', 'Título', 'Titre') }}<input
              required
              maxlength="160"
              v-model.trim="form.title"
              :disabled="detailsLocked"
          /></label>
          <div class="pair">
            <label
              >{{ tr('Artist', 'Artist', 'Artista', 'Artiste') }}<input
                required
                maxlength="160"
                v-model.trim="form.artist"
                :disabled="detailsLocked"
            /></label>
            <label
              >{{ tr('Release date', 'Data lansării', 'Fecha de lanzamiento', 'Date de sortie') }}<input type="date" v-model="form.release_date" :disabled="detailsLocked"
            /></label>
          </div>
          <div class="actions">
            <button :disabled="detailsLocked || (!!album && !dirty)">
              <Save />{{ album ? tr('Save details', 'Salvează detaliile', 'Guardar detalles', 'Enregistrer les détails') : tr('Create release', 'Creează lansarea', 'Crear lanzamiento', 'Créer la sortie') }}
            </button>
            <button
              v-if="album && dirty"
              class="quiet"
              type="button"
              :disabled="busy"
              @click="open(album)"
            >
              {{ tr('Discard', 'Renunță la modificări', 'Descartar cambios', 'Annuler les modifications') }}
            </button>
          </div>
        </form>
      <section v-if="album" class="sleeve" id="artwork">
      <div class="album-journey">
      <div class="cover-modes">
        <button type="button" :disabled="detailsLocked" :aria-pressed="coverMode === 'upload'" @click="coverMode = 'upload'"><ImagePlus />{{ tr('Upload cover','Încarcă o copertă','Subir portada','Importer une pochette') }}</button>
        <button type="button" :disabled="detailsLocked" :aria-pressed="coverMode === 'studio'" @click="coverMode = 'studio'"><Sparkles />{{ tr('Create with Sleeve','Creează cu Sleeve','Crea con Sleeve','Créer avec Sleeve') }}</button>
      </div>
    </div>

        <AlbumCoverStudio ref="studio" v-if="album" v-show="coverMode === 'studio'" :key="`${album.id}:${revision}`" :endpoint="url" :saved="album.cover_design" :title="form.title" :artist="form.artist" :disabled="detailsLocked" @save="saveCover" @changed="coverChanged = $event" />
        <template v-if="coverMode === 'upload'">
        <div class="art" :class="{ playing }">
          <img
            v-if="album?.has_cover"
            :key="revision"
            :src="`${url}/cover?v=${revision}`"
            :alt="tr('Album cover', 'Coperta albumului', 'Portada del álbum', 'Pochette de l’album')"
          />
          <CoverTile v-else :size="720" id="6-0" class="placeholder" :fonts-ready="true" :title="form.title || tr('Untitled','Fără titlu','Sin título','Sans titre')" :artist="form.artist" />
        </div>
        <label v-if="album" class="picker"
          ><ImagePlus />{{ album.has_cover ? tr('Replace cover', 'Schimbă coperta', 'Cambiar portada', 'Changer la pochette') : tr('Add cover', 'Adaugă copertă', 'Añadir portada', 'Ajouter une pochette')
          }}<input
            type="file"
            accept="image/jpeg,image/png"
            :aria-label="tr('Cover file', 'Fișierul copertei', 'Archivo de portada', 'Fichier de la pochette')"
            :disabled="detailsLocked"
            @change="upload($event, 'cover')"
        /></label>
        <small v-if="album">{{ tr('Square JPG or PNG · 300–5000 px · 10 MB max', 'JPG sau PNG pătrat · 300–5000 px · maximum 10 MB', 'JPG o PNG cuadrado · 300–5000 px · máximo 10 MB', 'JPG ou PNG carré · 300–5000 px · 10 Mo maximum') }}</small>
        <img v-if="album?.has_cover" class="cover-thumb" :src="`${url}/cover?v=${revision}`" width="64" height="64" :alt="tr('64 pixel thumbnail', 'Miniatură de 64 pixeli', 'Miniatura de 64 píxeles', 'Miniature de 64 pixels')" />
        </template>
      </section>
        <section v-if="album" class="sound">
          <section id="audio" class="tracks">
            <h2>
              {{ tr('Tracklist', 'Lista pieselor', 'Lista de pistas', 'Liste des pistes') }}
              <small
                >{{ album.tracks.length }} / {{ maxTracks }} · {{ clock(album.duration_ms) }}</small
              >
            </h2>
            <label class="master-toggle">
              <AudioLines />
              <span>{{ tr('Automatically master songs', 'Masterizează automat piesele', 'Masterizar pistas automáticamente', 'Masteriser automatiquement les titres') }}
                <small>{{ tr('New uploads', 'Piese noi', 'Nuevas pistas', 'Nouveaux titres') }} · WAV 24-bit / 48 kHz</small>
              </span>
              <input type="checkbox" role="switch" v-model="autoMaster" :disabled="detailsLocked || !!retry || album.tracks.length >= maxTracks" />
            </label>
            <label class="picker"
              ><Music2 />{{ tr('Add tracks', 'Adaugă piese', 'Añadir pistas', 'Ajouter des pistes') }}<input
                type="file"
                :multiple="maxTracks > 1"
                accept=".mp3,.wav,.flac"
                :disabled="detailsLocked || !!retry || album.tracks.length >= maxTracks"
                :aria-label="tr('Audio files', 'Fișiere audio', 'Archivos de audio', 'Fichiers audio')"
                @change="upload($event, 'audio')"
            /></label>
            <small>{{ tr('MP3, WAV or FLAC · 200 MiB per track', 'MP3, WAV sau FLAC · 200 MiB pe piesă', 'MP3, WAV o FLAC · 200 MiB por pista', 'MP3, WAV ou FLAC · 200 MiB par piste') }}</small>
            <div class="retry" v-if="retry && !busy">
              <span>{{ retry.pending[0]?.file.name }} · {{ retry.pending.length }} {{ tr('pending','în așteptare','pendientes','en attente') }}</span>
              <button :disabled="detailsLocked" @click="resume()"><RotateCcw />{{ tr('Retry','Reia','Reintentar','Réessayer') }}</button>
              <button class="quiet" @click="retry=undefined;error=''">{{ tr('Cancel queue','Anulează coada','Cancelar cola','Annuler la file') }}</button>
            </div>
            <small role="alert" v-if="refreshingFailed">{{ tr('Reconnecting…','Se reia conexiunea…','Reconectando…','Reconnexion…') }}</small>
            <div v-if="active" class="player">
              <b>{{ active.title }} · {{ version === 'master' ? 'Master' : originalLabel }}</b>
              <label v-if="active.master_metrics" class="match-level"><input type="checkbox" v-model="matched" />
                {{ tr('Match loudness','Egalizează volumul','Igualar volumen','Égaliser le volume') }}
              </label>
              <AlbumTimeline
                :key="`timeline-${active.id}`"
                :player="player"
                :endpoint="`${url}/tracks/${active.id}/waveform?version=${version}`"
                :title="active.title"
              />
              <audio
                controls
                preload="metadata"
                :aria-label="active.title"
                :key="active.id + version"
                ref="player"
                :volume="auditionGain"
                :src="`${url}/tracks/${active.id}/audio?version=${version}`"
                @play="playing = true"
                @pause="playing = false"
                @ended="play(nextTrack(album.tracks, active.id))"
              ></audio>
            </div>
            <TransitionGroup tag="ol" name="track">
              <li
                v-for="(track, i) in album.tracks"
                :key="track.id"
                :class="{ selected: track.id === active?.id, target: dragged !== undefined && over === track.id && dragged !== over }"
                @dragover.prevent="over=track.id" @drop.prevent="onDrop(track.id)"
              >
                <form v-if="editing === track.id && draft" class="track-edit" @submit.prevent="saveTrack">
                  <fieldset :disabled="busy">
                    <legend>{{ track.position }}. {{ track.title }}</legend>
                    <TrackCatalogFields :track="draft" :field-id="'album-'+track.id" :title-limit="160"
                      :used="album.tracks.map(t => t.catalog?.isrc)" />
                    <div class="actions">
                      <button class="save-track" :disabled="!trackChanged"><Save />{{ tr('Save track','Salvează piesa','Guardar pista','Enregistrer le titre') }}</button>
                      <button type="button" class="quiet" @click="editing = undefined"><X />{{ tr('Cancel','Anulează','Cancelar','Annuler') }}</button>
                    </div>
                  </fieldset>
                </form>
                <template v-else>
                  <span class="handle" v-if="!locked && album.tracks.length > 1" draggable="true" @dragstart="startDrag($event,track.id)" @dragend="resetDrag" :title="tr('Drag to reorder','Trage pentru reordonare','Arrastra para reordenar','Glisser pour réordonner')"><GripVertical /></span>
                  <button class="song" :title="tr('Play', 'Redă', 'Reproducir', 'Lire') + ' ' + track.title" @click="play(track)">
                    <Play />{{ track.position }}. {{ track.title }}</button
                  ><small>{{ clock(track.duration_ms) }}</small>
                  <div class="tools">
                    <button :title="tr('Move up', 'Mută mai sus', 'Subir', 'Monter')" :disabled="locked || i === 0" @click="move(i, i - 1)">
                      <ArrowUp />
                    </button>
                    <button
                      :title="tr('Move down', 'Mută mai jos', 'Bajar', 'Descendre')"
                      :disabled="locked || i === album.tracks.length - 1"
                      @click="move(i, i + 1)"
                    >
                      <ArrowDown />
                    </button>
                    <button
                      :title="tr('Edit track and credits', 'Editează piesa și creditele', 'Editar pista y créditos', 'Modifier le titre et les crédits')"
                      :disabled="locked" @click="editTrack(track)"
                    >
                      <Pencil />{{ tr('Credits', 'Credite', 'Créditos', 'Crédits') }}
                    </button>
                    <button :title="tr('Delete track', 'Șterge piesa', 'Eliminar pista', 'Supprimer la piste')" :disabled="locked" @click="remove(track)">
                      <Trash2 />
                    </button>
                  </div>
                  <div v-if="track.master_status && track.master_status !== 'off'" class="track-master">
                    <template v-if="track.master_status === 'completed' && track.master_metrics">
                      <div class="compare" role="group" :aria-label="track.title">
                        <button v-for="v in (['original','master'] as const)" :key="v" type="button"
                          :aria-pressed="(active?.id === track.id ? version : track.use_master ? 'master' : 'original') === v"
                          @click="play(track, v)">
                          <Check v-if="track.use_master === (v === 'master')" /><Play v-else />
                          {{ v === 'master' ? 'Master' : originalLabel }}
                        </button>
                      </div>
                      <a :href="`${url}/tracks/${track.id}/audio?version=master`" :download="track.title + '-master.wav'"
                        :title="tr('Download master','Descarcă masterul','Descargar máster','Télécharger le master')"><Download /> WAV</a>
                      <small>{{ track.master_metrics.input_lufs.toFixed(1) }} → {{ track.master_metrics.output_lufs.toFixed(1) }} LUFS · {{ track.master_metrics.output_true_peak_db.toFixed(1) }} dBTP</small>
                      <button v-if="active?.id === track.id && track.use_master !== (version === 'master')" class="use-version" type="button"
                        :disabled="detailsLocked" @click="chooseAudio(track, version)">
                        <Check />{{ version === 'master' ? tr('Use master','Folosește masterul','Usar máster','Utiliser le master') : useOriginal }}
                      </button>
                    </template>
                    <template v-else>
                      <small role="status">{{ track.master_status === 'failed'
                        ? tr('Mastering failed','Masterizare eșuată','Error de masterización','Échec du mastering')
                        : track.master_status === 'queued' ? tr('Master queued','Master în așteptare','Máster en cola','Master en attente')
                        : tr('Mastering…','Se masterizează…','Masterizando…','Mastering en cours…') }}</small>
                      <button type="button" v-if="track.master_status === 'failed'" :disabled="detailsLocked" @click="chooseAudio(track,'retry')"><RotateCcw />{{ tr('Retry','Reia','Reintentar','Réessayer') }}</button>
                      <button type="button" :disabled="detailsLocked" @click="chooseAudio(track,'original')">{{ useOriginal }}</button>
                    </template>
                  </div>
                </template>
              </li>
            </TransitionGroup>
          </section>
          <section class="approval" id="approval">
            <h2>{{ album.status === "ready" ? tr('Approved · Private', 'Aprobat · Privat', 'Aprobado · Privado', 'Approuvé · Privé') : tr('Release checklist', 'Verificări înainte de lansare', 'Revisión del lanzamiento', 'Vérifications avant la sortie') }}</h2>
            <template v-if="album.status === 'draft'">
              <p v-if="includeDesign">{{ tr('Upload includes the current Studio cover.', 'Upload include coperta curentă din Studio.', 'La carga incluye la portada actual de Studio.', 'L’envoi inclut la pochette actuelle de Studio.') }}</p>
              <p v-if="attempted && error" role="alert" class="missing">{{ error }}</p>
              <div id="upload-checklist" aria-live="polite" :class="{ missing: attempted }">
                <p v-for="(issue, key) in checklist" :key="key">{{ albumIssue(key, issue, album.tracks) }}</p>
                <p v-if="editing !== undefined">{{ tr('Save or cancel the track edit.', 'Salvează sau anulează editarea piesei.', 'Guarda o cancela la edición de la pista.', 'Enregistrez ou annulez la modification du titre.') }}</p>
                <p v-if="retry">{{ tr('Retry or cancel the pending uploads.', 'Reia sau anulează încărcările în așteptare.', 'Reintenta o cancela las cargas pendientes.', 'Relancez ou annulez les envois en attente.') }}</p>
                <p v-if="attempted && !consent">{{ tr('Confirm your rights to continue.', 'Confirmă că deții drepturile pentru a continua.', 'Confirma tus derechos para continuar.', 'Confirmez vos droits pour continuer.') }}</p>
              </div>
              <label class="consent"
                ><input type="checkbox" v-model="consent" :disabled="busy" :aria-invalid="attempted && !consent" /> {{ tr('I have rights to the tracks and artwork.', 'Dețin drepturile asupra pieselor și copertei.', 'Tengo los derechos de las pistas y la portada.', 'Je détiens les droits sur les pistes et la pochette.') }}</label
              >
              <div class="actions">
                <button type="button" :disabled="busy" :aria-busy="busy" aria-describedby="upload-checklist" @click="submitUpload">
                  <Upload />{{ busy ? tr('Saving…', 'Se salvează…', 'Guardando…', 'Enregistrement…') : tr('Approve privately','Aprobă în privat','Aprobar en privado','Approuver en privé') }}
                </button>
                <small>{{ tr('Private upload', 'Încărcare privată', 'Carga privada', 'Envoi privé') }}</small>
              </div>
            </template>
            <template v-else>
              <div id="release-next">
                <button type="button" :disabled="locked || coverChanged || !!retry || album.tracks.some(t=>t.duration_ms<15000)" @click="openWorkspace(undefined,false,true)">
                  <ArrowUpRight />{{ tr('Continue with all tracks','Continuă cu toate piesele','Continuar con todas las pistas','Continuer avec tous les titres') }}
                </button>
                <p role="status" v-if="importing">{{ importing }}</p>
                <small>{{tr('Private copy for mastering and distribution · MP3 or WAV · 15 s minimum · 200 MiB per track',
                  'Copie privată pentru mastering și distribuție · MP3 sau WAV · minimum 15 s · 200 MiB pe piesă',
                  'Copia privada para mastering y distribución · MP3 o WAV · mínimo 15 s · 200 MiB',
                  'Copie privée pour mastering et distribution · MP3 ou WAV · 15 s minimum · 200 Mio')}}</small>
              </div>
              <ReleaseHandoff :key="album.id" :tracks="album.tracks"
                :disabled="locked || coverChanged || !!retry" :busy="busy" @prepare="openWorkspace" />
              <p v-if="error" role="alert" class="missing">{{error}}</p>
              <button type="button" :disabled="locked || coverChanged || !!retry" @click="openWorkspace()">
                <ArrowUpRight />{{ tr('Open release in Studio', 'Deschide lansarea în Studio', 'Abrir lanzamiento en Studio', 'Ouvrir la sortie dans Studio') }}
              </button>
              <p>{{ tr('Edits reset approval and simulation.', 'Modificările anulează aprobarea și simularea.', 'Los cambios anulan la aprobación y la simulación.', 'Les modifications annulent l’approbation et la simulation.') }}</p>
              <Destinations v-if="album.distribution.status !== 'draft'" :key="album.id" :distribution="album.distribution" />
            </template>
          </section>
          <button class="danger" :disabled="locked" @click="remove()">
            <Trash2 />{{ tr('Delete album', 'Șterge albumul', 'Eliminar álbum', 'Supprimer l’album') }}
          </button>
        </section>
    </div>
  </main>
</template>
<style scoped>
.master-toggle {display:flex;align-items:center;gap:10px;margin:0 0 14px;font-weight:750;font-size:14px;cursor:pointer}
.master-toggle span {flex:1}
.match-level {display:flex;align-items:center;gap:6px;font-size:12px;font-weight:700;margin-left:auto}
.match-level input {accent-color:var(--primary)}
.master-toggle small {display:block;margin-top:2px}
.master-toggle input {appearance:none;width:40px;height:24px;padding:3px;background:var(--muted-foreground);border-radius:20px;cursor:pointer;flex:none}
.master-toggle input:checked {background:var(--primary)}
.master-toggle input::before {content:'';display:block;width:18px;height:18px;background:var(--card);border-radius:50%;transition:transform .15s}
.master-toggle input:checked::before {transform:translateX(16px);background:var(--primary-foreground)}
.master-toggle input:focus-visible {outline:2px solid var(--ring);outline-offset:3px}
.master-toggle:has(:disabled) {opacity:.65;cursor:default}
.track-edit{min-width:0;width:100%;padding:8px}
.track-edit fieldset{min-width:0;padding:0;border:0}
.track-edit legend{font-weight:750;margin-bottom:14px;overflow-wrap:anywhere}
.track-edit .actions{margin-top:16px;flex-wrap:wrap}
.track-edit button.save-track{background:var(--foreground);color:var(--background);padding:10px 14px}
li:has(.track-master) {flex-wrap:wrap;row-gap:3px}
.track-master {display:flex;align-items:center;gap:6px 10px;flex:1 0 100%;flex-wrap:wrap;padding:0 6px}
.track-master button,.track-master a {font-size:12px;gap:5px;min-height:34px}
.track-master svg {width:14px;height:14px}
.track-master a {font-weight:750;padding:6px}
.compare {display:flex;border:1px solid var(--border);background:var(--card);padding:2px;border-radius:10px}
.compare [aria-pressed=true],.track-master .use-version {background:var(--primary);color:var(--primary-foreground)}
.track-master small {font-variant-numeric:tabular-nums}
.cover-modes { display:flex; margin-left:auto; background:var(--card); border:1px solid var(--border); border-radius:11px;padding:3px }
.cover-modes button { font-size:12px; background:transparent; color:var(--muted-foreground); padding:9px 11px;gap:6px }
.album-journey { display:flex; flex-wrap:wrap;align-items:center;gap:7px;margin:15px 0; }
.journey-step { display:inline-flex; align-items:center; padding:6px 10px;font-weight:700; background:var(--card); border:1px solid var(--border); border-radius:999px; font-size:11px; color:var(--muted-foreground); }
.journey-step.done { background:var(--success-bg); border-color:var(--success); color:var(--success); }
.cover-modes button[aria-pressed=true] { background: var(--primary); color: var(--primary-foreground); }
.cover-thumb { object-fit: contain; }
.handle {cursor:grab;color:var(--muted-foreground);padding:8px 2px;user-select:none}
.handle:active {cursor:grabbing}
.target {box-shadow:inset 0 -3px var(--deep-blue);background:var(--ice-blue)}
.retry {display:flex;align-items:center;flex-wrap:wrap;gap:10px;margin-top:12px}
.retry span {flex:1;overflow-wrap:anywhere;min-width:100px}
.actions {flex-wrap:wrap}
.release-types { min-width: 0; margin: 0 0 16px; padding: 0; border: 0 }
.release-types legend { font-weight: 750; font-size: 13px; margin-bottom: 8px }
.release-types > div {
  display: grid;
  grid-template-columns: repeat(3, minmax(0, 1fr));
  gap: 4px;
  padding: 4px;
  background: var(--muted);
  border-radius: 8px;
}
.release-types label { position: relative; margin: 0; cursor: pointer }
.release-types input { position: absolute; width: 1px; height: 1px; clip-path: inset(50%) }
.format-option {
  display: grid;
  justify-items: center;
  align-content: center;
  gap: 3px;
  min-height: 58px;
  border-radius: 6px;
  line-height: 1.35;
  font-size: 14px;
  transition: background .15s, color .15s;
}
.format-option strong { display: flex; align-items: center; gap: 4px }
.format-option svg { display: none; width: 14px; height: 14px; stroke-width: 3 }
.format-option span { font-size: 11px; font-weight: 600; opacity: .85 }
.release-types label:hover input:enabled + .format-option { background: var(--card) }
.release-types label input:checked + .format-option,
.release-types label:hover input:checked + .format-option { background: var(--primary); color: var(--primary-foreground) }
.release-types input:checked + .format-option svg { display: block }
.release-types input:focus-visible + .format-option { outline: 2px solid var(--ring); outline-offset: 2px }
.release-types input:disabled + .format-option { opacity: .55; cursor: not-allowed }
.consent { cursor: pointer; min-height: 44px }
.consent input { flex: none; width: 20px; height: 20px; accent-color: var(--primary); cursor: inherit }
.missing { color: var(--destructive) }

.albums {
  width: min(1140px, 100%);
  margin: auto;
  padding: 24px;
  color: var(--foreground);
  animation: sleeve-rise 0.4s var(--sleeve-ease);
}
nav,
header,
.actions,
.tools,
li,
button,
a,
.picker,
.consent,
.player {
  display: flex;
  align-items: center;
  gap: 10px;
}
nav,
header {
  justify-content: space-between;
  flex-wrap: wrap;
}
nav {
  font-size: 14px;
  font-weight: 750;
}
header {
  padding: 0 0 16px;
  border-bottom: 1px solid var(--border);
  margin-bottom:16px;
}
h1 {
  font-size: 32px;
  line-height: 1.2;
  font-weight: 850;
  flex: 1 1 300px;
}
h1 span {
  color: var(--ring);
}
h2 {
  font-weight: 850;
  font-size: 22px;
  margin-bottom: 16px;
}
small {
  font-size: 12px;
  color: var(--muted-foreground);
  font-weight: 600;
}
.notice {
  position: sticky;
  top: 0;
  z-index: 3;
  min-height: 36px;
  background: var(--background);
  color: var(--success);
  font-weight: 700;
  font-size: 14px;
  padding: 8px 0;
  overflow-wrap: anywhere;
}
.notice span,
.danger {
  color: var(--destructive);
}
.desk {
  display: grid;
  grid-template-columns: minmax(0, 2fr) minmax(0, 3fr);
  gap: 7%;
  align-items: start;
}
.design-desk {
  grid-template-columns: minmax(0,1fr);
  gap:24px;
}
.albums.designing {width:min(1580px,100%)}
.design-desk .sleeve {position:static}
.desk>section:last-child {min-width:0}
.design-desk>section:last-child {width:min(940px,100%);margin:auto}
@media(max-width:760px) {
  .albums.designing {padding:10px}
  header button {font-size:12px;padding:12px}
  .cover-modes {margin-inline:auto}
  .album-journey {justify-content:center}
  .cover-modes button {padding:8px;font-size:11px}
  .journey-step {font-size:10px;padding:4px 7px}
  .album-journey {display:grid;grid-template-columns:repeat(2,minmax(0,1fr))}
  .cover-modes {grid-column:1/-1}
}
.sleeve {
  position: sticky;
  top: 52px;
  min-width:0;
}
.art {
  position: relative;
  width: 80%;
  aspect-ratio: 1;
  margin: 0 0 24px;
  isolation: isolate;
}
.art:before {
  content: "";
  position: absolute;
  inset: 3% -24% 3% 30%;
  border-radius: 50%;
  background:
    radial-gradient(circle, white 1%, #f8ac96 1% 15%, transparent 15%),
    repeating-radial-gradient(circle, #10203f 0 2px, #1b3152 3px 4px);
  z-index: -1;
  animation: disc 9s linear infinite paused;
}
.playing:before {
  animation-play-state: running;
}
@keyframes disc {
  to {
    rotate: 360deg;
  }
}
.art img,
.placeholder {
  width: 100%;
  height: 100%;
  object-fit: cover;
  box-shadow: 0 10px 18px #101f3e20;
  animation: sleeve-rise 0.4s var(--sleeve-ease);
}
button,
.picker {
  font-weight: 750;
  font-size: 14px;
  cursor: pointer;
  border-radius: 8px;
  justify-content: center;
  padding: 12px 16px;
  background: var(--primary);
  color: var(--primary-foreground);
  transition:
    background 0.18s,
    translate 0.18s;
}
button:hover:not(:disabled),
.picker:hover {
  background: var(--accent);
  color: var(--accent-foreground);
  translate: 0 -1px;
}
button:disabled,
.picker:has(:disabled) {
  opacity: 0.45;
  cursor: not-allowed;
}
svg {
  width: 17px;
  height: 17px;
  flex: none;
}
.picker {
  position: relative;
  background: var(--ice-blue);
  color: var(--deep-blue);
  margin-bottom: 6px;
}
.picker:focus-within {
  outline: 2px solid var(--ring);
}
.picker input {
  position: absolute;
  inset: 0;
  opacity: 0;
  cursor: inherit;
  width: 100%;
  height: 100%;
}
select,
input:not([type="checkbox"], [type="radio"], [type="file"]) {
  min-width: 0;
  max-width: 100%;
  border: 1px solid var(--input);
  background: var(--card);
  color: var(--foreground);
  padding: 11px;
  border-radius: 7px;
  font-size: 15px;
}
select {
  width: 220px;
}
form label {
  display: grid;
  gap: 6px;
  margin-bottom: 16px;
  font-size: 13px;
  font-weight: 750;
  min-width: 0;
}
.pair {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: 14px;
}
.tracks,
.approval {
  border-top: 1px solid var(--border);
  margin: 26px 0;
  padding-top: 22px;
}
.tracks h2 {display:flex;align-items:baseline;justify-content:space-between;gap:8px;flex-wrap:wrap}
.approval p,
.consent {
  font-size: 14px;
  margin-bottom: 12px;
}
.player {
  margin: 12px 0;
  flex-wrap: wrap;
  overflow-wrap: anywhere;
}
audio {
  width: 100%;
  min-width: 0;
}
.tools {
  gap: 1px;
}
li {
  padding: 10px 0;
  border-bottom: 1px solid var(--border);
}
li button,
.quiet,
.danger {
  background: transparent;
  color: inherit;
  padding: 8px;
}
li input,
.song {
  flex: 1;
  min-width: 0;
}
.song {
  justify-content: flex-start;
  overflow-wrap: anywhere;
  text-align: left;
}
.danger {
  color: var(--destructive);
}
.selected {
  background: var(--ice-blue);
}
.track-move,
.track-enter-active {
  transition:
    transform 0.32s var(--sleeve-ease),
    opacity 0.3s;
}
.track-enter-from {
  opacity: 0;
  transform: translateY(6px);
}
@media (max-width: 760px) {
  .albums {
    padding: 16px;
  }
  .desk {
    grid-template-columns: minmax(0, 1fr);
    gap: 24px;
  }
  .sleeve {
    position: static;
  }
  .art {
    max-width: 250px;
    margin-left: auto;
    margin-right: auto;
    translate: -10% 0;
  }
  header h1 {flex-basis:100%}
  header select {width:0;flex:1 1 95px}
  h1 {
    font-size: 30px;
  }
  select {
    flex: 1;
  }
  .pair {
    grid-template-columns: 1fr;
    gap: 0;
  }
  li {
    flex-wrap: wrap;
  }
  .tools {
    width: 100%;
    justify-content: end;
  }
  .tools button {
    padding: 11px;
  }
}
.steps{gap:8px 18px;justify-content:flex-start;margin-bottom:22px;border-bottom:1px solid var(--border);padding-bottom:14px}
.steps a{padding-block:6px;font-size:13px}
.steps a:not([href]){color:var(--muted-foreground)}
.steps .complete{color:var(--success)}
.desk{grid-template-columns:minmax(0,1fr);gap:26px}
#details{width:100%;max-width:780px;margin:auto}
.desk .sleeve{position:static;min-width:0}
.desk:not(.design-desk) .sleeve,.sound{width:100%;max-width:780px;margin:auto;min-width:0}
.desk:not(.design-desk) .art{width:min(78%,280px);margin:0 auto 18px;translate:-10% 0}
.desk :is(form,section,#release-next){scroll-margin-top:76px}
.sound .tracks{margin-top:0}
</style>
