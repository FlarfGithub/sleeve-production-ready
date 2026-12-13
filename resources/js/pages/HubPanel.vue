<script setup lang="ts">
import { tr } from '@/lib/i18n';
import ActivityPulse from '@/components/ActivityPulse.vue';
import { computed, nextTick, onMounted, ref, watch } from 'vue';
import { request } from '../lib/session';
const props = defineProps<{
  requestError?: (message: string) => string;
  releaseId: number;
  previewRevision: string;
}>();
type Preview = { job_id: number; project_id: number; variant_id: string };
type Link = { project_id: number; variant_id: string; url: string; visits: number; reservations: number };
type Platform = 'spotify' | 'apple_music' | 'youtube_music';
const platforms: { key: Platform; label: string; example: string }[] = [
  { key: 'spotify', label: 'Spotify', example: 'https://open.spotify.com/album/…' },
  { key: 'apple_music', label: 'Apple Music', example: 'https://music.apple.com/us/album/…' },
  { key: 'youtube_music', label: 'YouTube Music', example: 'https://music.youtube.com/watch?v=…' },
];
const streaming = ref<Record<Platform, string>>({ spotify: '', apple_music: '', youtube_music: '' });
type Status = {
  hub: { url: string; job_id: number; listed: boolean; streaming_links: Partial<Record<Platform, string>> } | null;
  previews: Preview[];
  links: Link[];
};
const notices = computed(() => ({
  live: tr(
    'Your release room is live.',
    'Pagina lansării este publică.',
    'La página de tu lanzamiento ya está publicada.',
    'La page de votre sortie est en ligne.',
  ),
  offline: tr(
    'Your public room and campaign links are now unavailable.',
    'Pagina publică și linkurile campaniei nu mai sunt disponibile.',
    'Tu página pública y los enlaces de campaña ya no están disponibles.',
    'Votre page publique et les liens de campagne ne sont plus accessibles.',
  ),
  ready: tr(
    'Campaign link ready to share.',
    'Linkul campaniei este gata de partajat.',
    'El enlace de campaña está listo para compartir.',
    'Le lien de campagne est prêt à être partagé.',
  ),
  copied: tr('Link copied.', 'Link copiat.', 'Enlace copiado.', 'Lien copié.'),
  manual: tr(
    'Select and copy the link from the field.',
    'Selectează și copiază linkul din câmp.',
    'Selecciona y copia el enlace del campo.',
    'Sélectionnez et copiez le lien dans le champ.',
  ),
}));
function projectLabel(p: Preview | Link) {
  return `${tr('Project', 'Proiect', 'Proyecto', 'Projet')} #${p.project_id} · ${tr('Variant', 'Variantă', 'Variante', 'Variante')} ${p.variant_id}`;
}
function visits(count: number) {
  if (count === 1) return tr('1 visit', '1 vizită', '1 visita', '1 visite');
  const ro = count !== 0 && (count % 100 === 0 || count % 100 >= 20) ? 'de vizite' : 'vizite';
  return `${count} ${tr('visits', ro, 'visitas', count === 0 ? 'visite' : 'visites')}`;
}
function reservations(count: number) {
  if (count === 1) return tr('1 booking', '1 rezervare', '1 reserva', '1 réservation');
  const ro = count !== 0 && (count % 100 === 0 || count % 100 >= 20) ? 'de rezervări' : 'rezervări';
  return `${count} ${tr('bookings', ro, 'reservas', count === 0 ? 'réservation' : 'réservations')}`;
}
const state = ref<Status | null>(null),
  listed = ref(true),
  selected = ref<number | null>(null),
  campaign = ref<number | null>(null),
  consent = ref(false),
  busy = ref(false),
  error = ref(''),
  notice = ref<keyof typeof notices.value>();
