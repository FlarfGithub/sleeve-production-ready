<script setup lang="ts">
import { tr } from "@/lib/i18n";
import { computed, ref } from "vue";
import {
  Check,
  ArrowRight,
  ArrowLeft,
  Lock,
  LockOpen,
  Layers,
  Shuffle,
  Send,
  ScanEye,
  Search,
  CircleCheck,
} from "@lucide/vue";
import { Button } from "@/components/ui/button";
import { Badge } from "@/components/ui/badge";
import { Tabs, TabsList, TabsTrigger } from "@/components/ui/tabs";
import { Input } from "@/components/ui/input";
import {
  Select,
  SelectTrigger,
  SelectValue,
  SelectContent,
  SelectItem,
} from "@/components/ui/select";
import { Progress } from "@/components/ui/progress";
import Cover from "@/Cover.vue";
import AudioEditor from "@/components/AudioEditor.vue";
import Upload from "@/components/Upload.vue";
import { useRelease, sample, revoke } from "@/lib/release";
import platforms from "../../../contracts/platforms.json";
import type { State, Action } from "@/data";
const props = defineProps<{ data: State; busy: boolean }>();
const emit = defineEmits<{ send: [Action]; go: [number] }>();
const draft = useRelease();
const query = ref("");
const selected = computed(() =>
  platforms.filter(({ label }) => draft.destinations.includes(label)),
);
const matches = computed(() => {
  const term = query.value.trim().toLowerCase();
  return platforms.filter(({ label }) => label.toLowerCase().includes(term));
});
function selectAll(all: boolean) {
  draft.destinations = all ? platforms.map(({ label }) => label) : [];
  query.value = "";
}
function genreLabel(genre: string) {
  if (genre === "Alternative") return tr('Alternative', 'Alternativ', 'Alternativa', 'Alternatif');
  if (genre === "Electronic") return tr('Electronic', 'Electronic', 'Electrónica', 'Électronique');
  return genre;
}
const steps = computed(() => [
  ["audio", "Audio"],
  ["art", tr('Artwork', 'Copertă', 'Portada', 'Pochette')],
  ["distribution", tr('Distribution', 'Distribuție', 'Distribución', 'Distribution')],
]);
const stepIndex = computed(() => steps.value.findIndex((s) => s[0] === draft.step));
const completed = computed(() => [
  draft.audioReady,
  draft.artworkReady,
  props.data.published,
]);
const done = computed(() => completed.value.filter(Boolean).length);
const artError = ref(false),
  reading = ref(false);
