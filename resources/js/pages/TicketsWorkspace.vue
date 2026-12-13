<script setup lang="ts">
import { computed, ref, onMounted } from 'vue';
import { locale, tr } from '@/lib/i18n';
import LanguagePicker from '@/components/LanguagePicker.vue';
import { Globe2 } from '@lucide/vue';
import { request } from '../lib/session';
type Event={id:number;title:string;city:string;venue:string;date:string;status:string;capacity:number;reserved:number;url:string|null};
type Reservation={reference:string;created_at:string};
const events=ref<Event[]>([]),title=ref(''),city=ref(''),venue=ref(''),date=ref(''),capacity=ref(100),consent=ref(false),busy=ref(false),rosterEvent=ref<number|null>(null),roster=ref<Reservation[]>([]),page=ref(1),lastPage=ref(1);
const eventDate = computed(() => new Intl.DateTimeFormat(locale.value === 'en' ? 'en-GB' : locale.value, {
  day: '2-digit', month: 'short', year: 'numeric', timeZone: 'UTC',
}));
const failure = ref('');
const error = computed(() => {
  switch (failure.value) {
    case '': return '';
    case 'Event limit reached.':
      return tr('Event limit reached.', 'Ai atins limita de evenimente.', 'Has alcanzado el límite de eventos.', 'Limite d’événements atteinte.');
    case 'Choose an upcoming event.':
      return tr('Choose an upcoming event.', 'Alege un eveniment viitor.', 'Elige un evento próximo.', 'Choisissez un événement à venir.');
    case 'The date field must be a date after or equal to today.':
      return tr('Choose today or a later date.', 'Alege ziua de azi sau o dată ulterioară.', 'Elige hoy o una fecha posterior.', 'Choisissez aujourd’hui ou une date ultérieure.');
    case 'Existing reservations must be honored.':
      return tr('Existing reservations must be honored.', 'Rezervările existente trebuie respectate.', 'Hay que respetar las reservas existentes.', 'Les réservations existantes doivent être honorées.');
    case 'Session unavailable. Reload the page.':
      return tr('Session unavailable. Reload the page.', 'Sesiune indisponibilă. Reîncarcă pagina.', 'Sesión no disponible. Recarga la página.', 'Session indisponible. Rechargez la page.');
    case 'Session expired. Reload the page.':
      return tr('Session expired. Reload the page.', 'Sesiunea a expirat. Reîncarcă pagina.', 'La sesión ha caducado. Recarga la página.', 'La session a expiré. Rechargez la page.');
    case 'Sign in again.':
      return tr('Sign in again.', 'Autentifică-te din nou.', 'Vuelve a iniciar sesión.', 'Reconnectez-vous.');
    case 'Too many requests. Try again later.':
      return tr('Too many requests. Try again later.', 'Prea multe cereri. Încearcă mai târziu.', 'Demasiadas solicitudes. Inténtalo más tarde.', 'Trop de requêtes. Réessayez plus tard.');
    case 'Service temporarily unavailable.':
      return tr('Service temporarily unavailable.', 'Serviciul este temporar indisponibil.', 'Servicio temporalmente no disponible.', 'Service temporairement indisponible.');
    default: return tr('Request failed.', 'Cererea a eșuat.', 'La solicitud ha fallado.', 'Échec de la requête.');
  }
});
const completed = ref<'create' | 'publish' | 'unpublish' | null>(null);
const notice = computed(() => {
  switch (completed.value) {
    case 'create': return tr('Draft event created.', 'Schița evenimentului a fost creată.', 'Borrador del evento creado.', 'Brouillon de l’événement créé.');
    case 'publish': return tr('Your event page is live.', 'Pagina evenimentului este publică.', 'La página de tu evento está publicada.', 'La page de votre événement est en ligne.');
    case 'unpublish': return tr('The event page is now private.', 'Pagina evenimentului este acum privată.', 'La página del evento ahora es privada.', 'La page de l’événement est maintenant privée.');
    default: return '';
  }
});

