<script setup lang="ts">
import { tr } from "@/lib/i18n";
import { computed, ref, onDeactivated, onBeforeUnmount, watch } from "vue";
import {
  ArrowUpRight,
  Volume2,
  VolumeX,
  X,
  Play,
  Pause,
  ChartColumn,
  Clapperboard,
  Download,
  Sparkles,
  Music2,
  Check,
  Plus,
  SlidersHorizontal,
} from "@lucide/vue";
import { toast } from "vue-sonner";
import { Button } from "@/components/ui/button";
import { Badge } from "@/components/ui/badge";
import { Progress } from "@/components/ui/progress";
import { Input } from "@/components/ui/input";
import { Empty, EmptyTitle, EmptyDescription } from "@/components/ui/empty";
import {
  Dialog,
  DialogContent,
  DialogClose,
  DialogHeader,
  DialogTitle,
  DialogDescription,
} from "@/components/ui/dialog";
import { useRelease, time, revoke } from "@/lib/release";
import type { State } from "@/data";
import coast from "@/assets/coast.webp";
import aiIntroA from "@/assets/ai-ref-intro-a.webp";
import aiIntroB from "@/assets/ai-ref-intro-b.webp";
import aiBody from "@/assets/ai-ref-body.webp";

const props = defineProps<{ data: State }>();
defineEmits<{ go: [number, number] }>();
const draft = useRelease();
const selected = ref(0);
const mediaFailed = ref(false);
const hooks = ref<Record<number, string>>({});
const variant = computed(() => props.data.variants[selected.value]);
const aiAds = computed(() => (props.data.aiVideos ?? []).filter(
  (item) => (item.slot === "A" || item.slot === "B") && item.adUrl,
));
const aiAd = computed(() => aiAds.value.find((item) => item.slot === variant.value?.label));
function hookText(v: State["variants"][number]) {
  // Only the untouched demo examples follow the locale, never the artist’s edits.
  if (hooks.value[v.id] !== undefined) return hooks.value[v.id];
  if (v.hook === "Era să tai versul ăsta din refren.")
    return tr('I almost cut this line from the chorus.', v.hook, 'Casi quité esta frase del estribillo.', 'J’ai failli supprimer cette phrase du refrain.');
  if (v.hook === "București, ora 03:17.")
    return tr('Bucharest, 03:17.', v.hook, 'Bucarest, 03:17.', 'Bucarest, 03 h 17.');
  return v.hook;
}
const hook = computed({
  get: () => hookText(variant.value),
  set: (text) => (hooks.value[variant.value.id] = text),
});
type AiClip = NonNullable<State["aiVideos"]>[number];
type ReelMedia = { name: string; src: string; video: boolean; ai?: AiClip };
const referenceFrames = [
  { slot: 'A', src: aiIntroA },
  { slot: 'B', src: aiIntroB },
  { slot: 'body', src: aiBody },
] as const;
const media = ref<ReelMedia[]>([
  { get name() { return tr('Portrait', 'Portret', 'Retrato', 'Portrait'); }, src: draft.image, video: false },
  { get name() { return tr('Waves', 'Valuri', 'Olas', 'Vagues'); }, src: coast, video: false },
  ...referenceFrames.map((frame) => ({ name: `Storyboard ${frame.slot}`, src: frame.src, video: false })),
]);
for (const clip of props.data.aiVideos ?? []) {
  media.value.push({
    name: `fal AI · ${clip.slot}`,
    src: clip.adUrl ?? clip.url,
    video: true,
    ai: clip,
  });
}
const firstAiAd = media.value.findIndex((item) => item.ai?.slot === 'A' && item.ai.adUrl);
const choice = ref(firstAiAd >= 0 ? firstAiAd : 0);
const current = computed(() => media.value[choice.value] ?? media.value[0]!);
const aiPlayback = computed(() => Boolean(current.value.ai?.adUrl));
const audio = ref<HTMLAudioElement>(),
  video = ref<HTMLVideoElement>();
