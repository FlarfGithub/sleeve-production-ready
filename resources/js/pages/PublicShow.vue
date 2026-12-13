<script setup lang="ts">
import { ref, computed, watch, nextTick } from 'vue';
import { locale, tr } from '@/lib/i18n';
import TicketBar from '@/components/TicketBar.vue'
import { localTime, money, type ConcertShow } from '@/lib/showTickets'
import concert from '@/assets/concert.webp'
import actions from '@/assets/actions.webp'
import coast from '@/assets/coast.webp'
const art:Record<string,string>={concert,actions,coast}
const t=(en:string,ro:string)=>tr(en,ro,en,en)
import { request } from '../lib/session';

const props = defineProps<{
  show: ConcertShow;
  artist: string | null;
  token: string; via: string | null; verified: boolean; signedIn: boolean;
  passes: Array<{ tier_id: number; tier: string; quantity: number; status: string; reference: string; seat: number|null; checked_in_at?: string; qr: string|null }>;
}>();

const selectedTier = ref<number | null>(null), quantity = ref(1), busy = ref(false), completed = ref(false), failure = ref('');
const receipt=ref<HTMLElement>()
const passes = ref(props.passes);
const show=ref(props.show)
const cash=(minor:number)=>money(minor,show.value.currency,locale.value)
const time=(value:string)=>localTime(value,show.value.timezone,locale.value)
let requestKey=''
watch([selectedTier,quantity],()=>{ requestKey='' })
watch(selectedTier,()=>{quantity.value=1})
const tier = computed(() => show.value.tiers.find(t => t.id === selectedTier.value));
const maxQuantity = computed(() => tier.value ? Math.min(tier.value.max_per_order, tier.value.available) : 0);
const total = computed(() => (tier.value?.price_minor ?? 0) * quantity.value);
const closed = computed(()=>show.value.closed)
const valid = computed(()=>tier.value?.on_sale && Number.isInteger(quantity.value) && quantity.value>0 && quantity.value<=maxQuantity.value)

const error = computed(() => {
  switch (failure.value) {
    case '': return '';
    case 'The price has changed.': return t('The price has changed.','Prețul s-a schimbat.')
    case 'Check your existing reservation.': return t('Check your existing reservation.','Verifică rezervarea existentă.')
    case 'No places left.': return tr('No places left.', 'Nu mai sunt locuri.', 'No quedan plazas.', 'Il ne reste plus de places.');
    case 'Reservations are closed.': return tr('Reservations are closed.', 'Rezervările s-au închis.', 'Las reservas están cerradas.', 'Les réservations sont closes.');
    case 'Your email address is not verified.': return tr('Verify your email to reserve.', 'Verifică adresa de e-mail pentru a rezerva.', 'Verifica tu correo para reservar.', 'Vérifiez votre adresse e-mail pour réserver.');
    default: return tr('Request failed.', 'Cererea a eșuat.', 'La solicitud ha fallado.', 'Échec de la requête.');
  }
});

async function reserve() {
  if (busy.value || !valid.value) return;
  busy.value = true;
  failure.value = '';
  completed.value = false;
  try {
    requestKey ||= crypto.randomUUID()
    const result = await request<{ passes: typeof props.passes; show:ConcertShow }>(`/api/v1/show-reservations/${props.token}`, 'POST', { tier: selectedTier.value, quantity: quantity.value, via: props.via, request_key:requestKey, total_minor:total.value });
    passes.value = result.passes;
    show.value = result.show;
    completed.value = true;
    await nextTick()
    receipt.value?.scrollIntoView({block:"center"})
    selectedTier.value = null;
    quantity.value = 1;
  } catch (e) {
    failure.value = e instanceof Error ? e.message : 'unknown';
  } finally {
    busy.value = false;
  }
}

const date = computed(() => new Date(props.show.date + 'T12:00:00Z').toLocaleDateString(
  locale.value === 'en' ? 'en-GB' : locale.value,
  { day: 'numeric', month: 'long', year: 'numeric', timeZone: 'UTC' },
));
</script>

