<script setup lang="ts">
import ActivityPulse from './ActivityPulse.vue';
import { computed, ref, shallowRef, watch } from 'vue';
import { ArrowUpRight, AudioLines, Image, PenLine, RefreshCw, Sparkles } from '@lucide/vue';
import { tr } from '@/lib/i18n';
import { request } from '@/lib/session';
import { providers, useWorkspaceAi, type AiOptions, type AiResult } from '@/lib/workspaceAi';
import { captionsToSrt, groupCaptionWords, srtTimestamp, type CaptionCue } from '@/lib/captions';

const props = defineProps<{ releaseId: number }>();
const endpoint = `/api/v1/releases/${props.releaseId}/ai`;
const ai = shallowRef<ReturnType<typeof useWorkspaceAi>>();
const loading = ref(false);
const loadFailed = ref(false);
const captions = ref<CaptionCue[]>([]);
watch(() => ai.value?.result?.words, words => { captions.value = groupCaptionWords(words ?? []); });
const srt = computed(() => captionsToSrt(captions.value));
const icons = { brief: PenLine, 'cover-draft': Image, transcribe: AudioLines };
const labels = computed(() => ({
  brief: tr('Brief & copy', 'Brief și texte', 'Concepto y textos', 'Brief et textes'),
  'cover-draft': tr('Cover draft', 'Schiță de copertă', 'Borrador de portada', 'Esquisse de pochette'),
  transcribe: tr('Transcription', 'Transcriere', 'Transcripción', 'Transcription'),
}));
async function open() {
  if (ai.value || loading.value) return;
  loading.value = true;
  loadFailed.value = false;
  try {
    const options = await request<AiOptions>(endpoint);
    ai.value = useWorkspaceAi(options, (path, data) => request<AiResult>(`${endpoint}/${path}`, 'POST', data));
  } catch {
    loadFailed.value = true;
  } finally {
    loading.value = false;
  }
}
function choose(event: Event) {
  if (ai.value) ai.value.audio = (event.target as HTMLInputElement).files?.[0] ?? null;
}
function downloadCaptions() {
  if (!srt.value) return;
  const url = URL.createObjectURL(new Blob([srt.value], { type: 'application/x-subrip;charset=utf-8' }));
  const link = document.createElement('a');
  link.href = url;
  link.download = 'sleeve-captions.srt';
  document.body.append(link);
  link.click();
  link.remove();
  setTimeout(() => URL.revokeObjectURL(url), 1000);
}
</script>

