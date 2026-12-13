<script setup lang="ts">
import { computed, ref } from 'vue';
import { ArrowRight, FileText, Film, Image, Minus, Plus, RotateCcw, Sparkles } from '@lucide/vue';
import { tr } from '@/lib/i18n';
import { emptyMix, previewUsage, type Catalog, type Mix, type Plan, type Subscription } from '@/lib/subscriptions';

const props = defineProps<{ account: Subscription; catalog: Catalog }>();
defineEmits<{ choose: [plan: Plan] }>();
const mix = ref(emptyMix());
const blocked = ref<keyof Mix>();
const tools = computed(() => ({
  simple: { icon: FileText, name: tr('Brief or transcript', 'Text sau transcriere', 'Texto o transcripción', 'Brief ou transcription') },
  design: { icon: Image, name: tr('AI cover', 'Copertă AI', 'Portada IA', 'Pochette IA') },
  ideas: { icon: Sparkles, name: tr('Jackpot · 3 ideas', 'Jackpot · 3 idei', 'Jackpot · 3 ideas', 'Jackpot · 3 idées') },
  insert: { icon: Film, name: tr('Video insert · 3 s', 'Insert video · 3 s', 'Clip de vídeo · 3 s', 'Insert vidéo · 3 s') },
}));
const current = computed(() => previewUsage(props.catalog, props.account, mix.value));
const pending = computed(() => {
  const key = blocked.value;
  if (!key) return current.value;
  return previewUsage(props.catalog, props.account, { ...mix.value, [key]: mix.value[key] + 1 });
});
const low = computed(() => current.value.remaining <= props.account.limit / 5);
function step(key: keyof Mix, delta: 1 | -1) {
  if (delta > 0 && props.catalog.costs[key] > current.value.remaining) {
    blocked.value = key;
    return;
  }
  mix.value[key] = Math.max(0, mix.value[key] + delta);
  blocked.value = undefined;
}
function reset() {
  mix.value = emptyMix();
  blocked.value = undefined;
}
</script>

<template>
  <section class="simulator">
    <div class="usage-controls">
      <h2>{{ tr('Simulate AI usage', 'Simulează consumul AI', 'Simular el consumo de IA', 'Simuler la consommation IA') }}</h2>
      <p>{{ tr('Preview only. Your credits stay untouched.', 'Simulare locală. Soldul contului rămâne intact.', 'Simulación local. Tu saldo no cambia.', 'Simulation locale. Votre solde reste intact.') }}</p>
      <div v-for="(tool, key) in tools" :key="key" class="operation">
        <component :is="tool.icon" :size="19" />
        <div><b>{{ tool.name }}</b>
          <p>{{ catalog.costs[key] }} {{ catalog.costs[key] === 1 ? tr('credit', 'credit', 'crédito', 'crédit') : tr('credits', 'credite', 'créditos', 'crédits') }}</p>
        </div>
        <div class="stepper">
          <button type="button" :disabled="!mix[key]" :aria-label="tr('Remove', 'Elimină', 'Quitar', 'Retirer') + ' · ' + tool.name" @click="step(key, -1)"><Minus :size="16" /></button>
          <b>{{ mix[key] }}</b>
          <button type="button" :aria-label="tr('Add', 'Adaugă', 'Añadir', 'Ajouter') + ' · ' + tool.name" @click="step(key, 1)"><Plus :size="16" /></button>
        </div>
      </div>
    </div>
    <div class="preview">
      <div class="line">
        <h2>{{ tr('Projected balance', 'Sold estimat', 'Saldo previsto', 'Solde estimé') }}</h2>
        <button type="button" class="reset" :disabled="!current.added && !blocked" @click="reset">
          <RotateCcw :size="15" /> {{ tr('Reset', 'Resetează', 'Restablecer', 'Réinitialiser') }}
        </button>
      </div>
      <div aria-live="polite">
        <strong :class="{ low }">{{ current.remaining }} <span>/ {{ account.limit }}</span></strong>
        <div class="bar" aria-hidden="true">
          <i :style="{ width: Math.min(100, account.used / account.limit * 100) + '%' }" />
          <i :style="{ width: Math.min(account.remaining, current.added) / account.limit * 100 + '%' }" />
        </div>
        <div class="line"><span class="recorded">{{ tr('Already used', 'Consum înregistrat', 'Consumo registrado', 'Déjà consommés') }}</span><b>{{ account.used }}</b></div>
        <div class="line"><span class="simulated">{{ tr('Simulated usage', 'Consum simulat', 'Consumo simulado', 'Consommation simulée') }}</span><b>{{ current.added }}</b></div>
        <div v-if="pending.shortfall" class="warning">
          <b v-if="blocked">{{ tools[blocked].name }} · {{ tr('Limit reached', 'Limită atinsă', 'Límite alcanzado', 'Limite atteinte') }}</b>
          <p>{{ tr('Credit shortfall', 'Deficit de credite', 'Créditos faltantes', 'Crédits manquants') }} · {{ pending.shortfall }}</p>
          <button v-if="pending.plan" type="button" class="upgrade" @click="$emit('choose', pending.plan)">
            {{ tr('Switch to', 'Treci la', 'Cambiar a', 'Passer à') }} {{ pending.plan.name }} · €{{ pending.plan.price / 100 }} <ArrowRight :size="16" />
          </button>
          <p v-else>{{ tr('Above the Label limit', 'Limita Label este depășită', 'Supera el límite de Label', 'Plafond Label dépassé') }}</p>
        </div>
        <button v-else-if="blocked" type="button" class="upgrade" @click="step(blocked, 1)"><Plus :size="16" /> {{ tools[blocked].name }}</button>
        <p v-else-if="low" class="warning">{{ current.remaining ? tr('20% or less remaining', 'Mai ai cel mult 20% din credite', 'Queda un 20% o menos', 'Il reste 20 % ou moins') : tr('Monthly limit reached', 'Ai atins limita lunară', 'Límite mensual alcanzado', 'Plafond mensuel atteint') }}</p>
      </div>
    </div>
  </section>
