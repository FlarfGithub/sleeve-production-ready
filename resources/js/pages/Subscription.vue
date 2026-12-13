<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, ref } from 'vue';
import { Check, CreditCard, Gauge, History, Layers, X } from '@lucide/vue';
import { locale, tr } from '@/lib/i18n';
import { request } from '@/lib/session';
import type { Catalog, Plan, Subscription, SubscriptionHistory } from '@/lib/subscriptions';
import PlanPicker from '@/components/PlanPicker.vue';
import UsageSandbox from '@/components/UsageSandbox.vue';
import PlanHistory from '@/components/PlanHistory.vue';
import type { DistributionTerms } from '@/lib/distribution';

const props = defineProps<{ catalog: Catalog; subscription: Subscription; history: SubscriptionHistory; distribution: DistributionTerms }>();
const account = ref(props.subscription);
const distributionUsed = ref(props.distribution.used);
const activePlan = computed(() => props.catalog.plans.find(item => item.name === account.value.plan)!);
const records = ref(props.history);
const views = computed(() => [
  { key: 'plans', icon: Layers, label: tr('Plans', 'Planuri', 'Planes', 'Offres') },
  { key: 'usage', icon: Gauge, label: tr('Simulator', 'Simulator', 'Simulador', 'Simulateur') },
  { key: 'history', icon: History, label: tr('History', 'Istoric', 'Historial', 'Historique') },
]);
function activeView() {
  return views.value.find(view => '#' + view.key === window.location.hash)?.key ?? 'plans';
}
const view = ref(activeView());
function switchView() {
  view.value = activeView();
  confirmed.value = false;
}
window.addEventListener('hashchange', switchView);
onBeforeUnmount(() => window.removeEventListener('hashchange', switchView));
const checkout = ref<HTMLDialogElement>();
const selected = ref<Plan>();
const outcome = ref<'approved' | 'declined'>('approved');
const busy = ref(false);
const confirmed = ref(false);
const problem = ref<'declined' | 'error'>();
const resetDate = computed(() => new Intl.DateTimeFormat(locale.value, { dateStyle: 'medium', timeZone: 'UTC' }).format(new Date(account.value.resets)));

async function choose(plan: Plan) {
  selected.value = plan;
  outcome.value = 'approved';
  problem.value = undefined;
  confirmed.value = false;
  await nextTick();
  checkout.value?.showModal();
}

async function confirm() {
  if (!selected.value || busy.value) return;
  busy.value = true;
  problem.value = undefined;
  try {
    const response = await request<{ subscription: Subscription; distributionUsed: number } & (
      { status: 'declined' } | { status: 'confirmed'; history: SubscriptionHistory }
    )>(
      '/api/workspace/subscription/checkout', 'POST',
      { plan: selected.value.name, revision: account.value.revision, confirm: true, outcome: outcome.value }
    );
    account.value = response.subscription;
    distributionUsed.value = response.distributionUsed;
    if (response.status === 'declined') {
      problem.value = 'declined';
      return;
    }
    records.value = response.history;
    checkout.value?.close();
    confirmed.value = true;
    window.scrollTo({ top: 0 });
  } catch {
    problem.value = 'error';
  } finally {
    busy.value = false;
  }
}
</script>

