<script setup lang="ts">
import { tr } from "@/lib/i18n";
import { Skeleton } from "@/components/ui/skeleton";
import { Card, CardContent } from "@/components/ui/card";
defineProps<{ error?: boolean }>();
defineEmits<{ retry: [] }>();
</script>
<template>
  <div class="shell" :aria-busy="!error">
    <aside class="sidebar loading-sidebar p-6">
      <div class="logo">
        <span class="brand-mark"><i></i><i></i><i></i></span>sleeve<span
          class="brand-period"
          >.</span
        >
      </div>
      <Skeleton class="h-14 w-full mt-6" />
      <Skeleton v-for="n in 5" :key="n" class="h-9 w-full mt-4" />
    </aside>
    <div class="main-shell">
      <header class="between p-6">
        <Skeleton class="h-5 w-36" /><Skeleton class="size-9 rounded-full" />
      </header>
      <main class="wrap">
        <div class="heading">
          <div>
            <Skeleton class="h-4 w-28 mb-3" /><Skeleton
              class="h-12 w-56"
            /><Skeleton class="h-4 w-64 mt-3 max-w-full" />
          </div>
        </div>
        <div v-if="error" class="problem" role="alert">
          {{ tr(
            'API unavailable. Start Laravel and try again.',
            'API indisponibil. Pornește Laravel și încearcă din nou.',
            'API no disponible. Inicia Laravel y vuelve a intentarlo.',
            'API indisponible. Démarrez Laravel et réessayez.',
          ) }}
          <button class="block font-bold mt-3" @click="$emit('retry')">
            {{ tr('Retry', 'Reîncearcă', 'Reintentar', 'Réessayer') }}
          </button>
        </div>
        <div v-else role="status" class="sr-only">{{ tr(
          'Loading workspace',
          'Se încarcă workspace-ul',
          'Cargando el espacio de trabajo',
          'Chargement de l’espace de travail',
        ) }}</div>
        <div v-if="!error">
          <Skeleton class="h-72 rounded-2xl w-full" />
          <Skeleton class="h-6 w-40 mt-8 mb-4" />
          <div class="stats-grid">
            <Card v-for="n in 3" :key="n"
              ><CardContent class="space-y-4"
                ><Skeleton class="h-4 w-32" /><Skeleton
                  class="h-10 w-24" /><Skeleton
                  class="h-3 w-full" /></CardContent
            ></Card>
          </div>
          <Skeleton class="h-6 w-44 mt-8 mb-4" />
          <div class="quick-grid">
            <Skeleton v-for="n in 4" :key="n" class="h-28 w-full rounded-xl" />
          </div>
        </div>
      </main>
    </div>
  </div>
</template>
