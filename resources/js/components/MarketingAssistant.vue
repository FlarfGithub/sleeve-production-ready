<script setup lang="ts">
import { computed, ref } from 'vue'
import { ArrowUpRight, Check, ChevronRight, Copy, Sparkles } from '@lucide/vue'
import { tr, locale } from '@/lib/i18n'
import { compareLinks, daysUntil, type Hub, type Song } from '@/lib/promotion'
import { useCopy, usePromotionState } from '@/composables/usePromotionState'
import demo from '../../../contracts/demo.json'
import introA from '../assets/ai-ref-intro-a.webp'
import introB from '../assets/ai-ref-intro-b.webp'

const props = defineProps<{ song: Song; today: string; hub: Hub | null; scope: string; url: string; pitchUrl: string; releaseId: number | null }>()
const { state, temporary } = usePromotionState(props.scope + ':plan', {
  done: [] as number[], posts: {} as Record<number, string>, budget: 20,
})
const { status, copy } = useCopy()
const sample = !props.releaseId
const studio = '/workspace/albums?release=' + props.releaseId
const projects = [...new Set(props.hub?.links.map(l => l.project_id))].sort((a, b) => b - a)
const project = ref(projects[0])
const stats = computed(() => compareLinks(props.hub?.links ?? [], project.value))
const days = computed(() => daysUntil(props.song.date, props.today))
const ahead = computed(() => days.value !== null && days.value > 0)
const clips = sample || !!props.hub?.previews.length
const needHub = !sample && !props.hub?.hub
const question = ref(0)
const day = ref(0)
const questions = computed(() => [
  tr('What’s working?', 'Ce funcționează?', '¿Qué funciona?', 'Qu’est-ce qui marche ?'),
  tr('What should I post?', 'Ce postez?', '¿Qué publico?', 'Que publier ?'),
  tr('Who should I pitch?', 'Cui trimit piesa?', '¿A quién contacto?', 'Qui contacter ?'),
])
const first = demo.variants[0]
const second = demo.variants[1]
const difference = first.clicks - second.clicks
const format = (n: number) => n.toLocaleString(locale.value, { maximumFractionDigits: 1 })
const bars = computed(() => sample
  ? demo.variants.map(v => ({ id: v.label, value: v.clicks, desc: v.hook, art: v.label === 'A' ? introA : introB }))
  : stats.value.rows.map(v => ({
    id: v.variant_id, value: v.visits, art: '',
    desc: v.reservations + ' ' + tr('reservations','rezervări','reservas','réservations') + ' · ' + (v.rate === null ? '—' : format(v.rate) + '%'),
  })))