<template>
  <PlanPicker :catalog="catalog" :current="account.plan" :show-plans="view === 'plans'" @choose="choose">
    <p v-if="confirmed" class="confirmed" role="status">
      <Check :size="17" /> {{ account.plan }} · {{ tr('Plan updated. No charge.', 'Plan actualizat. Nu s-a încasat nimic.', 'Plan actualizado. Sin cobro.', 'Offre modifiée. Aucun débit.') }}
      <a href="#history">{{ tr('View confirmation', 'Vezi confirmarea', 'Ver confirmación', 'Voir la confirmation') }}</a>
    </p>
    <section class="balance">
      <div>
        <b>{{ account.plan }} · {{ account.remaining }} {{ tr('AI credits left', 'credite AI rămase', 'créditos IA restantes', 'crédits IA restants') }}</b>
        <p>{{ tr('Resets', 'Resetare', 'Se renueva', 'Renouvellement') }} · {{ resetDate }} UTC</p>
      </div>
      <div class="meter">
        <label for="used">{{ tr('Used this month', 'Consum lunar', 'Consumo mensual', 'Consommation mensuelle') }} <b>{{ account.used }} / {{ account.limit }}</b></label>
        <progress id="used" :value="Math.min(account.used, account.limit)" :max="account.limit" />
      </div>
      <a href="/workspace/royalties" class="royalties">
        {{ tr('Distribution', 'Distribuție', 'Distribución', 'Distribution') }} · {{ distributionUsed }} / {{ activePlan.releases }}
        · {{ tr('Commission', 'Comision', 'Comisión', 'Commission') }} {{ activePlan.commissionBps / 100 }}%
        · {{ tr('Royalties', 'Venituri muzicale', 'Regalías', 'Redevances') }} ↗
      </a>
      <p v-if="account.liveMode" class="live">
        {{ tr('Live provider usage has a separate ceiling on every plan', 'Furnizorii reali au un plafon suplimentar pe toate planurile', 'Los proveedores reales tienen otro límite en todos los planes', 'Les fournisseurs réels ont un plafond supplémentaire pour chaque offre') }} · {{ account.liveUsed }} / {{ account.liveLimit }}
      </p>
    </section>
    <nav class="views" :aria-label="tr('Subscription', 'Abonament', 'Suscripción', 'Abonnement')">
      <a v-for="item in views" :key="item.key" :href="'#' + item.key" :aria-current="view === item.key ? 'page' : undefined">
        <component :is="item.icon" :size="17" /> {{ item.label }}
      </a>
    </nav>
    <UsageSandbox v-show="view === 'usage'" :catalog="catalog" :account="account" @choose="choose" />
    <PlanHistory v-if="view === 'history'" :history="records" />
    <dialog ref="checkout" aria-labelledby="checkout-title" @cancel="busy && $event.preventDefault()">
      <form v-if="selected" @submit.prevent="confirm">
        <div class="checkout-line">
          <h2 id="checkout-title">{{ selected.price ? tr('Demo checkout', 'Plată simulată', 'Pago simulado', 'Paiement simulé') : tr('Cancel subscription', 'Anulează abonamentul', 'Cancelar suscripción', 'Résilier l’abonnement') }}</h2>
          <button type="button" :aria-label="tr('Close', 'Închide', 'Cerrar', 'Fermer')" :disabled="busy" @click="checkout?.close()"><X :size="20" /></button>
        </div>
        <div class="checkout-summary">
          <div class="checkout-line"><b>{{ account.plan }} → {{ selected.name }}</b><b>€{{ selected.price / 100 }} / {{ tr('month', 'lună', 'mes', 'mois') }}</b></div>
          <p>{{ Math.max(0, selected.credits - account.used) }} / {{ selected.credits }} {{ tr('AI credits left', 'credite AI rămase', 'créditos IA restantes', 'crédits IA restants') }}</p>
          <p>{{ tr('Releases left this month', 'Lansări rămase luna aceasta', 'Lanzamientos restantes', 'Sorties restantes') }} · {{ Math.max(0, selected.releases - distributionUsed) }} / {{ selected.releases }}</p>
          <p>{{ tr('Commission on new reports', 'Comision pentru rapoarte noi', 'Comisión en informes nuevos', 'Commission sur les nouveaux relevés') }} · {{ selected.commissionBps / 100 }}%</p>
        </div>
        <p>{{ tr('The change takes effect now. This month’s usage stays. No money changes hands.', 'Schimbarea se aplică imediat. Consumul lunii se păstrează. Nu se retrag bani.', 'Cambio inmediato. Se conserva el uso del mes. Sin cobro real.', 'Effet immédiat. La consommation du mois reste comptabilisée. Aucun débit réel.') }}</p>
        <label v-if="selected.price">
          {{ tr('Test payment', 'Scenariu de test', 'Pago de prueba', 'Paiement test') }}
          <select v-model="outcome" :disabled="busy" @change="problem = undefined">
            <option value="approved">{{ tr('Approved', 'Aprobată', 'Aprobado', 'Accepté') }}</option>
            <option value="declined">{{ tr('Declined', 'Refuzată', 'Rechazado', 'Refusé') }}</option>
          </select>
        </label>
        <p v-if="problem" role="alert">{{ problem === 'declined'
          ? tr('Payment declined. Your plan is unchanged.', 'Plată refuzată. Planul a rămas neschimbat.', 'Pago rechazado. Tu plan no ha cambiado.', 'Paiement refusé. Offre inchangée.')
          : tr('Change unconfirmed. Reload to check your plan.', 'Schimbare neconfirmată. Reîncarcă pagina pentru a verifica planul.', 'Cambio sin confirmar. Recarga para verificar el plan.', 'Modification non confirmée. Rechargez la page pour vérifier votre offre.') }}</p>
        <button type="submit" :disabled="busy">
          <CreditCard v-if="selected.price" :size="18" /><Check v-else :size="18" />
          {{ busy ? '…' : selected.price ? tr('Simulate payment', 'Simulează plata', 'Simular pago', 'Simuler le paiement') + ' · €' + selected.price / 100 : tr('Confirm Free', 'Confirmă Free', 'Confirmar Free', 'Confirmer Free') }}
        </button>
      </form>
    </dialog>
  </PlanPicker>