const today = new Date().toLocaleDateString("sv-SE");
const valid = computed(
  () =>
    draft.audioReady &&
    draft.artworkReady &&
    draft.title.trim() &&
    draft.artist.trim() &&
    selected.value.length > 0 &&
    (!draft.date || draft.date >= today),
);
function changeStep(index: number) {
  draft.step = steps.value[index][0];
  window.scrollTo(0, 0);
}
function choose(mode: "photo" | "poster" | "lines") {
  revoke(draft.image);
  draft.image = sample.image;
  draft.artMode = mode;
  draft.showTitle = true;
  draft.alternate = false;
  artError.value = false;
}
async function setImage(file: File) {
  const url = URL.createObjectURL(file);
  const img = new Image();
  img.src = url;
  const previousReady = draft.artworkReady;
  draft.artworkReady = false;
  reading.value = true;
  try {
    if (!/^image\/(png|jpeg|webp)$/.test(file.type)) throw Error();
    await img.decode();
    revoke(draft.image);
    draft.image = url;
    draft.artMode = "upload";
    draft.alternate = false;
    draft.showTitle = false;
    artError.value = false;
  } catch {
    revoke(url);
    artError.value = true;
  } finally {
    draft.artworkReady = artError.value ? previousReady : true;
    reading.value = false;
  }
}
function publish() {
  if (props.data.published) emit("go", 1);
  else if (valid.value) emit("send", { path: "publish" });
}
</script>
<template>
  <div class="stack enter">
    <Tabs v-model="draft.step" class="workflow">
      <TabsList
        class="w-full bg-white border h-auto p-1.5 rounded-2xl"
        :aria-label="tr('Release steps', 'Etapele lansării', 'Etapas del lanzamiento', 'Étapes de la sortie')"
      >
        <TabsTrigger
          v-for="([value, label], i) of steps"
          :key="value"
          :value="value"
          class="step"
        >
          <span
            ><Check v-if="completed[i]" :size="15" /><template v-else>{{
              i + 1
            }}</template></span
          >{{ label }}
        </TabsTrigger>
      </TabsList>
    </Tabs>
    <div class="grid2 studio" :class="{ editing: draft.step === 'art' }">
      <div class="stack">
        <div class="panel" v-show="draft.step === 'audio'"><AudioEditor /></div>
        <div class="panel stack" v-if="draft.step === 'art'">
          <h2><Layers /> {{ tr('Cover editor', 'Editor de copertă', 'Editor de portada', 'Éditeur de pochette') }}</h2>
          <div class="grid grid-cols-3 gap-2">
            <Button
              v-for="mode of ['photo', 'poster', 'lines'] as const"
              :key="mode"
              :disabled="reading"
              :variant="draft.artMode === mode ? 'default' : 'outline'"
              @click="choose(mode)"
              >{{ mode === "photo" ? tr('Portrait', 'Portret', 'Retrato', 'Portrait') : mode === 'poster' ? tr('Portrait + type', 'Portret + text', 'Retrato + tipo', 'Portrait + texte') : tr('Waves', 'Unde', 'Ondas', 'Ondes') }}</Button
            >
          </div>
          <p class="hint">{{ tr('The demo portrait is AI-generated artwork. Layouts and lettering are edited locally.', 'Portretul din demo este imagine generată cu AI. Layouturile și textele sunt editate local.', 'El retrato de demostración es una imagen generada por IA. La composición es local.', 'Le portrait de démonstration a été généré par IA. La composition est locale.') }}</p>
          <Upload
            accept="image/png,image/jpeg,image/webp"
            :label="tr('Upload a cover', 'Încarcă o copertă', 'Subir una portada', 'Importer une pochette')"
            :hint="tr(
              'JPG, PNG or WebP · Square preview',
              'JPG, PNG sau WebP · Previzualizare pătrată',
              'JPG, PNG o WebP · Vista previa cuadrada',
              'JPG, PNG ou WebP · Aperçu carré',
            )"
            :disabled="reading"
            @file="setImage"
          />
          <p class="problem" v-if="artError" role="alert">{{ tr(
            'Could not open the image. The previous cover was kept.',
            'Imaginea nu a putut fi deschisă. Coperta anterioară a fost păstrată.',
            'No se pudo abrir la imagen. Se ha conservado la portada anterior.',
            'Impossible d’ouvrir l’image. La pochette précédente a été conservée.',
          ) }}</p>
          <div class="actions">
            <Button variant="outline" @click="draft.locked = !draft.locked"
              ><Lock v-if="draft.locked" /><LockOpen v-else />{{
                draft.locked ? tr(
                  'Text locked',
                  'Text blocat',
                  'Texto bloqueado',
                  'Texte verrouillé',
                ) : tr('Text unlocked', 'Text liber', 'Texto desbloqueado', 'Texte déverrouillé')
              }}</Button
            >
            <Button
              variant="secondary"
              :aria-pressed="draft.alternate"
              @click="draft.alternate = !draft.alternate"
              ><Shuffle /> {{ tr('Change palette', 'Schimbă paleta', 'Cambiar paleta', 'Changer la palette') }}</Button
            >
          </div>
          <template v-if="!draft.locked">
            <label class="field"
              >{{ tr('Title', 'Titlu', 'Título', 'Titre') }}<Input
                v-model="draft.title"
                maxlength="36"
                :placeholder="tr('Track name', 'Numele piesei', 'Nombre de la pista', 'Nom du morceau')"
            /></label>
            <div class="actions">
              <label v-if="draft.artMode !== 'lines'" class="inline-label"
                ><input type="checkbox" v-model="draft.showTitle" />{{ tr('Show text', 'Arată textul', 'Mostrar texto', 'Afficher le texte') }}</label
              >
              <Button
                variant="outline"
                @click="
                  draft.position = draft.position === 'top' ? 'bottom' : 'top'
                "
                >{{ tr('Move text', 'Mută textul', 'Mover texto', 'Déplacer le texte') }}</Button
              >
            </div>
          </template>
        </div>
        <form
          v-if="draft.step === 'distribution'"
          class="panel stack"
          id="metadata"
          @submit.prevent="publish"
        >
          <h2><Send /> {{ tr('Release details', 'Detaliile lansării', 'Detalles del lanzamiento', 'Détails de la sortie') }}</h2>
          <div class="fields">
            <label class="field"
              >{{ tr('Title', 'Titlu', 'Título', 'Titre') }}<Input required maxlength="36" v-model="draft.title"
            /></label>
            <label class="field"
              >{{ tr('Artist', 'Artist', 'Artista', 'Artiste') }}<Input required maxlength="50" v-model="draft.artist"
            /></label>
            <div class="field">
              {{ tr('Genre', 'Gen muzical', 'Género musical', 'Genre musical') }}
              <Select v-model="draft.genre"
                ><SelectTrigger class="w-full" :aria-label="tr('Genre', 'Gen muzical', 'Género musical', 'Genre musical')"
                  ><SelectValue>{{ genreLabel(draft.genre) }}</SelectValue></SelectTrigger>
                <SelectContent
                  ><SelectItem
                    v-for="g in [
                      'Alternative',
                      'Pop',
                      'Electronic',
                      'Hip-hop',
                      'Rock',
                      'R&B',
                    ]"
                    :key="g"
                    :value="g"
                    >{{ genreLabel(g) }}</SelectItem
                  ></SelectContent
                >
              </Select>
            </div>
            <label class="field"
              >{{ tr('Release date', 'Data lansării', 'Fecha de lanzamiento', 'Date de sortie') }}<Input
                type="date"
                :min="today"
                v-model="draft.date"
            /></label>
          </div>
          <section v-if="data.published" class="receipt stack">
            <h3><CircleCheck aria-hidden="true" /> {{ tr('Simulated delivery', 'Trimis în simulare', 'Envío simulado', 'Envoi simulé') }}</h3>
            <p>{{ tr(
              'Demo only. No platform received any files or data.',
              'Doar în demo. Nicio platformă nu a primit fișiere sau date.',
              'Solo una demo. Ninguna plataforma ha recibido archivos ni datos.',
              'Démo uniquement. Aucune plateforme n’a reçu de fichiers ni de données.',
            ) }}</p>
            <ul :aria-label="tr(
              'Platforms selected for simulation',
              'Platforme selectate în simulare',
              'Plataformas seleccionadas para la simulación',
              'Plateformes sélectionnées pour la simulation',
            )" class="actions">
              <li v-for="item in selected" :key="item.platform">
                <Check :size="14" aria-hidden="true" /> {{ item.label }}
              </li>
            </ul>
          </section>
          <fieldset v-else :disabled="busy" class="destinations">
            <legend>{{ tr('Distribution platforms', 'Platforme de distribuție', 'Plataformas de distribución', 'Plateformes de distribution') }}</legend>
            <p class="hint">
              {{ tr(
                'Local simulation. No files or data are sent to platforms. Leave the date blank to simulate an immediate release.',
                'Simulare locală. Nu trimitem fișiere sau date către platforme. Fără o dată aleasă, simulăm lansarea imediată.',
                'Simulación local. No se envían archivos ni datos a las plataformas. Deja la fecha en blanco para simular un lanzamiento inmediato.',
                'Simulation locale. Aucun fichier ni aucune donnée ne sont envoyés aux plateformes. Laissez la date vide pour simuler une sortie immédiate.',
              ) }}
            </p>
            <label class="search">
              <Search :size="17" aria-hidden="true" />
              <Input
                v-model="query"
                type="search"
                :aria-label="tr('Search for a platform', 'Caută o platformă', 'Buscar una plataforma', 'Rechercher une plateforme')"
                :placeholder="tr('Search for a platform', 'Caută o platformă', 'Buscar una plataforma', 'Rechercher une plateforme')"
                class="pl-10 h-11"
                @keydown.enter.prevent
              />
            </label>
            <div class="actions picker-tools">
              <span role="status"
                >{{ tr(
                  `${selected.length} of ${platforms.length} selected`,
                  `${selected.length} din ${platforms.length} selectate`,
                  `${selected.length} de ${platforms.length} seleccionadas`,
                  `${selected.length} sur ${platforms.length} sélectionnées`,
                ) }}</span
              >
              <button
                type="button"
                @click="selectAll(selected.length !== platforms.length)"
              >
                {{
                  selected.length === platforms.length
                    ? tr('Deselect all', 'Deselectează toate', 'Deseleccionar todo', 'Tout désélectionner')
                    : tr('Select all', 'Selectează toate', 'Seleccionar todo', 'Tout sélectionner')
                }}
              </button>
            </div>
            <div class="platforms" :key="query">
              <label v-for="item in matches" :key="item.platform">
                <input
                  type="checkbox"
                  :value="item.label"
                  v-model="draft.destinations"
                />
                {{ item.label }}
              </label>
              <p v-if="!matches.length" role="status">
                {{ tr('No platforms found.', 'Nicio platformă găsită.', 'No se encontraron plataformas.', 'Aucune plateforme trouvée.') }}
              </p>
            </div>
          </fieldset>
          <p v-if="!data.published && !valid" class="problem" role="alert">
            {{ tr(
              'Check the track, cover, title, artist and date. Choose at least one platform.',
              'Verifică piesa, coperta, titlul, artistul și data. Alege cel puțin o platformă.',
              'Comprueba la pista, la portada, el título, el artista y la fecha. Elige al menos una plataforma.',
              'Vérifiez le morceau, la pochette, le titre, l’artiste et la date. Choisissez au moins une plateforme.',
            ) }}
          </p>
        </form>
        <div class="actions">
          <Button
            v-if="stepIndex"
            variant="outline"
            @click="changeStep(stepIndex - 1)"
            ><ArrowLeft /> {{ tr('Back', 'Înapoi', 'Atrás', 'Retour') }}</Button
          >
          <Button
            v-if="stepIndex < 2"
            size="lg"
            class="ml-auto"
            @click="changeStep(stepIndex + 1)"
            >{{ tr('Continue to', 'Continuă la', 'Continuar a', 'Continuer vers') }} {{ steps[stepIndex + 1][1] }} <ArrowRight
          /></Button>
          <Button
            v-else
            size="lg"
            :form="data.published ? undefined : 'metadata'"
            :type="data.published ? 'button' : 'submit'"
            :disabled="busy || (!data.published && !valid)"
            @click="data.published && emit('go', 1)"
            >{{ data.published ? tr(
              'Open Jackpot',
              'Deschide Jackpot',
              'Abrir Jackpot',
              'Ouvrir Jackpot',
            ) : tr('Publish in demo', 'Publică în demo', 'Publicar en la demo', 'Publier en démo')
            }}<ArrowRight
          /></Button>
        </div>
      </div>
      <div class="panel stack preview">
        <div class="between">
          <h3><ScanEye /> {{ tr('Preview', 'Previzualizare', 'Vista previa', 'Aperçu') }}</h3>
          <Badge variant="secondary">{{
            data.published ? tr('Published in demo', 'Publicat în demo', 'Publicado en la demo', 'Publié en démo') : tr('Draft', 'Ciornă', 'Borrador', 'Brouillon')
          }}</Badge>
        </div>
        <div class="artwork">
          <Cover :title="draft.title" :artist="draft.artist" />
        </div>
        <div class="text-center wrap-anywhere">
          <strong class="text-2xl tracking-tight">{{ draft.title }}</strong>
          <p>{{ draft.artist }} · {{ tr('Single', 'Single', 'Sencillo', 'Single') }} · {{ genreLabel(draft.genre) }}</p>
        </div>
        <div class="between hint">
          <b>{{ tr(
            'Release progress',
            'Progresul lansării',
            'Progreso del lanzamiento',
            'Avancement de la sortie',
          ) }}</b><span>{{ done }} {{ tr('of', 'din', 'de', 'sur') }} 3</span>
        </div>
        <Progress
          :aria-label="tr('Release progress', 'Progresul lansării', 'Progreso del lanzamiento', 'Avancement de la sortie')"
          :model-value="(done / 3) * 100"
          class="-mt-2"
        />
      </div>
    </div>
  </div>
