<script setup lang="ts">
import { ref, computed } from 'vue';
import { locale, tr } from '@/lib/i18n';
import LanguagePicker from '@/components/LanguagePicker.vue';
import { request } from '../lib/session';

const props = defineProps<{
  show: { title: string; city: string; venue: string; date: string; kind: string; funding?: string; deadline?: string; url?: string; tiers: Array<{ id: number; name: string; price: number; available: number; max_per_order: number; includes: string[]; perk?: string | null }> };
  artist: string | null;
  token: string; via: string | null; verified: boolean; signedIn: boolean;
  passes: Array<{ tier: string; quantity: number; status: string; reference: string; qr: string }>;
}>();

const selectedTier = ref<number | null>(null), quantity = ref(1), busy = ref(false), completed = ref(false), failure = ref('');
const passes = ref(props.passes);
const tier = computed(() => props.show.tiers.find(t => t.id === selectedTier.value));
const maxQuantity = computed(() => tier.value ? Math.min(tier.value.max_per_order, tier.value.available) : 0);
const total = computed(() => (tier.value?.price ?? 0) * quantity.value);
const closed = computed(() => props.show.funding === 'expired' || props.show.date < new Date().toISOString().slice(0, 10) || (props.show.funding === 'proposed' && !!props.show.deadline && props.show.deadline < new Date().toISOString().slice(0, 10)));

const error = computed(() => {
  switch (failure.value) {
    case '': return '';
    case 'No places left.': return tr('No places left.', 'Nu mai sunt locuri.', 'No quedan plazas.', 'Il ne reste plus de places.');
    case 'Reservations are closed.': return tr('Reservations are closed.', 'Rezervările s-au închis.', 'Las reservas están cerradas.', 'Les réservations sont closes.');
    case 'Your email address is not verified.': return tr('Verify your email to reserve.', 'Verifică adresa de e-mail pentru a rezerva.', 'Verifica tu correo para reservar.', 'Vérifiez votre adresse e-mail pour réserver.');
    default: return tr('Request failed.', 'Cererea a eșuat.', 'La solicitud ha fallado.', 'Échec de la requête.');
  }
});

