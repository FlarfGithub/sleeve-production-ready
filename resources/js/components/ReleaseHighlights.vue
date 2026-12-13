<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { useElementVisibility, usePreferredReducedMotion } from '@vueuse/core';
import { ArrowLeft, ArrowRight, ArrowUpRight, RotateCcw } from '@lucide/vue';
import { tr } from '@/lib/i18n';
import { request } from '@/lib/session';
import ActivityPulse from './ActivityPulse.vue';

type Highlight = { title: string; artist: string; url: string };
const emit = defineEmits<{ available: [boolean] }>();
const items = ref<Highlight[]>([]);
const selected = ref('');
const current = computed(() => items.value.find(item => item.url === selected.value) ?? items.value[0]);
const index = computed(() => current.value ? items.value.indexOf(current.value) : 0);
const fetching = ref(false), failed = ref(false), buffering = ref(false), unavailable = ref(false);
const player = ref<HTMLVideoElement>();
const visible = useElementVisibility(player);
const motion = usePreferredReducedMotion();
const attempt = ref(0);
let jump = location.hash === '#highlights';
let timer: number;
let controller: AbortController | undefined;

async function refresh() {
  if (fetching.value || document.hidden) return;
  fetching.value = true;
  controller = new AbortController();
  try {
    const result = await request<{items: Highlight[]}>('/highlights', 'GET', undefined,
      AbortSignal.any([controller.signal, AbortSignal.timeout(12000)]));
    items.value = result.items;
    emit('available', !!items.value.length);
    failed.value = false;
    if (jump && location.hash === '#highlights' && current.value) {
      await nextTick();
      document.getElementById('highlights')?.scrollIntoView({block:'center'});
    }
    jump = false;
  } catch {
    failed.value = true;
  } finally {
    fetching.value = false;
  }
}
function step(by: number) {
  selected.value = items.value[(index.value + by + items.value.length) % items.value.length].url;
}
function onVisibility() {
  if (document.hidden) player.value?.pause();
  else void refresh();
}
watch([() => current.value?.url, attempt], () => {
  unavailable.value = false;
  buffering.value = true;
});
watch([visible, player, motion], ([shown, video, preference]) => {
  if (!video) return;
  if (!shown || document.hidden) video.pause();
  else if (preference !== 'reduce' && video.muted && !video.currentTime) void video.play().catch(() => { buffering.value=false; });
}, { flush: 'post' });
onMounted(() => {
  void refresh();
  timer = window.setInterval(refresh, 60000);
  document.addEventListener('visibilitychange', onVisibility);
});
onBeforeUnmount(() => {
  controller?.abort();
  clearInterval(timer);
  document.removeEventListener('visibilitychange', onVisibility);
});
</script>

<template>
  <section v-if="current || fetching || failed" id="highlights" :class="{empty: !current}" aria-label="Jackpot">
    <template v-if="current">
      <div class="frame">
        <video ref="player" :key="current.url + attempt" :src="current.url + '/preview'" :aria-label="current.title"
          playsinline controls muted preload="metadata" @waiting="buffering=true" @loadedmetadata="buffering=false"
          @playing="buffering=false" @canplay="buffering=false" @error="unavailable=true" />
        <div v-if="unavailable" class="overlay" role="alert">
          {{ tr('Preview unavailable','Clip indisponibil','Video no disponible','Vidéo indisponible') }}
          <button @click="attempt++;refresh()"><RotateCcw :size="16"/>{{ tr('Retry','Reîncearcă','Reintentar','Réessayer') }}</button>
        </div>
        <div v-else-if="buffering" class="overlay loading"><ActivityPulse>{{tr('Loading preview…','Se încarcă clipul…','Cargando vídeo…','Chargement…')}}</ActivityPulse></div>
      </div>
      <div class="meta">
        <small>JACKPOT / {{ tr('NEW RELEASES','LANSĂRI NOI','NOVEDADES','NOUVEAUTÉS') }} · 15 s</small>
        <div :key="current.url" aria-live="polite">
          <h2>{{ current.title }}</h2>
          <p>{{ current.artist }}</p>
        </div>
        <a :href="current.url">{{ tr('Open release','Vezi lansarea','Ver lanzamiento','Voir la sortie') }} <ArrowUpRight :size="19" /></a>
        <div v-if="items.length > 1" class="controls">
          <button :aria-label="tr('Previous','Înapoi','Anterior','Précédent')" @click="step(-1)"><ArrowLeft/></button>
          {{ index+1 }} / {{ items.length }}
          <button :aria-label="tr('Next','Înainte','Siguiente','Suivant')" @click="step(1)"><ArrowRight/></button>
        </div>
      </div>
    </template>
    <ActivityPulse v-else-if="fetching">{{ tr('Loading releases…','Se încarcă lansările…','Cargando lanzamientos…','Chargement des sorties…') }}</ActivityPulse>
    <button v-else @click="refresh"><RotateCcw :size="16"/>{{ tr('Reload releases','Reîncarcă lansările','Recargar lanzamientos','Recharger les sorties') }}</button>
  </section>
</template>

<style scoped>
section { position:relative;background:#b7efca;color:#10251f;padding:48px 6%;display:flex;align-items:center;justify-content:center;gap:6%; }
section.empty { padding:14px 5% }
.frame { width:min(33%,310px);aspect-ratio:9/16;position:relative;background:#111;flex:none;overflow:hidden;border-radius:8px }
video { width:100%;height:100%;display:block }
.overlay { position:absolute;inset:0;display:grid;place-content:center;justify-items:center;gap:12px;color:white;background:#111b }
.loading { pointer-events:none }
.meta { width:min(50%,480px);overflow-wrap:anywhere }
small,.controls { font-size:12px;font-weight:800 }
h2 { font-size:54px;line-height:1.08;font-weight:850;margin:12px 0;letter-spacing:0 }
.meta p { font-size:21px;color:inherit }
.controls,a,button { display:flex;gap:12px;align-items:center }
.controls,a { margin-top:24px }
a { width:fit-content;font-weight:800;min-height:44px;border-bottom:2px solid }
button { padding:0 12px;min-height:46px;cursor:pointer;border:1px solid;border-radius:6px }
button:hover { color:white;background:#10251f }
video,[aria-live] { animation:sleeve-rise .32s ease-out }
@media(max-width:720px){
  section { flex-direction:column;gap:22px;padding:32px 6% }
  .frame { width:min(95%,264px) }
  .meta { width:100%;text-align:center }
  h2 { font-size:32px }
  .controls,a { justify-content:center;margin:12px auto 0 }
}
</style>
