<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { ArrowUpRight, BookmarkCheck, BookmarkPlus, CalendarDays, Check, ChevronRight, Copy, History, ListMusic, Mail, RotateCcw, Search, Send, Trash2 } from '@lucide/vue'
import { locale, tr } from '@/lib/i18n'
import { daysUntil, editorialDate, matchPlaylists, pitchContext, pitchFor, type Application, type Curator, type Draft, type Match, type Song } from '@/lib/promotion'
import { usePromotionState, useCopy } from '@/composables/usePromotionState'
import coast from '../assets/coast.webp'
import concert from '../assets/concert.webp'
import sea from '../assets/ai-ref-body.webp'
import portrait from '../assets/ai-ref-intro-b.webp'

const props = defineProps<{ song: Song; today: string; directory: Curator[]; scope: string; sample: boolean; url: string }>()
const covers = [sea, concert, coast, coast, portrait, sea, portrait, concert]
const { state, temporary } = usePromotionState(props.scope + ':pitch', {
  history: [] as Application[], drafts: {} as Record<number, Draft>,
  personal: {} as Record<number, string>,
})
const { copy, status } = useCopy()
const days = computed(() => daysUntil(props.song.date, props.today))
const view = ref<'discover' | 'queue' | 'history' | 'editorial'>(days.value && days.value > 0 ? 'editorial' : 'discover')
const q = ref('')
const eligibleOnly = ref(false)
const focusId = ref<number>()
const detail = ref<HTMLElement>()
const selected = ref<number[]>([])
const approved = ref(false)
const matches = computed(() => matchPlaylists(props.directory, props.song, props.today))
const visible = computed(() => matches.value.filter(m => (!eligibleOnly.value || !m.reason)
  && [m.playlist, m.name, m.editor, ...m.genres].join(' ').toLowerCase().includes(q.value.trim().toLowerCase())))
const current = computed(() => visible.value.find(m => m.id === focusId.value) ?? visible.value[0])
const queue = computed(() => matches.value.filter(m => state.value.drafts[m.id]))
const generated = computed(() => {
  if (!current.value) return ''
  const ro = current.value.languages[0] === 'ro'
  const story = props.sample ? (ro ? 'Am fost la un pas să tai un vers din refren. Acum e primul lucru pe care vreau să-l auzi.' : 'I nearly cut a line from the chorus. Now it’s the first thing I want you to hear.') : ''
  return pitchFor(props.song, current.value, story, props.url)
})
const context = computed(() => pitchContext(props.song, props.url))
function changeText(id: number, text: string) {
  state.value.personal[id] = text
  if (state.value.drafts[id]) state.value.drafts[id].text = text
}
const message = computed({
  get: () => state.value.personal[current.value.id] ?? generated.value,
  set: (text: string) => changeText(current.value.id, text),
})
function reason(m: Match) {
  if (!m.reason) return ''
  return {
    paused: tr('Submissions paused','Înscrieri oprite','En pausa','En pause'),
    unknown: tr('Set a release date','Completează data lansării','Falta la fecha','Date à préciser'),
    upcoming: tr('After release','După lansare','Tras el estreno','Après la sortie'),
    expired: tr('Over 30 days old','Au trecut 30 de zile','Más de 30 días','Plus de 30 jours'),
    language: tr('Language mismatch','Altă limbă','Otro idioma','Autre langue'),
  }[m.reason]
}
const tabs = computed(() => [
  { id: 'discover', label: tr('Discover','Descoperă','Descubrir','Découvrir'), icon: ListMusic },
  { id: 'queue', label: tr('Review','De aprobat','Revisar','À valider') + ' · ' + queue.value.length, icon: BookmarkCheck },
  { id: 'history', label: tr('History','Istoric','Historial','Historique') + ' · ' + state.value.history.length, icon: History },
  { id: 'editorial', label: 'Spotify Editorial', icon: CalendarDays },
] as const)
const simulation = computed(() => tr('Fictional curators. No messages are sent.', 'Curatori fictivi. Mesajele rămân în simulare.', 'Curadores ficticios. No se envían mensajes.', 'Curateurs fictifs. Aucun envoi réel.'))
const target = computed(() => props.song.date && editorialDate(props.song.date))
function dateLabel(date: string) {
  return new Date(date).toLocaleDateString(locale.value, { dateStyle: 'medium', timeZone: 'UTC' })
}
function pick(id: number) {
  focusId.value = id
  if (window.matchMedia('(max-width: 800px)').matches) detail.value?.scrollIntoView({ block: 'start' })
}
function save(m: Match) {
  if (!message.value.trim() || m.reason) return
  if (valid(m)) {
    view.value = 'queue'
    return
  }
  state.value.drafts[m.id] = { text: message.value, playlist: m.playlist, criteria: m.matched, title: props.song.title, context: context.value }
  if (!selected.value.includes(m.id)) selected.value.push(m.id)
}
function remove(id: number) {
  delete state.value.drafts[id]
  selected.value = selected.value.filter(v => v !== id)
}
function valid(m: Match) {
  const draft = state.value.drafts[m.id]
  return !m.reason && draft?.text.trim() && draft.context === context.value
}
const batch = computed(() => queue.value.filter(m => selected.value.includes(m.id) && valid(m)))
watch([selected, () => state.value.drafts, () => props.song, view], () => { approved.value = false }, { deep: true })
function submit() {
  if (!approved.value || !batch.value.length) return
  const at = new Date().toISOString()
  for (const m of batch.value) {
    state.value.history.unshift({ ...state.value.drafts[m.id], id: m.id, status: 'submitted', at })
    remove(m.id)
    delete state.value.personal[m.id]
  }
  approved.value = false
  view.value = 'history'
}
</script>

