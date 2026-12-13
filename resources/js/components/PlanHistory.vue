<script setup lang="ts">
import { computed } from 'vue';
import { Check, Download, Undo2 } from '@lucide/vue';
import { locale, tr } from '@/lib/i18n';
import type { PlanChange, SubscriptionHistory } from '@/lib/subscriptions';

const props = defineProps<{ history: SubscriptionHistory }>();
const money = computed(() => new Intl.NumberFormat(locale.value, { style: 'currency', currency: 'EUR' }));
const date = computed(() => new Intl.DateTimeFormat(locale.value, { dateStyle: 'medium', timeStyle: 'short', timeZone: 'UTC' }));
const month = computed(() => new Intl.DateTimeFormat(locale.value, { month: 'short', year: 'numeric', timeZone: 'UTC' }));
const average = computed(() => Math.round(props.history.usage.reduce((sum, item) => sum + item.used, 0) / Math.max(1, props.history.usage.length)));
const downloadLabel = computed(() => tr('Download test confirmation', 'Descarcă confirmarea de test', 'Descargar confirmación de prueba', 'Télécharger la confirmation de test'));
const status = (item: PlanChange) => item.price
  ? tr('Simulated payment', 'Plată simulată', 'Pago simulado', 'Paiement simulé')
  : tr('Cancelled', 'Abonament anulat', 'Suscripción cancelada', 'Abonnement résilié');

function download(item: PlanChange) {
  const lines = [
    'Sleeve · DEMO #' + item.id,
    status(item) + ' · ' + item.plan,
    date.value.format(new Date(item.date)) + ' UTC',
    money.value.format(item.price / 100) + ' ' + tr('excl. VAT', 'fără TVA', 'sin IVA', 'hors TVA'),
    tr('No payment taken. No fiscal value.', 'Nu s-au încasat bani. Fără valoare fiscală.', 'Sin cargo. Sin valor fiscal.', 'Aucun débit. Sans valeur fiscale.'),
  ];
  const link = document.createElement('a');
  link.href = URL.createObjectURL(new Blob([lines.join('\n')], { type: 'text/plain;charset=utf-8' }));
  link.download = 'sleeve-demo-' + item.id + '.txt';
  document.body.appendChild(link);
  link.click();
  link.remove();
  setTimeout(() => URL.revokeObjectURL(link.href), 1000);
}
</script>

<template>
  <div class="activity">
    <section>
      <h2>{{ tr('Latest plan changes', 'Ultimele schimbări de plan', 'Últimos cambios de plan', 'Derniers changements d’offre') }}</h2>
      <p v-if="!history.changes.length">{{ tr('No confirmed changes yet.', 'Încă nu ai schimbat planul.', 'Aún no has cambiado de plan.', 'Aucun changement confirmé.') }}</p>
      <ul v-else>
        <li v-for="item in history.changes" :key="item.id">
          <component :is="item.price ? Check : Undo2" :size="18" aria-hidden="true" />
          <div>
            <b>{{ item.plan }}</b> · {{ status(item) }}
            <p><time :datetime="item.date">{{ date.format(new Date(item.date)) }} UTC</time> · #{{ item.id }}</p>
          </div>
          <b>{{ money.format(item.price / 100) }}</b>
          <button type="button" :title="downloadLabel" :aria-label="downloadLabel + ' #' + item.id" @click="download(item)">
            <Download :size="17" />
          </button>
        </li>
      </ul>
    </section>
    <section>
      <h2>{{ tr('AI credits', 'Credite AI', 'Créditos IA', 'Crédits IA') }}</h2>
      <p v-if="!history.usage.length">{{ tr('No usage recorded.', 'Nu ai consum înregistrat.', 'Sin consumo registrado.', 'Aucune consommation enregistrée.') }}</p>
      <template v-else>
        <p>{{ tr('Average per active month shown', 'Media lunilor active afișate', 'Media de meses activos mostrados', 'Moyenne des mois actifs affichés') }} · <b>{{ average }}</b></p>
        <table>
          <thead><tr>
            <th scope="col">{{ tr('Month', 'Lună', 'Mes', 'Mois') }}</th>
            <th scope="col">{{ tr('Mock', 'Simulat', 'Simulado', 'Simulé') }}</th>
            <th scope="col">Live</th>
            <th scope="col">Total</th>
          </tr></thead>
          <tbody>
            <tr v-for="record in history.usage" :key="record.month">
              <th scope="row">{{ month.format(new Date(record.month)) }}</th>
              <td>{{ record.used - record.liveUsed }}</td>
              <td>{{ record.liveUsed }}</td>
              <td><b>{{ record.used }}</b></td>
            </tr>
          </tbody>
        </table>
      </template>
    </section>
  </div>
</template>

<style scoped>
.activity { display:grid; grid-template-columns:1.3fr 1fr; gap:6%; padding:24px 0 }
h2 { margin-bottom:14px; font-size:19px; font-weight:800; letter-spacing:0 }
p, thead { font-size:13px; color:var(--muted-foreground) }
li { display:grid; grid-template-columns:20px minmax(0,1fr) auto 40px; align-items:center; gap:10px; border-top:1px solid var(--border); padding:12px 0 }
li>svg { color:var(--success) }
li p { margin-top:3px }
button { width:40px; height:40px; border:1px solid var(--border); border-radius:6px; background:var(--card); display:grid; place-items:center; cursor:pointer }
button:hover { color:var(--accent-foreground); background:var(--accent) }
table { width:100%; margin-top:12px }
th,td { padding:10px 0; text-align:right; border-bottom:1px solid var(--border) }
th:first-child { text-align:left }
@media(max-width:800px) {
  .activity { grid-template-columns:minmax(0,1fr); gap:24px }
  li { grid-template-columns:minmax(0,1fr) auto 40px; gap:6px }
  li>svg { display:none }
}
</style>
