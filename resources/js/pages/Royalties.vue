<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { Head } from '@inertiajs/vue3';
import { ArrowUpRight, Banknote, Check, Download, FilePlus2, X } from '@lucide/vue';
import { locale, tr } from '@/lib/i18n';
import { request } from '@/lib/session';
import { euroCents, royaltySplit, type Statement } from '@/lib/royalties';
import DistributionTerms from '@/components/DistributionTerms.vue';

const props = defineProps<{ statement: Statement }>();
const data = ref(props.statement);
const slot = ref(data.value.catalog[0]?.id);
const selected = computed(() => data.value.catalog.find(item => item.id === slot.value));
const stores = computed(() => selected.value?.platforms.filter(key => !selected.value!.reported.includes(key)) ?? []);
const platform = ref('');
watch(stores, choices => { platform.value = choices[0] ?? ''; }, { immediate: true });
const amount = ref('100');
const gross = computed(() => euroCents(amount.value));
const preview = computed(() => royaltySplit(gross.value ?? 0, data.value.terms.commissionBps));
const currency = computed(() => new Intl.NumberFormat(locale.value, { style: 'currency', currency: 'EUR' }));
const money = (cents: number) => currency.value.format(cents / 100);
const month = (date: string) => new Date(date).toLocaleDateString(locale.value, { month: 'long', year: 'numeric', timeZone: 'UTC' });
const balance = computed(() => data.value.balance);
const dialog = ref<HTMLDialogElement>();
const payout = ref(false);
const busy = ref(false);
const error = ref('');
const success = ref('');
const heading = computed(() => tr('Music royalties', 'Venituri muzicale', 'Regalías musicales', 'Redevances musicales'));
const labels = computed(() => ({
  report: tr('Record demo report', 'Înregistrează raportul demo', 'Registrar informe demo', 'Enregistrer le relevé démo'),
  payout: tr('Simulate payout', 'Simulează retragerea', 'Simular retiro', 'Simuler le retrait'),
  gross: tr('Store receipts', 'Venit raportat', 'Ingresos declarados', 'Revenus déclarés'),
  artist: tr('Artist net', 'Net artist', 'Neto artista', 'Net artiste'),
  store: tr('Platform', 'Platformă', 'Plataforma', 'Plateforme'),
  release: tr('Release', 'Lansare', 'Lanzamiento', 'Sortie'),
  paid: tr('Paid', 'Retras', 'Retirado', 'Retiré'),
  available: tr('Available', 'Disponibil', 'Disponible', 'Disponible'),
}));
function review(isPayout: boolean) {
  payout.value = isPayout;
  error.value = success.value = '';
  dialog.value?.showModal();
}
async function confirm() {
  if (busy.value) return;
  busy.value = true;
  error.value = '';
  const action = payout.value ? 'payouts' : 'reports';
  const payload = payout.value
    ? { expectedCents: balance.value.available, revision: balance.value.revision }
    : { grossCents: gross.value, slot: slot.value, platform: platform.value, month: data.value.terms.month, plan: data.value.terms.plan };
  try {
    data.value = await request<Statement>('/api/workspace/royalties/' + action, 'POST', { ...payload, confirm: true });
    dialog.value?.close();
    success.value = payout.value
      ? tr('Demo payout recorded.', 'Retragere simulată înregistrată.', 'Retiro simulado registrado.', 'Retrait simulé enregistré.')
      : tr('Demo report recorded.', 'Raport demo înregistrat.', 'Informe demo registrado.', 'Relevé démo enregistré.');
  } catch (cause) {
    error.value = cause instanceof Error ? cause.message : tr('Reload the page.', 'Reîncarcă pagina.', 'Recarga la página.', 'Rechargez la page.');
  } finally {
    busy.value = false;
  }
}
</script>

