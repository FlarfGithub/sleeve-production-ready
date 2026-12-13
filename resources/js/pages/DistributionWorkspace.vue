<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import JackpotConsent from '@/components/JackpotConsent.vue';
import type {PairConsent,PairStatus} from '@/lib/jackpotPair';
import LanguagePicker from '@/components/LanguagePicker.vue';
import ReleaseReadiness from '@/components/ReleaseReadiness.vue';
import { tr } from '@/lib/i18n';
import { request } from '@/lib/session';
import type { Distribution, DistributionTerms as Terms } from '@/lib/distribution';
import DistributionTerms from '@/components/DistributionTerms.vue';

type Release = { id: number; title: string; release_type: string; release_date: string | null; distribution: Distribution };
type Snapshot = {
  revision: number;
  package: {
    title: string; release_type: string; release_date: string | null;
    tracks: { source_asset_id: number; master_asset_id: number }[];
    cover: { asset_id: number };
    correction_for?: string;
  };
  created_at: string;
};
type Event = { platform: string; previous_status: string | null; status: string; note: string | null; created_at: string };
type Detail = { distribution: Distribution; revisions: Snapshot[]; events: Event[]; terms: Terms };
type Asset = { duration_ms:number|null; id: number; role: string; width: number | null; height: number | null };
type MasteringState = { approvals: { source_asset_id: number; asset_id: number }[] };

const releases = ref<Release[]>([]);
const selectedReleaseId = ref<number | null>(null);
const detail = ref<Detail | null>(null);
const pair = ref<PairConsent>();
const options = ref<PairStatus>();
const assets = ref<Asset[]>([]);
const mastering = ref<MasteringState>({ approvals: [] });
const coverAssetId = ref<number | null>(null);
const coverApproved = ref(false);
const serverReady = ref(false);
const title = ref('');
const releaseDate = ref('');
const platforms = ref<string[]>(['spotify', 'apple_music', 'youtube_music', 'deezer']);
const correctionNotes = ref<Record<string, string>>({});
const showingCorrection = ref<string | null>(null);
const busy = ref(false);
const loading = ref(true);
const error = ref('');
let generation = 0;

const activeRelease = computed(() => releases.value.find(r => r.id === selectedReleaseId.value));
const status = computed(() => detail.value?.distribution.status ?? 'draft');
const selectedDestinations = computed(() => detail.value?.distribution.platforms.filter(p => p.status !== 'draft') ?? []);
const catalog = computed(() => detail.value?.distribution.platforms ?? []);
const originalAudio = computed(() => assets.value.filter(a => a.role === 'master'));
const covers = computed(() => assets.value.filter(a => a.role === 'cover'));
const approvedCount = computed(() => originalAudio.value.filter(a => mastering.value.approvals.some(p => p.source_asset_id === a.id)).length);
const ready = computed(() => detail.value?.terms.allowed && serverReady.value && coverAssetId.value !== null && coverApproved.value);
const correctionCount = computed(() => selectedDestinations.value.filter(p => p.status === 'needs_correction').length);
const liveCount = computed(() => selectedDestinations.value.filter(p => ['live', 'distributed'].includes(p.status)).length);
const stateName = (value: string) => {
  switch (value) {
    case 'queued': return tr('Queued', 'În așteptare', 'En cola', 'En attente');
    case 'review': return tr('Under review', 'În revizuire', 'En revisión', 'En vérification');
    case 'scheduled': return tr('Scheduled', 'Programat', 'Programado', 'Planifié');
    case 'live': case 'distributed': return tr('Live (simulated)', 'Live (simulat)', 'En vivo (simulado)', 'En ligne (simulé)');
    case 'needs_correction': return tr('Needs correction', 'Necesită corecție', 'Requiere corrección', 'Correction requise');
    default: return tr('Draft', 'Ciornă', 'Borrador', 'Brouillon');
  }
};
const dateLabel = (date: string) => new Date(date).toLocaleString(undefined, { dateStyle: 'medium', timeStyle: 'short' });
const platformLabel = (id: string) => catalog.value.find(p => p.platform === id)?.label ?? id.replaceAll('_', ' ');

