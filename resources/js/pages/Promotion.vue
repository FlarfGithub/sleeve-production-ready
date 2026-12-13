<script setup lang="ts">
import { computed, ref, onMounted } from 'vue'
import { Head } from '@inertiajs/vue3'
import { ArrowUpRight, AudioLines, Disc3, ListMusic, Pause, Play, Sparkles } from '@lucide/vue'
import { tr } from '@/lib/i18n'
import { request } from '@/lib/session'
import type { Curator, Hub, Song } from '@/lib/promotion'
import { usePromotionState } from '@/composables/usePromotionState'
import PlaylistPitcher from '../components/PlaylistPitcher.vue'
import MarketingAssistant from '../components/MarketingAssistant.vue'
import demo from '../../../contracts/demo.json'
import cover from '../assets/mira.webp'
import music from '../demo.mp3'
import './promotion.css'

type Release = { id: number; artist: string; title: string; date: string | null }
type Track = { id: number; artist: string; title: string; language: string | null }
const props = defineProps<{
  tool: 'pitch' | 'marketing'; userId: number | null; releases: Release[]; releaseId: number | null
  tracks: Track[]; directory: Curator[]; today: string
}>()
const pitcher = props.tool === 'pitch'
const title = pitcher ? 'Playlist Pitcher' : 'Sleeve Marketing AI'
const release = props.releases.find(r => r.id === props.releaseId)
const trackId = Number(new URLSearchParams(location.search).get('track'))
const track = props.tracks.find(t => t.id === trackId) ?? props.tracks[0]
const sample = !release
const base = props.userId ? '/workspace/' : '/demo/'
const query = release ? '?release=' + release.id + (track ? '&track=' + track.id : '') : ''
const other = base + (pitcher ? 'marketing' : 'pitch') + query
const scope = ['sleeve:promotion:v1', props.userId ?? 'demo', release?.id ?? 0, track?.id ?? 0].join(':')
const { state: profile, temporary } = usePromotionState(scope + ':profile', {
  genre: sample ? 'indie' : '', mood: sample ? 'dreamy' : '',
  language: sample ? 'ro' : track?.language?.split('-')[0] ?? '',
  date: sample ? new Date(Date.parse(props.today) - 5 * 86400000).toISOString().slice(0, 10) : release.date ?? '',
})
const song = computed<Song>(() => ({
  ...profile.value,
  artist: track?.artist || release?.artist || demo.artist,
  title: track?.title || release?.title || demo.title,
  date: release?.date || profile.value.date,
}))
const hub = ref<Hub | null>(null)
const failed = ref(false)
async function loadHub() {
  if (!release) return
  failed.value = false
  try {
    hub.value = await request<Hub>('/api/v1/releases/' + release.id + '/hub')
  } catch {
    failed.value = true
  }
}
onMounted(loadHub)
const audio = ref<HTMLAudioElement>()
const playing = ref(false)
const listenUrl = computed(() => hub.value?.hub ? location.origin + hub.value.hub.url : '')
function choose(event: Event, isTrack = false) {
  const id = Number((event.target as HTMLSelectElement).value)
  location.assign(base + props.tool + '?release=' + (isTrack ? release!.id + '&track=' + id : id))
}
</script>

<template>
  <Head :title="title" />
  <main class="promotion">
    <header class="promo-heading">
      <div>
        <p class="overline"><AudioLines /> {{ tr('Promotion','Promovare','Promoción','Promotion') }} · {{ sample ? 'Demo' : song.artist }}</p>
        <h1>{{ title }}</h1>
      </div>
      <a class="tool-link" :href="other">
        <Sparkles v-if="pitcher" /><ListMusic v-else />{{ pitcher ? 'Sleeve Marketing AI' : 'Playlist Pitcher' }} <ArrowUpRight />
      </a>
    </header>

    <div class="song-strip">
      <div class="song-info">
        <button v-if="sample" class="sample-art" :aria-label="playing ? 'Pause' : 'Play'" @click="playing ? audio?.pause() : audio?.play()">
          <img :src="cover" alt="" /><Pause v-if="playing" /><Play v-else />
        </button>
        <Disc3 v-else class="record" />
        <audio v-if="sample" ref="audio" :src="music" preload="none" @play="playing = true" @pause="playing = false" />
        <div v-if="sample"><strong>{{ song.title }}</strong><span>{{ song.artist }} · Demo</span></div>
        <label v-else>{{ tr('Release','Lansare','Lanzamiento','Sortie') }}
          <select :value="release?.id" @change="choose($event)">
            <option v-for="item in releases" :value="item.id" :key="item.id">{{ item.title }}</option>
          </select>
        </label>
      </div>
      <label v-if="track">{{ tr('Song','Piesă','Canción','Titre') }}
        <select :value="track.id" @change="choose($event, true)">
          <option v-for="item in tracks" :value="item.id" :key="item.id">{{ item.title }}</option>
        </select>
      </label>
      <template v-if="pitcher">
        <label>{{ tr('Genre','Gen','Género','Genre') }}
          <select v-model="profile.genre"><option value="">—</option><option v-for="v in ['indie','pop','electronic','lo-fi','hip-hop']" :key="v" :value="v">{{ v[0].toUpperCase() + v.slice(1) }}</option></select>
        </label>
        <label>{{ tr('Mood','Atmosferă','Ánimo','Ambiance') }}
          <select v-model="profile.mood"><option value="">—</option><option v-for="v in ['dreamy','chill','energetic','relaxed']" :key="v" :value="v">{{ v[0].toUpperCase() + v.slice(1) }}</option></select>
        </label>
        <label>{{ tr('Lyrics','Limba piesei','Idioma','Langue') }}
          <select v-model="profile.language"><option value="">—</option>
            <option v-for="v in new Set(['ro','en','es','fr','zxx', profile.language].filter(Boolean))" :key="v" :value="v">{{ v === 'zxx' ? 'Instrumental' : v.toUpperCase() }}</option>
          </select>
        </label>
      </template>
      <label>{{ tr('Release date','Data lansării','Fecha de salida','Date de sortie') }}
      <input type="date" :value="song.date" :readonly="!!release?.date" @input="profile.date = ($event.target as HTMLInputElement).value" />
      </label>
      <a v-if="release" class="tool-link" :href="'/workspace/albums?release=' + release.id + '#release-hub'">Hub <ArrowUpRight /></a>
    </div>
    <p v-if="sample && userId" class="notice">{{ tr('Sample song','Piesă demonstrativă','Canción de ejemplo','Titre fictif') }} · <a href="/workspace#release-library">{{ tr('Add your release','Adaugă o lansare','Añadir lanzamiento','Ajouter une sortie') }}</a></p>
    <p v-if="failed" role="alert">{{ tr('Hub unavailable','Hub indisponibil','Hub no disponible','Hub indisponible') }} · <button @click="loadHub">{{ tr('Retry','Reîncearcă','Reintentar','Réessayer') }}</button></p>
    <PlaylistPitcher v-if="pitcher" :song="song" :today="today" :directory="directory" :scope="scope" :sample="sample" :url="listenUrl" />
    <MarketingAssistant v-else-if="sample || hub" :song="song" :today="today" :hub="hub" :scope="scope" :pitch-url="other" :release-id="releaseId" :url="listenUrl" />
    <p v-else-if="!failed" role="status">{{ tr('Loading campaign…','Se încarcă datele campaniei…','Cargando campaña…','Chargement de la campagne…') }}</p>
    <p v-if="temporary" role="alert">{{ tr('Storage unavailable','Stocare indisponibilă','Almacenamiento no disponible','Stockage indisponible') }}</p>
  </main>
</template>
