<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { ArrowRight, Check, Disc3, Film, Image, SlidersHorizontal, Sparkles } from '@lucide/vue';
import { locale, tr } from '@/lib/i18n';
import { euroCents, royaltySplit } from '@/lib/royalties';
import { estimate, example, type Catalog, type Mix, type Plan } from '@/lib/subscriptions';
import mira from '@/assets/mira.webp';
import coast from '@/assets/coast.webp';
import actions from '@/assets/actions.webp';
import concert from '@/assets/concert.webp';

const props = withDefaults(defineProps<{ catalog: Catalog; current?: string; showPlans?: boolean }>(), { showPlans: true });
defineEmits<{ choose: [plan: Plan] }>();
const art = [coast, mira, actions, concert];
const initial = props.catalog.plans.find(plan => plan.name === props.current) ?? props.catalog.plans[1];
const mix = ref({ ...initial.sample });
const customized = ref(false);
watch(() => props.current, name => {
  const next = props.catalog.plans.find(plan => plan.name === name);
  if (next && !customized.value) mix.value = { ...next.sample };
});
const revenue = ref('500');
const cents = computed(() => euroCents(revenue.value, true));
const currency = computed(() => new Intl.NumberFormat(locale.value, { style: 'currency', currency: 'EUR' }));
const money = (value: number) => currency.value.format(value / 100);
const examples = computed(() => props.catalog.plans.map(plan => example(plan, props.catalog.costs)));
const result = computed(() => estimate(props.catalog, mix.value));
const sample = computed(() => props.catalog.plans.find(plan =>
  (Object.keys(plan.sample) as (keyof Mix)[]).every(key => mix.value[key] === plan.sample[key])));
const labels = computed(() => ({
  simple: tr('Drafts, briefs, transcripts or AI plans', 'Schițe, texte, transcrieri sau planuri AI', 'Bocetos, textos, transcripciones o planes IA', 'Esquisses, textes, transcriptions ou plans IA'),
  design: tr('Full AI covers', 'Coperți AI complete', 'Portadas IA completas', 'Pochettes IA complètes'),
  ideas: tr('Jackpot idea sets', 'Seturi de idei Jackpot', 'Grupos de ideas Jackpot', 'Séries d’idées Jackpot'),
  insert: tr('Video inserts · 3 s', 'Inserții video · 3 s', 'Clips de vídeo · 3 s', 'Inserts vidéo · 3 s'),
}));
const credits = computed(() => tr('AI credits', 'credite AI', 'créditos IA', 'crédits IA'));
function preset(event: Event) {
  const name = (event.target as HTMLSelectElement).value;
  const plan = props.catalog.plans.find(item => item.name === name);
  if (plan) {
    customized.value = true;
    mix.value = { ...plan.sample };
  }
}
function setCount(key: keyof Mix, event: Event) {
  customized.value = true;
  const field = event.target as HTMLInputElement;
  mix.value[key] = Math.min(9999, Math.max(0, Math.floor(field.valueAsNumber || 0)));
  if (field.value) field.value = String(mix.value[key]);
}
</script>

