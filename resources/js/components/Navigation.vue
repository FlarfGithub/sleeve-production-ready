<script setup lang="ts">
import { tr } from "@/lib/i18n";
import { computed } from "vue";
import {
  AudioLines,
  Clapperboard,
  Globe,
  Ticket,
  RotateCcw,
  LayoutDashboard,
  ChevronsUpDown,
  Check,
  ArrowUpRight,
} from "@lucide/vue";
import {
  DropdownMenu,
  DropdownMenuTrigger,
  DropdownMenuContent,
  DropdownMenuItem,
} from "@/components/ui/dropdown-menu";
import portrait from "@/assets/mira.webp";
defineProps<{ page: number; artist: string; offline?: boolean }>();
defineEmits<{ go: [number] }>();
const tabs = computed(() => [
  { name: tr('Overview', 'Prezentare', 'Resumen', 'Vue d’ensemble'), icon: LayoutDashboard },
  { name: "Release Studio", icon: AudioLines },
  { name: "Jackpot", icon: Clapperboard },
  { name: "Artist Hub", icon: Globe },
  { name: tr('Tickets', 'Bilete', 'Entradas', 'Billets'), icon: Ticket },
]);
function reset() {
  window.location.reload();
}
</script>
<template>
  <div class="rail">
    <button class="logo" :aria-label="tr('Sleeve — Home', 'Sleeve — Acasă', 'Sleeve — Inicio', 'Sleeve — Accueil')" @click="$emit('go', -1)">
      <span class="brand-mark"><i></i><i></i><i></i></span>sleeve<span
        class="brand-period"
        >.</span
      >
    </button>
    <DropdownMenu>
      <DropdownMenuTrigger class="workspace">
        <img :src="portrait" alt="" class="size-10 rounded-full object-cover" />
        <span class="min-w-0 flex-1"
          ><b class="truncate block">{{ artist }}</b
          ><span>{{ tr('Artist profile', 'Profil de artist', 'Perfil de artista', 'Profil d’artiste') }}</span></span
        >
        <ChevronsUpDown :size="16" />
      </DropdownMenuTrigger>
      <DropdownMenuContent class="w-52">
        <DropdownMenuItem @select="$emit('go', 2)"
          ><Check /> {{ artist }}</DropdownMenuItem
        >
        <DropdownMenuItem @select="$emit('go', 4)"
          ><ArrowUpRight /> {{ tr('Public page', 'Pagina publică', 'Página pública', 'Page publique') }}</DropdownMenuItem
        >
      </DropdownMenuContent>
    </DropdownMenu>
    <div class="eyebrow nav-caption">{{ tr('Workspace', 'Spațiu de lucru', 'Espacio de trabajo', 'Espace de travail') }}</div>
    <nav :aria-label="tr('Main navigation', 'Navigare principală', 'Navegación principal', 'Navigation principale')">
      <button
        v-for="(tab, i) of tabs"
        :key="i"
        :aria-current="page === i - 1 ? 'page' : undefined"
        @click="$emit('go', i - 1)"
      >
        <component :is="tab.icon" /> {{ tab.name }}
        <span v-if="i === 2" class="nav-new">AI</span>
      </button>
    </nav>
    <div class="waves" aria-hidden="true">
      <svg
        viewBox="0 0 250 160"
        preserveAspectRatio="none"
        fill="none"
        stroke="currentColor"
        stroke-width=".7"
      >
        <path
          v-for="i in 30"
          :key="i"
          :d="`M-12 ${50 + i * 3} C86 ${-90 + i * 7}, 117 ${252 - i * 4}, 265 ${12 + i * 3}`"
        />
      </svg>
    </div>
    <div class="rail-footer">
      <button v-if="offline" class="inline-label" @click="reset">
        <RotateCcw :size="16" />{{ tr('Reset demo', 'Resetează demo', 'Reiniciar demo', 'Réinitialiser la démo') }}
      </button>
      <div class="inline-label">
        <span class="mini-dot"></span
        >{{ offline ? tr('Local demo', 'Demo local', 'Demo local', 'Démo locale') : tr('Laravel API', 'API Laravel', 'API de Laravel', 'API Laravel') }}
      </div>
    </div>
  </div>
</template>
<style scoped>
.rail {
  display: flex;
  flex-direction: column;
  background: var(--sidebar);
  color: white;
  min-height: 100%;
  padding: 32px 18px 20px;
}
.logo {
  margin-left: 13px;
  width: fit-content;
}
.workspace {
  display: flex;
  align-items: center;
  text-align: left;
  gap: 12px;
  background: #ffffff0b;
  border: 1px solid #ffffff20;
  border-radius: 15px;
  margin-top: 37px;
  padding: 13px 12px;
}
.workspace span span {
  display: block;
  font-size: 12px;
  color: #b3c2db;
  margin-top: 2px;
}
.workspace svg {
  color: #c6d6ef;
}
.nav-caption {
  color: #96aace;
  margin: 36px 0 14px 15px;
}
nav {
  display: grid;
  gap: 6px;
}
nav button,
.rail-footer button {
  display: flex;
  gap: 13px;
  align-items: center;
  text-align: left;
  padding: 13px 15px;
  border-radius: 12px;
  font-weight: 650;
  font-size: 15px;
  color: #cfdaee;
  transition:
    background 0.18s,
    color 0.18s;
}
nav button:hover,
.workspace:hover,
.rail-footer button:hover {
  background: #ffffff13;
  color: white;
}
nav svg {
  width: 20px;
  height: 20px;
  stroke-width: 1.9;
}
nav [aria-current] {
  background: var(--sidebar-accent);
  color: #fff;
  font-weight: 750;
}
nav [aria-current] svg {
  color: var(--light-blue);
}
.nav-new {
  font-size: 11px;
  background: var(--light-blue);
  color: var(--navy);
  padding: 1px 6px;
  border-radius: 6px;
  font-weight: 850;
  margin-left: -5px;
}
.waves {
  margin: auto -18px 0;
  color: #649dfa66;
  overflow: hidden;
  position: relative;
  height: clamp(0px, 100dvh - 650px, 200px);
}
.waves svg {
  position: absolute;
  inset: auto 0 0;
  width: 100%;
  height: 100%;
}
.rail-footer {
  margin: 8px 0 0;
  color: #bfcee6;
  font-size: 13px;
  font-weight: 650;
}
.rail-footer button {
  font-size: 13px;
  width: 100%;
  padding-left: 12px;
}
.rail-footer div {
  border-top: 1px solid var(--sidebar-border);
  padding: 20px 16px 3px;
  margin-top: 8px;
}
.mini-dot {
  color: #67e5c4;
  box-shadow: 0 0 0 4px #67e5c418;
}
</style>
