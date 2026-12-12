<script setup lang="ts">
import { tr } from "@/lib/i18n";
import { computed } from "vue";
import { CalendarDays, MapPin } from "@lucide/vue";
import { Badge } from "@/components/ui/badge";
import { Progress } from "@/components/ui/progress";
import { amounts } from "@/lib/tickets";
import { euro, eventDate } from "@/lib/demoCopy";
import type { State } from "./data";
const props = defineProps<{ event: State["event"] }>();
const percent = computed(() => amounts(props.event).percent);
</script>
<template>
  <div class="concert">
    <div class="between">
      <span class="eyebrow inline-label"
        ><MapPin :size="16" />{{ event.city }}</span
      >
      <Badge class="status"
        ><span class="mini-dot"></span
        >{{
          event.status === "confirmed"
            ? tr('Confirmed', 'Confirmat', 'Confirmado', 'Confirmé')
            : event.status === "cancelled"
              ? tr('Cancelled', 'Anulat', 'Cancelado', 'Annulé')
              : tr('Proposed', 'Propus', 'Propuesto', 'Proposé')
        }}</Badge
      >
    </div>
    <h2>{{ event.venue }}</h2>
    <span class="inline-label"
      ><CalendarDays :size="16" />{{ eventDate(event.date) }}</span
    >
    <div class="between mt-8">
      <strong class="text-2xl tracking-tight">{{ percent }}%</strong
      ><span>{{ euro(amounts(event).net) }} {{ tr('net of', 'net din', 'net de', 'net sur') }} {{ euro(event.target) }}</span>
    </div>
    <Progress
      class="mt-2 bg-white/25"
      :aria-label="tr('Concert funding', 'Finanțare concert', 'Financiación del concierto', 'Financement du concert')"
      :model-value="Math.min(100, percent)"
    />
  </div>
</template>
<style scoped>
.concert {
  padding: clamp(20px, 2.1vw, 36px);
  color: white;
  border-radius: var(--radius-xl);
  background:
    linear-gradient(90deg, #08172ddb, #08172d44),
    linear-gradient(transparent 25%, #07142fe6),
    url(./assets/concert.webp) 60% center/cover,
    var(--navy);
  font-weight: 650;
}
.concert h2 {
  margin: 20px 0 8px;
  display: block;
  font-size: clamp(30px, 3vw, 48px);
}
.status {
  background: #ffffff1a;
  backdrop-filter: blur(8px);
  border: 1px solid #ffffff44;
  padding: 5px 10px;
  gap: 7px;
  color: white;
}
.mini-dot {
  color: var(--light-blue);
}
.concert :deep([data-slot="progress-indicator"]) {
  background: var(--light-blue);
}
</style>
