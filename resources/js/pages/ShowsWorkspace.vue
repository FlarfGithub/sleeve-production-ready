<script setup lang="ts">
import { computed, onMounted, onUnmounted, ref } from 'vue'
import { Head } from '@inertiajs/vue3'
import { ArrowUpRight, Check, MapPin, Plus, RefreshCw, ScanLine, Ticket, Trash2, X } from '@lucide/vue'
import TicketBar from '@/components/TicketBar.vue'
import { locale, tr } from '@/lib/i18n'
import { request } from '@/lib/session'
import { money, minor, contribution, localTime, type OwnShow } from '@/lib/showTickets'
import concert from '@/assets/concert.webp'
import coast from '@/assets/coast.webp'
import actions from '@/assets/actions.webp'

defineProps<{artist:string;cities:{city:string;requests:number}[];demo:boolean}>()
const t=(en:string,ro:string)=>tr(en,ro,en,en)
const art:Record<string,string>={concert,coast,actions}
const shows=ref<OwnShow[]>([]), selected=ref(0), editing=ref(false)
const show=computed(()=>shows.value.find(s=>s.id===selected.value) ?? shows.value[0])
const cash=(amount:number)=>money(amount,editing.value?'RON':show.value?.currency,locale.value)
const busy=ref(false), failure=ref(''), consent=ref(false), loaded=ref(false)
const pass=ref('')
type Scan={name:string;tier:string;seat:number;duplicate:boolean;checked_in_at:string}
const scan=ref<Scan>()
const zones=Array.from(new Set(['Europe/Bucharest','UTC',...Intl.supportedValuesOf('timeZone')]))
const makeTier=(name:string,price:number,capacity:number,vip=false)=>({
  name,price,capacity,section:vip?t('Balcony','Balcon'):t('Floor','Parter'),max_per_order:vip?1:4,processing:vip?5:2,perk_cost:vip?30:0,
  sale_starts_at:'',sale_ends_at:'',perk:vip?0:null as number|null,includes:vip?t('Signed poster','Poster semnat'):'',pickup:''
})
const initial=()=>({
  title:'',city:'',venue:'',date:'',kind:'proposed',deadline:'',timezone:'Europe/Bucharest',currency:'RON',artwork:'concert',
  room:800,crew:200,perks:[{name:'Soundcheck',capacity:10}],
  tiers:[makeTier('Early Bird',50,30),makeTier('General Admission',75,100),makeTier('VIP',150,10,true)]
})
const draft=ref(initial())
const costs=computed(()=>minor(draft.value.room)+minor(draft.value.crew))
function removePerk(index:number){
  draft.value.perks.splice(index,1)
  for(const tier of draft.value.tiers) if(tier.perk!==null){
    if(tier.perk===index)tier.perk=null
    else if(tier.perk>index)tier.perk--
  }
}
function select(id:number){
  selected.value=id; editing.value=false; consent.value=false; scan.value=undefined; pass.value=''; failure.value=''
}
function start(city?:string){
  editing.value=true
  if(city)draft.value.city=city
  failure.value=''
  window.scrollTo({top:0})
}
async function run(fn:()=>Promise<void>){
  if(busy.value)return
  busy.value=true;failure.value=''
  try {await fn()}catch(e){failure.value=e instanceof Error?e.message:'Request failed.'}
  finally {busy.value=false}
}
async function refresh(){
  shows.value=(await request<{shows:OwnShow[]}>('/api/v1/shows')).shows
  loaded.value=true
}
function create(){
  return run(async()=>{
    const {room,...data}=draft.value
    const result=await request<{id:number}>('/api/v1/shows','POST',{...data,fixed_costs:costs.value/100,
      deadline:data.kind==='proposed'?data.deadline:null,
      tiers:data.tiers.map(tier=>({...tier,includes:tier.includes.split(',').map(v=>v.trim()).filter(Boolean)}))})
    draft.value=initial()
    select(result.id)
    window.scrollTo({top:0})
    await refresh()
  })
}
function publish(){
  if(!consent.value||!show.value)return
  return run(async()=>{
    await request('/api/v1/shows/'+show.value.id+'/publish','POST',{publication_consent:true})
    consent.value=false
    await refresh()
  })
}
function check(){
  scan.value=undefined
  return run(async()=>{
    scan.value=await request<Scan>('/api/v1/shows/'+show.value.id+'/check','POST',{pass:pass.value.trim()})
    pass.value=''
  })
}
function sync(){
  if(!document.hidden&&!editing.value&&!busy.value)void run(refresh)
}
let timer:number
onMounted(()=>{
  void run(refresh)
  window.addEventListener('focus',sync)
  timer=window.setInterval(()=>{if(show.value?.url&&!failure.value)sync()},20000)
})
onUnmounted(()=>{window.removeEventListener('focus',sync);window.clearInterval(timer)})
</script>