</template>
<style scoped>
.destinations {
  min-width: 0;
  border-top: 1px solid var(--border);
}
.destinations legend {
  padding-right: 12px;
  font-weight: 800;
  font-size: 17px;
  margin-bottom: 8px;
}
.search {
  display: block;
  position: relative;
  margin-top: 14px;
}
.search svg {
  position: absolute;
  top: 13px;
  left: 13px;
  color: var(--deep-blue);
}
.picker-tools {
  gap: 0 12px;
  font-size: 13px;
  font-weight: 700;
  padding-block: 6px;
  font-variant-numeric: tabular-nums;
}
.picker-tools button {
  min-height: 44px;
  color: var(--deep-blue);
  text-decoration: underline;
  text-underline-offset: 3px;
}
.platforms {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(min(100%, 150px), 1fr));
  gap: 7px;
  max-height: min(36svh, 310px);
  overflow: auto;
  padding: 4px;
  margin: -4px;
  scrollbar-color: var(--light-blue) transparent;
}
.platforms label,
.receipt li {
  display: flex;
  align-items: center;
  gap: 9px;
  padding: 8px 10px;
  border-radius: 9px;
  font-size: 13px;
  font-weight: 700;
}
.platforms label {
  min-height: 44px;
  cursor: pointer;
  border: 1px solid var(--border);
  transition:
    background-color 0.18s,
    border-color 0.18s;
}
.platforms label:has(:checked) {
  background: var(--ice-blue);
  border-color: var(--light-blue);
  color: var(--deep-blue);
}
.platforms input {
  flex: none;
}
.platforms label:is(:hover, :focus-within) {
  border-color: var(--ring);
}
.receipt {
  background: var(--navy);
  padding: 18px;
  border-radius: var(--radius);
  gap: 10px;
  color: white;
}
.receipt h3 svg,
.receipt li svg {
  color: #91edda;
}
.receipt p {
  color: #c0d7f4;
}
.receipt ul {
  justify-content: flex-start;
  gap: 6px;
}
.receipt li {
  background: var(--sidebar-accent);
}