<template>
  <nav class="promo-tabs">
    <button v-for="tab in tabs" :key="tab.id" :aria-pressed="view === tab.id" @click="view = tab.id">
      <component :is="tab.icon" /> {{ tab.label }}
    </button>
  </nav>
  <div v-if="view === 'discover'" class="promo-split">
    <section class="directory-pane">
      <div class="search-row">
        <label class="search-box"><Search /><input v-model="q" type="search" :placeholder="tr('Search playlists or curators','Caută playlist sau curator','Buscar playlists o curadores','Chercher une playlist ou un curateur')" /></label>
        <label class="tick"><input v-model="eligibleOnly" type="checkbox" />{{ tr('Eligible only','Doar eligibile','Solo elegibles','Éligibles') }}</label>
      </div>
      <div class="minor-row"><span>{{ visible.length }} {{ tr('playlists','playlisturi','playlists','playlists') }}</span><span>{{ tr('Criteria matched','Criterii îndeplinite','Criterios cumplidos','Critères remplis') }}</span></div>
      <div class="playlist-list">
        <button v-for="m in visible" :key="m.id" class="playlist-choice" :aria-pressed="m.id === current?.id" @click="pick(m.id)">
          <img :src="covers[m.id - 1]" alt="" :class="'art-' + m.id" />
          <span><strong>{{ m.playlist }} <BookmarkCheck v-if="state.drafts[m.id]" /></strong><small>{{ m.name }} · {{ m.genres[0] }}</small></span>
          <span :class="m.reason ? 'muted-text' : 'fit'">{{ reason(m) || (m.total ? m.matched.length + ' / ' + m.total : '—') }}</span>
          <ChevronRight />
        </button>
      </div>
      <p v-if="!visible.length" class="notice">{{ tr('No matches. Try other filters.','Niciun rezultat. Încearcă alte filtre.','Sin resultados. Prueba otros filtros.','Aucun résultat. Modifiez les filtres.') }}</p>
      <p class="notice">{{ simulation }}</p>
    </section>

    <section v-if="current" ref="detail" class="pitch-editor">
      <div class="playlist-heading">
        <img :src="covers[current.id - 1]" alt="" :class="'art-' + current.id" />
        <div><p class="overline">{{ current.editor }} · {{ current.name }}</p>
          <h2>{{ current.playlist }}</h2>
          <p>{{ current.channel === 'email' ? 'Email' : tr('Form','Formular','Formulario','Formulaire') }} · {{ current.fee }} € · {{ tr('Checked','Verificat','Revisado','Vérifié') }} {{ dateLabel(current.checked) }}</p>
        </div>
      </div>
      <div class="criteria">
        <span v-for="v in [...current.genres, ...current.moods, ...current.languages]" :key="v" :class="{ met: current.matched.includes(v) }"><Check v-if="current.matched.includes(v)" />{{ v }}</span>
      </div>
      <p class="rule">{{ current.window === 'recent' ? tr('First 30 days only','Doar în primele 30 de zile','Primeros 30 días','30 premiers jours') : tr('Released tracks only','Doar piese lansate','Solo temas publicados','Titres déjà sortis') }} · {{ tr('One track per pitch','O piesă per propunere','Un tema por propuesta','Un titre par proposition') }}</p>
      <div class="editor-title">
        <h3><Mail /> {{ tr('Personal pitch','Mesaj personalizat','Mensaje personal','Message personnel') }}</h3>
        <button class="icon-btn" :title="tr('Restore template','Revino la model','Restaurar plantilla','Rétablir le modèle')" @click="message = generated"><RotateCcw /></button>
        <button class="icon-btn" :title="tr('Copy','Copiază','Copiar','Copier')" @click="copy(message)"><Copy /></button>
      </div>
      <textarea v-model="message" aria-label="Pitch" rows="11" maxlength="1800" />
      <div class="minor-row"><span role="status">{{ status === 'copied' ? '✓' : status === 'error' ? tr('Copy manually','Copiază manual','Copia manualmente','Copiez manuellement') : tr('Editable draft','Schiță editabilă','Borrador editable','Brouillon modifiable') }}</span>{{ message.length }} / 1800</div>
      <div class="action-row">
        <button class="primary-action" :disabled="!message.trim() || !!current.reason" @click="save(current)">
          <BookmarkPlus />{{ reason(current) || (valid(current) ? tr('Review draft','Verifică schița','Revisar borrador','Relire le brouillon') : tr('Save for review','Adaugă la aprobare','Guardar para revisar','Ajouter à la sélection')) }}
        </button>
        <button v-if="queue.length" class="tool-link" @click="view = 'queue'">{{ tabs[1].label }} <ChevronRight /></button>
      </div>
    </section>
  </div>
  <section v-else-if="view === 'editorial'" class="promo-content">
    <p class="overline">Spotify for Artists · Music → Upcoming</p>
    <h2 v-if="days === null">{{ tr('Set your release date','Alege data lansării','Elige la fecha de salida','Choisissez la date de sortie') }}</h2>
    <h2 v-else-if="days <= 0">{{ tr('The scheduled date has arrived','A sosit data lansării','Ya llegó la fecha','Date de sortie atteinte') }}</h2>
    <h2 v-else>{{ tr('Release Radar target','Reper pentru Release Radar','Fecha para Release Radar','Date cible pour Release Radar') }} · {{ dateLabel(target) }}</h2>
    <p v-if="days !== null && days > 0 && days < 7">{{ tr('Under seven days left. Check eligibility now.', 'Au rămas sub șapte zile. Verifică acum eligibilitatea.', 'Quedan menos de siete días. Revisa la elegibilidad.', 'Moins de sept jours. Vérifiez votre éligibilité.') }}</p>
    <p>{{ tr('An Admin or Editor can pitch one unreleased song at a time. Excludes compilations and featured-only credits. Pitch at least seven days ahead for followers’ Release Radar.', 'Un administrator sau editor poate propune o singură piesă nelansată odată. Sunt excluse compilațiile și piesele pe care apari doar ca invitat. Trimite cu cel puțin șapte zile înainte pentru Release Radar al urmăritorilor.', 'Un administrador o editor puede proponer un tema inédito a la vez. Se excluyen compilaciones y colaboraciones como invitado. Envía con al menos siete días para Release Radar.', 'Un admin ou éditeur peut proposer un titre inédit à la fois, hors compilations et participations. Prévoyez sept jours minimum pour le Radar des sorties.') }}</p>
    <p>{{ tr('Sleeve simulates distribution. Only Spotify can confirm eligibility. Placement is never guaranteed.', 'Distribuția Sleeve este simulată. Spotify confirmă eligibilitatea. Includerea editorială nu este garantată.', 'Distribución simulada. Spotify confirma la elegibilidad. No se garantiza inclusión.', 'Distribution simulée. Spotify confirme votre éligibilité. Aucune sélection garantie.') }}</p>
    <div class="action-row">
      <a class="primary-action" href="https://artists.spotify.com/" target="_blank" rel="noopener noreferrer">Spotify for Artists <ArrowUpRight /></a>
      <a class="tool-link" href="https://support.spotify.com/us/artists/article/pitching-music-and-videos-to-playlist-editors/" target="_blank" rel="noopener noreferrer">{{ tr('Official guide','Ghid oficial','Guía oficial','Guide officiel') }} <ArrowUpRight /></a>
    </div>
  </section>
  <section v-else class="promo-content">
    <h2>{{ view === 'queue' ? tabs[1].label : tabs[2].label }}</h2>
    <p>{{ simulation }}</p>
    <template v-if="view === 'queue' && queue.length">
      <article v-for="m in queue" :key="m.id" class="review-item">
        <div class="editor-title">
          <label class="tick"><input v-model="selected" type="checkbox" :value="m.id" :disabled="!valid(m)" />{{ m.playlist }}</label>
          <button class="icon-btn" :title="tr('Remove','Elimină','Eliminar','Retirer')" @click="remove(m.id)"><Trash2 /></button>
        </div>
        <textarea :value="state.drafts[m.id].text" @input="changeText(m.id, ($event.target as HTMLTextAreaElement).value)" :aria-label="m.playlist" rows="5" maxlength="1800" />
        <p v-if="!valid(m)" role="alert">{{ reason(m) || tr('Review the song details and save again.', 'Verifică datele piesei și salvează din nou.', 'Revisa los datos y vuelve a guardar.', 'Vérifiez les données et enregistrez à nouveau.') }}</p>
      </article>
      <label class="tick"><input type="checkbox" v-model="approved" :disabled="!batch.length" />{{ tr('I approve the selected drafts','Aprob schițele selectate','Apruebo los borradores seleccionados','Je valide les brouillons sélectionnés') }} ({{ batch.length }})</label>
      <button class="primary-action" :disabled="!approved || !batch.length" @click="submit"><Send />{{ tr('Simulate submission','Simulează trimiterea','Simular envío','Simuler l’envoi') }}</button>
    </template>
    <template v-else-if="view === 'history' && state.history.length">
      <article v-for="item in state.history" :key="item.at + item.id" class="review-item">
        <h3>{{ item.playlist }} · {{ item.status === 'submitted' ? tr('Submitted','Trimis','Enviado','Envoyé') : item.status === 'reviewing' ? tr('Under review','În evaluare','En revisión','En examen') : tr('Declined','Refuzat','Rechazado','Refusé') }} (demo)</h3>
        <p>{{ new Date(item.at).toLocaleString(locale) }} · {{ item.criteria.join(' · ') }}</p>
        <details><summary>{{ item.title }}</summary><p class="preserve">{{ item.text }}</p></details>
        <button v-if="item.status === 'submitted'" class="tool-link" @click="item.status = item.id % 2 ? 'declined' : 'reviewing'">{{ tr('Simulate reply','Simulează răspuns','Simular respuesta','Simuler la réponse') }} <ChevronRight /></button>
      </article>
    </template>
    <button v-else class="tool-link" @click="view = 'discover'"><ListMusic />{{ tabs[0].label }}</button>
  </section>
  <p class="notice">{{ temporary ? tr('Storage unavailable','Stocare indisponibilă','Sin almacenamiento','Stockage indisponible') : tr('Drafts and history stay in this tab until you close it.', 'Schițele și istoricul se păstrează până închizi fila.', 'Borradores e historial hasta cerrar esta pestaña.', 'Brouillons et historique conservés dans cet onglet jusqu’à sa fermeture.') }}</p>
</template>
