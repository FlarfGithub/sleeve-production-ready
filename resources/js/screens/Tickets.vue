<script setup lang="ts">
import { tr } from "@/lib/i18n";
import { computed } from "vue";
import { Wallet, Users, ArrowUpRight, Ticket } from "@lucide/vue";
import { Button } from "@/components/ui/button";
import { Empty, EmptyTitle, EmptyDescription } from "@/components/ui/empty";
import {
  Table,
  TableBody,
  TableRow,
  TableCell,
  TableHeader,
  TableHead,
} from "@/components/ui/table";
import { Progress } from "@/components/ui/progress";
import { amounts, cityList } from "@/lib/tickets";
import { tierName, euro } from "@/lib/demoCopy";
import Event from "@/Event.vue";
import type { State } from "@/data";
const serverDemo = location.pathname === '/demo';
const props = defineProps<{ data: State; busy: boolean }>();
defineEmits<{ go: [number]; checkout: [number] }>();
const budget = computed(() => amounts(props.data.event));
const cities = computed(() => cityList(props.data.demands));
const seats = computed(() =>
  props.data.tiers.reduce((sum, t) => sum + t.capacity - t.sold, 0),
);
</script>
<template>
  <div class="grid2 enter">
    <div class="stack">
      <a v-if="serverDemo" href="/tickets/demo" class="flex items-center gap-2 font-bold"><Ticket /> Sleeve Tickets · {{ tr('Explore the globe','Explorează planeta','Explorar el globo','Explorer le globe') }} <ArrowUpRight /></a>
      <Event :event="data.event" />
      <div class="panel">
        <h2 class="mb-5"><Ticket />{{ tr('Ticket tiers', 'Categorii de bilete', 'Categorías de entradas', 'Catégories de billets') }}</h2>
        <Table v-if="data.tiers.length">
          <TableHeader>
            <TableRow
              ><TableHead>{{ tr('Tier', 'Categorie', 'Categoría', 'Catégorie') }}</TableHead><TableHead>{{ tr('Price', 'Preț', 'Precio', 'Prix') }}</TableHead
              ><TableHead class="hide-small">{{ tr('Available / total', 'Libere / total', 'Disponibles / total', 'Disponibles / total') }}</TableHead
              ><TableHead
                ><span class="sr-only">{{ tr('Reservations', 'Rezervări', 'Reservas', 'Réservations') }}</span></TableHead
              ></TableRow
            >
          </TableHeader>
          <TableBody>
            <TableRow v-for="t of data.tiers" :key="t.id">
              <TableCell
                ><b>{{ tierName(t.name) }}</b>
                <p class="show-small hint">
                  {{ t.capacity - t.sold }} {{ tr('of', 'din', 'de', 'sur') }} {{ t.capacity }} {{ tr('available', 'disponibile', 'disponibles', 'disponibles') }}
                </p></TableCell
              >
              <TableCell>{{ euro(t.price) }}</TableCell>
              <TableCell class="hide-small"
                >{{ t.capacity - t.sold }} / {{ t.capacity }}</TableCell
              >
              <TableCell class="text-right">
                <Button
                  :disabled="
                    busy ||
                    t.sold >= t.capacity ||
                    data.event.status === 'cancelled'
                  "
                  size="sm"
                  :aria-label="(t.sold >= t.capacity ? tr(
                    'Sold out',
                    'Epuizat',
                    'Agotado',
                    'Complet',
                  ) : tr('Reserve', 'Rezervă', 'Reservar', 'Réserver')) + ' ' + tierName(t.name)"
                  @click="$emit('checkout', t.id)"
                  >{{ t.sold >= t.capacity ? tr('Sold out', 'Epuizat', 'Agotado', 'Complet') : tr('Reserve', 'Rezervă', 'Reservar', 'Réserver') }}</Button
                >
              </TableCell>
            </TableRow>
          </TableBody>
        </Table>
        <Empty v-else
          ><EmptyTitle>{{ tr(
            'No ticket tiers',
            'Nu există categorii de bilete',
            'No hay categorías de entradas',
            'Aucune catégorie de billets',
          ) }}</EmptyTitle></Empty
        >
        <p class="hint mt-4">
          {{ tr(
            'Available seats',
            'Locuri disponibile',
            'Plazas disponibles',
            'Places disponibles',
          ) }}: {{ seats }} · {{ tr('Free demo reservations', 'Rezervări demo fără plată', 'Reservas de demo gratuitas', 'Réservations de démo gratuites') }}
        </p>
      </div>
    </div>
    <div class="stack">
      <div class="panel">
        <h2 class="mb-3"><Wallet />{{ tr('Concert budget', 'Bugetul concertului', 'Presupuesto del concierto', 'Budget du concert') }}</h2>
        <div class="row">
          {{ tr('Gross revenue', 'Încasări brute', 'Ingresos brutos', 'Recettes brutes') }} <b>{{ euro(data.event.funded) }}</b>
        </div>
        <div class="row">
          {{ tr(
            'Platform fee (5%)',
            'Comision platformă (5%)',
            'Comisión de la plataforma (5 %)',
            'Commission de la plateforme (5 %)',
          ) }} <b>−{{ euro(data.event.fees) }}</b>
        </div>
        <div class="row text-deep-blue font-bold">
          {{ tr(
            'Artist net income',
            'Net artist',
            'Ingresos netos del artista',
            'Revenu net de l’artiste',
          ) }} <strong class="text-xl">{{ euro(budget.net) }}</strong>
        </div>
        <div class="row">
          {{ tr(
            'Balance after venue costs',
            'Sold după bugetul sălii',
            'Saldo tras los gastos de la sala',
            'Solde après frais de salle',
          ) }} <b>{{ euro(budget.balance) }}</b>
        </div>
        <p class="hint mt-5">
          {{ tr(
            `Confirmation requires net income after the 5% fee to cover the ${euro(data.event.target)} venue budget. Payments are simulated.`,
            `Concertul se confirmă când netul după comisionul de 5% acoperă bugetul sălii de ${euro(data.event.target)}. Plățile sunt simulate.`,
            `La confirmación requiere ingresos netos después de la comisión del 5 % para cubrir el presupuesto de ${euro(data.event.target)}. Los pagos son simulados.`,
            `La confirmation exige un revenu net après la commission de 5 % couvrant le budget de ${euro(data.event.target)}. Les paiements sont simulés.`,
          ) }}
        </p>
      </div>
      <div class="panel stack">
        <h2><Users />{{ tr('Concert requests', 'Cereri de concert', 'Solicitudes de conciertos', 'Demandes de concert') }}</h2>
        <Empty v-if="!cities.length"
          ><EmptyTitle>{{ tr('No requests', 'Nicio cerere', 'Sin solicitudes', 'Aucune demande') }}</EmptyTitle
          ><EmptyDescription
            >{{ tr(
              'Fans can suggest cities in Artist Hub.',
              'Fanii pot propune orașe din Artist Hub.',
              'Los fans pueden proponer ciudades en Artist Hub.',
              'Les fans peuvent proposer des villes dans Artist Hub.',
            ) }}</EmptyDescription
          ></Empty
        >
        <div class="city" v-for="[city, count] of cities" :key="city">
          <span class="wrap-anywhere">{{ city }}</span><Progress
            :aria-label="city"
            :model-value="(count / cities[0][1]) * 100"
          /><b>{{ count }}</b>
        </div>
        <Button variant="outline" @click="$emit('go', 2)"
          >{{ tr('Open Artist Hub', 'Deschide Artist Hub', 'Abrir Artist Hub', 'Ouvrir Artist Hub') }} <ArrowUpRight
        /></Button>
      </div>
    </div>
  </div>
</template>
<style scoped>
.city {
  display: grid;
  grid-template-columns: 30% 1fr 30px;
  align-items: center;
  gap: 14px;
}
.city b {
  text-align: right;
}
.panel {
  container-type: inline-size;
}
td {
  padding: 17px 6px;
}
th {
  padding-inline: 6px;
}
.show-small {
  display: none;
}
@container (max-width:440px) {
  .hide-small {
    display: none;
  }
  .show-small {
    display: block;
  }
  td {
    padding-inline: 2px;
    white-space: normal;
  }
}
</style>