.step {
  height: 48px;
  transition:
    background-color 0.24s,
    color 0.24s;
  display: flex;
  gap: 12px;
  border-radius: 12px;
  font-weight: 750;
  color: var(--muted-foreground);
}
.step span {
  height: 24px;
  width: 24px;
  display: grid;
  place-items: center;
  background: var(--ice-blue);
  color: var(--deep-blue);
  border-radius: 50%;
  font-size: 12px;
}
.step[data-state="active"] {
  background: var(--navy);
  color: white;
}
.step[data-state="active"] span {
  background: var(--light-blue);
}
.artwork {
  border-radius: 14px;
  width: min(100%, 328px);
  margin: auto;
  box-shadow: 0 10px 24px #101f3e20;
}
.field {
  display: grid;
  gap: 8px;
  font-weight: 700;
  min-width: 0;
  grid-template-columns: minmax(0, 1fr);
}
.fields {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 16px;
}
input[type="checkbox"] {
  accent-color: var(--deep-blue);
  width: 17px;
  height: 17px;
}
@media (prefers-reduced-motion: no-preference) {
  .studio > .stack > .panel,
  .receipt {
    animation: sleeve-rise 0.34s var(--sleeve-ease);
  }
  .step[data-state="active"] span {
    animation: sleeve-land 0.36s var(--sleeve-ease);
  }
}
@media (max-width: 420px) {
  .workflow .step span {
    display: none;
  }
}
@media (min-width: 761px) {
  .preview {
    position: sticky;
    top: 20px;
  }
}
@media (max-width: 760px) {
  .step {
    gap: 5px;
    font-size: 12px;
    padding: 0 4px;
    height: 44px;
  }
  .step span {
    width: 18px;
    height: 18px;
  }
  .artwork {
    width: min(60%, 240px);
  }
  .studio.editing .preview {
    order: -1;
  }
}
@media (max-width: 500px) {
  .fields {
    grid-template-columns: minmax(0, 1fr);
  }
}
</style>
