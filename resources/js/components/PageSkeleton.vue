<script setup lang="ts">
import { tr } from "@/lib/i18n";
import { Skeleton } from "@/components/ui/skeleton";
defineProps<{ page: number }>();
</script>
<template>
  <div class="stack" aria-busy="true" :aria-label="tr('Loading page', 'Se încarcă pagina', 'Cargando la página', 'Chargement de la page')">
    <Skeleton v-if="page === 0" class="h-16" />
    <Skeleton v-if="page === 2" class="h-60 rounded-xl" />
    <div class="grid2">
      <div class="panel stack">
        <Skeleton class="h-6 w-40" />
        <Skeleton v-if="page === 0" class="h-48" />
        <Skeleton
          v-for="i of page === 3 ? 5 : 3"
          :key="i"
          :class="page === 1 ? 'h-24' : 'h-12'"
        />
      </div>
      <Skeleton
        class="rounded-xl"
        :class="page === 1 ? 'aspect-[9/16] max-w-72 w-full mx-auto' : 'h-80'"
      />
    </div>
  </div>
</template>