const max = computed(() => Math.max(1, ...bars.value.map(b => b.value)))
const observation = computed(() => {
  if (sample) return tr(`A drove ${difference} more clicks`, `A a adus cu ${difference} mai multe clicuri`, `A generó ${difference} clics más`, `A a généré ${difference} clics de plus`)
  if (!clips) return tr('Start with a short clip','Începe cu un clip scurt','Empieza con un clip','Commencez par un extrait')
  if (needHub) return tr('Give your listeners a destination','Alege unde trimiți ascultătorii','Elige un destino para tu público','Choisissez une destination')
  if (!stats.value.rows.length) return tr('Tag each clip','Creează un link pentru fiecare clip','Etiqueta cada vídeo','Identifiez chaque extrait')
  if (!stats.value.more) return tr('No clear A/B signal','Fără diferență clară între A și B','Sin señal clara entre A y B','Aucun écart clair entre A et B')
  return stats.value.more.variant_id + ' · ' + tr('More reservations per visit','Mai multe rezervări pe vizită','Más reservas por visita','Plus de réservations par visite')
})
const takeaway = computed(() => {
  if (sample) return tr('The line about almost cutting the chorus drew more clicks than the time and place. Test a second story about the lyrics with the same excerpt. Reach is unknown.', 'Povestea versului aproape tăiat a atras mai multe clicuri decât ora și locul. Testează încă o poveste despre versuri pe același fragment. Nu știm câți oameni au văzut clipurile.', 'La historia del estribillo consiguió más clics que la hora y el lugar. Prueba otra historia con el mismo audio. Se desconoce el alcance.', 'L’histoire du refrain a reçu plus de clics que le lieu et l’heure. Testez une autre anecdote sur le même extrait. La portée est inconnue.')
  if (!clips) return tr('Export two Jackpot versions with the same chorus and two different openings.', 'Exportă din Jackpot două versiuni cu același refren și două începuturi diferite.', 'Exporta dos versiones con el mismo estribillo e inicios distintos.', 'Exportez deux versions avec le même refrain et deux introductions.')
  if (needHub) return tr('Review the 15-second preview before publishing your Hub.', 'Verifică fragmentul de 15 secunde înainte să publici Hub-ul.', 'Revisa los 15 segundos antes de publicar el Hub.', 'Vérifiez les 15 secondes avant de publier votre Hub.')
  if (!stats.value.more) return tr('Use a separate Hub link for A and B. Compare reservations per visit after at least 100 visits each. Equal rates are a tie.', 'Folosește linkuri Hub distincte pentru A și B. Compară rezervările pe vizită după minimum 100 de vizite pe fiecare variantă. Ratele egale înseamnă egalitate.', 'Usa enlaces distintos para A y B. Compara reservas por visita con al menos 100 visitas por versión. Tasas iguales son empate.', 'Utilisez deux liens distincts. Comparez les réservations par visite à partir de 100 visites par version. Des taux égaux donnent une égalité.')
  return tr('Repeat the test with the same audience, time slot and invitation. This comparison is descriptive.', 'Repetă testul cu același public, interval și îndemn. Comparația este descriptivă.', 'Repite la prueba con el mismo público, horario y mensaje. Comparación descriptiva.', 'Répétez avec la même audience, le même créneau et le même appel. Comparaison descriptive.')
})
const titles = computed(() => [
  props.url || sample ? tr('Introduce the song','Prezintă piesa','Presenta la canción','Présentez le titre') : tr('Prepare your profile','Pregătește profilul','Prepara tu perfil','Préparez votre profil'),
  tr('Share one lyric','Alege un vers','Comparte un verso','Partagez un vers'),
  clips ? tr('Post a Jackpot clip','Postează un clip Jackpot','Publica un vídeo Jackpot','Publiez un extrait Jackpot') : tr('Record a voice note','Înregistrează o notă vocală','Graba una nota de voz','Enregistrez une note vocale'),
  tr('Ask about the chorus','Întreabă despre refren','Pregunta por el estribillo','Parlez du refrain'),
  tr('Prepare a pitch','Pregătește un pitch','Prepara una propuesta','Préparez un pitch'),
  tr('Ask for a city','Cere un oraș','Pregunta por una ciudad','Demandez une ville'),
  tr('Thank listeners','Mulțumește publicului','Agradece a tu público','Remerciez votre public'),
])
const posts = computed(() => {
  const name = '„' + props.song.title + '”'
  const by = props.song.artist + ' · ' + name
  return [
    by + (ahead.value ? ' · ' + props.song.date : ''),
    name + ' · ' + tr('Which line stayed with you?', 'Ce vers ți-a rămas în minte?', '¿Qué verso recuerdas?', 'Quel vers vous reste en tête ?'),
    name + ' · ' + tr('Here’s a little of what I’ve been working on.', 'Un fragment din ce am lucrat în ultima vreme.', 'Un fragmento de mi nueva música.', 'Voici un extrait de mon dernier projet.'),
    name + ' · ' + tr('How would you finish the chorus?', 'Cum ai încheia refrenul?', '¿Cómo terminarías el estribillo?', 'Comment finiriez-vous le refrain ?'),
    by,
    tr('Where should I play this live?', 'În ce oraș ai vrea să cânt piesa live?', '¿En qué ciudad debería tocarla?', 'Dans quelle ville la jouer en concert ?') + ' ' + name,
    tr('Thanks for listening to', 'Mulțumesc că ai ascultat', 'Gracias por escuchar', 'Merci d’avoir écouté') + ' ' + name + '!',
  ]
})
const brief = computed(() => {
  const fans = tr('Followers','Urmăritori','Seguidores','Abonnés')
  const newFans = tr('New listeners','Ascultători noi','Nuevos oyentes','Nouveaux auditeurs')
  const replies = tr('Replies','Răspunsuri','Respuestas','Réponses')
  const visits = tr('Hub visits','Vizite Hub','Visitas al Hub','Visites du Hub')
  return [
    [newFans, 'Bio', needHub ? tr('Profile visits','Vizite profil','Visitas al perfil','Visites du profil') : visits],
    [fans, 'Story', replies], [newFans, 'Reel', needHub ? replies : visits],
    [fans, 'Story', replies], [tr('Curators','Curatori','Curadores','Curateurs'), 'Playlist Pitcher', replies],
    [fans, 'Story', tr('Cities requested','Orașe cerute','Ciudades pedidas','Villes demandées')], [fans, 'Feed', needHub ? replies : visits],
  ]
})
const caption = computed({
  get: () => state.value.posts[day.value] ?? [posts.value[day.value], props.url].filter(Boolean).join('\n'),
  set: value => { state.value.posts[day.value] = value },
})
const nextDay = computed(() => titles.value.findIndex((_, i) => !state.value.done.includes(i)))
const pitchAdvice = computed(() => ahead.value
  ? tr('Check Spotify for Artists before release. Save independent outreach for release day.', 'Verifică Spotify for Artists înainte de lansare. Păstrează curatorii independenți pentru ziua lansării.', 'Consulta Spotify for Artists antes del estreno. Contacta después a curadores independientes.', 'Consultez Spotify for Artists avant la sortie, puis les curateurs indépendants.')
  : tr('Look for a playlist that accepts the song’s language. Tell the editor why one specific line belongs there.', 'Caută un playlist care acceptă limba piesei. Spune-i editorului de ce un anumit vers se potrivește acolo.', 'Busca una playlist en el idioma de tu tema. Explica por qué encaja un verso.', 'Choisissez une playlist compatible avec la langue du titre. Expliquez pourquoi un vers lui correspond.'))