async function load(id: number) {
  const version = ++generation;
  detail.value = null;
  pair.value = undefined;
  options.value = undefined;
  request<PairStatus>(`/api/v1/releases/${id}/jackpot/pairs`).then(data=>{
    if(version===generation) options.value=data;
  }).catch(()=>{if(version===generation) options.value={modes:[],pair:null}});
  try {
    const [result, assetResult, masteringResult] = await Promise.all([
      request<Detail>(`/api/v1/releases/${id}/distribution`),
      request<{ assets: Asset[] }>(`/api/v1/releases/${id}/assets`),
      request<MasteringState>(`/api/v1/releases/${id}/mastering`),
    ]);
    if (version === generation) {
      detail.value = result;
      assets.value = assetResult.assets;
      mastering.value = masteringResult;
      const savedCover = result.revisions[0]?.package.cover.asset_id;
      coverAssetId.value = savedCover ?? assetResult.assets.find(a => a.role === 'cover')?.id ?? null;
      coverApproved.value = result.distribution.status !== 'draft';
    }
  } catch (e) {
    if (version === generation) error.value = e instanceof Error ? e.message : 'Distribution unavailable.';
  }
}
async function selectRelease(id: number, push = true) {
  const url = new URL(location.href);
  if (url.searchParams.get('release') !== String(id)) {
    url.searchParams.set('release', String(id));
    if (push) history.pushState(history.state, '', url);
    else history.replaceState(history.state, '', url);
  }
  serverReady.value = false;
  selectedReleaseId.value = id;
  error.value = '';
  showingCorrection.value = null;
  coverAssetId.value = null;
  coverApproved.value = false;
  const current = releases.value.find(r => r.id === id);
  title.value = current?.title ?? '';
  releaseDate.value = current?.release_date?.slice(0, 10) ?? '';
  await load(id);
}
async function refreshList() {
  releases.value = (await request<{ releases: Release[] }>('/api/v1/releases')).releases;
}
async function act(task: (id: number) => Promise<Detail>) {
  if (busy.value || selectedReleaseId.value === null) return;
  busy.value = true;
  error.value = '';
  const id = selectedReleaseId.value;
  try {
    detail.value = await task(id);
    await refreshList();
    showingCorrection.value = null;
  } catch (e) {
    error.value = e instanceof Error ? e.message : 'Request failed.';
  } finally {
    busy.value = false;
  }
}
const metadata = () => ({ title: title.value.trim(), release_date: releaseDate.value || null });
function submit() {
  if (!title.value.trim() || platforms.value.length === 0 || !ready.value) return;
  const jackpot=pair.value;
  void act(async id => {
    const response=await request<Detail>(`/api/v1/releases/${id}/distribution`, 'POST', {
      ...metadata(), platforms: platforms.value, cover_asset_id: coverAssetId.value, artwork_approved: coverApproved.value, jackpot,
    });
    if(jackpot) location.assign(`/workspace/albums?release=${id}#release-ads`);
    return response;
  });
}
function advance(platform: string) {
  void act(id => request<Detail>(`/api/v1/releases/${id}/distribution/${platform}/advance`, 'POST'));
}
function flagCorrection(platform: string) {
  const note = (correctionNotes.value[platform] ?? '').trim();
  if (note.length < 3) return;
  void act(id => request<Detail>(`/api/v1/releases/${id}/distribution/${platform}/correction`, 'POST', { note }));
}
function resubmit(platform: string) {
  if (!title.value.trim() || !coverApproved.value || coverAssetId.value === null) return;
  void act(id => request<Detail>(`/api/v1/releases/${id}/distribution/${platform}/resubmit`, 'POST', {
    ...metadata(), cover_asset_id: coverAssetId.value, artwork_approved: true,
  }));
}
onMounted(async () => {
  try {
    await refreshList();
    const requested = Number(new URLSearchParams(location.search).get('release'));
    const match = releases.value.find(r => r.id === requested) ?? releases.value[0];
    if (match) await selectRelease(match.id, false);
  } catch (e) {
    error.value = e instanceof Error ? e.message : 'Unable to load releases.';
  } finally {
    loading.value = false;
  }
});
function restoreRelease() {
  const requested = Number(new URLSearchParams(location.search).get('release'));
  const match = releases.value.find(r => r.id === requested) ?? releases.value[0];
  if (match && selectedReleaseId.value !== match.id) void selectRelease(match.id, false);
}
if (typeof window !== 'undefined') window.addEventListener('popstate', restoreRelease);
onBeforeUnmount(() => window.removeEventListener('popstate', restoreRelease));
</script>