async function run(fn: () => Promise<void>) {
  if (busy.value) return;
  busy.value = true;
  failure.value = '';
  completed.value = null;
  try {
    await fn();
  } catch (e) {
    failure.value = e instanceof Error && e.message || 'unknown';
  } finally {
    busy.value = false;
  }
}
async function refresh(){events.value=(await request<{events:Event[]}>('/api/v1/events')).events;}
async function create(){await run(async()=>{await request('/api/v1/events','POST',{title:title.value,city:city.value,venue:venue.value,date:date.value,capacity:capacity.value});title.value='';city.value='';venue.value='';date.value='';await refresh();completed.value='create';});}
async function publish(e:Event){await run(async()=>{await request(`/api/v1/events/${e.id}/publish`,'POST',{publication_consent:true});consent.value=false;await refresh();completed.value='publish';});}
async function unpublish(e:Event){await run(async()=>{await request(`/api/v1/events/${e.id}/publish`,'DELETE');await refresh();completed.value='unpublish';});}
async function loadRoster(id:number,n=1){await run(async()=>{const r=await request<{reservations:{data:Reservation[];current_page:number;last_page:number}}>(`/api/v1/events/${id}/reservations?page=${n}`);rosterEvent.value=id;roster.value=r.reservations.data;page.value=r.reservations.current_page;lastPage.value=r.reservations.last_page;});}
function share(path:string){return new URL(path,location.origin).href;}
onMounted(()=>run(refresh));
</script>