<template>
  <Head :title="heading" />
  <main class="royalties">
    <header>
      <div>
        <h1>{{ heading }}</h1>
        <p>{{ tr('Simulated statements and payouts · EUR', 'Rapoarte și retrageri simulate · EUR', 'Informes y retiros simulados · EUR', 'Relevés et retraits simulés · EUR') }}</p>
      </div>
      <a v-if="data.lines.length" href="/api/workspace/royalties/export"><Download :size="17" />{{ tr('Full CSV', 'Extras CSV complet', 'CSV completo', 'CSV complet') }}</a>
    </header>
    <dl class="totals">
      <div><dt>{{ labels.gross }}</dt><dd>{{ money(balance.gross) }}</dd></div>
      <div><dt>{{ tr('Sleeve commission', 'Comision Sleeve', 'Comisión Sleeve', 'Commission Sleeve') }}</dt><dd>{{ money(balance.fees) }}</dd></div>
      <div><dt>{{ labels.artist }}</dt><dd>{{ money(balance.gross - balance.fees) }}</dd></div>
      <div><dt>{{ labels.paid }}</dt><dd>{{ money(balance.gross - balance.fees - balance.available) }}</dd></div>
      <div><dt>{{ labels.available }}</dt><dd class="net">{{ money(balance.available) }}</dd></div>
    </dl>
    <p v-if="success" role="status" class="net">{{ success }}</p>
    <div class="columns">
      <section>
        <h2>{{ tr('Monthly report', 'Raport lunar', 'Informe mensual', 'Relevé mensuel') }} · {{ month(data.terms.month) }} UTC</h2>
        <form @submit.prevent="review(false)">
          <div v-if="selected" class="sources">
            <label>{{ labels.release }}
              <select v-model="slot"><option v-for="item in data.catalog" :key="item.id" :value="item.id">{{ item.title }} · #{{ item.id }}</option></select>
            </label>
            <label v-if="stores.length">{{ labels.store }}
              <select v-model="platform"><option v-for="key in stores" :key="key" :value="key">{{ data.platforms[key] }}</option></select>
            </label>
            <p v-else>{{ tr('All platforms reported this month.', 'Toate platformele au raport luna aceasta.', 'Todas las plataformas registradas.', 'Toutes les plateformes ont un relevé.') }}</p>
          </div>
          <div v-else>
            <p>{{ tr('No live releases yet. Estimate only.', 'Nicio lansare live. Doar estimare.', 'Sin lanzamientos activos. Solo estimación.', 'Aucune sortie en ligne. Estimation uniquement.') }}</p>
            <a href="/workspace/distribution">{{ tr('Distribution', 'Distribuție', 'Distribución', 'Distribution') }} <ArrowUpRight :size="15" /></a>
          </div>
          <label>{{ tr('After platform deductions (EUR)', 'După deducerile platformei (EUR)', 'Tras deducciones de la plataforma (EUR)', 'Après déductions de la plateforme (EUR)') }}
            <input v-model="amount" inputmode="decimal" maxlength="10" :aria-invalid="!gross" required />
          </label>
          <p v-if="!gross" role="alert">{{ tr('Enter 0.01 to 1,000,000 EUR, up to two decimals.', 'Introdu între 0,01 și 1.000.000 EUR, cu maximum două zecimale.', 'De 0,01 a 1.000.000 EUR, dos decimales.', 'De 0,01 à 1 000 000 EUR, deux décimales.') }}</p>
          <div class="split" aria-live="polite">
            <span>Sleeve · {{ data.terms.commissionBps / 100 }}% <b>{{ money(preview.fee) }}</b></span>
            <span class="net">{{ labels.artist }} · {{ 100 - data.terms.commissionBps / 100 }}% <b>{{ money(preview.artist) }}</b></span>
          </div>
          <button v-if="selected" type="submit" :disabled="!platform || !gross || busy"><FilePlus2 :size="17" />{{ labels.report }}</button>
        </form>
      </section>
      <section>
        <h2>{{ tr('Distribution & payouts', 'Distribuție și retrageri', 'Distribución y retiros', 'Distribution et retraits') }}</h2>
        <DistributionTerms :terms="data.terms" in-statement />
        <p>{{ tr('Minimum payout', 'Retragere minimă', 'Retiro mínimo', 'Seuil de retrait') }} · {{ money(data.minimum) }}</p>
        <button type="button" :disabled="balance.available < data.minimum || busy" @click="review(true)">
          <Banknote :size="18" /> {{ labels.payout }} · {{ money(balance.available) }}
        </button>
      </section>
    </div>
    <section v-if="data.lines.length" class="history">
      <h2>{{ tr('Latest reports', 'Rapoarte recente', 'Últimos informes', 'Derniers relevés') }}</h2>
      <div class="scroll">
        <table>
          <thead><tr><th>{{ labels.release }}</th><th>{{ labels.store }}</th><th>Plan</th><th>{{ labels.gross }}</th><th>Sleeve</th><th>{{ labels.artist }}</th><th>Status</th></tr></thead>
          <tbody>
            <tr v-for="line in data.lines" :key="line.id">
              <td>{{ line.title }}<small>{{ month(line.month) }}</small></td>
              <td>{{ data.platforms[line.platform] }}</td>
              <td>{{ line.plan }} · {{ line.commission_bps / 100 }}%</td>
              <td>{{ money(line.gross_cents) }}</td><td>{{ money(line.fee_cents) }}</td>
              <td class="net">{{ money(line.gross_cents - line.fee_cents) }}</td>
              <td>{{ line.payout_id ? labels.paid + ' #' + line.payout_id : labels.available }}</td>
            </tr>
          </tbody>
        </table>
      </div>
    </section>
    <section v-if="data.payouts.length" class="history">
      <h2>{{ tr('Recent simulated payouts', 'Retrageri simulate recente', 'Retiros simulados recientes', 'Derniers retraits simulés') }}</h2>
      <div v-for="item in data.payouts" :key="item.id" class="payout">
        <span>#{{ item.id }} · {{ item.created_at }} UTC</span><b>{{ money(item.amount_cents) }}</b>
      </div>
    </section>
    <dialog ref="dialog" aria-labelledby="review-title" @cancel="busy && $event.preventDefault()">
      <header>
        <h2 id="review-title">{{ payout ? labels.payout : labels.report }}</h2>
        <button type="button" class="close" :aria-label="tr('Close', 'Închide', 'Cerrar', 'Fermer')" :disabled="busy" @click="dialog?.close()"><X :size="18" /></button>
      </header>
      <p v-if="payout">{{ labels.available }} · {{ money(balance.available) }}</p>
      <template v-else>
        <p>{{ selected?.title }} · {{ data.platforms[platform] }} · {{ month(data.terms.month) }}</p>
        <p>{{ labels.gross }} · {{ money(gross ?? 0) }}<br />Sleeve · {{ money(preview.fee) }}<br />{{ labels.artist }} · {{ money(preview.artist) }}</p>
        <p>{{ tr('One final report per release, platform and month.', 'Un singur raport definitiv pe lansare, platformă și lună.', 'Un informe definitivo por lanzamiento, plataforma y mes.', 'Un relevé définitif par sortie, plateforme et mois.') }}</p>
      </template>
      <p>{{ tr('Simulation only. No money is transferred.', 'Doar simulare. Nu se transferă bani.', 'Simulación sin transferencia.', 'Simulation sans transfert.') }}</p>
      <p v-if="error" role="alert">{{ error }}</p>
      <button type="button" :disabled="busy" @click="confirm"><Check :size="17" />{{ tr('Confirm simulation', 'Confirmă simularea', 'Confirmar simulación', 'Confirmer la simulation') }}</button>
    </dialog>
  </main>