<template>
  <div class="distribution-page">
    <header class="topbar">
      <a class="brand" href="/">sleeve<span>.</span></a>
      <nav aria-label="Workspace">
        <a :href="selectedReleaseId ? '/workspace/albums?release='+selectedReleaseId+'#release-distribution' : '/workspace/albums'">← Release Studio</a>
        <LanguagePicker />
      </nav>
    </header>
    <main>
      <section class="intro">
        <div class="eyebrow">04 / SLEEVE DISTRIBUTION</div>
        <div class="heading"><div>
          <h1>{{ tr('One release. Every destination.', 'O lansare. Toate platformele.', 'Un lanzamiento. Todas las plataformas.', 'Une sortie. Toutes les plateformes.') }}</h1>
          <p>{{ tr('Prepare a locked release snapshot, select destinations, and follow each review or correction separately.', 'Pregătește o versiune fixă a lansării, alege platformele și urmărește separat verificările și corecțiile.', 'Prepara una versión fija y sigue cada plataforma.', 'Préparez une version figée et suivez chaque plateforme.') }}</p>
        </div><span class="demo-chip">● {{ tr('LOCAL SIMULATION', 'SIMULARE LOCALĂ', 'SIMULACIÓN LOCAL', 'SIMULATION LOCALE') }}</span></div>
        <div class="disclaimer">{{ tr('No songs, metadata, or payments are sent to any streaming platform. Every status and revision here is stored in your Sleeve database.', 'Nu trimitem muzică, metadate sau plăți către platforme. Stările și reviziile sunt păstrate în baza de date Sleeve.', 'No se envía música ni información a plataformas. Los estados se guardan en la base de datos.', 'Aucune musique ni donnée n’est envoyée aux plateformes. Les statuts sont enregistrés localement.') }}</div>
      </section>

      <p v-if="error" class="alert" role="alert">{{ error }} <a href="/workspace/albums">{{ tr('Open Studio', 'Deschide Studio', 'Abrir Studio', 'Ouvrir Studio') }} ↗</a></p>
      <p v-if="loading" role="status">{{ tr('Loading…', 'Se încarcă…', 'Cargando…', 'Chargement…') }}</p>
      <section v-else-if="!releases.length" class="card empty">
        <h2>{{ tr('Create a release first.', 'Creează mai întâi o lansare.', 'Crea primero un lanzamiento.', 'Créez d’abord une sortie.') }}</h2>
        <p>{{ tr('Upload your audio and cover in Studio, then compare and approve mastering candidates.', 'Încarcă audio și coperta în Studio, apoi compară și aprobă variantele de mastering.', 'Sube el audio y la portada en Studio.', 'Importez vos fichiers audio et votre pochette dans Studio.') }}</p>
        <a class="button" href="/workspace/albums">{{ tr('Go to Studio', 'Mergi la Studio', 'Ir a Studio', 'Ouvrir Studio') }} ↗</a>
          <a href="/workspace/royalties">{{ tr('Royalties', 'Venituri muzicale', 'Regalías', 'Redevances') }} ↗</a>
      </section>
      <div v-else class="layout">
        <aside class="card distribution-sidebar">
          <div class="eyebrow">01 / {{ tr('RELEASE', 'LANSARE', 'LANZAMIENTO', 'SORTIE') }}</div>
          <label>{{ tr('Select release', 'Alege lansarea', 'Elegir lanzamiento', 'Choisir la sortie') }}
            <select :value="selectedReleaseId ?? ''" :disabled="busy" @change="selectRelease(Number(($event.target as HTMLSelectElement).value))">
              <option v-for="item in releases" :key="item.id" :value="item.id">{{ item.title }}</option>
            </select>
          </label>
          <a :href="`/workspace/albums?release=${selectedReleaseId}#release-mastering`" class="studio-link">↗ {{ tr('Audio, mastering & artwork', 'Audio, mastering și copertă', 'Audio, mastering y portada', 'Audio, mastering et pochette') }}</a>
          <div class="steps">
            <div><span>01</span>{{ tr('Media & rights', 'Fișiere și drepturi', 'Archivos y derechos', 'Médias et droits') }}</div>
            <div><span>02</span>{{ tr('Approve mastering', 'Aprobă masteringul', 'Aprobar mastering', 'Approuver le mastering') }}</div>
            <div><span>03</span>{{ tr('Choose destinations', 'Alege platformele', 'Elegir plataformas', 'Choisir les plateformes') }}</div>
            <div><span>04</span>{{ tr('Track each store', 'Urmărește fiecare platformă', 'Seguir cada tienda', 'Suivre chaque plateforme') }}</div>
          </div>
        </aside>

        <div class="work" v-if="detail && activeRelease">
          <section class="card package">
            <ReleaseReadiness :release-id="selectedReleaseId!" :cover-asset-id="coverAssetId" @status="serverReady = $event" />
            <div class="eyebrow">02 / {{ tr('RELEASE PACKAGE', 'PACHETUL LANSĂRII', 'PAQUETE', 'DOSSIER DE SORTIE') }}</div>
            <div class="card-heading"><h2>{{ activeRelease.title }}</h2><span class="state" :class="status">{{ stateName(status) }}</span></div>
            <p class="muted">{{ tr('The first submission freezes a numbered package with approved audio fingerprints and artwork. Corrections create a new revision.', 'Prima trimitere fixează un pachet numerotat cu amprentele fișierelor audio aprobate și coperta. Corecțiile creează revizii noi.', 'El primer envío fija un paquete numerado. Las correcciones crean revisiones.', 'Le premier envoi fige un dossier. Les corrections créent des révisions.') }}</p>
            <div class="metadata">
              <label>{{ tr('Release title', 'Titlul lansării', 'Título', 'Titre') }}
                <input v-model="title" maxlength="180" required :disabled="busy" />
              </label>
              <label>{{ tr('Release date (optional)', 'Data lansării (opțional)', 'Fecha (opcional)', 'Date (facultative)') }}
                <input v-model="releaseDate" type="date" :disabled="busy" />
              </label>
            </div>
            <p v-if="releaseDate && status === 'draft'" class="editorial-note">↗ {{ tr('Editorial pitch reminder: submit directly to eligible platform artist tools before release. Sleeve does not pitch on your behalf.', 'Reminder editorial: trimite pitch-ul direct din instrumentele oficiale pentru artiști înainte de lansare. Sleeve nu îl trimite în locul tău.', 'Recordatorio: envía el pitch desde las herramientas oficiales antes del lanzamiento.', 'Rappel : proposez le titre depuis les outils officiels avant la sortie.') }}</p>
            <div class="preflight">
              <div class="preflight-row"><span>{{ tr('Approved audio masters', 'Mastere audio aprobate', 'Másters aprobados', 'Masters approuvés') }}</span><strong :class="{ incomplete: !originalAudio.length || approvedCount < originalAudio.length }">{{ approvedCount }} / {{ originalAudio.length }}</strong></div>
              <p v-if="!originalAudio.length || approvedCount < originalAudio.length" class="muted">{{ tr('Approve a warm or clear mastering candidate for every original track in Studio.', 'Aprobă o variantă warm sau clear pentru fiecare piesă originală în Studio.', 'Aprueba un máster por pista en Studio.', 'Approuvez un master par piste dans Studio.') }}</p>
              <div class="preflight-row"><span>{{ tr('Final cover artwork', 'Coperta finală', 'Portada final', 'Pochette finale') }}</span><strong>{{ coverAssetId ? '#' + coverAssetId : '—' }}</strong></div>
              <label v-if="covers.length">{{ tr('Choose the exact uploaded artwork', 'Alege coperta exactă încărcată', 'Elige la portada subida', 'Choisissez la pochette importée') }}
                <select v-model="coverAssetId" :disabled="busy" @change="coverApproved = false">
                  <option v-for="asset in covers" :key="asset.id" :value="asset.id">#{{ asset.id }} · {{ asset.width }} × {{ asset.height }}</option>
                </select>
              </label>
              <img v-if="coverAssetId" class="cover-preview" :src="`/api/v1/releases/${selectedReleaseId}/assets/${coverAssetId}/preview`" :alt="tr('Selected cover preview', 'Previzualizarea copertei', 'Vista previa de portada', 'Aperçu de pochette')" />
              <label v-if="covers.length" class="cover-check"><input v-model="coverApproved" type="checkbox" :disabled="busy" />{{ tr('I approve this exact artwork for the release.', 'Aprob această copertă exact așa cum apare, pentru lansare.', 'Apruebo esta portada tal como aparece.', 'J’approuve cette pochette telle quelle.') }}</label>
              <p v-else class="muted">{{ tr('Upload a PNG or JPEG cover in Studio.', 'Încarcă o copertă PNG sau JPEG în Studio.', 'Sube una portada PNG o JPEG en Studio.', 'Importez une pochette PNG ou JPEG dans Studio.') }}</p>
            </div>
            <p v-if="status !== 'draft'" class="saved">✓ {{ tr('Snapshot saved', 'Versiune salvată', 'Versión guardada', 'Version enregistrée') }} · v{{ detail.distribution.revision }}</p>
            <div v-if="status !== 'draft'" class="jackpot-next">
              <a :href="`/workspace/albums?release=${selectedReleaseId}#release-ads`">Jackpot AI · A/B ↗</a>
            </div>
          </section>

          <section class="card destinations">
            <DistributionTerms :terms="detail.terms" />
            <div class="eyebrow">03 / {{ tr('PLATFORMS', 'PLATFORME', 'PLATAFORMAS', 'PLATEFORMES') }}</div>
            <div class="card-heading"><h2>{{ tr('Destinations', 'Destinații', 'Destinos', 'Destinations') }}</h2><span class="count">{{ status === 'draft' ? platforms.length : selectedDestinations.length }} / {{ catalog.length }}</span></div>
            <template v-if="status === 'draft'">
              <p class="muted">{{ tr('Select the platforms for this simulated release. Audio and cover approvals are required before submission.', 'Alege platformele pentru această lansare simulată. Trebuie să aprobi masterele audio și să ai o copertă înainte de trimitere.', 'Selecciona destinos. Se necesitan audio aprobado y portada.', 'Choisissez les plateformes. L’audio approuvé et la pochette sont requis.') }}</p>
              <div class="platform-grid" role="group" :aria-label="tr('Platforms', 'Platforme', 'Plataformas', 'Plateformes')">
                <label v-for="item in catalog" :key="item.platform" class="platform-choice">
                  <input v-model="platforms" type="checkbox" :value="item.platform" :disabled="busy" /><span>{{ item.label }}</span>
                </label>
              </div>
              <JackpotConsent v-if="options" :key="selectedReleaseId+'-'+coverAssetId" :assets="assets" :modes="options.modes" :disabled="busy" distribution v-model="pair"/>
              <a :href="`/workspace/albums?release=${selectedReleaseId}#release-materials`" class="studio-link">+ {{tr('Jackpot footage & audio','Filmări și audio Jackpot','Vídeo y audio Jackpot','Vidéos et audio Jackpot')}}</a>
              <button type="button" class="button primary" :disabled="busy || !title.trim() || !platforms.length || !ready" @click="submit">
                {{ tr('Submit simulated release', 'Trimite lansarea simulată', 'Enviar lanzamiento simulado', 'Envoyer la sortie simulée') }} ↗
              </button>
            </template>
            <template v-else>
              <div class="progress-line"><span>{{ liveCount }} {{ tr('live', 'live', 'en vivo', 'en ligne') }}</span><span>{{ correctionCount }} {{ tr('need correction', 'necesită corecție', 'requieren corrección', 'à corriger') }}</span></div>
              <div class="store-list">
                <article v-for="item in selectedDestinations" :key="item.platform" class="store">
                  <div class="store-top"><strong>{{ item.label }}</strong><span class="state" :class="item.status">{{ stateName(item.status) }}</span></div>
                  <small>v{{ item.revision }}</small>
                  <p v-if="item.correction_note" class="correction">{{ item.correction_note }}</p>
                  <div class="store-actions">
                    <button v-if="['queued', 'review', 'scheduled'].includes(item.status)" type="button" :disabled="busy" @click="advance(item.platform)">
                      {{ item.status === 'queued' ? tr('Start review', 'Începe verificarea', 'Iniciar revisión', 'Vérifier') : item.status === 'review' ? tr('Schedule', 'Programează', 'Programar', 'Planifier') : tr('Mark live', 'Marchează live', 'Marcar en vivo', 'Marquer en ligne') }} →
                    </button>
                    <button v-if="['queued', 'review', 'scheduled'].includes(item.status)" type="button" class="minor" :disabled="busy" @click="showingCorrection = showingCorrection === item.platform ? null : item.platform">
                      {{ tr('Flag correction', 'Cere corecție', 'Solicitar corrección', 'Demander une correction') }}
                    </button>
                    <button v-if="item.status === 'needs_correction'" type="button" :disabled="busy || !title.trim() || !coverApproved" @click="resubmit(item.platform)">
                      {{ tr('Resubmit only here', 'Retrimite doar aici', 'Reenviar solo aquí', 'Renvoyer ici seulement') }} →
                    </button>
                  </div>
                  <div v-if="showingCorrection === item.platform" class="correction-entry">
                    <label>{{ tr('Reason for correction', 'Motivul corecției', 'Motivo de corrección', 'Motif de correction') }}
                      <textarea v-model="correctionNotes[item.platform]" maxlength="500" rows="2" :disabled="busy" placeholder="Metadata, cover, title…" />
                    </label>
                    <button type="button" :disabled="busy || (correctionNotes[item.platform] ?? '').trim().length < 3" @click="flagCorrection(item.platform)">{{ tr('Save correction', 'Salvează corecția', 'Guardar corrección', 'Enregistrer la correction') }}</button>
                  </div>
                </article>
              </div>
              <p class="muted">{{ tr('Changes in one store do not reset approvals in other stores. Everything remains a local simulation.', 'Modificările pentru o platformă nu resetează aprobările celorlalte. Totul rămâne o simulare locală.', 'Los cambios de una plataforma no afectan a las otras.', 'Les modifications d’une plateforme ne réinitialisent pas les autres.') }}</p>
            </template>
          </section>

          <section v-if="detail.revisions.length" class="card history">
            <div class="eyebrow">04 / {{ tr('REVISIONS & HISTORY', 'REVIZII ȘI ISTORIC', 'REVISIONES E HISTORIAL', 'RÉVISIONS ET HISTORIQUE') }}</div>
            <h2>{{ tr('Saved packages', 'Pachete salvate', 'Paquetes guardados', 'Dossiers enregistrés') }}</h2>
            <details v-for="snapshot in detail.revisions" :key="snapshot.revision" class="revision">
              <summary><b>v{{ snapshot.revision }} · {{ snapshot.package.title }}</b><time>{{ dateLabel(snapshot.created_at) }}</time></summary>
              <div class="snapshot">
                <span>{{ snapshot.package.tracks.length }} {{ tr('approved track(s)', 'piese aprobate', 'pistas aprobadas', 'pistes approuvées') }}</span>
                <span>{{ tr('Cover', 'Copertă', 'Portada', 'Pochette') }} #{{ snapshot.package.cover.asset_id }}</span>
                <span v-if="snapshot.package.release_date">{{ snapshot.package.release_date }}</span>
                <span v-if="snapshot.package.correction_for">{{ tr('Correction for', 'Corecție pentru', 'Corrección para', 'Correction pour') }} {{ platformLabel(snapshot.package.correction_for) }}</span>
              </div>
            </details>
            <details class="audit"><summary>{{ tr('Status history', 'Istoricul stărilor', 'Historial de estados', 'Historique des statuts') }} · {{ detail.events.length }}</summary>
              <ol><li v-for="(event, i) in detail.events" :key="i"><b>{{ platformLabel(event.platform) }}</b> · {{ stateName(event.status) }} <time>{{ dateLabel(event.created_at) }}</time><p v-if="event.note">{{ event.note }}</p></li></ol>
            </details>
          </section>
        </div>
        <section v-else class="card" role="status">{{ tr('Loading release…', 'Se încarcă lansarea…', 'Cargando lanzamiento…', 'Chargement de la sortie…') }}</section>
      </div>
    </main>
  </div>
