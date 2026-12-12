<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, onMounted, ref } from "vue";
import { Head } from "@inertiajs/vue3";
import {
  ArrowLeft,
  ArrowDown,
  ArrowUp,
  Check,
  Disc3,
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
  moveTrack,
  nextTrack,
  uploadBatch,
  dropOrder,
  type Album,
  type Details,
  type Summary,
  type Track,
} from "../lib/album";
import Destinations from "./Destinations.vue";
import type { CoverDraft } from "@/lib/coverDesign";
import AlbumCoverStudio from "../components/AlbumCoverStudio.vue";
import AlbumTimeline from "../components/AlbumTimeline.vue";
import LanguagePicker from "@/components/LanguagePicker.vue";
import { tr } from "@/lib/i18n";
import { albumIssue } from "@/lib/albumCopy";

const props = defineProps<{ name: string }>();
const base = "/api/workspace/albums";
const maxTracks = 50;
const library = ref<Summary[]>([]);
const album = ref<Album>();
const url = computed(() => `${base}/${album.value?.id}`);
const revision = ref(Date.now());
const coverMode = ref<"upload" | "studio">("upload");
const busy = ref(false);
const consent = ref(false);
const error = ref("");
const message = ref<() => string>(() => "");

const blank = (): Details => ({ title: "", artist: props.name, release_date: null });
const form = ref(blank());
const editing = ref<number>();
const title = ref("");
const dirty = computed(() => detailsChanged(form.value, album.value ?? blank()));
const renamed = computed(
  () =>
    editing.value !== undefined &&
    title.value !== album.value?.tracks.find((track) => track.id === editing.value)?.title,
);
const detailsLocked = computed(() => busy.value || editing.value !== undefined);
const locked = computed(() => detailsLocked.value || dirty.value);

const current = ref<number>();
const player = ref<HTMLAudioElement>();
const playing = ref(false);
const active = computed(() => album.value?.tracks.find((t) => t.id === current.value));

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
  album.value = record;
  form.value = record
    ? { title: record.title, artist: record.artist, release_date: record.release_date ?? null }
    : blank();
  if (record) {
    const index = library.value.findIndex((item) => item.id === record.id);
    if (index === -1) library.value.unshift(record);
    else library.value[index] = record;
  }
  if (switched) {
    coverMode.value = record?.has_cover ? "upload" : "studio";
    retry.value = undefined;
    resetDrag();
    history.replaceState(
      history.state,
      "",
      "/workspace/albums" + (record ? `?album=${record.id}` : ""),
    );
  }
}

function select(id?: number) {
  if (busy.value || (id !== undefined && id === album.value?.id)) return;
  if ((dirty.value || renamed.value || retry.value) && !confirm(tr('Discard unsaved edits and pending uploads?', 'Renunți la modificările nesalvate și la fișierele în așteptare?', '¿Descartar cambios sin guardar y archivos pendientes?', 'Abandonner les modifications et les fichiers en attente ?'))) return;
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
    const item = library.value.find((a) => a.id === id) ?? library.value[0];
    if (item) open(await request<Album>(`${base}/${item.id}`));
  }),
);