const playing = ref(false),
  muted = ref(false),
  seconds = ref(0),
  duration = ref(15);
const phase = ref<"ready" | "error">("ready");
const exporting = ref(false),
  error = ref<() => string>(),
  generated = ref(false);
function pause() {
  audio.value?.pause();
  video.value?.pause();
  playing.value = false;
}
function seek(t: number) {
  seconds.value = t;
  if (!aiPlayback.value && audio.value) audio.value.currentTime = t;
  if (video.value?.duration) video.value.currentTime = aiPlayback.value ? t : t % video.value.duration;
}
function reset() {
  pause();
  seek(0);
}
function fail(message: () => string) {
  pause();
  error.value = message;
  phase.value = "error";
}
async function toggle() {
  if (playing.value) return pause();
  if (seconds.value >= duration.value) seek(0);
  try {
    if (aiPlayback.value) await video.value?.play();
    else await Promise.all([audio.value?.play(), video.value?.play()]);
    playing.value = true;
  } catch {
    fail(() => tr(
      'Cannot play this media. Check the audio source or choose another file.',
      'Nu putem reda materialul. Verifică sursa audio sau alege alt fișier.',
      'No se puede reproducir el contenido. Comprueba el audio o elige otro archivo.',
      'Lecture impossible. Vérifiez la source audio ou choisissez un autre fichier.',
    ),
    );
  }
}
function tick() {
  seconds.value = (aiPlayback.value ? video.value : audio.value)?.currentTime ?? 0;
  if (seconds.value >= duration.value) reset();
}
function chooseMedia(i: number) {
  reset();
  if (i !== choice.value) mediaFailed.value = false;
  choice.value = i;
  phase.value = mediaFailed.value ? "error" : "ready";
  generated.value = false;
  duration.value = 15;
}
function selectVariant(i: number) {
  selected.value = i;
  const slot = props.data.variants[i]?.label;
  const aiIndex = media.value.findIndex((item) => item.ai?.slot === slot && item.ai.adUrl);
  if (aiIndex >= 0) chooseMedia(aiIndex);
  else reset();
}
function upload(file?: File) {
  if (!file) return;
  if (!/^(image\/(jpeg|png|webp)|video\/(mp4|webm))$/.test(file.type))
    return fail(() => tr(
      'Choose a JPG, PNG or WebP image or an MP4 or WebM video.',
      'Alege o imagine JPG, PNG, WebP sau un clip MP4 ori WebM.',
      'Elige una imagen JPG, PNG o WebP o un vídeo MP4 o WebM.',
      'Choisissez une image JPG, PNG ou WebP ou une vidéo MP4 ou WebM.',
    ));
  media.value.push({
    name: file.name,
    src: URL.createObjectURL(file),
    video: file.type.startsWith("video/"),
  });
  chooseMedia(media.value.length - 1);
}
function generate() {
  reset();
  if (props.data.variants.some((v) => !hookText(v).trim()))
    return fail(() => tr(
      'Enter opening text for each variant.',
      'Completează textul de început pentru fiecare variantă.',
      'Introduce el texto inicial de cada variante.',
      'Saisissez le texte d’introduction de chaque variante.',
    ));
  if (video.value?.error || audio.value?.error || mediaFailed.value)
    return fail(() => tr(
      'Media unavailable. Choose another file and try again.',
      'Material indisponibil. Alege alt fișier și încearcă din nou.',
      'Contenido no disponible. Elige otro archivo y vuelve a intentarlo.',
      'Média indisponible. Choisissez un autre fichier et réessayez.',
    ));
  generated.value = true;
  phase.value = "ready";
  toast.success(tr(
    'Composition preview updated.',
    'Previzualizarea compoziției a fost actualizată.',
    'Vista previa de composición actualizada.',
    'Aperçu de la composition actualisé.',
  ));
}
function unavailable() {
  mediaFailed.value = true;
  fail(() => tr(
    'Cannot open this file. Choose different media.',
    'Acest fișier nu poate fi deschis. Selectează alt material.',
    'No se puede abrir este archivo. Elige otro.',
    'Impossible d’ouvrir ce fichier. Choisissez un autre média.',
  ));
}

