<script setup lang="ts">
import { tr } from "@/lib/i18n";
import { Ticket, CircleCheck, X } from "@lucide/vue";
import {
  Dialog,
  DialogContent,
  DialogClose,
  DialogHeader,
  DialogTitle,
  DialogDescription,
} from "@/components/ui/dialog";
import { Button } from "@/components/ui/button";
import { tierName, eventDate, euro } from "@/lib/demoCopy";
import type { State } from "@/data";
defineProps<{
  tier: State["tiers"][number];
  event: State["event"];
  busy: boolean;
  confirmed: boolean;
  publicView: boolean;
}>();
defineEmits<{ confirm: []; close: []; tickets: [] }>();
</script>
<template>
  <Dialog
    :open="true"
    @update:open="
      (open) => {
        if (!open && !busy) $emit('close');
      }
    "
  >
    <DialogContent :show-close-button="false" class="bg-white gap-5">
      <DialogClose
        class="absolute top-4 right-4 p-1 text-muted-foreground"
        :aria-label="tr('Close', 'Închide', 'Cerrar', 'Fermer')"
      ><X class="size-4" /></DialogClose>
      <DialogHeader>
        <DialogTitle>{{
          confirmed ? tr(
            'Reservation confirmed',
            'Rezervare confirmată',
            'Reserva confirmada',
            'Réservation confirmée',
          ) : tr('Demo reservation', 'Rezervare demo', 'Reserva de prueba', 'Réservation de démo')
        }}</DialogTitle>
        <DialogDescription
          >{{
            confirmed
              ? tr(
                'Your spot has been reserved in the demo.',
                'Locul tău a fost înregistrat în demo.',
                'Tu plaza se ha reservado en la demo.',
                'Votre place a été réservée dans la démo.',
              )
              : tr(
                'Review the details before confirming.',
                'Verifică detaliile înainte de confirmare.',
                'Revisa los datos antes de confirmar.',
                'Vérifiez les détails avant de confirmer.',
              )
          }}
          {{ tr('No payments are made.', 'Nu se efectuează plăți.', 'No se realizan pagos.', 'Aucun paiement n’est effectué.') }}</DialogDescription
        >
      </DialogHeader>
      <div class="rounded-xl bg-navy text-white p-5 space-y-3">
        <div class="between">
          <strong class="text-xl">{{ event.venue }}</strong
          ><CircleCheck v-if="confirmed" class="text-light-blue" /><Ticket
            v-else
          />
        </div>
        <div>{{ event.city }} · {{ eventDate(event.date) }}</div>
        <div class="between pt-3 border-t border-dashed border-white/40">
          <b>1 × {{ tierName(tier.name) }}</b
          ><b>{{ euro(tier.price) }}</b>
        </div>
      </div>
      <p class="hint" v-if="event.status === 'proposed'">
        {{ tr(
          'The concert remains a proposal until the funding goal is reached.',
          'Concertul rămâne propus până la atingerea pragului de finanțare.',
          'El concierto seguirá siendo una propuesta hasta alcanzar el objetivo de financiación.',
          'Le concert reste à l’état de proposition tant que l’objectif de financement n’est pas atteint.',
        ) }}
      </p>
      <p v-else-if="event.status === 'cancelled'" class="problem">
        {{ tr('Concert cancelled.', 'Concert anulat.', 'Concierto cancelado.', 'Concert annulé.') }}
      </p>
      <p v-else class="hint">
        {{ tr(
          'Concert confirmed · Funding goal reached.',
          'Concert confirmat · Pragul de finanțare a fost atins.',
          'Concierto confirmado · Objetivo de financiación alcanzado.',
          'Concert confirmé · Objectif de financement atteint.',
        ) }}
      </p>
      <template v-if="confirmed">
        <Button size="lg" v-if="!publicView" @click="$emit('tickets')"
          >{{ tr('View Sleeve Tickets', 'Vezi Sleeve Tickets', 'Ver Sleeve Tickets', 'Voir Sleeve Tickets') }}</Button
        >
        <Button variant="outline" @click="$emit('close')">{{ tr('Close', 'Închide', 'Cerrar', 'Fermer') }}</Button>
      </template>
      <Button
        v-else
        size="lg"
        :disabled="
          busy || tier.sold >= tier.capacity || event.status === 'cancelled'
        "
        @click="$emit('confirm')"
        >{{
          busy
            ? tr('Reserving…', 'Se rezervă…', 'Reservando…', 'Réservation en cours…')
            : tier.sold >= tier.capacity
              ? tr('Sold out', 'Epuizat', 'Agotado', 'Complet')
              : tr('Confirm reservation', 'Confirmă rezervarea', 'Confirmar reserva', 'Confirmer la réservation')
        }}</Button
      >
    </DialogContent>
  </Dialog>
</template>