<template>
  <main class="pricing">
    <div class="wrap">
      <header>
        <div>
          <h1>{{ current ? tr('My subscription', 'Abonamentul meu', 'Mi suscripción', 'Mon abonnement') : tr('Sleeve plans', 'Abonamente Sleeve', 'Planes Sleeve', 'Offres Sleeve') }}</h1>
          <p>{{ tr('Simulated prices and payments · EUR excluding VAT', 'Prețuri și plăți simulate · EUR fără TVA', 'Precios y pagos simulados · EUR sin IVA', 'Tarifs et paiements simulés · EUR hors TVA') }}</p>
        </div>
        <a v-if="!current" class="cta" href="/workspace/subscription">
          {{ tr('Choose a plan', 'Alege un plan', 'Elegir un plan', 'Choisir une offre') }} <ArrowRight :size="16" />
        </a>
      </header>
      <slot />
      <section v-show="showPlans" class="plans">
        <article v-for="(plan, index) in catalog.plans" :key="plan.name" :class="{ active: current === plan.name }">
          <img :src="art[index]" alt="" />
          <div class="info">
            <div class="line">
              <h2>{{ plan.name }}</h2>
              <span><b>€{{ plan.price / 100 }}</b> / {{ tr('mo', 'lună', 'mes', 'mois') }}</span>
            </div>
            <strong><Disc3 :size="18" /> {{ plan.credits }} {{ credits }}</strong>
            <div class="distribution-rate">
              <span>{{ tr('Monthly releases', 'Lansări pe lună', 'Lanzamientos al mes', 'Sorties par mois') }} <b>{{ plan.releases }}</b></span>
              <span>{{ tr('Sleeve commission', 'Comision Sleeve', 'Comisión Sleeve', 'Commission Sleeve') }} <b>{{ plan.commissionBps / 100 }}%</b></span>
              <span>{{ tr('Artist share', 'Cota artistului', 'Parte del artista', 'Part artiste') }} <b>{{ 100 - plan.commissionBps / 100 }}%</b></span>
            </div>
            <p>{{ tr('One possible mix', 'O combinație posibilă', 'Una combinación posible', 'Exemple de répartition') }}</p>
            <div class="example">
              <span><Image :size="15" /> {{ labels.design }} × {{ examples[index].covers }}</span>
              <span><component :is="plan.sample.insert ? Film : Sparkles" :size="15" /> {{ labels[examples[index].extra] }} × {{ examples[index].count }}</span>
              <span>+ {{ examples[index].left }} {{ tr('credits for other tools', 'credite pentru alte unelte', 'créditos para otras herramientas', 'crédits pour le reste') }}</span>
            </div>
            <button v-if="current" class="cta" :disabled="plan.name === current" @click="$emit('choose', plan)">
              <template v-if="current === plan.name"><Check :size="16" /> {{ tr('Current plan', 'Plan activ', 'Plan actual', 'Offre actuelle') }}</template>
              <template v-else>{{ plan.price ? tr('Select', 'Alege', 'Elegir', 'Choisir') + ' ' + plan.name : tr('Return to Free', 'Revino la Free', 'Volver a Free', 'Revenir à Free') }} <ArrowRight :size="16" /></template>
            </button>
          </div>
        </article>
      </section>
      <section v-show="showPlans" class="calculator revenue">
        <div class="line">
          <h2>{{ tr('Artist earnings', 'Venitul artistului', 'Ingresos del artista', 'Revenus de l’artiste') }}</h2>
          <label class="preset">{{ tr('Monthly store receipts (EUR)', 'Venit lunar de la platforme (EUR)', 'Ingresos mensuales de plataformas (EUR)', 'Recettes mensuelles des plateformes (EUR)') }}
            <input v-model="revenue" inputmode="decimal" maxlength="10" :aria-invalid="cents === null" />
          </label>
        </div>
        <p v-if="cents === null" role="alert">{{ tr('Use 0 to 1,000,000 EUR and up to two decimals.', 'Introdu între 0 și 1.000.000 EUR, cu maximum două zecimale.', 'De 0 a 1.000.000 EUR con dos decimales.', 'De 0 à 1 000 000 EUR avec deux décimales.') }}</p>
        <template v-else>
          <p>{{ tr('Monthly estimate after commission and subscription, before taxes.', 'Estimare lunară după comision și abonament, înainte de impozite.', 'Estimación mensual tras comisión y suscripción, antes de impuestos.', 'Estimation mensuelle après commission et abonnement, avant impôts.') }}</p>
          <div class="results" aria-live="polite">
            <div v-for="plan in catalog.plans" :key="plan.name">
              <span>{{ plan.name }}</span>
              <b>{{ money(royaltySplit(cents, plan.commissionBps).artist - plan.price) }}</b>
            </div>
          </div>
        </template>
      </section>
      <section v-show="showPlans" class="calculator">
        <div class="line">
          <h2><SlidersHorizontal :size="19" /> {{ tr('Monthly AI usage', 'Consum AI lunar', 'Consumo mensual de IA', 'Utilisation IA mensuelle') }}</h2>
          <label class="preset">{{ tr('Estimated average', 'Medie estimată', 'Media estimada', 'Moyenne estimée') }}
            <select :value="sample?.name || ''" @change="preset">
              <option disabled value="">{{ tr('Custom', 'Personalizat', 'Personalizado', 'Personnalisé') }}</option>
              <option v-for="plan in catalog.plans" :key="plan.name" :value="plan.name">{{ plan.name }}</option>
            </select>
          </label>
        </div>
        <div class="quantities">
          <label v-for="(label, key) in labels" :key="key">
            {{ label }}
            <span>
              <input type="number" inputmode="numeric" min="0" max="9999" :value="mix[key]" @input="setCount(key, $event)" @blur="($event.target as HTMLInputElement).value = String(mix[key])" />
              × {{ catalog.costs[key] }} = <b>{{ catalog.costs[key] * mix[key] }}</b>
            </span>
          </label>
        </div>
        <div class="line recommendation" aria-live="polite">
          <strong>{{ result.credits }} {{ credits }}</strong>
          <span v-if="result.plan">{{ tr('Lowest price for this AI usage', 'Cel mai ieftin plan pentru acest consum AI', 'Precio mínimo para este consumo de IA', 'Tarif minimum pour cet usage IA') }} · <b>{{ result.plan.name }} · €{{ result.plan.price / 100 }}</b></span>
          <span v-else>{{ tr('Above the Label limit', 'Depășești limita Label', 'Supera el límite de Label', 'Au-delà du plafond Label') }}</span>
        </div>
        <p>{{ tr('Credits reset on the 1st at 00:00 UTC. No rollover or overage fees. Local editing and exports are credit-free.', 'Creditele se resetează pe 1 la 00:00 UTC. Fără report sau costuri suplimentare. Editarea locală și exporturile nu consumă credite.', 'Los créditos se reinician el día 1 a las 00:00 UTC. Sin acumulación ni recargos. La edición local y las exportaciones no consumen créditos.', 'Les crédits sont renouvelés le 1er à 00:00 UTC. Aucun report ni supplément. Les modifications locales et les exports sont gratuits.') }}</p>
      </section>
    </div>
  </main>