async function reserve() {
  if (busy.value || closed.value || selectedTier.value === null || !tier.value || quantity.value < 1 || quantity.value > maxQuantity.value) return;
  busy.value = true;
  failure.value = '';
  completed.value = false;
  try {
    const result = await request<{ passes: typeof props.passes }>(`/api/v1/show-reservations/${props.token}`, 'POST', { tier: selectedTier.value, quantity: quantity.value, via: props.via });
    passes.value = result.passes;
    completed.value = true;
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
  <main class="event">
    <header>
      <a class="brand" href="/">sleeve<span>.</span></a>
      <span>{{ tr('LIVE SHOW', 'SHOW LIVE', 'SHOW EN VIVO', 'SPECTACLE EN DIRECT') }} / {{ show.city }}</span>
      <LanguagePicker />
    </header>
    <section class="stage">
      <div class="intro">
        <div class="eyebrow">{{ tr('TIERED', 'CU NIVELE', 'ESCALONADO', 'PAR PALIERS') }} / {{ show.city }}</div>
        <h1>{{ show.title }}<span>.</span></h1>
        <p>{{ tr('With', 'Cu', 'Con', 'Avec') }} {{ artist }}</p>
        <div class="details"><strong>{{ date }}</strong><span>{{ show.venue }} · {{ show.city }}</span></div>
      </div>
      <article class="ticket">
        <div class="eyebrow">01 / {{ tr('RESERVE', 'REZERVĂ', 'RESERVAR', 'RÉSERVER') }}</div>
        <h2>{{ tr('Get', 'Ia-ți', 'Consigue tu', 'Obtenez votre') }} <em>{{ tr('pass.', 'acces.', 'acceso.', 'pass.') }}</em></h2>
        <div v-if="error" class="alert" role="alert">{{ error }}</div>
        <p>Demo checkout · {{ tr('No payment is taken.', 'Nu se efectuează nicio plată.', 'Sin cobro.', 'Aucun paiement.') }}</p>
        <p v-if="closed">{{ tr('Reservations are closed.', 'Rezervările s-au închis.', 'Las reservas están cerradas.', 'Les réservations sont closes.') }}</p>
        <div v-if="completed" role="status">{{ tr('Reservation saved.', 'Rezervare salvată.', 'Reserva guardada.', 'Réservation enregistrée.') }}</div>
        <template v-if="passes.length">
          <div class="confirmed">
            <strong>{{ tr('Your passes', 'Accesul tău', 'Tu acceso', 'Votre pass') }}</strong>
            <div v-for="p in passes" :key="p.reference" class="pass">
              <p>{{ p.tier }} × {{ p.quantity }} · {{ p.status }}</p>
              <div v-html="p.qr" class="qr"></div>
            </div>
          </div>
        </template>
        <template v-else>
          <div class="tiers">
            <label v-for="t in show.tiers" :key="t.id" class="tier">
              <input type="radio" :value="t.id" v-model.number="selectedTier" :disabled="closed || t.available < 1">
              <div>
                <strong>{{ t.name }}</strong>
                <span>{{ t.price }}€ · {{ t.available }} {{ tr('places', 'locuri', 'plazas', 'places') }}</span>
                <p v-if="t.includes?.length">{{ t.includes.join(' · ') }}</p>
                <p v-if="t.perk">{{ t.perk }}</p>
              </div>
            </label>
          </div>
          <label v-if="selectedTier !== null">{{ tr('Quantity', 'Cantitate', 'Cantidad', 'Quantité') }}
            <input type="number" v-model.number="quantity" min="1" :max="maxQuantity" required>
          </label>
          <p v-if="tier && quantity >= 1 && quantity <= maxQuantity">{{ tr('Total, fees included', 'Total, comisioane incluse', 'Total, comisiones incluidas', 'Total, frais inclus') }}: {{ total }} €</p>
          <template v-if="verified && signedIn">
            <button :disabled="busy || closed || selectedTier === null || quantity < 1 || quantity > maxQuantity" @click="reserve">{{ tr('Reserve now', 'Rezervă acum', 'Reservar ahora', 'Réserver maintenant') }} ↗</button>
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
    <footer>
      {{ tr('Independent music. Real moments.', 'Muzică independentă. Momente autentice.', 'Música independiente. Momentos auténticos.', 'Musique indépendante. Moments authentiques.') }}
      <a href="/">{{ tr('Made with sleeve', 'Creat cu sleeve', 'Hecho con sleeve', 'Créé avec sleeve') }} ↗</a>
    </footer>
  </main>
</template>

<style scoped>
@media(max-width:700px){.event .stage{grid-template-columns:1fr;padding:30px 0}}
header, footer { flex-wrap: wrap }
.event { min-height: 100svh; display: grid; grid-template-rows: auto 1fr auto; padding: clamp(20px, 5vw, 70px); background: var(--navy); color: var(--sidebar-foreground); overflow: hidden }
header, footer { display: flex; justify-content: space-between; align-items: center; gap: 12px; position: relative; z-index: 1 }
.brand { font-size: clamp(30px, 4vw, 48px); font-weight: 850; letter-spacing: -.09em; color: white }
.brand span, h1 span { color: var(--light-blue) }
header > span, .eyebrow, footer { font-size: 11px; font-weight: 850; letter-spacing: .13em; color: var(--light-blue) }
.stage { position: relative; isolation: isolate; width: 100%; max-width: 1180px; margin: auto; display: grid; grid-template-columns: 1.2fr 1fr; gap: clamp(24px, 6vw, 90px); align-items: center; padding: 56px 0 }
.intro { min-width: 0 }
h1 { font-size: clamp(45px, 7vw, 100px); font-weight: 850; line-height: .98; letter-spacing: -.075em; margin: 20px 0; color: white }
.intro p { font-size: 20px; color: #c4d6ef }
.details { display: grid; gap: 8px; margin-top: 30px; color: var(--light-blue) }
.details strong { font-size: 25px }
.ticket { border-radius: 16px; background: var(--background); color: var(--foreground); padding: clamp(24px, 4vw, 40px); box-shadow: 0 40px 90px #070d2080; display: grid; gap: 13px; min-width: 0 }
.ticket .eyebrow { color: var(--deep-blue) }
h2 { font-size: clamp(32px, 4vw, 58px); letter-spacing: -.06em; font-weight: 850; line-height: 1 }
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
input, label { display: block; width: 100% }
input[type="text"], input[type="number"], input[type="date"] { border: 1px solid var(--input); border-radius: 8px; padding: 11px; background: var(--card); color: var(--foreground) }
</style>