<template>
  <main class="workspace">
    <aside>
      <a class="brand" href="/">sleeve<span>.</span></a>
      <div class="rail-label">{{ tr('YOUR WORKSPACE', 'SPAȚIUL TĂU DE LUCRU', 'TU ESPACIO DE TRABAJO', 'VOTRE ESPACE DE TRAVAIL') }}</div>
      <a href="/workspace">◉ &nbsp; Studio / Jackpot / Hub</a>
      <a href="/workspace/tickets" class="active">◈ &nbsp; {{ tr('Tickets', 'Bilete', 'Entradas', 'Billets') }}</a>
      <a href="/account">◎ &nbsp; {{ tr('Account security', 'Securitatea contului', 'Seguridad de la cuenta', 'Sécurité du compte') }}</a>
    </aside>
    <div class="main">
      <header>
        <div class="top">
          <div class="eyebrow">{{ tr('YOUR LIVE WORKSPACE', 'SPAȚIUL TĂU PENTRU CONCERTE', 'TU ESPACIO DE CONCIERTOS', 'VOTRE ESPACE CONCERTS') }}</div>
          <a href="/tickets/artist">Sleeve Tickets</a>
          <a class="inline-flex items-center gap-2 text-sm font-bold" href="/tickets"><Globe2 :size="18" />{{ tr('Concert map', 'Harta concertelor', 'Mapa de conciertos', 'Carte des concerts') }}</a>
          <LanguagePicker />
        </div>
        <h1>{{ tr('Make it', 'Urcă pe', 'Sube al', 'Montez sur') }} <em>{{ tr('live.', 'scenă.', 'escenario.', 'scène.') }}</em></h1>
        <p>{{ tr('Create a free admission event, share it with fans and manage reservations.', 'Creează un eveniment cu intrare liberă, distribuie-l fanilor și gestionează rezervările.', 'Crea un evento de entrada gratuita, compártelo con tus fans y gestiona las reservas.', 'Créez un événement gratuit, partagez-le avec vos fans et gérez les réservations.') }}</p>
      </header>
      <div v-if="error" role="alert" class="alert">{{ error }}</div>
      <div v-if="notice" role="status" class="notice">{{ notice }}</div>
      <div class="grid">
        <section class="card">
          <div class="eyebrow">01 / {{ tr('NEW EVENT', 'EVENIMENT NOU', 'NUEVO EVENTO', 'NOUVEL ÉVÉNEMENT') }}</div>
          <h2>{{ tr('Set the stage.', 'Pregătește scena.', 'Prepara el escenario.', 'Préparez la scène.') }}</h2>
          <form @submit.prevent="create">
            <label>{{ tr('Event title', 'Titlul evenimentului', 'Título del evento', 'Titre de l’événement') }}
              <input v-model="title" required maxlength="180" :placeholder="tr('Your next live show', 'Următorul tău concert', 'Tu próximo concierto', 'Votre prochain concert')">
            </label>
            <label>{{ tr('City', 'Oraș', 'Ciudad', 'Ville') }}<input v-model="city" required maxlength="100"></label>
            <label>{{ tr('Venue', 'Locație', 'Recinto', 'Lieu') }}<input v-model="venue" required maxlength="180"></label>
            <label>{{ tr('Date', 'Dată', 'Fecha', 'Date') }}<input type="date" :lang="locale" v-model="date" required></label>
            <label>{{ tr('Capacity', 'Capacitate', 'Aforo', 'Capacité') }}<input type="number" v-model.number="capacity" min="1" max="10000" required></label>
            <button :disabled="busy">+ {{ tr('Create draft', 'Creează o schiță', 'Crear borrador', 'Créer un brouillon') }}</button>
          </form>
          <p>{{ tr('Free admission only. No charges, platform fees or crowdfunding.', 'Doar intrare liberă. Fără costuri, comisioane de platformă sau finanțare participativă.', 'Solo entrada gratuita. Sin cargos, comisiones de plataforma ni financiación colectiva.', 'Entrée gratuite uniquement. Aucun frais, aucune commission de plateforme ni financement participatif.') }}</p>
        </section>
        <section class="card">
          <div class="top">
            <div>
              <div class="eyebrow">02 / {{ tr('YOUR EVENTS', 'EVENIMENTELE TALE', 'TUS EVENTOS', 'VOS ÉVÉNEMENTS') }}</div>
              <h2>{{ tr('On the calendar.', 'În calendar.', 'En el calendario.', 'Au calendrier.') }}</h2>
            </div>
            <button class="outline" :disabled="busy" @click="run(refresh)">{{ tr('Refresh', 'Actualizează', 'Actualizar', 'Actualiser') }} ↻</button>
          </div>
          <p v-if="!events.length">{{ tr('Your live dates will appear here.', 'Aici vor apărea datele concertelor tale.', 'Aquí aparecerán las fechas de tus conciertos.', 'Les dates de vos concerts apparaîtront ici.') }}</p>
          <label v-if="events.some(e => !e.url)" class="check">
            <input type="checkbox" v-model="consent">
            {{ tr('I confirm the event details and have permission to publish them.', 'Confirm detaliile evenimentului și am permisiunea de a le publica.', 'Confirmo los datos del evento y tengo permiso para publicarlos.', 'Je confirme les détails de l’événement et j’ai l’autorisation de les publier.') }}
          </label>
          <article v-for="e in events" :key="e.id" class="event-card">
            <div class="top">
              <div>
                <h3>{{ e.title }}</h3>
                <p><time :datetime="e.date">{{ eventDate.format(new Date(e.date)) }}</time> · {{ e.venue }} · {{ e.city }}</p>
              </div>
              <span class="badge">{{ e.url ? tr('● LIVE', '● PUBLICAT', '● PUBLICADO', '● EN LIGNE') : tr('DRAFT', 'SCHIȚĂ', 'BORRADOR', 'BROUILLON') }}</span>
            </div>
            <progress :value="e.reserved" :max="e.capacity" :aria-label="tr(`Reservations for ${e.title}`, `Rezervări pentru ${e.title}`, `Reservas para ${e.title}`, `Réservations pour ${e.title}`)"></progress>
            <p>{{ tr(`${e.reserved} / ${e.capacity} reserved`, `Rezervări: ${e.reserved} / ${e.capacity}`, `Reservas: ${e.reserved} / ${e.capacity}`, `Réservations : ${e.reserved} / ${e.capacity}`) }}</p>
            <div v-if="e.url" class="actions">
              <a :href="e.url" target="_blank" rel="noopener noreferrer">{{ tr('Open event', 'Deschide evenimentul', 'Abrir evento', 'Ouvrir l’événement') }} ↗</a>
              <button type="button" class="outline" @click="loadRoster(e.id)" :disabled="busy">
                {{ tr('View reservation references', 'Vezi codurile rezervărilor', 'Ver códigos de reserva', 'Voir les références de réservation') }}
              </button>
              <button type="button" class="outline" @click="unpublish(e)" :disabled="busy || e.reserved > 0">{{ tr('Unpublish', 'Retrage', 'Retirar publicación', 'Dépublier') }}</button>
            </div>
            <input v-if="e.url" :value="share(e.url)" readonly :aria-label="tr('Public event link', 'Link public al evenimentului', 'Enlace público del evento', 'Lien public de l’événement')" @focus="($event.target as HTMLInputElement).select()">
            <small v-if="e.url && e.reserved > 0">{{ tr('Unpublishing is disabled while reservations are active.', 'Nu poți retrage evenimentul cât timp există rezervări active.', 'No puedes retirar el evento mientras haya reservas activas.', 'Vous ne pouvez pas dépublier l’événement tant que des réservations sont actives.') }}</small>
            <button v-if="!e.url" :disabled="busy || !consent" @click="publish(e)">{{ tr('Publish event', 'Publică evenimentul', 'Publicar evento', 'Publier l’événement') }} ↗</button>
            <div v-if="rosterEvent === e.id" class="roster">
              <h4>{{ tr('Reservation references', 'Codurile rezervărilor', 'Códigos de reserva', 'Références de réservation') }}</h4>
              <p v-if="!roster.length">{{ tr('No reservations yet.', 'Încă nu există rezervări.', 'Aún no hay reservas.', 'Aucune réservation pour le moment.') }}</p>
              <div v-for="r in roster" :key="r.reference"><code>{{ r.reference }}</code></div>
              <div v-if="lastPage > 1" class="actions">
                <button class="outline" :disabled="busy || page <= 1" @click="loadRoster(e.id, page - 1)">{{ tr('Previous', 'Înapoi', 'Anterior', 'Précédent') }}</button>
                <span>{{ page }} / {{ lastPage }}</span>
                <button class="outline" :disabled="busy || page >= lastPage" @click="loadRoster(e.id, page + 1)">{{ tr('Next', 'Înainte', 'Siguiente', 'Suivant') }}</button>
              </div>
            </div>
          </article>
        </section>
      </div>
    </div>
  </main>