<template>
  <details class="card assistant" @toggle="open">
    <summary><Sparkles :size="19" aria-hidden="true" />
      {{ tr('Release assistant', 'Asistent de lansare', 'Asistente de lanzamiento', 'Assistant de sortie') }}
      <small v-if="ai">{{ ai.live ? 'LIVE' : 'MOCK' }}</small>
    </summary>
    <ActivityPulse v-if="loading || ai?.busy">{{ tr('Working…', 'Se procesează…', 'Procesando…', 'Traitement…') }}</ActivityPulse>
    <button v-if="loadFailed" type="button" @click="open">
      <RefreshCw :size="16" /> {{ tr('Reload AI tools', 'Reîncarcă instrumentele AI', 'Recargar herramientas de IA', 'Recharger les outils IA') }}
    </button>
    <div v-if="ai" class="tools">
      <a href="/workspace/subscription" target="_blank" rel="noopener">
        {{ tr('AI credits and usage', 'Credite și consum AI', 'Créditos y consumo IA', 'Crédits et utilisation IA') }} <ArrowUpRight :size="15" />
      </a>
      <div class="choices">
        <button v-for="(label, key) in labels" :key="key" type="button" :aria-pressed="ai.action === key"
          :disabled="ai.busy" @click="ai.action = key">
          <component :is="icons[key]" :size="17" />{{ label }} · {{ providers[key] }}
        </button>
      </div>
      <p v-if="!ai.actions[ai.action]" role="status">
        {{ tr('Provider not enabled on this server.', 'Furnizorul nu este activat pe acest server.', 'Proveedor no habilitado en este servidor.', 'Fournisseur non activé sur ce serveur.') }}
      </p>
      <template v-else>
        <p v-if="!ai.live">{{ tr('Mock: Sleeve validates your input without calling a provider.', 'Simulare: Sleeve verifică datele fără să contacteze furnizorul.', 'Simulación: Sleeve valida los datos sin contactar al proveedor.', 'Simulation : Sleeve vérifie vos données sans contacter le fournisseur.') }}</p>
        <template v-if="ai.checking">
          <p v-if="!ai.result">{{ tr('Last cover request', 'Ultima cerere de copertă', 'Última solicitud de portada', 'Dernière demande de pochette') }} · fal</p>
          <button type="button" class="secondary" :disabled="ai.busy" @click="ai.coverId = undefined; ai.prompt = ''">
            {{ tr('Start a new draft', 'Începe o schiță nouă', 'Nuevo borrador', 'Nouvelle esquisse') }}
          </button>
        </template>
        <label v-else-if="ai.action === 'transcribe'">
          {{ tr('Local audio clip', 'Fragment audio local', 'Clip de audio local', 'Extrait audio local') }} · MP3 / WAV · ≤ 60 s · ≤ 2929 KiB
          <input type="file" accept="audio/mpeg,audio/wav,.mp3,.wav" :disabled="ai.busy" @change="choose" />
          <span v-if="ai.audio && ai.audio.size > 2929 * 1024" role="alert">{{ tr('Clip too large.', 'Fișier prea mare.', 'Archivo demasiado grande.', 'Fichier trop volumineux.') }}</span>
        </label>
        <label v-else>
          {{ ai.action === 'brief'
            ? tr('Release notes: sound, story, audience', 'Note despre lansare: sunet, poveste, public', 'Notas: sonido, historia, público', 'Notes : son, histoire, public')
            : tr('Artwork: subject, palette, texture', 'Copertă: subiect, paletă, textură', 'Portada: tema, paleta, textura', 'Pochette : sujet, palette, texture') }}
          <textarea v-model="ai.prompt" maxlength="2000" rows="3" :disabled="ai.busy" />
        </label>
        <template v-if="!ai.result?.url">
          <label v-if="ai.live" class="consent">
            <input type="checkbox" v-model="ai.consent" :disabled="ai.busy" />
            <span v-if="ai.checking">{{ tr('I agree to check this request with fal.', 'Sunt de acord să verific această cerere la fal.', 'Acepto consultar esta solicitud en fal.', 'J’accepte de vérifier cette demande auprès de fal.') }}</span>
            <span v-else>{{ providers[ai.action] }} · {{ tr('I have the rights and agree to send this input to the provider. Charges may apply.', 'Am drepturile și accept trimiterea acestor date către furnizor. Pot exista costuri.', 'Tengo los derechos y acepto enviar estos datos al proveedor. Puede haber costes.', 'Je détiens les droits et accepte l’envoi de ces données au fournisseur. Des frais peuvent s’appliquer.') }}</span>
          </label>
          <button type="button" :disabled="!ai.ready" @click="ai.send">
            <RefreshCw v-if="ai.checking" :size="16" /><Sparkles v-else :size="16" />
            {{ ai.busy ? tr('Working…', 'Se procesează…', 'Procesando…', 'Traitement…')
              : ai.checking ? tr('Check result', 'Verifică rezultatul', 'Consultar resultado', 'Vérifier le résultat')
              : ai.live ? tr('Send to', 'Trimite la', 'Enviar a', 'Envoyer à') + ' ' + providers[ai.action]
              : tr('Test locally', 'Testează local', 'Probar localmente', 'Tester localement') }}
          </button>
        </template>
        <p v-if="ai.creditError" role="alert">{{ ai.creditError }}</p>
        <p v-else-if="ai.failed" role="alert">{{ ai.live
          ? tr('No result. Check the input and provider history before trying again.', 'Fără rezultat. Verifică datele și istoricul furnizorului înainte de a reîncerca.', 'Sin resultado. Revisa los datos y el historial del proveedor antes de reintentar.', 'Aucun résultat. Vérifiez les données et l’historique du fournisseur avant de réessayer.')
          : tr('Check your input and session.', 'Verifică datele și sesiunea.', 'Revisa los datos y la sesión.', 'Vérifiez les données et la session.') }}</p>
        <div v-else-if="ai.result">
          <p v-if="ai.result.provider === 'mock'">{{ tr('Mock complete. No content generated.', 'Simulare încheiată. Nu s-a generat conținut.', 'Simulación completa. No se generó contenido.', 'Simulation terminée. Aucun contenu généré.') }}</p>
          <a v-else-if="ai.result.url" :href="ai.result.url" target="_blank" rel="noopener noreferrer">
            {{ tr('Open cover on fal', 'Deschide coperta pe fal', 'Abrir portada en fal', 'Ouvrir la pochette sur fal') }} <ArrowUpRight :size="16" />
          </a>
          <div v-else-if="captions.length" class="caption-draft">
            <p role="status">{{ tr('Timed caption draft', 'Ciornă de subtitrări cu timpi', 'Borrador de subtítulos con tiempos', 'Brouillon de sous-titres minutés') }}</p>
            <button type="button" :disabled="!srt" @click="downloadCaptions">
              {{ tr('Download SRT', 'Descarcă SRT', 'Descargar SRT', 'Télécharger SRT') }}
            </button>
            <div class="caption-list">
              <label v-for="(cue, index) in captions" :key="cue.startMs">
                {{ tr('Caption', 'Subtitrare', 'Subtítulo', 'Sous-titre') }} {{ index + 1 }}
                · <span class="timecode">{{ srtTimestamp(cue.startMs) }} – {{ srtTimestamp(cue.endMs) }}</span>
                <textarea v-model="cue.text" rows="2" />
              </label>
            </div>
          </div>
          <label v-else-if="ai.result.text">{{ tr('Draft · not saved', 'Ciornă · nesalvată', 'Borrador · sin guardar', 'Brouillon · non enregistré') }}
            <textarea v-model="ai.result.text" rows="6" />
          </label>
          <p v-else>{{ tr('Cover in progress.', 'Copertă în lucru.', 'Portada en curso.', 'Pochette en cours.') }}</p>
        </div>
      </template>
    </div>
  </details>
