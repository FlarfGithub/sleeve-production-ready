<script setup lang="ts">
import { computed, ref } from 'vue'
import { RotateCcw, X, TicketCheck } from '@lucide/vue'
import { Head } from '@inertiajs/vue3'
import TicketBar from '@/components/TicketBar.vue'
import TicketWorld from '@/components/TicketWorld.vue'
import { tr, locale } from '@/lib/i18n'
import { money, contribution } from '@/lib/showTickets'
import type { Concert } from '@/lib/ticketWorld'
import poster from '@/assets/concert.webp'

const props = defineProps<{concerts:Concert[];demo:boolean;preview?:{clips:Record<string,{url:string;imported:boolean}>;qr:string}}>()
const modal=ref<HTMLDialogElement>()
const video=ref<HTMLVideoElement>()
const booked=ref(false)
const source=ref('')
function reserve(){
  source.value=clip.value ? 'Jackpot '+slot.value : 'Demo'
  booked.value=true
  video.value?.pause()
}
const slot=ref(props.preview?.clips.B ? 'B' : 'A')
const clip=computed(()=>props.preview?.clips[slot.value])
const vip = { price:150, processing:5, perk_cost:30 }
const net=contribution(vip)
const budget=100000
const raised=computed(()=>90000+(booked.value?net:0))
const shows=computed(()=>booked.value ? props.concerts.map(c=>({...c,proposed:false,available:0,from_minor:null})) : props.concerts)
const cash=(value:number)=>money(value,'RON',locale.value)
const t=(en:string,ro:string)=>tr(en,ro,en,en)
</script>
<template>
  <Head title="Sleeve Tickets"/>
  <TicketBar :demo="demo" :preview="!!preview" />
  <TicketWorld :concerts="shows" :preview="!!preview" @preview="modal?.showModal()" />
  <dialog v-if="preview" ref="modal" aria-labelledby="demo-title" @close="video?.pause()">
    <div class="top"><b>Sleeve Tickets / Demo</b><button :aria-label="t('Close','Închide')" @click="modal?.close()"><X/></button></div>
    <div class="scene">
      <section>
        <video v-if="clip" :key="clip.url" ref="video" :src="clip.url" controls playsinline preload="metadata" :poster="poster"/>
        <img v-else :src="poster" alt="Mira Vale"/>
        <div class="controls">
          <button v-for="(_,s) in preview.clips" :key="s" :aria-pressed="s===slot" @click="slot=String(s)">{{ s }}</button>
          <small v-if="clip">{{ clip.imported ? 'fal · Kling' : t('Local edit','Montaj local') }} / Jackpot</small>
        </div>
      </section>
      <section>
        <small>Mira Vale · Club Atlas / București</small>
        <h1 id="demo-title">Unde scurte Live</h1>
        <p>{{ t('Fan','Fan') }} · VIP / Soundcheck + {{ t('signed poster','poster semnat') }}</p>
        <button class="reserve" v-if="!booked" @click="reserve"><TicketCheck :size="20"/>{{ t('Reserve VIP','Rezervă VIP') }} · {{ cash(15000) }}</button>
        <div v-else class="receipt" role="status"><div v-html="preview.qr"/><b>VIP / 01 · {{ source }}<br>{{ t('Demo pass','Bilet demo') }}</b></div>
        <small>{{ t('Simulation · No payment','Simulare · Fără plată') }}</small>
        <hr>
        <small>{{ t('Artist budget','Bugetul artistului') }}</small>
        <h2>{{ booked ? t('Confirmed','Confirmat') : t('Proposed','Propus') }}</h2>
        <div class="line"><b>{{ cash(raised) }}</b> / {{ cash(budget) }}</div>
        <progress :value="raised" :max="budget"/>
        <p>VIP · {{ cash(15000) }} − 5 Sleeve − 5 {{ t('processing','procesare') }} − 30 {{ t('perks','beneficii') }} = <b>{{ cash(net) }}</b></p>
        <strong>{{ booked ? 'Surplus' : t('Still needed','Mai lipsesc') }} · {{ cash(Math.abs(budget-raised)) }}</strong>
        <button class="reset" v-if="booked" @click="booked=false"><RotateCcw :size="16"/>{{ t('Reset demo','Reia demo-ul') }}</button>
      </section>
    </div>
  </dialog>
</template>
<style scoped>
dialog {background:#fff;color:#101926;width:min(750px,94%);margin:auto;max-height:93dvh;overflow:auto;border-radius:8px;letter-spacing:0}
dialog::backdrop {background:#050b18c9}
.top,.controls,button,.receipt {display:flex;align-items:center;gap:10px}
.top {justify-content:space-between;padding:15px 22px;background:#fff0b8}
.scene {display:grid;grid-template-columns: minmax(0, .8fr) minmax(0,1fr);gap:28px;padding:24px}
section {min-width:0}
video,img {width:100%;aspect-ratio:9/16;object-fit:cover;background:#141c28;border-radius:6px}
.controls {margin-top:10px}
button {cursor:pointer;font-weight:800}
.controls button {padding:5px 11px;background:#e9eef5;border-radius:4px}
.controls button[aria-pressed=true],.reserve {background:#133be1;color:white}
.reserve {padding:12px 16px;margin:15px 0 6px;border-radius:6px;justify-content:center;width:100%}
small {font-size:13px;color:#47566a;font-weight:700}
h1,h2 {font-size:27px;font-weight:850;line-height:1.16;margin:6px 0 12px;letter-spacing:0}
h2 {font-size:23px}
hr {margin:18px 0;border-color:#dfe3e8}
progress {appearance:none;border:none;background:#e3ebed;width:100%;height:9px}
progress::-webkit-progress-bar {background:#e3ebed}
progress::-webkit-progress-value {background:#07896e}
p {font-size:14px;margin:10px 0}
strong {color:#06765e}
.receipt :deep(svg) {width:96px;height:96px}
.reset {margin-top:14px;font-size:13px}
@media(max-width:640px){.scene{grid-template-columns:1fr;gap:16px;padding:18px}video,img{height:200px;object-fit:contain}.controls{justify-content:center}}
</style>