<template>
  <Head title="Sleeve Tickets / Studio"/>
  <TicketBar artist :demo="demo"/>
  <main class="live">
    <header>
      <div><small>{{ artist }} / Sleeve Tickets</small><h1>{{ editing?t('New concert','Concert nou'):t('Concerts','Concerte') }}</h1></div>
      <div class="buttons" v-if="!editing">
        <a href="/tickets/artist/free"><Ticket/>{{ t('Free admission','Acces gratuit') }}</a>
        <button class="primary" @click="start()" :disabled="busy"><Plus/>{{ t('New concert','Concert nou') }}</button>
      </div>
      <button v-else @click="editing=false" :disabled="busy"><X/>{{ t('Close','Închide') }}</button>
    </header>
    <p role="alert" v-if="failure">{{ failure }}</p>
    <form v-if="editing" class="editor" @submit.prevent="create">
      <fieldset>
        <legend>{{ t('Event','Eveniment') }}</legend>
        <div class="fields">
          <label>{{ t('Title','Titlu') }}<input required maxlength="180" v-model.trim="draft.title"></label>
          <label>{{ t('City','Oraș') }}<input required maxlength="100" v-model.trim="draft.city"></label>
          <label>{{ t('Venue','Sală') }}<input required maxlength="180" v-model.trim="draft.venue"></label>
          <label>{{ t('Date','Dată') }}<input required type="date" v-model="draft.date"></label>
          <label>{{ t('Time zone','Fus orar') }}<select v-model="draft.timezone"><option v-for="z in zones" :key="z">{{ z }}</option></select></label>
          <label>{{ t('Status','Stare') }}<select v-model="draft.kind"><option value="proposed">{{ t('Proposed','Propus') }}</option><option value="confirmed">{{ t('Confirmed','Confirmat') }}</option></select></label>
          <label v-if="draft.kind==='proposed'">{{ t('Funding deadline','Termen de finanțare') }}<input required type="datetime-local" v-model="draft.deadline"></label>
          <label>{{ t('Venue cost','Cost sală') }} · RON<input v-model.number="draft.room" required type="number" step="0.01" min="0"></label>
          <label>{{ t('Crew cost','Cost echipă') }} · RON<input v-model.number="draft.crew" required type="number" step="0.01" min="0"></label>
        </div>
        <div class="buttons artwork"><b>{{ t('Poster','Afiș') }}</b><button type="button" v-for="(src,id) in art" :key="id" :aria-pressed="draft.artwork===id" @click="draft.artwork=String(id)"><img :src="src" :alt="String(id)"></button></div>
      </fieldset>
      <fieldset>
        <legend>{{ t('Shared perks','Beneficii comune') }}</legend>
        <div class="fields" v-for="(p,i) in draft.perks" :key="i">
          <label>{{ t('Name','Nume') }}<input v-model.trim="p.name" maxlength="120" required></label>
          <label>{{ t('Capacity','Capacitate') }}<input required v-model.number="p.capacity" type="number" min="1" max="10000"></label>
          <button type="button" :title="t('Remove','Elimină')" @click="removePerk(i)"><Trash2/></button>
        </div>
        <button type="button" v-if="draft.perks.length<4" @click="draft.perks.push({name:'',capacity:10})"><Plus/>{{ t('Add perk','Adaugă beneficiu') }}</button>
      </fieldset>
      <fieldset v-for="(tier,i) in draft.tiers" :key="i" class="tier">
        <legend>{{ i+1 }} / {{ tier.name }}</legend>
        <div class="fields">
          <label>{{ t('Tier name','Categorie') }}<input v-model.trim="tier.name" required maxlength="80"></label>
          <label>{{ t('Section','Zonă') }}<input v-model="tier.section" maxlength="60"></label>
          <label>{{ t('All-in price','Preț final') }} · RON<input v-model.number="tier.price" type="number" min=".01" step=".01" max="5000" required></label>
          <label>{{ t('Capacity','Locuri') }}<input v-model.number="tier.capacity" type="number" min="1" max="10000" required></label>
          <label>{{ t('Max per order','Limită pe comandă') }}<input v-model.number="tier.max_per_order" type="number" min="1" max="10" required></label>
          <label>{{ t('Sale starts','Început vânzare') }}<input v-model="tier.sale_starts_at" type="datetime-local"></label>
          <label>{{ t('Sale ends','Final vânzare') }}<input v-model="tier.sale_ends_at" type="datetime-local"></label>
          <label>{{ t('Shared perk','Beneficiu comun') }}<select v-model="tier.perk"><option :value="null">{{ t('None','Fără') }}</option><option v-for="(p,n) in draft.perks" :key="n" :value="n">{{ p.name }}</option></select></label>
          <label>{{ t('Extras (comma separated)','Extra (separate prin virgulă)') }}<input v-model="tier.includes"></label>
          <label>{{ t('Pickup details','Detalii ridicare') }}<input v-model="tier.pickup" maxlength="255"></label>
          <label>{{ t('Perks per ticket','Beneficii pe bilet') }} · RON<input v-model.number="tier.perk_cost" type="number" min="0" step=".01" required></label>
          <label>{{ t('Processing per ticket','Procesare pe bilet') }} · RON<input v-model.number="tier.processing" type="number" min="0" step=".01" required></label>
        </div>
        <div class="buttons"><b>{{ t('Net per ticket','Net pe bilet') }} · {{ cash(contribution(tier)) }}</b><button type="button" :title="t('Remove tier','Șterge categorie')" v-if="draft.tiers.length>1" @click="draft.tiers.splice(i,1)"><Trash2/></button></div>
      </fieldset>
      <button v-if="draft.tiers.length<6" type="button" @click="draft.tiers.push(makeTier('',75,20))"><Plus/>{{ t('Add tier','Adaugă categorie') }}</button>
      <footer>
        <div><b>{{ t('Fixed costs','Costuri fixe') }} · {{ cash(costs) }}</b><small>{{ t('Simulated fee','Comision simulat') }} Sleeve · 5% + 0,30 RON / {{ t('ticket, capped at','bilet, maxim') }} 5 RON</small></div>
        <button class="primary" :disabled="busy"><Check/>{{ t('Save draft','Salvează schița') }}</button>
      </footer>
      <p role="alert" v-if="failure">{{ failure }}</p>
    </form>
    <div v-else class="dashboard">
      <aside>
        <div class="row"><h3>{{ t('My concerts','Concertele mele') }}</h3><button :title="t('Refresh','Actualizează')" :disabled="busy" @click="run(refresh)"><RefreshCw/></button></div>
        <button v-for="s in shows" :key="s.id" :aria-pressed="s===show" @click="select(s.id)" :disabled="busy">
          <img :src="art[s.artwork]" alt=""><span>{{ s.title }}<small>{{ s.city }} · {{ s.date }}</small></span>
        </button>
        <small v-if="loaded&&!shows.length">{{ t('No concerts yet','Niciun concert încă') }}</small>
        <h3>{{ t('City requests','Cereri pe orașe') }}</h3>
        <button v-for="city in cities" :key="city.city" @click="start(city.city)"><MapPin/>{{ city.city }} · {{ city.requests }}<Plus/></button>
        <a href="/workspace/site" v-if="!cities.length">{{ t('Artist website','Site artist') }} <ArrowUpRight/></a>
      </aside>
      <article v-if="show">
        <div class="row info">
          <div><small>{{ show.url?t('Published','Publicat'):t('Private draft','Schiță privată') }}</small><h2>{{ show.title }}</h2><p>{{ show.city }} · {{ show.venue }} · {{ show.date }}</p></div>
          <a v-if="show.url" target="_blank" rel="noopener" :href="show.url">{{ t('Fan page','Pagina fanilor') }}<ArrowUpRight/></a>
        </div>
        <div v-if="!show.url&&!show.closed" class="buttons publish">
          <label><input type="checkbox" v-model="consent">{{ t('I approve public listing','Aprob afișarea publică') }}</label>
          <button class="primary" @click="publish" :disabled="busy||!consent">{{ t('Publish','Publică') }}<ArrowUpRight/></button>
        </div>
        <div class="budget">
          <small>{{ t('Simulated reservations','Rezervări simulate') }}</small>
          <h2>{{ show.funding==='expired'?t('Expired','Expirat'):show.funding==='proposed'?t('Proposed','Propus'):t('Confirmed','Confirmat') }} · {{ show.progress }}%</h2>
          <progress :value="show.progress" max="100"/>
          <div class="row"><b>{{ cash(show.raised_cents) }} / {{ cash(show.fixed_costs_cents) }}</b><b>{{ show.break_even.remaining_cents?t('Gap','Deficit'):'Surplus' }} · {{ cash(Math.abs(show.raised_cents-show.fixed_costs_cents)) }}</b></div>
          <p v-if="show.closed">{{ t('Reservations closed','Rezervări închise') }}</p>
          <p v-else-if="show.funding==='proposed'">{{ t('Deadline','Termen') }} · {{ show.funding_ends_at?localTime(show.funding_ends_at,show.timezone,locale):show.deadline }} {{ show.timezone }}</p>
          <p v-if="!show.closed&&!show.break_even.viable">{{ t('Even a sellout would leave a deficit.','Chiar și cu toate locurile rezervate, rămâne un deficit.') }}</p>
        </div>
        <dl>
          <div><dt>{{ t('Gross','Brut') }}</dt><dd>{{ cash(show.totals.gross) }}</dd></div>
          <div><dt>Sleeve</dt><dd>{{ cash(show.totals.fees) }}</dd></div>
          <div><dt>{{ t('Processing','Procesare') }}</dt><dd>{{ cash(show.totals.processing) }}</dd></div>
          <div><dt>{{ t('Perks','Beneficii') }}</dt><dd>{{ cash(show.totals.perks) }}</dd></div>
          <div><dt>{{ t('Venue','Sală') }}</dt><dd>{{ cash(show.fixed_costs_cents-show.crew_cents) }}</dd></div>
          <div><dt>{{ t('Crew','Echipă') }}</dt><dd>{{ cash(show.crew_cents) }}</dd></div>
        </dl>
        <h3>{{ t('Inventory','Locuri') }}</h3>
        <div class="row stock" v-for="tier in show.tiers" :key="tier.id">
          <div><b>{{ tier.name }}</b><small>{{ tier.section }} · {{ cash(tier.price_minor) }}</small></div>
          <div>{{ tier.sold }} / {{ tier.capacity }}<small>{{ t('Reserved','Rezervate') }}</small></div>
          <div>{{ cash(tier.contribution_cents) }}<small>{{ t('Net per ticket','Net pe bilet') }}</small></div>
        </div>
        <p v-for="p in show.perks" :key="p.name">{{ p.name }} · {{ p.used }} / {{ p.capacity }}</p>
        <form v-if="show.url && show.funding!=='proposed'&&show.funding!=='expired'" @submit.prevent="check">
          <h3>Check-in</h3>
          <div class="buttons"><input v-model="pass" required minlength="64" maxlength="64" :placeholder="t('Scan QR code','Scanează codul QR')" aria-label="QR"><button class="primary" :disabled="busy"><ScanLine/>Check-in</button></div>
          <p v-if="scan" role="status">{{ scan.duplicate?t('Already scanned','Deja scanat'):t('Admitted','Acces permis') }} · {{ scan.name }} · {{ scan.tier }} #{{ scan.seat }} · {{ scan.checked_in_at }} UTC</p>
        </form>
      </article>
      <article v-else-if="loaded" class="empty">
        <img :src="concert" alt="">
        <h2>{{ t('First concert','Primul concert') }}</h2>
        <div class="buttons"><button class="primary" @click="start()"><Plus/> {{ t('Create draft','Creează schiță') }}</button><a v-if="demo" href="/tickets/demo">VIP demo <ArrowUpRight/></a></div>
      </article>
    </div>
  </main>
</template>

<style scoped src="./showsWorkspace.css"></style>