watch(
  () => draft.image,
  (url) => {
    media.value[0].src = url;
    chooseMedia(0);
  },
);
watch(
  () => draft.audio,
  () => {
    duration.value = 15;
    reset();
    generated.value = false;
  },
);
function download() {
  const plan = {
    demo: true,
    compositionPrepared: generated.value,
    videoProvider: current.value.ai?.provider ?? null,
    providerRequestId: current.value.ai?.requestId ?? null,
    generatedAdUrl: current.value.ai?.adUrl ?? null,
    track: draft.filename,
    media: current.value.name,
    variant: variant.value.label,
    sourceVideoId: variant.value.id,
    hook: hook.value,
    hookSeconds: Math.min(3, duration.value),
    duration: duration.value,
    format: "9:16",
    link: "#artist",
  };
  const url = URL.createObjectURL(
    new Blob([JSON.stringify(plan, null, 2)], { type: "application/json" }),
  );
  const link = document.createElement("a");
  link.download = "jackpot-" + variant.value.label + ".json";
  link.href = url;
  link.click();
  window.setTimeout(() => revoke(url), 1000);
  exporting.value = false;
}
onDeactivated(() => {
  reset();
  exporting.value = false;
});
onBeforeUnmount(() => {
  pause();
  media.value.filter((m) => m.src.startsWith('blob:')).forEach((m) => revoke(m.src));
});
</script>
<template>
  <div class="jackpot grid2 enter" v-if="variant">
    <section v-if="aiAds.length" class="panel stack ai-ads">
      <div class="between flex-wrap">
        <h2><Sparkles />{{ tr('AI-generated video ads', 'Reclame video generate cu AI', 'Anuncios de vídeo generados con IA', 'Publicités vidéo générées par IA') }}</h2>
        <Badge variant="secondary">fal · Kling · MP4</Badge>
      </div>
      <p class="hint">{{ tr(
        'Real model-generated footage, imported from fal with a stored request ID. The A/B exports share one video body and one music track.',
        'Material video generat de modelul fal, cu ID-ul cererii salvat. Exporturile A/B folosesc același corp video și aceeași piesă.',
        'Vídeo generado por fal con solicitud registrada. Los anuncios A/B comparten el mismo cuerpo y la misma pista.',
        'Vidéo générée par fal avec identifiant de requête enregistré. Les annonces A/B partagent le même corps et la même piste.',
      ) }}</p>
      <div class="ai-gallery">
        <article v-for="ad in aiAds" :key="ad.requestId" class="ai-card">
          <video :src="ad.adUrl!" controls playsinline preload="metadata" :aria-label="`AI ad ${ad.slot}`"></video>
          <div class="between flex-wrap gap-2">
            <div class="stack gap-1 min-w-0">
              <strong>{{ tr('Variant', 'Varianta', 'Variante', 'Variante') }} {{ ad.slot }}</strong>
              <small class="hint">{{ ad.model }} · {{ ad.requestId.slice(0, 8) }}</small>
            </div>
            <a class="ai-download" :href="ad.adUrl!" :download="`sleeve-ai-ad-${ad.slot}.mp4`"><Download :size="16" /> MP4</a>
          </div>
        </article>
      </div>
    </section>
    <div v-else class="panel ai-empty">
      <div class="ai-empty-message" role="status">
        <Sparkles :size="20" />
        <p>{{ tr(
          'AI video ads are awaiting real fal generation. These three editable reference frames are local compositions built from AI-generated still artwork. The editor below is a concept preview; metrics are simulated.',
          'Reclamele video AI așteaptă generarea reală prin fal. Aceste trei cadre de referință sunt compoziții locale din ilustrații generate cu AI. Editorul de mai jos este o previzualizare de concept; cifrele sunt simulate.',
          'Los anuncios IA esperan generación real con fal. Estos tres fotogramas de referencia usan imágenes IA y composición local. El editor es conceptual y las métricas son simuladas.',
          'Les publicités IA attendent une vraie génération fal. Les trois images de référence sont des compositions locales à partir d’images IA. L’éditeur et les statistiques sont simulés.',
        ) }}</p>
      </div>
      <div class="ai-reference-gallery">
        <article v-for="frame in referenceFrames" :key="frame.slot">
          <img :src="frame.src" :alt="`Sleeve storyboard ${frame.slot}`" loading="lazy" />
          <div class="between gap-2 flex-wrap">
            <strong>{{ frame.slot === 'body' ? tr('Shared sequence', 'Secvență comună', 'Secuencia común', 'Séquence commune') : `${tr('Hook', 'Intro', 'Inicio', 'Intro')} ${frame.slot}` }}</strong>
            <a :href="frame.src" :download="`sleeve-ai-reference-${frame.slot}.webp`"><Download :size="14" /> WebP</a>
          </div>
        </article>
      </div>
    </div>
    <div class="panel stack sources">
      <div class="between">
        <h2><Clapperboard />{{ tr('Media', 'Materiale', 'Archivos', 'Médias') }}</h2>
        <Badge variant="secondary">{{ tr('UGC · Demo', 'UGC · Demo', 'UGC · Demo', 'UGC · Démo') }}</Badge>
      </div>
      <div class="inline-label flex-wrap">
        <button
          v-for="(m, i) in media"
          :key="m.src"
          class="thumb"
          :aria-pressed="i === choice"
          :aria-label="m.name"
          @click="chooseMedia(i)"
        >
          <video
            v-if="m.video"
            :src="m.src"
            muted
            playsinline
            preload="metadata"
          ></video>
          <img v-else :src="m.src" alt="" />
          <span v-if="choice === i"><Check :size="14" /></span>
        </button>
        <label
          class="thumb add"
          @dragover.prevent
          @drop.prevent="upload($event.dataTransfer?.files[0])"
        >
          <Plus :size="23" /> {{ tr('Add', 'Adaugă', 'Añadir', 'Ajouter') }}
          <input
            type="file"
            accept="image/jpeg,image/png,image/webp,video/mp4,video/webm"
            :aria-label="tr('Add media', 'Adaugă material', 'Añadir archivo', 'Ajouter un média')"
            class="sr-only"
            @change="
              upload(($event.target as HTMLInputElement).files?.[0]);
              ($event.target as HTMLInputElement).value = '';
            "
          />
        </label>
      </div>
      <div class="actions">
        <span class="hint inline-label min-w-0"
          ><Music2 :size="16" /><span class="truncate"
            >{{ draft.title }} · {{ draft.artist }}</span
          ></span
        >
        <Button @click="generate"
          ><Sparkles />{{
            generated
              ? tr('Refresh composition', 'Actualizează compoziția', 'Actualizar composición', 'Actualiser la composition')
              : tr('Preview composition', 'Previzualizează compoziția', 'Vista previa de composición', 'Aperçu de la composition')
          }}</Button
        >
      </div>
      <p v-if="phase === 'error'" role="alert" class="problem">{{ error?.() }}</p>
    </div>
    <div class="panel stack variants">
      <div class="between flex-wrap">
        <h2><ChartColumn />{{ tr('A/B variants', 'Variante A/B', 'Variantes A/B', 'Variantes A/B') }}</h2>
        <span class="hint">{{ tr('Simulated stats', 'Statistici simulate', 'Estadísticas simuladas', 'Statistiques simulées') }}</span>
      </div>
      <div class="options">
        <button
          v-for="(v, i) in data.variants"
          :key="v.id"
          class="variant"
          :aria-pressed="i === selected"
          @click="selectVariant(i)"
        >
          <span class="between"
            ><b>{{ tr('Variant', 'Varianta', 'Variante', 'Variante') }} {{ v.label }}</b
            ><Check v-if="i === selected" :size="17"
          /></span>
          <span class="hook">{{ hookText(v) }}</span>
          <span class="between"
            ><strong>{{ v.retained }}%</strong><span>{{ tr('at 3 sec', 'la 3 sec.', 'a los 3 s', 'à 3 s') }}</span></span
          >
          <Progress
            :model-value="v.retained"
            :aria-label="tr('Retention ', 'Retenție ', 'Retención ', 'Rétention ') + v.label"
            class="h-1.5 bg-blue-100"
          />
          <span>{{ v.chorus }}% {{ tr(
            'at the chorus',
            'la refren',
            'en el estribillo',
            'au refrain',
          ) }} · {{ tr('Clicks', 'Clicuri', 'Clics', 'Clics') }}: {{ v.clicks }}</span>
        </button>
      </div>
      <p class="hint">
        {{ tr(
          'Only the first 3 seconds differ. Clicks count visits to the artist page. Editing does not change demo data.',
          'Doar primele 3 secunde diferă. Clicurile măsoară accesările paginii artistei. Datele demo rămân fixe când editezi.',
          'Solo cambian los primeros 3 segundos. Los clics miden las visitas a la página del artista. Los datos de la demo no cambian al editar.',
          'Seules les 3 premières secondes diffèrent. Les clics comptent les visites sur la page de l’artiste. Les modifications ne changent pas les données de la démo.',
        ) }}
      </p>
    </div>
    <div class="preview panel stack">
      <div class="between">
        <h3>{{ tr('Preview · 9:16', 'Preview · 9:16', 'Vista previa · 9:16', 'Aperçu · 9:16') }}</h3>
        <Badge variant="secondary">{{ current.ai ? tr('fal AI footage', 'Filmări AI fal', 'Vídeo IA fal', 'Vidéo IA fal') : tr('Local composition', 'Compoziție locală', 'Composición local', 'Composition locale') }}</Badge>
      </div>
      <p v-if="current.ai" class="hint ai-provenance">{{ current.ai.model }} · {{ current.ai.requestId }}</p>
      <div class="reel" :class="{ generated }">
        <video
          v-if="current.video"
          ref="video"
          :key="current.src"
          :src="current.src"
          :loop="!aiPlayback"
          :muted="muted || !aiPlayback"
          playsinline
          @timeupdate="aiPlayback && tick()"
          @ended="aiPlayback && reset()"
          @loadedmetadata="aiPlayback && (duration = Math.min(15, ($event.currentTarget as HTMLVideoElement).duration))"
          @error="unavailable"
        ></video>
        <img v-else :src="current.src" alt="" @error="unavailable" />
        <audio
          ref="audio"
          :src="draft.audio"
          :muted="muted"
          @timeupdate="!aiPlayback && tick()"
          @ended="!aiPlayback && reset()"
          @loadedmetadata="
            duration = Math.min(
              15,
              ($event.currentTarget as HTMLAudioElement).duration,
            )
          "
        ></audio>
        <div class="between relative">
          <span class="reel-tag">{{ tr('Variant', 'Varianta', 'Variante', 'Variante') }} {{ variant.label }}</span>
          <button
            class="sound"
            :aria-pressed="!muted"
            :aria-label="tr('Toggle sound', 'Comută sunetul', 'Alternar sonido', 'Activer ou couper le son')"
            @click="muted = !muted"
          >
            <VolumeX v-if="muted" /><Volume2 v-else />
          </button>
        </div>
        <button
          class="play relative place-self-center"
          :aria-label="playing ? tr('Pause', 'Pauză', 'Pausar', 'Pause') : tr('Play video', 'Redă clipul', 'Reproducir vídeo', 'Lire la vidéo')"
          @click="toggle"
        >
          <Pause v-if="playing" /><Play v-else />
        </button>
        <div class="relative stack gap-3">
          <span v-if="generated" class="caption">{{
            seconds < 3
              ? "Intro"
              : seconds < duration - 3
                ? tr('Single', 'Single', 'Sencillo', 'Single')
                : tr('Listen now', 'Ascultă acum', 'Escuchar ahora', 'Écouter maintenant')
          }}</span>
          <strong>{{ seconds < 3 ? hook : draft.title }}</strong>
          <span class="inline-label text-xs"
            ><Music2 :size="15" />{{ draft.artist }} · {{ draft.title }}</span
          >
          <Button
            class="bg-card text-foreground hover:bg-ice-blue"
            @click="$emit('go', 4, variant.id)"
            >{{ tr('View artist page', 'Vezi pagina artistei', 'Ver página del artista', 'Voir la page de l’artiste') }} <ArrowUpRight
          /></Button>
        </div>
      </div>
      <Button
        variant="outline"
        :disabled="phase === 'error' || !hook.trim()"
        @click="
          pause();
          exporting = true;
        "
        ><Download /> {{ aiAd ? 'MP4' : tr('Export demo plan', 'Exportă planul demo', 'Exportar plan demo', 'Exporter le plan démo') }} · {{ variant.label }}</Button
      >
    </div>
    <div class="panel stack timeline">
      <div class="between">
        <h3><SlidersHorizontal />{{ tr('Timeline', 'Timeline', 'Línea de tiempo', 'Chronologie') }}</h3>
        <span class="hint tabular-nums"
          >{{ time(seconds) }} / {{ time(duration) }}</span
        >
      </div>
      <div>
        <div class="timeline-track">
          <span>Intro {{ variant.label }}</span
          ><span>{{ draft.title }}</span
          ><span>Artist Hub</span>
        </div>
        <input
          :aria-label="tr('Video position', 'Poziție în clip', 'Posición en el vídeo', 'Position dans la vidéo')"
          type="range"
          class="w-full accent-chart-1"
          min="0"
          :max="duration"
          step="0.05"
          :value="seconds"
          @input="seek(Number(($event.target as HTMLInputElement).value))"
        />
      </div>
      <label class="stack gap-2 font-bold"
        >{{ tr('Opening text', 'Text de început', 'Texto inicial', 'Texte d’introduction') }} · {{ variant.label }}
        <Input
          v-model="hook"
          maxlength="70"
          @focus="reset"
          @input="generated = false"
        />
      </label>
    </div>
    <Dialog v-model:open="exporting">
      <DialogContent :show-close-button="false">
        <DialogClose
          class="absolute top-4 right-4 p-1 text-muted-foreground"
          :aria-label="tr('Close', 'Închide', 'Cerrar', 'Fermer')"
        ><X class="size-4" /></DialogClose>
        <DialogHeader
          ><DialogTitle>{{ tr(
            'Demo export · Variant',
            'Export demo · Varianta',
            'Exportación de demo · Variante',
            'Export de démo · Variante',
          ) }} {{ variant.label }}</DialogTitle
          ><DialogDescription
            >{{ aiAd ? tr(
              'The MP4 contains real fal-generated footage. The editable timeline and audience statistics are still demo concepts.',
              'MP4-ul conține video generat real prin fal. Timeline-ul editabil și statisticile rămân concepte demonstrative.',
              'El MP4 contiene vídeo real generado con fal. La línea de tiempo y las estadísticas siguen siendo simuladas.',
              'Le MP4 contient une vraie vidéo générée par fal. La chronologie et les statistiques restent des concepts.',
            ) : tr(
              'Save the plan locally as JSON. Video rendering and publishing to platforms are simulated.',
              'Poți salva planul local în format JSON. Randarea video și publicarea pe platforme sunt simulate.',
              'Puedes guardar el plan localmente en formato JSON. La renderización del vídeo y la publicación en plataformas son simuladas.',
              'Vous pouvez enregistrer le plan en JSON sur votre appareil. Le rendu vidéo et la publication sur les plateformes sont simulés.',
            ) }}</DialogDescription
          ></DialogHeader
        >
        <p>{{ hook }} · 9:16 · {{ time(duration) }}</p>
        <a v-if="aiAd" class="ai-download" :href="aiAd.adUrl!" :download="`sleeve-ai-ad-${variant.label}.mp4`"><Download :size="16" />{{ tr('Download actual AI video (MP4)', 'Descarcă reclama AI reală (MP4)', 'Descargar el anuncio IA real (MP4)', 'Télécharger la vraie vidéo IA (MP4)') }}</a>
        <Button @click="download"><Download /> {{ tr('Download JSON plan', 'Descarcă planul JSON', 'Descargar plan JSON', 'Télécharger le plan JSON') }}</Button>
      </DialogContent>
    </Dialog>
  </div>
  <Empty v-else class="panel"
    ><EmptyTitle>{{ tr('No A/B variants', 'Nu există variante A/B', 'No hay variantes A/B', 'Aucune variante A/B') }}</EmptyTitle
    ><EmptyDescription
      >{{ tr(
        'Check the release media and demo data.',
        'Verifică materialele lansării și datele demo.',
        'Revisa los archivos del lanzamiento y los datos de la demo.',
        'Vérifiez les médias de la sortie et les données de la démo.',
      ) }}</EmptyDescription
    ></Empty
  >