let pendingPreviewRefresh = false;
const picker = ref<HTMLSelectElement>();
let pendingJob: number | undefined;
function review(job: number) {
  pendingJob = job;
  document.getElementById('release-hub')?.scrollIntoView({block:'start'});
  if (busy.value) pendingPreviewRefresh = true;
  else if (state.value?.previews.some(p => p.job_id === job)) selectReview();
  else void run(() => refresh(false));
}
function selectReview() {
  if (!pendingJob) return;
  const valid = state.value?.previews.some(p => p.job_id === pendingJob);
  selected.value = valid ? pendingJob : null;
  pendingJob = undefined;
  consent.value = false;
  notice.value = undefined;
  error.value = valid ? '' : tr('Preview unavailable.', 'Clip indisponibil.', 'Vídeo no disponible.', 'Clip indisponible.');
  void nextTick(() => picker.value?.focus({preventScroll:true}));
}
defineExpose({review});
const base = `/api/v1/releases/${props.releaseId}`;
function apply(s: Status, resetLinks = true) {
  if (!state.value) resetLinks = true;
  state.value = s;
  if (resetLinks) listed.value = s.hub?.listed ?? true;
  if (resetLinks) for (const p of platforms) streaming.value[p.key] = s.hub?.streaming_links?.[p.key] ?? '';
  if (!s.previews.some((p) => p.job_id === selected.value))
    selected.value = s.previews.find(p=>p.job_id===s.hub?.job_id)?.job_id ?? s.previews[0]?.job_id ?? null;
  if (!s.previews.some((p) => p.job_id === campaign.value)) campaign.value = s.previews[0]?.job_id ?? null;
}
async function run(fn: () => Promise<void>) {
  if (busy.value) return;
  busy.value = true;
  error.value = '';
  notice.value = undefined;
  try {
    await fn();
  } catch (e) {
    error.value = e instanceof Error ? e.message : 'Request failed.';
  } finally {
    busy.value = false;
    if (pendingPreviewRefresh) {
      pendingPreviewRefresh = false;
      void run(() => refresh(false));
    } else if (!error.value) selectReview();
    else pendingJob = undefined;
  }
}
async function refresh(resetLinks = true) {
  apply(await request<Status>(`${base}/hub`), resetLinks);
}
async function publish() {
  if (!selected.value || !consent.value) return;
  await run(async () => {
    apply(
      await request<Status>(`${base}/hub`, 'POST', {
        job_id: selected.value,
        publication_consent: true,
        listed: listed.value,
        streaming_links: streaming.value,
      }),
    );
    consent.value = false;
    notice.value = 'live';
  });
}
async function unpublish() {
  await run(async () => {
    apply(await request<Status>(`${base}/hub`, 'DELETE'));
    consent.value = false;
    notice.value = 'offline';
  });
}
async function createLink() {
  if (!campaign.value) return;
  await run(async () => {
    await request(`${base}/campaign-links`, 'POST', { job_id: campaign.value });
    await refresh(false);
    notice.value = 'ready';
  });
}
function share(path: string) {
  return new URL(path, location.origin).href;
}
async function copy(path: string) {
  try {
    await navigator.clipboard.writeText(share(path));
    notice.value = 'copied';
  } catch {
    notice.value = 'manual';
  }
}
onMounted(() => run(refresh));
watch([selected, listed, streaming], () => { consent.value = false; }, {deep:true});
watch(
  () => props.previewRevision,
  () => {
    if (busy.value) pendingPreviewRefresh = true;
    else void run(() => refresh(false));
  },
);
</script>
<template>
  <section class="hub-card">
    <div class="top">
      <div>
        <div class="eyebrow">04 / HUB</div>
        <h2>
          {{
            tr('Give it a home.', 'Creează-i o pagină.', 'Dale un espacio propio.', 'Créez-lui un espace.')
          }}
        </h2>
      </div>
      <button class="ghost" type="button" @click="run(() => refresh(false))" :disabled="busy">
        {{ tr('Refresh', 'Actualizează', 'Actualizar', 'Actualiser') }} ↻
      </button>
    </div>
    <p>
      {{
        tr(
          'Share a 15-second Jackpot preview on your own public release room. Your original audio master remains private.',
          'Publică o previzualizare Jackpot de 15 secunde pe pagina lansării. Masterul audio original rămâne privat.',
          'Comparte una vista previa de Jackpot de 15 segundos en la página pública de tu lanzamiento. El máster de audio original sigue siendo privado.',
          'Partagez un aperçu Jackpot de 15 secondes sur la page publique de votre sortie. Votre master audio original reste privé.',
        )
      }}
    </p>
    <p v-if="error" class="error" role="alert">
      {{
        requestError?.(error) ?? tr(error, 'Cererea a eșuat.', 'La solicitud falló.', 'La demande a échoué.')
      }}
    </p>
    <ActivityPulse v-if="busy">{{ tr('Updating Hub…','Se actualizează Hub-ul…','Actualizando Hub…','Mise à jour du Hub…') }}</ActivityPulse>
    <p v-if="notice" role="status">{{ notices[notice] }}</p>
    <template v-if="state"
      ><div v-if="state.hub" class="live">
        <span class="badge">● {{ tr('LIVE', 'PUBLICATĂ', 'PUBLICADA', 'EN LIGNE') }}</span
        ><a :href="state.hub.url" target="_blank" rel="noopener noreferrer"
          >{{
            tr(
              'Open release room',
              'Deschide pagina lansării',
              'Abrir página del lanzamiento',
              'Ouvrir la page de la sortie',
            )
          }}
          ↗</a
        >
        <div class="share">
          <input
            :value="share(state.hub.url)"
            readonly
            :aria-label="
              tr(
                'Release room link',
                'Linkul paginii lansării',
                'Enlace a la página del lanzamiento',
                'Lien vers la page de la sortie',
              )
            "
            @focus="($event.target as HTMLInputElement).select()"
          /><button type="button" @click="copy(state.hub.url)">
            {{ tr('Copy', 'Copiază', 'Copiar', 'Copier') }}
          </button>
        </div>
        <a href="/workspace/site#releases">{{ tr('Site promotions & merch','Promovare pe site și merch','Promoción y merch','Promotion et merch') }} ↗</a>
        <a :href="'/workspace/site?hub='+state.hub.url.split('/').pop()+'#theme'">{{tr('Match artist site to clip','Adaptează site-ul la clip','Adaptar sitio al vídeo','Adapter le site au clip')}} ↗</a>
        <a v-if="state.hub.listed" href="/#highlights">{{tr('Homepage gallery','Galeria de pe prima pagină','Galería de inicio','Galerie d’accueil')}} ↗</a>
        <button type="button" class="ghost" :disabled="busy" @click="unpublish">
          {{ tr('Unpublish', 'Retrage pagina', 'Retirar publicación', 'Dépublier') }}
        </button>
      </div>
      <form v-if="state.previews.length" @submit.prevent="publish">
        <label
          >{{ tr('Public preview', 'Previzualizare publică', 'Vista previa pública', 'Aperçu public')
          }}<select ref="picker" v-model="selected" required :disabled="busy">
            <option v-for="p in state.previews" :key="p.job_id" :value="p.job_id">
              {{ projectLabel(p) }}
            </option>
          </select></label
        >
        <video v-if="selected" class="review" :key="selected" :src="'/api/v1/jobs/'+selected+'/export'" controls playsinline preload="none" />
        <fieldset class="streaming" :disabled="busy">
          <legend>
            {{
              tr(
                'Listen on streaming platforms (optional)',
                'Ascultă pe platformele de streaming (opțional)',
                'Escuchar en plataformas de streaming (opcional)',
                'Écouter sur les plateformes de streaming (facultatif)',
              )
            }}
          </legend>
          <p>
            {{
              tr(
                "Add direct release or track URLs. Remove share parameters such as Spotify's ?si= before publishing.",
                'Adaugă linkuri directe către lansare sau piesă. Înainte de publicare, elimină parametrii de partajare precum ?si= de la Spotify.',
                'Añade enlaces directos al lanzamiento o a la pista. Antes de publicar, elimina los parámetros para compartir, como ?si= de Spotify.',
                'Ajoutez des liens directs vers la sortie ou la piste. Avant de publier, retirez les paramètres de partage comme ?si= de Spotify.',
              )
            }}
          </p>
          <label v-for="p in platforms" :key="p.key"
            >{{ p.label
            }}<input
              type="url"
              v-model.trim="streaming[p.key]"
              :placeholder="p.example"
              maxlength="500"
              autocomplete="off"
          /></label>
        </fieldset>
        <p v-if="state.hub">
          {{
            tr(
              'Changing the preview or streaming links revokes the existing public link and its campaign links.',
              'Dacă modifici previzualizarea sau linkurile de streaming, linkul public actual și linkurile de campanie asociate se dezactivează.',
              'Si cambias la vista previa o los enlaces de streaming, se invalidarán el enlace público actual y sus enlaces de campaña.',
              'Modifier l’aperçu ou les liens de streaming désactive le lien public actuel et ses liens de campagne.',
            )
          }}
        </p>
        <label class="check"><input type="checkbox" v-model="listed" :disabled="busy" />
          {{ tr('Show this clip, artist name and title in Sleeve’s public gallery of 12 recent releases.',
            'Arată clipul, numele artistului și titlul în galeria publică Sleeve cu 12 lansări recente.',
            'Mostrar vídeo, artista y título en la galería pública de 12 lanzamientos.',
            'Afficher le clip, le nom et le titre dans la galerie publique des 12 dernières sorties.') }}
        </label>
        <label class="check"
          ><input type="checkbox" v-model="consent" required :disabled="busy" />
          {{
            tr(
              'I have the rights to publish this preview and agree that anyone with the link may view or save it and see the supplied streaming links.',
              'Am dreptul să public această previzualizare și accept ca oricine are linkul să o poată vedea sau salva și să vadă linkurile de streaming furnizate.',
              'Tengo derecho a publicar esta vista previa y acepto que cualquiera que tenga el enlace pueda verla o guardarla y consultar los enlaces de streaming proporcionados.',
              'J’ai le droit de publier cet aperçu et j’accepte que toute personne disposant du lien puisse le voir ou l’enregistrer et consulter les liens de streaming fournis.',
            )
          }}</label
        ><button :disabled="busy || !consent || !selected">
          {{
            state.hub
              ? tr('Publish changes', 'Publică modificările', 'Publicar cambios', 'Publier les modifications')
              : tr(
                  'Publish release room',
                  'Publică pagina lansării',
                  'Publicar página del lanzamiento',
                  'Publier la page de la sortie',
                )
          }}
          ↗
        </button>
      </form>
      <p v-else>
        {{
          tr(
            'Generate a completed Jackpot preview, then refresh here to publish.',
            'Generează o previzualizare Jackpot. După finalizare, actualizează această secțiune pentru a publica.',
            'Genera una vista previa de Jackpot y, cuando esté lista, actualiza esta sección para publicarla.',
            'Générez un aperçu Jackpot, puis actualisez cette section une fois l’aperçu prêt pour le publier.',
          )
        }}
      </p>
      <div v-if="state.hub" class="campaign">
        <h3>{{ tr('Campaign links', 'Linkuri de campanie', 'Enlaces de campaña', 'Liens de campagne') }}</h3>
        <p>
          {{
            tr(
              'Share a distinct link for each A/B variant. Visits count requests, including repeat visits and bots.',
              'Distribuie câte un link separat pentru fiecare variantă A/B. Numărul de vizite include toate cererile, inclusiv vizitele repetate și cele ale roboților.',
              'Comparte un enlace distinto para cada variante A/B. Las visitas incluyen todas las solicitudes, incluso las repetidas y las de bots.',
              'Partagez un lien distinct pour chaque variante A/B. Les visites comptabilisent toutes les requêtes, y compris les visites répétées et celles des robots.',
            )
          }}
        </p>
        <form @submit.prevent="createLink">
          <label
            >{{ tr('Campaign variant', 'Varianta campaniei', 'Variante de campaña', 'Variante de campagne')
            }}<select v-model="campaign">
              <option v-for="p in state.previews" :key="p.job_id" :value="p.job_id">
                {{ projectLabel(p) }}
              </option>
            </select></label
          ><button :disabled="busy || !campaign">
            {{
              tr(
                'Create campaign link',
                'Creează link de campanie',
                'Crear enlace de campaña',
                'Créer un lien de campagne',
              )
            }}
            ↗
          </button>
        </form>
        <div v-for="l in state.links" :key="l.url" class="link">
          <b>{{ projectLabel(l) }}</b><span>{{ visits(l.visits) }} · {{ reservations(l.reservations) }}</span>
          <div class="share">
            <input
              :value="share(l.url)"
              readonly
              :aria-label="
                tr('Campaign link', 'Linkul campaniei', 'Enlace de campaña', 'Lien de campagne') +
                ' ' +
                l.variant_id
              "
              @focus="($event.target as HTMLInputElement).select()"
            /><button type="button" @click="copy(l.url)">
              {{ tr('Copy', 'Copiază', 'Copiar', 'Copier') }}
            </button>
          </div>
        </div>
      </div></template
    >
  </section>