</script>

<template>
  <p class="notice">{{ tr('Local suggestions · AI simulation','Sugestii locale · Simulare AI','Sugerencias locales · IA simulada','Conseils locaux · IA simulée') }} · {{ sample ? tr('Fictional data','Date fictive','Datos ficticios','Données fictives') : 'Sleeve Hub' }}</p>
  <div class="insights">
    <section class="assistant-pane">
      <p class="overline"><Sparkles /> Sleeve Marketing AI</p>
      <template v-if="question === 0">
        <h2>{{ observation }}</h2><p>{{ takeaway }}</p>
        <a v-if="releaseId" class="tool-link" :href="clips ? studio+'#release-hub' : '/workspace/jackpot?release='+releaseId">{{ clips ? 'Hub' : 'Jackpot Studio' }} <ArrowUpRight /></a>
      </template>
      <template v-else-if="question === 1">
        <h2>{{ titles[nextDay] || tr('Week complete','Săptămână încheiată','Semana terminada','Semaine terminée') }}</h2>
        <p>{{ posts[nextDay] ?? takeaway }}</p>
        <a v-if="nextDay >= 0" class="tool-link" href="#plan" @click="day = nextDay">{{ tr('Open plan','Deschide planul','Ver plan','Voir le plan') }} <ChevronRight /></a>
      </template>
      <template v-else>
        <h2>Playlist Pitcher</h2><p>{{ pitchAdvice }}</p>
        <a class="tool-link" :href="pitchUrl">Playlist Pitcher <ArrowUpRight /></a>
      </template>
      <div class="prompt-list">
        <button v-for="(item, i) in questions" :aria-pressed="question === i" :key="item" @click="question = i">{{ item }}</button>
      </div>
    </section>
    <section class="comparison">
      <div class="editor-title"><h3>{{ sample ? tr('Release clicks','Clicuri spre lansare','Clics al estreno','Clics vers la sortie') : tr('Hub visits','Vizite Hub','Visitas al Hub','Visites du Hub') }}</h3>
        <select v-if="projects.length" v-model="project" aria-label="Jackpot"><option v-for="p in projects" :key="p" :value="p">Jackpot #{{ p }}</option></select>
      </div>
      <div v-for="bar in bars" :key="bar.id" class="metric">
        <img v-if="bar.art" :src="bar.art" alt="" />
        <div><div class="minor-row"><b>{{ bar.id }} · {{ bar.desc }}</b><strong>{{ bar.value }}</strong></div>
          <div class="meter"><div :style="{ width: (bar.value / max * 100) + '%' }" /></div>
        </div>
      </div>
      <p v-if="!bars.length" class="notice">{{ tr('No tagged links yet','Încă nu există linkuri atribuite','Sin enlaces etiquetados','Aucun lien suivi') }}</p>
      <p class="notice">{{ sample ? 'Jackpot · Demo A/B' : tr('Sleeve Hub · All visits, including repeats. Reservations include cancellations.','Sleeve Hub · Vizite inclusiv repetate. Rezervările includ anulările.','Sleeve Hub · Incluye visitas repetidas y reservas canceladas.','Sleeve Hub · Visites répétées et annulations incluses.') }}</p>
    </section>
  </div>
  <section id="plan">
    <div class="editor-title">
      <h2>{{ tr('Release week','Săptămâna lansării','Semana de estreno','Semaine de sortie') }}</h2>
      <b>{{ state.done.length }} / 7</b>
    </div>
    <div class="week-days">
      <button v-for="(title, i) in titles" :key="i" :aria-pressed="day === i" @click="day = i">
        <span>{{ tr('Day','Ziua','Día','Jour') }} {{ i + 1 }} <Check v-if="state.done.includes(i)" /></span>{{ title }}
      </button>
    </div>
    <div class="day-editor">
      <div><h3>{{ titles[day] }}</h3><p>{{ brief[day].join(' · ') }}</p>
        <label class="tick"><input type="checkbox" v-model="state.done" :value="day" />{{ tr('Done','Finalizat','Hecho','Terminé') }}</label>
      </div>
      <a v-if="day === 4" class="primary-action" :href="pitchUrl">Playlist Pitcher <ArrowUpRight /></a>
      <template v-else>
        <textarea v-model="caption" :aria-label="titles[day]" rows="3" maxlength="1200" />
        <button class="tool-link" :disabled="!caption.trim()" @click="copy(caption)"><Copy />{{ status === 'copied' ? '✓' : status === 'error' ? tr('Copy manually','Copiază manual','Copiar manualmente','Copiez manuellement') : tr('Copy','Copiază','Copiar','Copier') }}</button>
      </template>
    </div>
  </section>
  <details class="budget">
    <summary>{{ tr('A/B test budget','Buget de test A/B','Presupuesto A/B','Budget A/B') }} · Demo</summary>
    <p>{{ tr('Same excerpt and audience, two openings. No ad spend.', 'Același fragment și public, două începuturi. Buget simulat, fără cheltuieli.', 'Mismo fragmento y público, dos inicios. Sin gasto.', 'Même extrait et audience, deux débuts. Aucune dépense.') }}</p>
    <label class="tick">{{ state.budget }} € <input type="range" min="0" max="200" step="2" v-model.number="state.budget" /> A · {{ state.budget / 2 }} € / B · {{ state.budget / 2 }} €</label>
  </details>
  <p class="notice">{{ temporary ? tr('Storage unavailable','Stocare indisponibilă','Sin almacenamiento','Stockage indisponible') : tr('Edits stay in this tab.','Editările se păstrează în această filă.','Cambios solo en esta pestaña.','Modifications limitées à cet onglet.') }}</p>
</template>
