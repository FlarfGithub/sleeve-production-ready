<script setup lang="ts">
import LanguagePicker from './LanguagePicker.vue'
import { Earth, AudioLines, Ticket, Play } from '@lucide/vue'
import { tr } from '@/lib/i18n'
defineProps<{ demo?:boolean; preview?:boolean; artist?:boolean }>()
</script>
<template>
  <header class="ticket-bar">
    <a class="brand" href="/tickets"><Ticket :size="27"/> sleeve<span>tickets</span></a>
    <nav>
      <a v-if="demo && !preview" href="/tickets/demo"><Play :size="15"/> Demo</a>
      <a v-if="preview || artist" href="/tickets"><Earth :size="17"/> {{ tr('Map','Hartă','Mapa','Carte') }}</a>
      <a class="studio" :href="artist ? '/workspace' : '/tickets/artist'"><AudioLines :size="18"/>{{ artist ? 'Studio' : tr('Artists','Artiști','Artistas','Artistes') }}</a>
      <LanguagePicker />
    </nav>
  </header>
</template>
<style scoped>
.ticket-bar,.brand,nav,nav a {display:flex;align-items:center;gap:10px}
.ticket-bar {background:#0a1221;color:white;min-height:68px;padding:10px 3%;justify-content:space-between;border-bottom:1px solid #ffffff21;letter-spacing:0;flex-wrap:wrap}
.brand {font-size:25px;font-weight:850;gap:6px}
.brand span,.brand svg {color:#ffda76}
nav {gap:20px;font-size:14px;font-weight:750}
nav a {gap:6px}
nav a:hover {color:#ffda76}
@media(max-width:650px){.brand{font-size:20px}.brand svg{display:none}nav{gap:10px;font-size:13px}nav a svg{display:none}.ticket-bar{padding:10px 14px;gap:4px}.brand{font-size:18px}nav{font-size:12px}}
</style>