</template>

<style scoped>
.pricing { background:var(--background); color:var(--foreground); letter-spacing:0; font-size:14px; font-variant-numeric:tabular-nums }
.wrap { max-width:1240px; margin:auto; padding:36px 28px 48px }
header,.line,.preset { display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:10px }
h1,h2 { letter-spacing:0 }
h1 { font-size:32px; font-weight:850; line-height:1.25 }
h2,strong,.cta,.example span,.quantities span { display:flex; align-items:center; gap:8px }
h2 { font-weight:800; font-size:20px }
strong { font-weight:800; font-size:16px }
p,.example,.info .line span,.preset { font-size:13px; color:var(--muted-foreground) }
p { margin-top:6px; line-height:1.55 }
.plans,.quantities { display:grid; grid-template-columns:repeat(4,minmax(0,1fr)); gap:16px }
.plans { margin:24px 0 32px }
article { border-radius:8px; overflow:hidden; background:var(--card); border:1px solid var(--border); display:flex; flex-direction:column }
article.active { border-color:var(--deep-blue); box-shadow:0 0 0 1px var(--deep-blue) }
img { width:100%; height:90px; object-fit:cover }
article:nth-child(2) img { object-position:50% 32% }
.info { padding:18px; display:flex; flex-direction:column; flex:1 }
.info .line b { font-size:21px; color:var(--foreground); font-weight:800 }
.info strong { margin:12px 0; color:var(--deep-blue) }
.distribution-rate { display:grid; gap:6px; padding-block:12px; margin-bottom:6px; font-size:13px; border-block:1px solid var(--border) }
.distribution-rate span { display:flex; justify-content:space-between; gap:8px }
.distribution-rate span:last-child { color:var(--success); font-weight:750 }
.example { display:grid; gap:6px; padding:8px 0 0; margin-bottom:auto; color:var(--foreground) }
.example span:last-child { color:var(--muted-foreground) }
.cta { justify-content:center; padding:11px 16px; min-height:44px; font-size:13px; font-weight:800; background:var(--primary); color:var(--primary-foreground); border-radius:6px; cursor:pointer; text-decoration:none }
.info .cta { width:100%; margin-top:20px }
.cta:disabled { background:var(--success-bg); color:var(--success); cursor:default }
.cta:not(:disabled):hover { background:var(--deep-blue) }
.calculator { border-top:1px solid var(--border); padding-top:22px }
.revenue { padding-bottom:24px }
.revenue input { width:125px }
.results { display:grid; grid-template-columns:repeat(4,minmax(0,1fr)); gap:16px; margin-top:14px }
.results span { display:block; font-size:13px; color:var(--muted-foreground) }
.results b { font-size:18px; overflow-wrap:anywhere }
.revenue [role=alert] { color:var(--destructive) }
@media(max-width:800px) { .results { grid-template-columns:repeat(2,minmax(0,1fr)) } .revenue .preset { justify-content:flex-start } }
.quantities { margin:18px 0; font-size:13px; font-weight:700 }
.quantities label { display:flex; flex-direction:column; justify-content:space-between; gap:8px }
.quantities span { color:var(--muted-foreground); font-weight:500; white-space:nowrap }
.quantities b { color:var(--foreground) }
input,select { border:1px solid var(--input); border-radius:6px; padding:8px 10px; min-height:42px; background:var(--card); font-size:15px; font-weight:700; color:var(--foreground) }
input { width:96px }
.recommendation { padding:14px 16px; margin-bottom:12px; background:var(--secondary); color:var(--secondary-foreground); border-radius:6px }
@media(max-width:1030px) { .plans,.quantities { grid-template-columns:repeat(2,minmax(0,1fr)) } }
@media(max-width:580px) {
  .wrap { padding:24px 16px 32px }
  header { gap:16px }
  h1 { font-size:26px }
  .plans,.quantities { grid-template-columns:1fr }
  .quantities label { flex-direction:row; align-items:center }
  .quantities span { flex:0 0 auto; gap:5px }
  input { width:77px }
  img { height:74px }
  .info { padding:14px }
  .info strong { margin:6px 0 }
}
@media(max-width:375px) {
  .quantities label { flex-direction:column; align-items:flex-start; gap:4px }
}
</style>
