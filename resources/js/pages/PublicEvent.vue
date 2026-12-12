<script setup lang="ts">
import { ref, computed } from 'vue';
import { locale, tr } from '@/lib/i18n';
import LanguagePicker from '@/components/LanguagePicker.vue';
import { request } from '../lib/session';
const props=defineProps<{event:{title:string;artist:string;city:string;venue:string;date:string;available:number;closed:boolean};token:string;via:string|null;verified:boolean;signedIn:boolean;reference:string|null}>();
const accessUrl = `/events/${props.token}/access${props.via ? `?via=${props.via}` : ''}`;
const reference = ref(props.reference);
const available = ref(props.event.available);
const busy = ref(false);
const completed = ref<'POST' | 'DELETE' | null>(null);
const notice = computed(() => {
  if (!completed.value) return '';
  return completed.value === 'POST'
    ? tr('Your place is reserved.', 'Locul tău este rezervat.', 'Tu plaza está reservada.', 'Votre place est réservée.')
    : tr('Your reservation has been cancelled.', 'Rezervarea ta a fost anulată.', 'Tu reserva se ha cancelado.', 'Votre réservation a été annulée.');
});
const failure = ref('');
const error = computed(() => {
  switch (failure.value) {
    case '': return '';
    case 'Reservations are closed.':
      return tr('Reservations are closed.', 'Rezervările s-au închis.', 'Las reservas están cerradas.', 'Les réservations sont closes.');
    case 'No places left.':
      return tr('No places left.', 'Nu mai sunt locuri.', 'No quedan plazas.', 'Il ne reste plus de places.');
    case 'Your email address is not verified.':
      return tr('Verify your email to reserve.', 'Verifică adresa de e-mail pentru a rezerva.', 'Verifica tu correo para reservar.', 'Vérifiez votre adresse e-mail pour réserver.');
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
const date = computed(() => new Date(props.event.date + 'T12:00:00Z').toLocaleDateString(
  locale.value === 'en' ? 'en-GB' : locale.value,
  { day: 'numeric', month: 'long', year: 'numeric', timeZone: 'UTC' },
));
const availability = computed(() => {
  if (props.event.closed) return tr('Reservations closed', 'Rezervări închise', 'Reservas cerradas', 'Réservations closes');
  const count = available.value;
  if (!count) return tr('All places reserved', 'Toate locurile sunt rezervate', 'Todas las plazas están reservadas', 'Toutes les places sont réservées');
  if (count === 1) return tr('1 place available', '1 loc disponibil', '1 plaza disponible', '1 place disponible');
  const ro = count % 100 === 0 || count % 100 >= 20 ? `${count} de locuri disponibile` : `${count} locuri disponibile`;
  return tr(`${count} places available`, ro, `${count} plazas disponibles`, `${count} places disponibles`);
});

async function change(method: 'POST' | 'DELETE') {
  if (busy.value) return;
  busy.value = true;
  failure.value = '';
  completed.value = null;
  try {
    const result = await request<{ reference: string | null; available: number }>(
      `/api/v1/event-reservations/${props.token}`, method, method === 'POST' && props.via ? { via: props.via } : undefined,
    );
    reference.value = result.reference;
    available.value = result.available;
    completed.value = method;
  } catch (e) {
    failure.value = e instanceof Error && e.message || 'unknown';
  } finally {
    busy.value = false;
  }
}
</script>

<template>
  <main class="event">
    <header>
      <a class="brand" href="/">sleeve<span>.</span></a>
      <span>{{ tr('THE LIVE ROOM', 'SALA DE CONCERTE', 'SALA DE CONCIERTOS', 'SALLE DE CONCERT') }}</span>
      <LanguagePicker />
    </header>
    <section class="stage">
      <div class="rings" aria-hidden="true"><i></i><i></i><i></i></div>
      <div class="intro">
        <div class="eyebrow">{{ tr('LIVE', 'ÎN CONCERT', 'EN VIVO', 'EN CONCERT') }} / {{ event.city }}</div>
        <h1>{{ event.title }}<span>.</span></h1>
        <p>{{ tr('With', 'Cu', 'Con', 'Avec') }} {{ event.artist }}</p>
        <div class="details"><strong>{{ date }}</strong><span>{{ event.venue }} · {{ event.city }}</span></div>
      </div>
      <article class="ticket">
        <div class="eyebrow">01 / {{ tr('FREE ADMISSION', 'INTRARE LIBERĂ', 'ENTRADA GRATUITA', 'ENTRÉE GRATUITE') }}</div>
        <h2>{{ tr('See you', 'Ne vedem', 'Nos vemos', 'Rendez-vous') }} <em>{{ tr('there.', 'acolo.', 'allí.', 'sur place.') }}</em></h2>
        <p>{{ tr('No payment is required. Reserve one place with a verified Sleeve account.', 'Nu trebuie să plătești nimic. Rezervă un loc cu un cont Sleeve verificat.', 'No tienes que pagar nada. Reserva una plaza con una cuenta de Sleeve verificada.', 'Aucun paiement requis. Réservez une place avec un compte Sleeve vérifié.') }}</p>
        <div v-if="error" class="alert" role="alert">{{ error }}</div>
        <div v-if="notice" role="status">{{ notice }}</div>
        <template v-if="reference">
          <div class="confirmed">
            <span>✓ {{ tr('RESERVED', 'REZERVAT', 'RESERVADO', 'RÉSERVÉ') }}</span>
            <strong>{{ tr('Your reservation reference', 'Codul rezervării tale', 'Tu código de reserva', 'Votre référence de réservation') }}</strong>
            <input :value="reference" readonly :aria-label="tr('Reservation reference', 'Codul rezervării', 'Código de reserva', 'Référence de réservation')" @focus="($event.target as HTMLInputElement).select()">
            <small>{{ tr('Keep this reference for the organiser.', 'Păstrează codul pentru organizator.', 'Guarda este código para el organizador.', 'Conservez cette référence pour l’organisateur.') }}</small>
          </div>
          <button v-if="!event.closed" class="outline" :disabled="busy" @click="change('DELETE')">
            {{ tr('Cancel reservation', 'Anulează rezervarea', 'Cancelar reserva', 'Annuler la réservation') }}
          </button>
        </template>
        <template v-else>
          <div class="capacity">{{ availability }}</div>
          <template v-if="!event.closed && available > 0">
            <button v-if="verified" :disabled="busy" @click="change('POST')">{{ tr('Reserve my place', 'Rezervă-mi un loc', 'Reservar mi plaza', 'Réserver ma place') }} ↗</button>
            <a v-else class="button" :href="accessUrl">
              {{ signedIn ? tr('Verify email to reserve', 'Verifică adresa de e-mail pentru a rezerva', 'Verifica tu correo para reservar', 'Vérifiez votre adresse e-mail pour réserver')
                : tr('Sign in or create an account', 'Autentifică-te sau creează un cont', 'Inicia sesión o crea una cuenta', 'Connectez-vous ou créez un compte') }} ↗
            </a>
          </template>
        </template>
        <div class="tear" aria-hidden="true"></div>
        <small>{{ tr('FREE RESERVATION · ONE PER VERIFIED ACCOUNT', 'REZERVARE GRATUITĂ · UNA PER CONT VERIFICAT', 'RESERVA GRATUITA · UNA POR CUENTA VERIFICADA', 'RÉSERVATION GRATUITE · UNE PAR COMPTE VÉRIFIÉ') }}</small>
      </article>
    </section>
    <footer>
      {{ tr('Independent music. Real moments.', 'Muzică independentă. Momente autentice.', 'Música independiente. Momentos auténticos.', 'Musique indépendante. Moments authentiques.') }}
      <a href="/">{{ tr('Made with sleeve', 'Creat cu sleeve', 'Hecho con sleeve', 'Créé avec sleeve') }} ↗</a>
    </footer>
  </main>
</template>

<style scoped>
header, footer { flex-wrap:wrap; }
@media (max-width:520px) {
  header > span { order:1; width:100%; }
}

.event{min-height:100svh;display:grid;grid-template-rows:auto 1fr auto;padding:clamp(20px,5vw,70px);background:var(--navy);color: var(--sidebar-foreground);overflow:hidden}.event header,.event footer{display:flex;justify-content:space-between;align-items:center;gap:12px;position:relative;z-index:1}.brand{font-size:clamp(30px,4vw,48px);font-weight:850;letter-spacing:-.09em;color:white}.brand span,h1 span{color:var(--light-blue)}header>span,.eyebrow,footer{font-size:11px;font-weight:850;letter-spacing:.13em;color:var(--light-blue)}.stage{position:relative;isolation:isolate;width:100%;max-width:1180px;margin:auto;display:grid;grid-template-columns:1.2fr 1fr;gap:clamp(24px,6vw,90px);align-items:center;padding:56px 0}.rings{position:absolute;inset:0;pointer-events:none;z-index:-1;overflow:visible}.rings i{position:absolute;top:10%;left:0;width:clamp(300px,52vw,700px);aspect-ratio:1;border:1px solid #89bdfb35;border-radius:50%;transform:rotateX(58deg) rotateZ(-20deg);animation:orbit 8s ease-in-out infinite alternate}.rings i:nth-child(2){inset:17% auto auto 4%;opacity:.6;animation-delay:-2s}.rings i:nth-child(3){inset:24% auto auto 8%;opacity:.3;animation-delay:-4s}.intro{min-width:0}h1{font-size:clamp(45px,7vw,100px);font-weight:850;line-height:.98;letter-spacing:-.075em;margin:20px 0;color:white;overflow-wrap:anywhere}.intro p{font-size:20px;color:#c4d6ef;overflow-wrap:anywhere}.details{display:grid;gap:8px;margin-top:30px;color:var(--light-blue);overflow-wrap:anywhere}.details strong{font-size:25px}.ticket{border-radius:16px;background:var(--background);color: var(--foreground);padding:clamp(24px,4vw,40px);box-shadow:0 40px 90px #070d2080;display:grid;gap:13px;min-width:0}.ticket .eyebrow{color:var(--deep-blue)}h2{font-size:clamp(32px,4vw,58px);letter-spacing:-.06em;font-weight:850;line-height:1}h2 em{font-family:Allison,cursive;font-size:1.25em;color:var(--deep-blue);font-weight:400}.ticket p,.ticket small{color:var(--muted-foreground);line-height:1.6}.capacity{font-weight:850;color:var(--deep-blue)}button,.button{background:var(--navy);color:white;border-radius:9px;padding:13px 15px;font-weight:850;border:1px solid var(--navy);text-align:center}.outline{background:transparent;color: var(--foreground)}button:disabled{opacity:.5}.tear{border-top:1px dashed #aec4df;margin:8px -15px 0}.confirmed{display:grid;gap:8px;padding:12px;background:var(--ice-blue);border-radius:8px}.confirmed span{font-size:11px;font-weight:800;color:var(--success)}.confirmed input{width:100%;min-width:0;border:1px solid var(--border);background: var(--card);border-radius:6px;padding:8px;font-size:12px}.alert{background:var(--error-bg);color:var(--destructive);padding:10px;border-radius:8px}footer a{color:inherit}@keyframes orbit{from{transform:rotateX(55deg) rotateZ(-22deg) scale(.93)}to{transform:rotateX(66deg) rotateZ(9deg) scale(1.09)}}@media(max-width:720px){.stage{grid-template-columns:1fr;padding:40px 0}.event footer{font-size:9px}.ticket{padding:24px}}@media(prefers-reduced-motion:reduce){.rings i{animation:none}}
</style>