function save() {
  if (detailsLocked.value || (album.value && !dirty.value)) return;
  return act(async () => {
    const data = { ...form.value, release_date: form.value.release_date || null };
    open(
      await request<Album>(album.value ? url.value : base, album.value ? "PATCH" : "POST", data),
    );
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
function upload(event: Event, kind: "cover" | "audio") {
  const input = event.target as HTMLInputElement;
  const files = Array.from(input.files ?? []);
  input.value = "";
  if (!files.length || locked.value || !album.value) return;
  if (kind === "audio") {
    if (retry.value) return;
    if (files.length > maxTracks - album.value.tracks.length) {
      error.value = tr('An album can hold up to 50 tracks.', 'Un album poate avea cel mult 50 de piese.', 'Un álbum admite hasta 50 pistas.', 'Un album peut contenir 50 pistes au maximum.');
      return;
    }
    retry.value = uploadBatch(files);
    return resume();
  }
  return saveCover(files[0]);
}

function saveCover(cover: Blob, draft?: CoverDraft) {
  if (locked.value || !album.value) return;
  return act(async () => {
    const data = new FormData();
    data.set('cover', cover, cover instanceof File ? cover.name : 'sleeve-cover.png');
    if (draft) {
      data.set('design', JSON.stringify(draft.layout));
      for (const layer of ['photo', 'logo'] as const) {
        if (draft[layer]) data.set(layer, draft[layer], layer);
      }
    }
    open(await request<Album>(url.value + '/cover', 'POST', data));
    revision.value = Math.max(Date.now(), revision.value + 1);
    message.value = () => tr('Cover saved.', 'Copertă salvată.', 'Portada guardada.', 'Pochette enregistrée.');
  });
}

function resume() {
  const queue = retry.value;
  if (!queue || locked.value || !album.value) return;
  const endpoint = url.value + '/tracks';
  return act(async () => {
    await queue.run(async ({file, id}) => {
      const remaining = queue.pending.length;
      message.value = () => `${tr('Remaining', 'Rămase', 'Pendientes', 'Restantes')}: ${remaining} · ${file.name}`;
      const data = new FormData();
      data.set('upload_id', id);
      data.set('audio', file);
      data.set('title', fileTitle(file.name));
      open(await request<Album>(endpoint, 'POST', data));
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

async function play(track?: Track) {
  if (!track) return stop();
  if (current.value !== track.id) stop();
  current.value = track.id;
  await nextTick();
  const audio = player.value;
  if (!audio || current.value !== track.id) return;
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
  <Head title="Album Engine" />
  <main class="albums">
    <nav>
      <a href="/workspace"><ArrowLeft /> {{ tr('Workspace', 'Spațiu de lucru', 'Espacio de trabajo', 'Espace de travail') }}</a><a href="/workspace/artist">{{ tr('Artist website', 'Site-ul artistului', 'Sitio del artista', 'Site de l’artiste') }}</a>
      <LanguagePicker />
    </nav>
    <header>
      <h1>Album Engine<span>.</span></h1>
      <select
        :aria-label="tr('Album library', 'Bibliotecă de albume', 'Biblioteca de álbumes', 'Bibliothèque d’albums')"
        :value="album?.id ?? ''"
        :disabled="busy"
        @change="selectFromLibrary"
      >
        <option value="">{{ tr('New album', 'Album nou', 'Nuevo álbum', 'Nouvel album') }}</option>
        <option v-for="a in library" :key="a.id" :value="a.id">
          {{ a.title }} · {{ a.artist }}
        </option>
      </select>
      <button :disabled="busy" @click="select()"><Plus />{{ tr('New album', 'Album nou', 'Nuevo álbum', 'Nouvel album') }}</button>
    </header>
    <div class="notice" aria-live="polite">
      <span v-if="error" role="alert">{{ error }}</span
      ><template v-else>{{ message() || (busy ? tr('Loading…', 'Se încarcă…', 'Cargando…', 'Chargement…') : "") }}</template>
    </div>
    <div v-if="album" class="album-journey" aria-label="Album production steps">
      <span class="journey-step done">01 · Album details</span>
      <button type="button" class="journey-step" :class="{done:album.has_cover}" @click="coverMode = 'studio'">02 · Art direction {{ album.has_cover ? '✓' : '→' }}</button>
      <span class="journey-step" :class="{done:album.tracks.length >= 2}">03 · Audio {{ album.tracks.length }}/2+</span>
      <span class="journey-step" :class="{done:album.status === 'ready'}">04 · Private approval {{ album.status === 'ready' ? '✓' : '' }}</span>
    </div>
    <div class="desk" :class="{ 'design-desk': coverMode === 'studio' && !!album }">
      <section class="sleeve">
        <div v-if="album" class="actions cover-modes">
          <button type="button" :disabled="locked" :aria-pressed="coverMode === 'upload'" @click="coverMode = 'upload'">{{ tr('Upload finished cover', 'Încarcă o copertă finală', 'Sube una portada terminada', 'Importer la pochette finale') }}</button>
          <button type="button" :disabled="locked" :aria-pressed="coverMode === 'studio'" @click="coverMode = 'studio'">{{ tr('Make it with Sleeve', 'Creează cu Sleeve', 'Crea con Sleeve', 'Créer avec Sleeve') }}</button>
        </div>
        <AlbumCoverStudio v-if="album && coverMode === 'studio'" :key="`${album.id}:${revision}`" :endpoint="url" :saved="album.cover_design" :title="album.title" :artist="album.artist" :disabled="locked" @save="saveCover" />
        <template v-if="coverMode === 'upload'">
        <div class="art" :class="{ playing }">
          <img
            v-if="album?.has_cover"
            :key="revision"
            :src="`${url}/cover?v=${revision}`"
            :alt="tr('Album cover', 'Coperta albumului', 'Portada del álbum', 'Pochette de l’album')"
          />
          <div v-else class="placeholder">
            <Disc3 /><strong>{{ form.title || tr('Untitled', 'Fără titlu', 'Sin título', 'Sans titre') }}</strong><span>{{ form.artist }}</span>
          </div>
        </div>
        <label v-if="album" class="picker"
          ><ImagePlus />{{ album.has_cover ? tr('Replace cover', 'Schimbă coperta', 'Cambiar portada', 'Changer la pochette') : tr('Add cover', 'Adaugă copertă', 'Añadir portada', 'Ajouter une pochette')
          }}<input
            type="file"
            accept="image/jpeg,image/png"
            :aria-label="tr('Cover file', 'Fișierul copertei', 'Archivo de portada', 'Fichier de la pochette')"
            :disabled="locked"
            @change="upload($event, 'cover')"
        /></label>
        <small v-if="album">{{ tr('Square JPG or PNG · 300–5000 px · 10 MB max', 'JPG sau PNG pătrat · 300–5000 px · maximum 10 MB', 'JPG o PNG cuadrado · 300–5000 px · máximo 10 MB', 'JPG ou PNG carré · 300–5000 px · 10 Mo maximum') }}</small>
        <img v-if="album?.has_cover" class="cover-thumb" :src="`${url}/cover?v=${revision}`" width="64" height="64" :alt="tr('64 pixel thumbnail', 'Miniatură de 64 pixeli', 'Miniatura de 64 píxeles', 'Miniature de 64 pixels')" />
        </template>
      </section>
      <section>
        <form @submit.prevent="save">
          <h2>{{ album ? tr('Record details', 'Detaliile albumului', 'Detalles del álbum', 'Détails de l’album') : tr('New album', 'Album nou', 'Nuevo álbum', 'Nouvel album') }}</h2>
          <label
            >{{ tr('Album title', 'Titlul albumului', 'Título del álbum', 'Titre de l’album') }}<input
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
              <Save />{{ album ? tr('Save details', 'Salvează detaliile', 'Guardar detalles', 'Enregistrer les détails') : tr('Create album', 'Creează albumul', 'Crear álbum', 'Créer l’album') }}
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
        <template v-if="album">
          <section class="tracks">
            <h2>
              {{ tr('Tracklist', 'Lista pieselor', 'Lista de pistas', 'Liste des pistes') }}
              <small
                >{{ album.tracks.length }} / {{ maxTracks }} · {{ clock(album.duration_ms) }}</small
              >
            </h2>
            <label class="picker"
              ><Music2 />{{ tr('Add tracks', 'Adaugă piese', 'Añadir pistas', 'Ajouter des pistes') }}<input
                type="file"
                multiple
                accept=".mp3,.wav,.flac"
                :disabled="locked || !!retry || album.tracks.length >= maxTracks"
                :aria-label="tr('Audio files', 'Fișiere audio', 'Archivos de audio', 'Fichiers audio')"
                @change="upload($event, 'audio')"
            /></label>
            <small>{{ tr('MP3, WAV or FLAC · 200 MB per track', 'MP3, WAV sau FLAC · 200 MB pe piesă', 'MP3, WAV o FLAC · 200 MB por pista', 'MP3, WAV ou FLAC · 200 Mo par piste') }}</small>
            <div class="retry" v-if="retry && !busy">
              <span>{{ retry.pending[0]?.file.name }} · {{ retry.pending.length }} {{ tr('pending','în așteptare','pendientes','en attente') }}</span>
              <button :disabled="locked" @click="resume"><RotateCcw />{{ tr('Retry','Reia','Reintentar','Réessayer') }}</button>
              <button class="quiet" @click="retry=undefined;error=''">{{ tr('Cancel queue','Anulează coada','Cancelar cola','Annuler la file') }}</button>
            </div>
            <div v-if="active" class="player">
              <b>{{ active.title }}</b>
              <AlbumTimeline
                :key="`timeline-${active.id}`"
                :player="player"
                :endpoint="`${url}/tracks/${active.id}/waveform`"
                :title="active.title"
              />
              <audio
                controls
                preload="metadata"
                :aria-label="active.title"
                :key="active.id"
                ref="player"
                :src="`${url}/tracks/${active.id}/audio`"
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
                <template v-if="editing === track.id">
                  <input
                    :aria-label="tr('Track title', 'Titlul piesei', 'Título de la pista', 'Titre de la piste')"
                    :disabled="busy"
                    v-model.trim="title"
                    maxlength="160"
                    @keydown.esc="editing = undefined"
                  />
                  <button
                    :title="tr('Save title', 'Salvează titlul', 'Guardar título', 'Enregistrer le titre')"
                    :disabled="busy || !title || !renamed"
                    @click="change(`/tracks/${track.id}`, 'PATCH', { title })"
                  >
                    <Check />
                  </button>
                  <button :title="tr('Cancel edit', 'Anulează editarea', 'Cancelar edición', 'Annuler la modification')" :disabled="busy" @click="editing = undefined">
                    <X />
                  </button>
                </template>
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
                      :title="tr('Rename track', 'Redenumește piesa', 'Renombrar pista', 'Renommer la piste')"
                      :disabled="locked"
                      @click="
                        editing = track.id;
                        title = track.title;
                      "
                    >
                      <Pencil />
                    </button>
                    <button :title="tr('Delete track', 'Șterge piesa', 'Eliminar pista', 'Supprimer la piste')" :disabled="locked" @click="remove(track)">
                      <Trash2 />
                    </button>
                  </div>
                </template>
              </li>
            </TransitionGroup>
          </section>
          <section class="approval">
            <h2>{{ album.status === "ready" ? tr('Approved · Private', 'Aprobat · Privat', 'Aprobado · Privado', 'Approuvé · Privé') : tr('Release checklist', 'Verificări înainte de lansare', 'Revisión del lanzamiento', 'Vérifications avant la sortie') }}</h2>
            <p v-for="(issue, key) in album.issues" :key="key">{{ albumIssue(key, issue, album.tracks) }}</p>
            <template v-if="album.status === 'draft'">
              <label class="consent"
                ><input type="checkbox" v-model="consent" :disabled="locked" /> {{ tr('I have rights to the tracks and artwork.', 'Dețin drepturile asupra pieselor și copertei.', 'Tengo los derechos de las pistas y la portada.', 'Je détiens les droits sur les pistes et la pochette.') }}</label
              >
              <button
                :disabled="locked || !!retry || !consent || !!Object.keys(album.issues).length"
                @click="change('/ready', 'POST', { rights_consent: consent })"
              >
                <Check />{{ tr('Approve album', 'Aprobă albumul', 'Aprobar álbum', 'Approuver l’album') }}
              </button>
            </template>
            <template v-else>
              <p>{{ tr('Edits reset approval and simulation.', 'Modificările anulează aprobarea și simularea.', 'Los cambios anulan la aprobación y la simulación.', 'Les modifications annulent l’approbation et la simulation.') }}</p>
              <button
                v-if="album.distribution.status === 'draft'"
                :disabled="locked || !!retry"
                @click="change('/distribution')"
              >
                {{ tr('Simulate distribution', 'Simulează distribuția', 'Simular distribución', 'Simuler la distribution') }}
              </button>
              <Destinations :key="album.id" :distribution="album.distribution" />
            </template>
          </section>
          <button class="danger" :disabled="locked" @click="remove()">
            <Trash2 />{{ tr('Delete album', 'Șterge albumul', 'Eliminar álbum', 'Supprimer l’album') }}
          </button>
        </template>
      </section>
    </div>
  </main>
</template>
<style scoped>
.cover-modes { margin-bottom: 12px; }
.album-journey { display:flex; flex-wrap:wrap; gap:8px; margin:0 0 18px; }
.journey-step { display:inline-flex; align-items:center; padding:8px 12px; background:#eeeae2; border:1px solid #dbd5c9; border-radius:999px; font-size:.8rem; color:#5f5a51; }
.journey-step.done { background:#e2eee5; border-color:#a1c9ad; color:#254a35; }
.cover-modes button[aria-pressed=true] { background: #242822; color: white; }
.cover-thumb { object-fit: contain; }
.handle {cursor:grab;color:#476280;padding:8px 2px;user-select:none}
.handle:active {cursor:grabbing}
.target {box-shadow:inset 0 -3px var(--deep-blue);background:var(--ice-blue)}
.retry {display:flex;align-items:center;flex-wrap:wrap;gap:10px;margin-top:12px}
.retry span {flex:1;overflow-wrap:anywhere;min-width:100px}
.actions {flex-wrap:wrap}

.albums {
  width: min(1140px, 100%);
  margin: auto;
  padding: 24px;
  color: var(--navy);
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
  padding: 28px 0 18px;
  border-bottom: 1px solid var(--border);
}
h1 {
  font-size: 40px;
  line-height: 1.2;
  font-weight: 850;
  flex: 1 1 300px;
}
h1 span {
  color: #3879dc;
}
h2 {
  font-weight: 850;
  font-size: 22px;
  margin-bottom: 16px;
}
small {
  font-size: 12px;
  color: #536882;
  font-weight: 600;
}
.notice {
  position: sticky;
  top: 0;
  z-index: 3;
  min-height: 36px;
  background: var(--background);
  color: #15644e;
  font-weight: 700;
  font-size: 14px;
  padding: 8px 0;
  overflow-wrap: anywhere;
}
.notice span,
.danger {
  color: #a3213b;
}
.desk {
  display: grid;
  grid-template-columns: minmax(0, 2fr) minmax(0, 3fr);
  gap: 7%;
  align-items: start;
}
.design-desk {
  grid-template-columns: minmax(0, 3fr) minmax(0, 2fr);
  gap: 4%;
}
.sleeve {
  position: sticky;
  top: 52px;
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
.placeholder {
  display: flex;
  flex-direction: column;
  justify-content: space-between;
  padding: 9%;
  background: var(--stage-blue);
  overflow: hidden;
}
.placeholder strong {
  font-size: 28px;
  line-height: 1.1;
  overflow-wrap: anywhere;
  display: -webkit-box;
  -webkit-line-clamp: 3;
  -webkit-box-orient: vertical;
  overflow: hidden;
}
.placeholder span {
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}
.placeholder svg {
  width: 36px;
  height: 36px;
}
button,
.picker {
  font-weight: 750;
  font-size: 14px;
  cursor: pointer;
  border-radius: 8px;
  justify-content: center;
  padding: 12px 16px;
  background: var(--navy);
  color: white;
  transition:
    background 0.18s,
    translate 0.18s;
}
button:hover:not(:disabled),
.picker:hover {
  background: var(--deep-blue);
  color: white;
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
input:not([type="checkbox"]) {
  min-width: 0;
  max-width: 100%;
  border: 1px solid var(--input);
  background: white;
  color: var(--navy);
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
  color: #a3213b;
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
  .placeholder strong {
    font-size: 22px;
  }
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
:global([data-theme="dark"]) .albums { color:var(--foreground); }
:global([data-theme="dark"]) .albums :is(input:not([type="checkbox"]), select, textarea) { background:var(--card); color:var(--foreground); border-color:var(--input); }
:global([data-theme="dark"]) .albums small { color:var(--muted-foreground); }
:global([data-theme="dark"]) .albums .notice { color:#91ebba; }
:global([data-theme="dark"]) .albums .notice span,:global([data-theme="dark"]) .albums .danger { color:#ffb1ba; }
:global([data-theme="dark"]) .albums .journey-step { background:#1b2c42; color:#c0d0e4; border-color:#3a506b; }
:global([data-theme="dark"]) .albums .journey-step.done { background:#173f39; color:#aff0d0; border-color:#347e66; }
:global([data-theme="dark"]) .albums .picker { background:var(--ice-blue); color:var(--foreground); }
:global([data-theme="dark"]) .albums button:not(.danger):not(.quiet) { background:#274769; color:#ecf6ff; }
:global([data-theme="dark"]) .albums button:hover:not(:disabled) { background:#37638c; }
:global([data-theme="dark"]) .albums .placeholder { color:var(--foreground); }
</style>