</template>

<style scoped>
.balance,.checkout-line,label,button,.confirmed { display:flex; align-items:center; justify-content:space-between; gap:12px }
.balance { flex-wrap:wrap; padding-top:20px; margin-top:20px; border-top:1px solid var(--border) }
.balance b { font-size:16px }
.confirmed { justify-content:flex-start; flex-wrap:wrap; margin-top:14px; color:var(--success); font-weight:750 }
.confirmed a { text-decoration:underline }
.views { display:flex; gap:28px; margin-top:20px; border-bottom:1px solid var(--border) }
.views a { display:flex; align-items:center; gap:8px; color:var(--muted-foreground); padding:12px 2px; border-bottom:3px solid transparent; font-weight:750 }
.views a[aria-current],.views a:hover { color:var(--deep-blue); border-color:var(--deep-blue) }
@media(max-width:500px) {
  .views { justify-content:space-between; gap:6px }
  .views a { font-size:13px; gap:4px; padding-inline:0 }
}
@media(max-width:360px) { .views a :deep(svg) { display:none } }
.meter { flex:0 1 480px }
progress { display:block; width:100%; height:10px; margin-top:7px; appearance:none; border:0; border-radius:4px; overflow:hidden; background:var(--border) }
progress::-webkit-progress-bar { background:var(--border) }
progress::-webkit-progress-value { background:var(--chart-5) }
progress::-moz-progress-bar { background:var(--chart-5) }
p,.meter label { font-size:13px; color:var(--muted-foreground) }
.live { flex-basis:100% }
.royalties { flex-basis:100%; font-size:13px; font-weight:750; color:var(--deep-blue) }
dialog { width:min(420px,94vw); margin:auto; border:1px solid var(--border); border-radius:8px; background:var(--card); color:var(--foreground) }
dialog::backdrop { background:#060d20a6 }
form { display:grid; gap:18px; padding:20px }
h2 { font-weight:800; font-size:21px; letter-spacing:0 }
.checkout-summary { padding-block:16px; border-block:1px solid var(--border); font-size:17px }
.checkout-summary p { margin-top:6px }
select { padding:8px; border:1px solid var(--input); border-radius:6px; background:var(--card) }
button { cursor:pointer; padding:10px; justify-content:center; font-weight:750 }
button[type=submit] { background:var(--primary); color:var(--primary-foreground); min-height:46px; border-radius:6px }
button:disabled { opacity:.65; cursor:wait }
[role=alert] { color:var(--destructive) }
</style>