</template>

<style scoped>
.distribution-page { min-height: 100vh; background: var(--background, #f3f7fa); color: var(--foreground); }
.topbar { display: flex; align-items: center; justify-content: space-between; gap: 20px; padding: 18px max(24px, calc((100vw - 1200px) / 2)); background: var(--card); border-bottom: 1px solid var(--border, #dce5ed); }
.brand { color: var(--foreground); font-size: 30px; font-weight: 900; letter-spacing: -.08em; text-decoration: none; }
.brand span { color: var(--light-blue, #5ca9d9); }
nav { display: flex; align-items: center; gap: 22px; flex-wrap: wrap; font-size: 13px; font-weight: 750; }
nav a, .studio-link { color: var(--deep-blue, #294d79); text-decoration: none; }
main { max-width: 1248px; padding: 36px 24px 80px; margin: auto; }
.intro { margin-bottom: 26px; }
.eyebrow { color: var(--deep-blue, #294d79); font-size: 11px; font-weight: 850; letter-spacing: .14em; }
.heading { display: flex; gap: 28px; justify-content: space-between; align-items: center; margin: 14px 0; }
h1 { font-size: clamp(30px, 4vw, 52px); line-height: 1.12; letter-spacing: -.055em; margin: 0 0 12px; max-width: 740px; }
h2 { font-size: 23px; letter-spacing: -.035em; margin: 0; }
.heading p { color: var(--muted-foreground); font-size: 15px; max-width: 680px; line-height: 1.65; }
.demo-chip { flex: none; border: 1px solid #87acc7; border-radius: 40px; padding: 10px 15px; background: var(--ice-blue, #e8f4fc); font-size: 10px; font-weight: 850; letter-spacing: .07em; }
.disclaimer { background: var(--secondary); border-left: 3px solid #5d9ec8; color: var(--deep-blue); padding: 13px 17px; font-size: 13px; line-height: 1.6; }
.layout { display: grid; grid-template-columns: minmax(210px, 260px) minmax(0, 1fr); gap: 20px; align-items: start; }
.card { background: var(--card); border: 1px solid var(--border, #dce5ed); border-radius: 14px; padding: 24px; min-width: 0; box-shadow: 0 5px 25px #0f2c4906; }
.work { display: grid; gap: 20px; min-width: 0; }
.distribution-sidebar { display: grid; gap: 24px; position: sticky; top: 24px; }
label { display: grid; gap: 8px; font-size: 12px; font-weight: 750; }
select, input:not([type=checkbox]), textarea { min-width: 0; width: 100%; padding: 12px 13px; border: 1px solid var(--border); border-radius: 8px; color: var(--foreground); background: var(--card); font: inherit; font-size: 14px; }
input:focus-visible, select:focus-visible, textarea:focus-visible, button:focus-visible, a:focus-visible { outline: 2px solid #3693cc; outline-offset: 3px; }
.studio-link { font-size: 13px; font-weight: 850; }
.steps { display: grid; gap: 16px; font-size: 13px; color: var(--muted-foreground); }
.steps > div { display: flex; gap: 13px; align-items: center; }
.steps span { color: var(--deep-blue); font-weight: 850; font-size: 11px; }
.card-heading { display: flex; align-items: center; justify-content: space-between; gap: 12px; margin: 11px 0 13px; flex-wrap: wrap; }
.muted { font-size: 13px; color: var(--muted-foreground); line-height: 1.65; margin: 5px 0 18px; }
.metadata { display: grid; grid-template-columns: 2fr 1fr; gap: 14px; }
.saved { color: var(--success); font-size: 12px; font-weight: 800; margin: 14px 0 0; }
.editorial-note { margin: 15px 0 0; border-radius: 8px; background: var(--secondary); color: var(--deep-blue); padding: 11px 13px; font-size: 12px; line-height: 1.6; }
.jackpot-next { display: flex; gap: 12px; justify-content: space-between; align-items: center; flex-wrap: wrap; border-radius: 8px; padding: 14px; margin-top: 15px; font-size: 12px; background: var(--secondary); color: var(--deep-blue); }
.jackpot-next a { color: inherit; font-weight: 850; }
.preflight { margin-top: 20px; border-top: 1px solid var(--border); padding-top: 17px; display: grid; gap: 12px; }
.preflight-row { display: flex; justify-content: space-between; gap: 18px; font-size: 13px; }
.preflight-row strong { color: var(--success); }
.preflight-row strong.incomplete { color: var(--warning); }
.preflight .muted { margin: 0; }
.cover-preview { display: block; width: 140px; max-width: 100%; aspect-ratio: 1; object-fit: cover; border-radius: 8px; border: 1px solid var(--border); }
.cover-check { display: flex; gap: 10px; align-items: start; font-size: 13px; line-height: 1.6; }
.cover-check input { flex: none; margin-top: 4px; accent-color: #28699e; }
.state { border: 1px solid var(--border); border-radius: 30px; padding: 5px 10px; color: var(--muted-foreground); background: var(--muted); font-size: 11px; font-weight: 800; white-space: nowrap; }
.state.live, .state.distributed { color: var(--success); background: var(--success-bg); border-color: var(--border); }
.state.needs_correction { color: var(--warning); background: var(--warning-bg); border-color: var(--border); }
.state.scheduled, .state.review, .state.queued { color: var(--deep-blue); background: var(--secondary); border-color: var(--border); }
.count { font-size: 12px; font-weight: 850; color: var(--muted-foreground); }
.platform-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(154px, 1fr)); gap: 8px; margin: 19px 0 24px; max-height: 320px; overflow-y: auto; }
.platform-choice { display: flex; gap: 9px; align-items: center; background: var(--muted); border: 1px solid var(--border); border-radius: 8px; padding: 11px; cursor: pointer; font-size: 12px; }
.platform-choice:has(input:checked) { background: var(--secondary); border-color: #7aafdb; }
.platform-choice input { accent-color: #28699e; }
.button, .store-actions button, .correction-entry button { display: inline-flex; cursor: pointer; border: 1px solid var(--navy, #10243d); border-radius: 8px; color: var(--foreground); padding: 12px 16px; background: var(--card); font-size: 13px; font-weight: 850; text-decoration: none; }
.button.primary, .store-actions button:not(.minor), .correction-entry button { background: var(--navy, #10243d); color: white; }
button:disabled { opacity: .48; cursor: not-allowed; }
.progress-line { display: flex; gap: 18px; color: var(--muted-foreground); font-size: 12px; font-weight: 800; border-bottom: 1px solid var(--border); padding-bottom: 13px; }
.store-list { display: grid; gap: 10px; margin: 18px 0; }
.store { border: 1px solid var(--border); border-radius: 10px; padding: 17px; }
.store-top { display: flex; justify-content: space-between; align-items: center; gap: 12px; }
.store > small { display: block; color: var(--muted-foreground); margin-top: 5px; }
.store-actions { display: flex; flex-wrap: wrap; gap: 8px; margin-top: 13px; }
.store-actions button { padding: 9px 12px; font-size: 11px; }
.correction { background: var(--warning-bg); color: var(--warning); font-size: 13px; border-radius: 6px; padding: 11px; }
.correction-entry { margin-top: 12px; display: grid; gap: 10px; }
.correction-entry button { justify-self: start; }
.revision, .audit { border-bottom: 1px solid var(--border); padding: 13px 0; font-size: 13px; }
.revision summary, .audit summary { cursor: pointer; display: flex; gap: 10px; align-items: center; justify-content: space-between; }
time { color: var(--muted-foreground); font-size: 11px; }
.snapshot { display: flex; flex-wrap: wrap; gap: 10px; margin-top: 13px; }
.snapshot span { border-radius: 5px; background: var(--muted); padding: 8px; font-size: 12px; }
.audit ol { padding-left: 22px; }
.audit li { padding: 8px 0; }
.audit li p { margin: 5px 0; color: var(--muted-foreground); }
.alert { border-radius: 8px; background: var(--error-bg); color: var(--destructive); padding: 15px; margin-bottom: 20px; font-size: 13px; line-height: 1.5; }
.alert a { color: inherit; font-weight: 800; }
@media (max-width: 750px) { .topbar { padding: 15px 20px; } nav { gap: 9px; } main { padding: 25px 16px 60px; } .heading { display: block; } .demo-chip { display: inline-block; margin-top: 12px; } .layout { grid-template-columns: minmax(0, 1fr); } .distribution-sidebar { position: static; } .card { padding: 19px; } .metadata { grid-template-columns: minmax(0, 1fr); } }
</style>