</template>

<style scoped>
.workspace{min-height:100vh;display:grid;grid-template-columns:var(--rail) 1fr;background:var(--background);color: var(--foreground)}aside{position:sticky;top:0;height:100vh;padding:28px 20px;display:flex;flex-direction:column;background:var(--navy);color:white;gap:12px}.brand{font-size:39px;font-weight:850;letter-spacing:-.09em;margin-bottom:35px}.brand span{color:var(--light-blue)}.rail-label,.eyebrow{font-size:10px;font-weight:850;letter-spacing:.13em;color:var(--light-blue)}aside a:not(.brand){padding:13px;border-radius:8px;color:#c1d0e7;font-weight:700}aside .active{background:#223b64;color:white!important}.main{min-width:0;padding:clamp(20px,4vw,48px);max-width:1500px;width:100%;margin:auto;align-self:start}.eyebrow{color:var(--deep-blue)}h1{font-size:clamp(40px,6vw,80px);font-weight:850;letter-spacing:-.07em;line-height:1;margin:12px 0}h1 em{font-family:Allison,cursive;font-size:1.2em;color:var(--deep-blue);font-weight:400;letter-spacing:0}p{color:var(--muted-foreground);line-height:1.6;margin:8px 0 15px}.grid{display:grid;grid-template-columns:minmax(230px,1fr) minmax(0,2fr);gap:20px;align-items:start;margin-top:30px}.card{background: var(--card);border:1px solid var(--border);border-radius:14px;padding:24px;min-width:0}.card h2{font-size:26px;font-weight:850;letter-spacing:-.05em;margin:8px 0}form{display:grid;gap:12px;margin-top:18px}label{display:grid;gap:6px;font-size:12px;font-weight:750}input:not([type=checkbox]){min-width:0;width:100%;border:1px solid var(--input);border-radius:8px;padding:11px;background: var(--card);color: var(--foreground)}.check{display:flex;gap:8px;align-items:center}.check input,progress{accent-color:var(--deep-blue)}button{background:var(--navy);color:white;border-radius:8px;padding:11px 15px;font-weight:750;border:1px solid var(--navy)}button:disabled{opacity:.5;cursor:not-allowed}.outline{background: var(--card);color: var(--foreground);white-space:normal}.top{display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:10px}.event-card{border:1px solid var(--border);background:var(--background);border-radius:10px;padding:15px;margin-top:16px;min-width:0;overflow-wrap:anywhere}.event-card h3{font-size:19px;font-weight:850}.badge{color:var(--deep-blue);font-size:10px;font-weight:850;white-space:nowrap}progress{width:100%}.actions{display:flex;align-items:center;gap:8px;flex-wrap:wrap;margin:10px 0}.actions a{color:var(--deep-blue);font-weight:800}.event-card small{display:block;color:var(--muted-foreground);font-size:11px;margin-top:8px}.roster{border-top:1px solid var(--border);padding-top:10px;margin-top:12px}.roster h4{font-weight:850}.roster code{font-size:12px}.alert,.notice{padding:12px;border-radius:9px;margin:12px 0}.alert{background:var(--error-bg);color:var(--destructive)}.notice{background:var(--ice-blue);color: var(--foreground)}@media(max-width:900px){.workspace{grid-template-columns:1fr}aside{height:auto;position:static;flex-direction:row;align-items:center;flex-wrap:wrap;padding:16px}.brand{margin:0 auto 0 0}.rail-label{display:none}.grid{grid-template-columns:1fr}}@media(max-width:500px){.card{padding:18px}}
</style>