</template>

<style scoped>
.royalties { max-width:1216px; padding:34px 28px 60px; margin:auto; font-size:14px; font-variant-numeric:tabular-nums; color:var(--foreground) }
h1,h2 { font-size:30px; font-weight:850; letter-spacing:0; line-height:1.25 }
h2 { font-size:19px; margin-bottom:16px }
header,.payout,.split span { display:flex; align-items:center; justify-content:space-between; gap:12px; flex-wrap:wrap }
p,dt,small,th { color:var(--muted-foreground); font-size:13px }
p { margin:9px 0; line-height:1.6; overflow-wrap:anywhere }
a,button { display:inline-flex; align-items:center; justify-content:center; gap:8px; color:var(--deep-blue); font-weight:750; font-size:13px; cursor:pointer }
button { min-height:44px; border-radius:6px; padding:10px 16px; background:var(--primary); color:var(--primary-foreground) }
button:disabled { cursor:default; opacity:.55 }
.totals { display:grid; grid-template-columns:repeat(5,minmax(0,1fr)); gap:20px; border-block:1px solid var(--border); padding:24px 0; margin:24px 0 }
dd { font-size:22px; font-weight:800; margin-top:4px; overflow-wrap:anywhere }
.net { color:var(--success); font-weight:800 }
.columns { display:grid; grid-template-columns:1.4fr 1fr; gap:6%; margin-block:30px }
.columns>section { min-width:0 }
.columns>section+section { padding-left:12%; border-left:1px solid var(--border) }
.columns section>p { margin:20px 0 12px }
form,label,.split { display:grid; gap:12px }
label { gap:7px; font-size:13px; font-weight:750; min-width:0 }
.sources { display:grid; grid-template-columns:1fr 1fr; gap:12px; align-items:end }
select,input { width:100%; min-width:0; border:1px solid var(--input); font-size:15px; background:var(--card); color:var(--foreground); border-radius:6px; padding:10px }
.split { gap:6px; padding:8px 0 }
.history { margin-top:28px; border-top:1px solid var(--border); padding-top:20px }
.scroll { overflow-x:auto }
table { width:100%; font-size:13px; text-align:left }
td,th,.payout { padding:12px 12px 12px 0; border-bottom:1px solid var(--border); white-space:nowrap }
td:first-child { min-width:140px; max-width:260px; white-space:normal; overflow-wrap:anywhere; font-weight:750 }
small { display:block; font-weight:500 }
dialog { margin:auto; padding:20px; width:min(92vw,440px); border-radius:8px; background:var(--card); color:var(--foreground) }
dialog::backdrop { background:#060d20a6 }
dialog h2 { margin:0 }
dialog>button { width:100%; margin-top:8px }
.close { padding:10px; color:var(--foreground); background:transparent }
[role=alert] { color:var(--destructive) }
@media(max-width:900px) {
  .totals { grid-template-columns:repeat(3,minmax(0,1fr)) }
  .columns { grid-template-columns:minmax(0,1fr); gap:28px }
  .columns>section+section { padding-left:0; border:0 }
}
@media(max-width:560px) {
  .royalties { padding:24px 16px }
  h1 { font-size:25px }
  .totals { grid-template-columns:repeat(2,minmax(0,1fr)); padding:16px 0; margin:16px 0; gap:12px }
  .totals div:last-child { grid-column:1/-1 }
  dd { font-size:18px }
  .sources { grid-template-columns:minmax(0,1fr) }
}
</style>