<template>
  <TicketBar/>
  <main class="event">
    <section class="stage">
      <div class="intro">
        <img class="poster" :src="art[show.artwork]" alt="">
        <div class="eyebrow">{{ show.funding==='proposed'?t('Proposed','Propus'):show.funding==='expired'?t('Expired','Expirat'):t('Confirmed','Confirmat') }} / {{ show.city }}</div>
        <h1>{{ show.title }}<span>.</span></h1>
        <p>{{ tr('With', 'Cu', 'Con', 'Avec') }} {{ artist }}</p>
        <div class="details"><strong>{{ date }}</strong><span>{{ show.venue }} · {{ show.city }}</span></div>
        <div class="funding" v-if="show.funding==='proposed'">
          <progress max="100" :value="show.progress"/> {{ show.progress }}% · {{ t('Deadline','Termen') }} {{ show.funding_ends_at?time(show.funding_ends_at):show.deadline }} {{ show.timezone }}
          <p>{{ t('Passes are issued when the target is reached. Otherwise reservations expire.','Primești biletul la atingerea pragului. În caz contrar, rezervările expiră.') }}</p>
        </div>
      </div>
      <article class="ticket">
        <div class="eyebrow">01 / {{ tr('RESERVE', 'REZERVĂ', 'RESERVAR', 'RÉSERVER') }}</div>
        <h2>{{ passes.length ? tr('My tickets','Biletele mele','Mis entradas','Mes billets') : tr('Choose tickets','Alege biletele','Elegir entradas','Choisir des billets') }}</h2>
        <div v-if="error" class="alert" role="alert">{{ error }}</div>
        <p>{{ t('Simulation','Simulare') }} · {{ tr('No payment is taken.', 'Nu se efectuează nicio plată.', 'Sin cobro.', 'Aucun paiement.') }}</p>
        <a v-if="failure||passes.some(p=>p.status==='pledged')" href="" class="reload">{{ t('Refresh availability','Actualizează disponibilitatea') }} ↻</a>
        <p v-if="closed">{{ tr('Reservations are closed.', 'Rezervările s-au închis.', 'Las reservas están cerradas.', 'Les réservations sont closes.') }}</p>
        <div v-if="completed" role="status">{{ tr('Reservation saved.', 'Rezervare salvată.', 'Reserva guardada.', 'Réservation enregistrée.') }}</div>
        <template v-if="passes.length">
          <div class="confirmed" ref="receipt">
            <strong>{{ tr('Your passes', 'Accesul tău', 'Tu acceso', 'Votre pass') }}</strong>
            <div v-for="p in passes" :key="p.reference+String(p.seat)" class="pass">
              <b>{{ p.tier }} · {{ p.seat ? p.seat+' / '+p.quantity : '× '+p.quantity }}</b>
              <p>{{ p.checked_in_at ? t('Already scanned','Deja scanat') : p.status==='pledged'?t('Awaiting confirmation','În așteptarea confirmării'):p.status==='released'?t('Released','Rezervare expirată'):t('Confirmed','Confirmat') }}</p>
              <div v-if="p.qr&&!p.checked_in_at" v-html="p.qr" class="qr"></div>
            </div>
          </div>
        </template>
        <template v-if="show.tiers.some(item=>!passes.some(p=>p.tier_id===item.id))">
          <div class="tiers">
            <label v-for="option in show.tiers.filter(item=>!passes.some(p=>p.tier_id===item.id))" :key="option.id" class="tier">
              <input type="radio" :value="option.id" v-model.number="selectedTier" :disabled="busy || closed || !option.on_sale || option.available < 1">
              <div>
                <strong>{{ option.name }}{{ option.section?' · '+option.section:'' }}</strong>
                <span>{{ cash(option.price_minor) }} · {{ option.available }} {{ option.available===1?tr('place','loc','plaza','place'):tr('places', 'locuri', 'plazas', 'places') }}</span>
                <p v-if="option.includes?.length">{{ option.includes.join(' · ') }}</p>
                <p v-if="option.perk">{{ option.perk }}</p>
                <p v-if="option.pickup">{{ option.pickup }}</p>
                <small v-if="option.sale_starts_at||option.sale_ends_at">{{ option.sale_starts_at?time(option.sale_starts_at)+' →':t('Until','Până pe') }} {{ option.sale_ends_at?time(option.sale_ends_at):date }} · {{ show.timezone }}</small>
              </div>
            </label>
          </div>
          <label v-if="selectedTier !== null">{{ tr('Quantity', 'Cantitate', 'Cantidad', 'Quantité') }}
            <input type="number" v-model.number="quantity" :disabled="busy" min="1" :max="maxQuantity" required>
          </label>
          <p v-if="tier && valid">{{ tr('Total, fees included', 'Total, comisioane incluse', 'Total, comisiones incluidas', 'Total, frais inclus') }}: {{ cash(total) }} <br><small>Sleeve · {{ cash(tier.fee_cents*quantity) }} {{ t("included","inclus") }}</small></p>
          <template v-if="verified && signedIn">
            <button :disabled="busy || !valid" @click="reserve">{{ tr('Reserve now', 'Rezervă acum', 'Reservar ahora', 'Réserver maintenant') }} ↗</button>
          </template>
          <template v-else>
            <a class="button" :href="`/shows/${token}/access${via ? '?via=' + via : ''}`">
              {{ signedIn ? tr('Verify email to reserve', 'Verifică adresa de e-mail pentru a rezerva', 'Verifica tu correo para reservar', 'Vérifiez votre adresse e-mail pour réserver')
                : tr('Sign in or create an account', 'Autentifică-te sau creează un cont', 'Inicia sesión o crea una cuenta', 'Connectez-vous ou créez un compte') }} ↗
            </a>
          </template>
        </template>
      </article>
    </section>
  </main>
