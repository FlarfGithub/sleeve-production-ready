<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { Clapperboard, Info, Lock, Upload } from '@lucide/vue';
import { tr } from '@/lib/i18n';
import { clock, type Track } from '@/lib/album';
import ActivityPulse from './ActivityPulse.vue';

const props = defineProps<{ tracks: Track[]; disabled: boolean; busy: boolean }>();
const emit = defineEmits<{ prepare: [track: number, extra: boolean] }>();
const eligible = computed(() => props.tracks.filter(track => track.duration_ms >= 15000));
const trackId = ref<number>();
const later = ref(false);
watch(eligible, tracks => { trackId.value = tracks[0]?.id; }, { immediate: true });
</script>

<template>
  <div class="handoff">
    <button v-if="later" type="button" @click="later=false">
      <Clapperboard :size="18"/>{{tr('Prepare release','Pregătește lansarea','Preparar lanzamiento','Préparer la sortie')}}
    </button>
    <template v-else>
      <strong>{{tr('Ready to publish a preview?', 'Vrei să publici un clip al lansării?', '¿Quieres publicar un avance?', 'Publier un aperçu de la sortie ?')}}</strong>
      <p>{{tr('Jackpot copies the selected track and artwork privately. Extra footage is optional. You decide what goes live after export.',
        'Jackpot copiază în privat piesa și coperta. Filmările sunt opționale. După export alegi ce publici.',
        'Jackpot copia en privado la canción y la portada. El vídeo es opcional. Tú decides qué publicar tras exportar.',
        'Jackpot copie le morceau et la pochette en privé. Les vidéos sont facultatives. Vous choisissez quoi publier après export.')}}</p>
      <details>
        <summary><Info :size="16"/> {{tr('Find out more','Află mai multe','Más información','En savoir plus')}}</summary>
        <ol>
          <li>{{tr('Pick at least 15 seconds of audio. Jackpot creates three private vertical edits locally with the artwork.',
            'Alege o piesă de cel puțin 15 secunde. Jackpot pregătește local trei variante verticale private cu grafica albumului.',
            'Elige una canción de al menos 15 segundos para crear tres versiones verticales privadas.',
            'Choisissez un morceau de 15 secondes minimum pour trois montages verticaux privés.')}}</li>
          <li>{{tr('A 3s voice note can open the clip. A 12s music video can play up to the closing artwork. External AI needs separate consent.',
            'O notă vocală de 3 secunde poate deschide clipul. Un videoclip de 12 secunde poate acoperi tot montajul până la coperta finală. AI extern cere acord separat.',
            'Añade 3 s de voz o 12 s de vídeo. La IA externa requiere permiso.',
            'Ajoutez 3 s de voix ou 12 s de vidéo. L’IA externe demande votre accord.')}}</li>
          <li>{{tr('Compare openings, export a 15s MP4, then confirm the preview in Hub. You can include it on the homepage and adapt your artist site. Distribution stays simulated.',
            'Compară începuturile, exportă un MP4 de 15 secunde și confirmă clipul în Hub. Îl poți include pe prima pagină și poți adapta site-ul artistului. Distribuția rămâne simulată.',
            'Compara inicios, exporta 15 s y confirma en Hub. Puedes aparecer en portada y adaptar tu sitio. Distribución simulada.',
            'Comparez les débuts, exportez 15 s et confirmez dans Hub. Vous pouvez figurer en accueil et adapter votre site. Distribution simulée.')}}</li>
        </ol>
      </details>
      <label v-if="eligible.length">{{tr('Track for Jackpot','Piesa pentru Jackpot','Canción para Jackpot','Morceau pour Jackpot')}}
        <select v-model="trackId" :disabled="disabled">
          <option v-for="track in eligible" :key="track.id" :value="track.id">{{track.title}} · {{clock(track.duration_ms)}}{{track.use_master ? ' · Auto Master' : ''}}</option>
        </select>
      </label>
      <p v-else>{{tr('Add a track of at least 15 seconds.','Adaugă o piesă de cel puțin 15 secunde.','Añade una canción de 15 s o más.','Ajoutez un titre de 15 s minimum.')}}</p>
      <ActivityPulse v-if="busy">{{tr('Preparing release…','Se pregătește lansarea…','Preparando lanzamiento…','Préparation…')}}</ActivityPulse>
      <div v-else class="choices">
        <button v-if="trackId" type="button" :disabled="disabled" @click="emit('prepare',trackId,false)">
          <Clapperboard :size="17"/>{{tr('Use track and art','Doar piesa și coperta','Canción y portada','Morceau et pochette')}}
        </button>
        <button v-if="trackId" type="button" :disabled="disabled" @click="emit('prepare',trackId,true)">
          <Upload :size="17"/>{{tr('Add more media','Adaugă și materiale','Añadir archivos','Ajouter des médias')}}
        </button>
        <button type="button" class="later" @click="later=true"><Lock :size="16"/>{{tr('Keep private','Păstrează privat','Mantener privado','Garder privé')}}</button>
      </div>
    </template>
  </div>
</template>

<style scoped>
.handoff { display:grid;grid-template-columns:minmax(0,1fr);gap:12px;animation:sleeve-rise .36s ease-out;margin-block:16px;padding-block:16px;border-block:1px solid var(--border);font-size:14px;line-height:1.55 }
strong { font-size:18px }
summary,button,.choices { display:flex;align-items:center;gap:8px }
summary,button { cursor:pointer;font-weight:750 }
summary { color:var(--deep-blue);min-height:36px;text-decoration:underline;text-underline-offset:4px }
ol { list-style:decimal;padding-left:20px }
li { margin-block:6px }
label { display:grid;min-width:0;font-weight:700;gap:6px }
select { width:100%;min-width:0;border:1px solid var(--input);padding:8px;background:var(--card);color:var(--foreground);border-radius:6px }
.choices { flex-wrap:wrap }
button { background:var(--primary);color:var(--primary-foreground);border-radius:6px;min-height:44px;padding:8px 12px }
button:disabled { opacity:.5 }
button:nth-child(2) { background:var(--ice-blue);color:var(--deep-blue) }
button.later { color:var(--foreground);background:transparent }
@media(max-width:520px) { button { width:100%;justify-content:center } }
</style>
