<script setup lang="ts">
import { ArrowUpRight } from '@lucide/vue';
import { locale, tr } from '@/lib/i18n';
import type { DistributionTerms } from '@/lib/distribution';

defineProps<{ terms: DistributionTerms; inStatement?: boolean }>();
</script>

<template>
  <div class="terms">
    <b>{{ terms.plan }} · {{ terms.used }} / {{ terms.limit }} {{ tr('releases this month', 'lansări luna aceasta', 'lanzamientos este mes', 'sorties ce mois-ci') }}</b>
    <span>{{ tr('Sleeve commission', 'Comision Sleeve', 'Comisión Sleeve', 'Commission Sleeve') }} {{ terms.commissionBps / 100 }}% · {{ tr('Artist', 'Artist', 'Artista', 'Artiste') }} {{ 100 - terms.commissionBps / 100 }}%</span>
    <span v-if="terms.slot">{{ tr('Already counted', 'Lansare deja contorizată', 'Ya contabilizado', 'Déjà comptabilisé') }}</span>
    <strong v-else-if="!terms.allowed" role="status">
      {{ tr('Limit reached. Reset', 'Limită atinsă. Resetare', 'Límite alcanzado. Reinicio', 'Limite atteinte. Renouvellement') }}
      {{ new Date(terms.resets).toLocaleDateString(locale, { dateStyle: 'medium', timeZone: 'UTC' }) }} UTC
    </strong>
    <div>
      <a href="/workspace/subscription">{{ tr('Plans', 'Planuri', 'Planes', 'Offres') }} <ArrowUpRight :size="14" /></a>
      <a v-if="inStatement" href="/workspace/distribution">{{ tr('Distribution', 'Distribuție', 'Distribución', 'Distribution') }} <ArrowUpRight :size="14" /></a>
      <a v-else href="/workspace/royalties">{{ tr('Royalties', 'Venituri muzicale', 'Regalías', 'Redevances') }} <ArrowUpRight :size="14" /></a>
    </div>
  </div>
</template>

<style scoped>
.terms { display:grid; gap:6px; padding-block:14px; border-block:1px solid var(--border); font-size:13px; color:var(--foreground); line-height:1.5 }
.terms div,.terms a { display:flex; gap:14px; align-items:center; flex-wrap:wrap }
.terms a { color:var(--deep-blue); gap:3px; font-weight:750 }
.terms strong { color:var(--warning) }
</style>