</template>
<style scoped>
.review{display:block;aspect-ratio:9/16;width:min(195px,100%);margin:auto;background:#121212;border-radius:8px}
.hub-card {
  background: var(--card);
  border: 1px solid var(--border);
  border-radius: 14px;
  padding: 24px;
  min-width: 0;
  color: var(--foreground);
}
.top,
.share {
  display: flex;
  align-items: center;
  gap: 10px;
  justify-content: space-between;
}
.eyebrow {
  font-size: 10px;
  font-weight: 850;
  letter-spacing: 0.13em;
  color: var(--deep-blue);
}
h2 {
  font-size: 26px;
  font-weight: 850;
  letter-spacing: -0.05em;
  margin: 8px 0;
}
h3 {
  font-size: 18px;
  font-weight: 850;
}
p {
  color: var(--muted-foreground);
  line-height: 1.6;
  margin: 8px 0 15px;
}
form {
  display: grid;
  gap: 12px;
  margin: 18px 0;
}
label {
  display: grid;
  gap: 6px;
  font-size: 12px;
  font-weight: 750;
}
.check {
  display: flex;
  align-items: center;
  font-weight: 500;
  gap: 8px;
}
.check input {
  accent-color: var(--deep-blue);
}
input:not([type='checkbox']),
select {
  min-width: 0;
  width: 100%;
  border: 1px solid var(--input);
  border-radius: 8px;
  padding: 11px;
  background: var(--card);
  color: var(--foreground);
}
button {
  background: var(--navy);
  color: white;
  border-radius: 8px;
  padding: 11px 15px;
  font-weight: 750;
  border: 1px solid var(--navy);
}
button:disabled {
  opacity: 0.5;
  cursor: not-allowed;
}
.ghost {
  color: var(--foreground);
  background: var(--card);
  white-space: nowrap;
}
.live,
.link {
  background: var(--background);
  padding: 14px;
  border: 1px solid var(--border);
  border-radius: 9px;
  display: grid;
  gap: 10px;
}
.live a {
  color: var(--deep-blue);
  font-weight: 800;
}
.badge {
  color: var(--success);
  font-size: 11px;
  font-weight: 800;
}
.streaming {
  border: 1px solid var(--border);
  border-radius: 8px;
  padding: 14px;
  display: grid;
  gap: 12px;
  min-width: 0;
}
.streaming legend {
  font-weight: 800;
  font-size: 12px;
  padding: 0 6px;
}
.streaming p {
  font-size: 12px;
  margin: 0;
}
.campaign {
  border-top: 1px solid var(--border);
  margin-top: 20px;
  padding-top: 20px;
}
.link {
  margin-top: 10px;
  grid-template-columns: 1fr auto;
}
.link .share {
  grid-column: 1/-1;
}
.link span {
  font-size: 12px;
  color: var(--muted-foreground);
}
.error {
  color: var(--destructive);
  background: var(--error-bg);
  padding: 10px;
  border-radius: 8px;
}
@media (max-width: 500px) {
  .hub-card {
    padding: 18px;
  }
  .share {
    gap: 6px;
  }
}
</style>