</template>
<style scoped>
.jackpot {
  grid-template-columns: minmax(0, 1.55fr) minmax(325px, 1fr);
}
.ai-ads, .ai-empty { grid-column: 1 / -1; }
.ai-empty { display: grid; gap: 18px; color: var(--muted-foreground); }
.ai-empty-message { display: flex; gap: 12px; align-items: flex-start; }
.ai-empty svg { flex: 0 0 auto; color: var(--chart-1); }
.ai-reference-gallery { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 15px; }
.ai-reference-gallery article { min-width: 0; display: grid; gap: 10px; }
.ai-reference-gallery img { width: 100%; max-height: 260px; aspect-ratio: 9 / 16; object-fit: cover; border-radius: 12px; background: var(--navy); }
.ai-reference-gallery strong { color: var(--foreground); font-size: 13px; }
.ai-reference-gallery a { display: inline-flex; gap: 4px; align-items: center; font-size: 12px; text-decoration: underline; white-space: nowrap; }
.ai-reference-gallery a svg { width: 13px; height: 13px; }
.ai-gallery { display: flex; flex-wrap: wrap; gap: 20px; }
.ai-card { flex: 1 1 220px; max-width: 325px; display: grid; gap: 10px; }
.ai-card video { width: 100%; max-height: 390px; aspect-ratio: 9 / 16; object-fit: contain; background: #080f1c; border-radius: 12px; }
.ai-card small { overflow-wrap: anywhere; }
.ai-download { display: inline-flex; gap: 8px; align-items: center; justify-content: center; padding: 9px 13px; border-radius: 9px; background: var(--chart-1); color: white; font-weight: 700; text-decoration: none; }
.ai-download:hover { filter: brightness(.92); }
.thumb {
  display: grid;
  place-content: center;
  position: relative;
  width: 80px;
  height: 80px;
  border-radius: 12px;
  overflow: hidden;
}
.thumb[aria-pressed="true"] {
  outline: 2px solid var(--chart-1);
  outline-offset: 3px;
}
.thumb img,
.thumb video,
.reel > img,
.reel > video {
  position: absolute;
  inset: 0;
  width: 100%;
  height: 100%;
  object-fit: cover;
}
.thumb span {
  position: absolute;
  bottom: 5px;
  right: 5px;
  border-radius: 50%;
  background: var(--chart-1);
  padding: 3px;
  color: white;
}
.add {
  justify-items: center;
  gap: 4px;
  cursor: pointer;
  background: var(--ice-blue);
  border: 1px dashed var(--ring);
  font-size: 12px;
  font-weight: 700;
  color: var(--deep-blue);
}
.add:focus-within {
  outline: 2px solid var(--ring);
}
.options {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 12px;
}
.variant {
  display: grid;
  text-align: left;
  gap: 10px;
  padding: 16px;
  border: 1px solid var(--border);
  border-radius: 14px;
  color: var(--muted-foreground);
  font-size: 12px;
  font-weight: 650;
}
.variant:hover {
  border-color: var(--light-blue);
}
.variant[aria-pressed="true"] {
  background: var(--muted);
  border-color: var(--chart-1);
  box-shadow: 0 0 0 1px var(--chart-1);
}
.variant b,
.variant strong,
.hook {
  color: var(--foreground);
}
.variant b {
  font-size: 15px;
}
.hook {
  font-size: 14px;
  min-height: 44px;
  overflow-wrap: anywhere;
}
.variant strong {
  font-size: 22px;
}
.preview {
  grid-area: 1/2/4/3;
  position: sticky;
  top: 20px;
}
.reel {
  display: grid;
  grid-template-rows: auto 1fr auto;
  position: relative;
  isolation: isolate;
  width: min(100%, 310px);
  margin: auto;
  aspect-ratio: 9/16;
  overflow: hidden;
  padding: 18px;
  border-radius: 22px;
  background: var(--navy);
  color: white;
}
.reel:after {
  content: "";
  position: absolute;
  inset: 0;
  background: linear-gradient(transparent 26%, #06142aae 78%, #06142aee);
  z-index: -1;
}
.reel > img,
.reel > video {
  z-index: -2;
}
.reel strong {
  font-size: clamp(22px, 1.9vw, 30px);
  letter-spacing: -0.04em;
  line-height: 1.14;
  overflow-wrap: anywhere;
}
.reel .play {
  opacity: 0.9;
}
.caption {
  background: var(--light-blue);
  color: var(--navy);
  width: fit-content;
  padding: 3px 8px;
  border-radius: 5px;
  font-weight: 800;
  font-size: 12px;
}
.generated strong {
  font-style: italic;
}
.reel .inline-label {
  overflow-wrap: anywhere;
}
.reel .stack {
  max-height: 88cqi;
  overflow: auto;
}
.reel {
  container-type: inline-size;
}
@container (max-width:250px) {
  .reel strong {
    font-size: 19px;
  }
}

.sound,
.reel-tag {
  background: #07183188;
  border-radius: 24px;
  padding: 8px 12px;
  font-size: 12px;
  font-weight: 750;
}
.sound {
  padding: 10px;
}
.sound svg {
  width: 18px;
  height: 18px;
}
.processing {
  display: grid;
  align-content: center;
  justify-items: center;
  gap: 12px;
  position: absolute;
  inset: 0;
  background: #101f3ec9;
}
.timeline-track {
  display: grid;
  grid-template-columns: 1fr 3fr 1.4fr;
  gap: 3px;
  margin-bottom: 6px;
}
.timeline-track span {
  padding: 12px 4px;
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
  border-radius: 7px;
  background: var(--ice-blue);
  font-size: 12px;
  text-align: center;
  font-weight: 750;
}
.timeline-track span:nth-child(2) {
  background: #234f87;
  color: white;
}
@media (max-width: 1100px) {
  .variant {
    padding: 11px;
    gap: 7px;
  }
}
@media (max-width: 760px) {
  .jackpot {
    grid-template-columns: minmax(0, 1fr);
  }
  .preview {
    grid-area: auto;
    position: static;
  }
  .thumb {
    width: 70px;
    height: 70px;
  }
  .variant .between {
    gap: 4px;
  }
  .variant b {
    font-size: 13px;
  }
  .variant strong {
    font-size: 18px;
  }
  .hook {
    font-size: 13px;
  }
}
</style>