</template>

<style scoped>
.simulator { display:grid; grid-template-columns:1.3fr 1fr; gap:6%; padding-block:24px; font-size:14px }
h2 { font-size:19px; line-height:1.3; font-weight:800; letter-spacing:0 }
p { color:var(--muted-foreground); font-size:13px; margin-top:4px }
.usage-controls>p { margin-bottom:16px }
.operation { display:grid; grid-template-columns:20px minmax(0,1fr) auto; align-items:center; gap:14px; border-top:1px solid var(--border); padding:13px 0 }
.operation>svg { color:var(--deep-blue) }
.stepper,.line,button { display:flex; align-items:center; gap:8px }
.stepper { gap:0 }
.stepper b { width:46px; text-align:center }
button { justify-content:center; min-height:40px; min-width:40px; border-radius:6px; font-weight:750; cursor:pointer }
button:disabled { opacity:.5; cursor:default }
.stepper button { background:var(--card); border:1px solid var(--input) }
.stepper button:hover:enabled,.reset:hover:enabled { background:var(--accent); color:var(--accent-foreground) }
.reset { font-size:13px; padding:0 6px; color:var(--deep-blue) }
.line { justify-content:space-between; flex-wrap:wrap; margin-bottom:10px }
.preview { border-left:1px solid var(--border); padding-left:9%; min-width:0 }
.preview strong { font-size:36px; font-weight:800 }
.preview strong span { font-size:18px; color:var(--muted-foreground) }
.bar { display:flex; overflow:hidden; margin:10px 0 20px; height:12px; border-radius:4px; background:var(--border) }
.bar i { flex-shrink:0 }
.recorded::before,.simulated::before { content:''; display:inline-block; width:10px; height:10px; border-radius:2px; margin-right:8px }
.bar i:first-child,.recorded::before { background:var(--chart-1) }
.bar i:last-child,.simulated::before { background:var(--chart-5) }
.warning { padding:12px; border-radius:6px; background:var(--warning-bg); margin-top:18px }
.warning,.warning p,.low { color:var(--warning) }
.upgrade { background:var(--primary); color:var(--primary-foreground); width:100%; padding:10px; margin-top:10px }
@media(max-width:800px) {
  .simulator { grid-template-columns:minmax(0,1fr); gap:16px; padding-top:16px }
  .preview { grid-row:1; border-left:0; padding:0 }
  .preview .line { margin-bottom:4px }
  .preview strong { font-size:28px }
  .bar { margin:6px 0 10px }
  .warning { margin-top:10px }
  .operation { gap:8px; padding:10px 0 }
}
@media(max-width:380px) {
  .operation { grid-template-columns:minmax(0,1fr) auto }
  .operation>svg { display:none }
}
</style>