</template>

<style scoped>
@media(max-width:700px){.event .stage{grid-template-columns:1fr;padding:30px 0}}
header, footer { flex-wrap: wrap }
.event { min-height: calc(100svh - 68px); display: grid; padding: 0 5%; background: var(--navy); color: var(--sidebar-foreground); overflow: hidden }
header, footer { display: flex; justify-content: space-between; align-items: center; gap: 12px; position: relative; z-index: 1 }
.brand { font-size: clamp(30px, 4vw, 48px); font-weight: 850; letter-spacing: 0; color: white }
.brand span, h1 span { color: var(--light-blue) }
header > span, .eyebrow, footer { font-size: 11px; font-weight: 850; letter-spacing: .13em; color: var(--light-blue) }
.stage { position: relative; isolation: isolate; width: 100%; max-width: 1180px; margin: auto; display: grid; grid-template-columns: 1.2fr 1fr; gap: clamp(24px, 6vw, 90px); align-items: center; padding: 56px 0 }
.intro { min-width: 0 }
h1 { font-size: 54px; font-weight: 850; line-height: .98; letter-spacing: 0; margin: 20px 0; color: white }
.intro p { font-size: 20px; color: #c4d6ef }
.details { display: grid; gap: 8px; margin-top: 30px; color: var(--light-blue) }
.details strong { font-size: 25px }
.ticket { border-radius: 8px; background: var(--background); color: var(--foreground); padding: clamp(24px, 4vw, 40px); box-shadow: 0 40px 90px #070d2080; display: grid; gap: 13px; min-width: 0 }
.ticket .eyebrow { color: var(--deep-blue) }
h2 { font-size: 36px; letter-spacing: 0; font-weight: 850; line-height: 1 }
h2 em { font-family: Allison, cursive; font-size: 1.25em; color: var(--deep-blue); font-weight: 400 }
.ticket p { color: var(--muted-foreground); line-height: 1.6 }
.tiers { display: grid; gap: 10px }
.tier { display: flex; gap: 12px; align-items: center; padding: 12px; border: 1px solid var(--border); border-radius: 8px; cursor: pointer }
.tier input { margin: 0 }
.tier strong { font-size: 14px; font-weight: 750 }
.tier span { font-size: 12px; color: var(--muted-foreground) }
.qr { max-width: 200px; margin: 10px 0 }
.confirmed { display: grid; gap: 10px }
.pass { padding: 10px; border: 1px solid var(--border); border-radius: 8px }
.pass p { margin: 0; font-size: 12px; color: var(--muted-foreground) }
button, .button { background: var(--navy); color: white; border-radius: 8px; padding: 11px 15px; font-weight: 750; border: 1px solid var(--navy); cursor: pointer }
button:disabled { opacity: .5; cursor: not-allowed }
.button { display: inline-block; text-decoration: none }
input:not([type=radio]), label { display: block; width: 100% }
input[type="text"], input[type="number"], input[type="date"] { border: 1px solid var(--input); border-radius: 8px; padding: 11px; background: var(--card); color: var(--foreground) }
.event {overflow-wrap:anywhere;letter-spacing:0}
.poster {width:100%;height:235px;object-fit:cover;margin-bottom:20px;border-radius:6px}
.tier strong,.tier span,.tier small {display:block}
.tier:has(:checked) {outline:2px solid #2460df}
.tier:has(:disabled) {opacity:.65}
.tier small,.ticket small {font-size:12px}
.tier input {width:18px;height:18px;flex:none}
.funding {margin-top:20px}
.funding p {font-size:14px;margin-top:8px}
progress {appearance:none;width:100%;height:9px;background:#354d6f}
progress::-webkit-progress-bar {background:#354d6f}
progress::-webkit-progress-value {background:#77e4c3}
.reload {text-decoration:underline}
.qr {background:white}
.qr :deep(svg) {width:100%;height:auto}
@media(max-width:700px){.poster{height:130px}h1{font-size:33px;margin:10px 0}.details{margin-top:12px}.details strong{font-size:18px}.ticket{padding:18px}.stage{gap:16px}}
</style>
