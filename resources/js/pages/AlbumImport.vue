<script setup lang="ts">
import { tr } from '@/lib/i18n';
import { ref, computed } from 'vue';
import { Disc3, Import } from '@lucide/vue';
import { clock, type Album, type Summary } from '../lib/album';
import { request } from '../lib/session';
const props = defineProps<{
  expanded?: boolean;
  requestError?: (message: string) => string;
  disabled: boolean;
  releaseId: number;
  sourceId?: number | null;
}>();
const emit = defineEmits<{ imported: [releaseId: number, masterId: number, coverId: number, draftVersion: number] }>();
const records = ref<Summary[]>([]);
const record = ref<Album>();
const choice = ref<number>();
const consent = ref(false);
const pending = ref(false);
const error = ref('');
const copied = ref(false);
const locked = computed(() => pending.value || props.disabled);
const base = '/api/workspace/albums';
async function perform(task: () => Promise<void>) {
  if (pending.value) return;
  pending.value = true;
  error.value = '';
  copied.value = false;
  try {
    await task();
  } catch (e) {
    error.value = e instanceof Error ? e.message : 'Could not load album.';
  } finally {
    pending.value = false;
  }
}
function reset() {
  consent.value = false;
  choice.value = undefined;
  record.value = undefined;
}
function load(event: Event) {
  if (!(event.target as HTMLDetailsElement).open) return;
  perform(async () => {
    reset();
    records.value = (await request<{ data: Summary[] }>(base)).data.filter((a) => a.status === 'ready');
    if (props.sourceId && records.value.some(a => a.id === props.sourceId)) {
      record.value = await request<Album>(`${base}/${props.sourceId}`);
      if (record.value.tracks.length === 1 && record.value.tracks[0].duration_ms >= 15000) {
        choice.value = record.value.tracks[0].id;
      }
    }
  });
}
function select(event: Event) {
  if (locked.value) return;
  const id = Number((event.target as HTMLSelectElement).value);
  perform(async () => {
    reset();
    if (id) record.value = await request<Album>(`${base}/${id}`);
  });
}
function copy() {
  const album = record.value;
  const id = choice.value;
  if (locked.value || !album || !id || !consent.value) return;
  perform(async () => {
    const result = await request<{ master_id: number; cover_id: number; draft_version: number }>(
      `/api/v1/releases/${props.releaseId}/album-track`,
      'POST',
      { album_id: album.id, track_id: id, rights_consent: consent.value },
    );
    consent.value = false;
    copied.value = true;
    emit('imported', props.releaseId, result.master_id, result.cover_id, result.draft_version);
  });
}
</script>
<template>
  <details class="album-import" :open="expanded ?? !!sourceId" @toggle="load">
    <summary>
      <Disc3 :size="19" />
      {{
        tr(
          'Import from Album Engine',
          'Importă din Album Engine',
          'Importar desde Album Engine',
          'Importer depuis Album Engine',
        )
      }}
    </summary>
    <form @submit.prevent="copy">
      <p v-if="pending" role="status">{{ tr('Loading…', 'Se încarcă…', 'Cargando…', 'Chargement…') }}</p>
      <p v-if="error" role="alert">
        {{
          requestError?.(error) ??
          tr(
            error,
            'Nu s-a putut încărca albumul.',
            'No se pudo cargar el álbum.',
            'Impossible de charger l’album.',
          )
        }}
      </p>
      <a v-if="!pending && !records.length" href="/workspace/albums"
        >{{
          tr(
            'Open Album Engine to approve a record',
            'Deschide Album Engine pentru a aproba un album',
            'Abre Album Engine para aprobar un disco',
            'Ouvrez Album Engine pour approuver un disque',
          )
        }}
        ↗</a
      >
      <label v-if="records.length"
        >{{ tr('Approved album', 'Album aprobat', 'Álbum aprobado', 'Album approuvé') }}
        <select :disabled="locked" :value="record?.id ?? ''" @change="select">
          <option value="">
            {{ tr('Choose an album', 'Alege un album', 'Elige un álbum', 'Choisissez un album') }}
          </option>
          <option v-for="item in records" :value="item.id" :key="item.id">
            {{ item.artist }} · {{ item.title }}
          </option>
        </select>
      </label>
      <p v-if="record?.status === 'draft'">
        {{
          tr(
            'Album changed. Review it in Album Engine.',
            'Albumul s-a schimbat. Verifică-l în Album Engine.',
            'El álbum ha cambiado. Revísalo en Album Engine.',
            'L’album a changé. Vérifiez-le dans Album Engine.',
          )
        }}
      </p>
      <template v-if="record?.status === 'ready'">
        <label
          >{{ tr('Track', 'Piesă', 'Pista', 'Piste') }}
          <select
            v-model="choice"
            :disabled="locked"
            @change="
              consent = false;
              copied = false;
            "
          >
            <option :value="undefined">
              {{ tr('Choose a track', 'Alege o piesă', 'Elige una pista', 'Choisissez une piste') }}
            </option>
            <option v-for="t in record.tracks" :key="t.id" :value="t.id" :disabled="t.duration_ms < 15000">
              {{ t.position }}. {{ t.title }} · {{ clock(t.duration_ms) }}{{ t.use_master ? ' · Auto Master' : '' }}
            </option>
          </select>
        </label>
        <small>{{
          tr(
            'MP3 or WAV · 15 s minimum · 200 MiB maximum',
            'MP3 sau WAV · minimum 15 s · maximum 200 MiB',
            'MP3 o WAV · mínimo 15 s · máximo 200 MiB',
            'MP3 ou WAV · 15 s minimum · 200 Mio maximum',
          )
        }}</small>
        <label class="rights"
          ><input type="checkbox" :disabled="locked || !choice" v-model="consent" />
          {{
            tr(
              'I have rights to copy this track and cover to the release.',
              'Am dreptul să copiez această piesă și coperta în cadrul lansării.',
              'Tengo derecho a copiar esta pista y la portada en el lanzamiento.',
              'J’ai le droit de copier cette piste et sa pochette pour cette sortie.',
            )
          }}</label
        >
        <button :disabled="locked || !choice || !consent">
          <Import :size="16" />
          {{
            tr(
              'Copy track and cover',
              'Copiază piesa și coperta',
              'Copiar pista y portada',
              'Copier la piste et la pochette',
            )
          }}
        </button>
        <p role="status" v-if="copied">
          <a href="#release-materials">Jackpot ↗</a>
          {{
            tr(
              'Private copies saved to this release.',
              'Copiile private au fost salvate pentru această lansare.',
              'Se guardaron copias privadas en este lanzamiento.',
              'Copies privées enregistrées pour cette sortie.',
            )
          }}
        </p>
      </template>
    </form>
  </details>
</template>
<style scoped>
.album-import {
  margin: 16px 0;
  border-block: 1px solid var(--border);
  font-size: 14px;
  color: var(--foreground);
}
summary,
button,
.rights {
  display: flex;
  align-items: center;
  gap: 10px;
  cursor: pointer;
}
summary {
  padding: 14px 0;
  font-weight: 800;
  color: var(--deep-blue);
}
form,
label {
  display: grid;
  gap: 8px;
  min-width: 0;
}
form {
  gap: 12px;
  padding-bottom: 18px;
  animation: sleeve-rise 0.26s var(--sleeve-ease);
}
select {
  width: 100%;
  min-width: 0;
  border: 1px solid var(--border);
  padding: 10px;
  border-radius: 6px;
  background: var(--card);
}
button {
  justify-content: center;
  background: var(--navy);
  color: white;
  font-weight: 750;
  padding: 12px;
  border-radius: 8px;
}
button:disabled {
  opacity: 0.5;
  cursor: not-allowed;
}
[role='alert'] {
  color: var(--destructive);
}
a {
  text-decoration: underline;
}
</style>
