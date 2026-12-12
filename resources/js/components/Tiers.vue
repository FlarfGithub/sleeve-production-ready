<script setup lang="ts">
import { tr } from "@/lib/i18n";
import { Ticket } from "@lucide/vue";
import { Button } from "@/components/ui/button";
import { Empty, EmptyTitle } from "@/components/ui/empty";
import { tierName, euro } from "@/lib/demoCopy";
import type { State } from "@/data";
defineProps<{ data: State; busy: boolean }>();
defineEmits<{ checkout: [number] }>();
</script>
<template>
  <div class="panel">
    <h2 class="mb-2"><Ticket />{{ tr('Tickets', 'Bilete', 'Entradas', 'Billets') }}</h2>
    <Empty v-if="!data.tiers.length"
      ><EmptyTitle>{{ tr('No tickets available', 'Nu sunt bilete disponibile', 'No hay entradas disponibles', 'Aucun billet disponible') }}</EmptyTitle></Empty
    >
    <div class="row" v-for="tier of data.tiers" :key="tier.id">
      <div>
        <b>{{ tierName(tier.name) }}</b>
        <p class="hint">
          {{ tier.capacity - tier.sold }} {{ tr('of', 'din', 'de', 'sur') }} {{ tier.capacity }} {{ tr('available', 'disponibile', 'disponibles', 'disponibles') }}
        </p>
      </div>
      <b class="ml-auto whitespace-nowrap">{{ euro(tier.price) }}</b>
      <Button
        :disabled="
          busy ||
          tier.sold >= tier.capacity ||
          data.event.status === 'cancelled'
        "
        :aria-label="(tier.sold >= tier.capacity ? tr(
          'Sold out',
          'Epuizat',
          'Agotado',
          'Complet',
        ) : tr('Reserve', 'Rezervă', 'Reservar', 'Réserver')) + ' ' + tierName(tier.name)"
        size="sm"
        @click="$emit('checkout', tier.id)"
        >{{ tier.sold >= tier.capacity ? tr('Sold out', 'Epuizat', 'Agotado', 'Complet') : tr('Reserve', 'Rezervă', 'Reservar', 'Réserver') }}</Button
      >
    </div>
    <p class="hint mt-4">{{ tr(
      'No payment is required for demo reservations.',
      'Rezervările demo nu implică plăți.',
      'Las reservas de la demo no requieren pago.',
      'Les réservations de démo sont sans paiement.',
    ) }}</p>
  </div>
</template>
<style scoped>
@media (max-width: 430px) {
  .row {
    font-size: 13px;
    gap: 8px;
  }
  .hint {
    font-size: 12px;
  }
}
</style>