</template>

<style scoped>
.assistant { overflow-wrap: anywhere; }
summary, button, a, .consent { display: flex; align-items: center; gap: 8px; }
summary { font-size: 18px; font-weight: 800; cursor: pointer; }
summary::after { content: '+'; margin-left: auto; }
[open] summary::after { content: '−'; }
small, a, summary svg { color: var(--deep-blue); }
small { font-size: 11px; }
.tools, label { display: grid; gap: 10px; min-width: 0; }
.tools, summary + button, summary + p { margin-top: 16px; }
.choices { display: flex; gap: 6px; flex-wrap: wrap; }
.caption-draft, .caption-list { display: grid; gap: 10px; }
.caption-draft > button { justify-self: start; }
.caption-list label { display: block; }
.caption-list textarea { display: block; margin-top: 5px; }
.timecode { color: var(--deep-blue); font-variant-numeric: tabular-nums; }
label, button, a { font-size: 13px; font-weight: 750; }
input, textarea, button { max-width: 100%; min-width: 0; }
input[type='file'], textarea { width: 100%; border: 1px solid var(--input); padding: 10px; border-radius: 8px; font-weight: 500; resize: vertical; }
input { accent-color: var(--deep-blue); }
button { background: var(--navy); color: white; border-radius: 8px; padding: 11px 14px; justify-content: center; }
button:disabled { opacity: .55; cursor: not-allowed; }
.choices button, .secondary { background: var(--background); color: var(--foreground); border: 1px solid var(--border); }
.choices button[aria-pressed='true'] { background: var(--ice-blue); border-color: var(--light-blue); }
p, .consent { color: var(--muted-foreground); font-size: 13px; line-height: 1.55; font-weight: 500; }
[role='alert'] { color: var(--destructive); }
svg { flex-shrink: 0; }
</style>
