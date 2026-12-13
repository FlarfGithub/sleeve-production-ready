<script setup lang="ts">
import {computed,ref,watch} from 'vue';
import {Play,Import,Image} from '@lucide/vue';
import {locale} from '@/lib/i18n';
import {catalog,composeFormat,eligible,type CatalogContext} from '@/lib/jackpotCatalog';
import {respectPins,type Media,type StudioEdit} from '@/lib/jackpotStudio';
import {request} from '@/lib/session';
const props=defineProps<{edit:StudioEdit;assets:Media[];context:CatalogContext;title:string;api:string}>();
const emit=defineEmits<{select:[StudioEdit];refresh:[];cover:[]}>();
const ro=computed(()=>locale.value==='ro');
const t=(en:string,local:string)=>ro.value?local:en;
const id=ref(13),inputs=ref<number[]>([]),proof=ref(false),busy=ref(false),issue=ref('');
const values=ref<Record<string,string>>({});
const fields:Record<string,string[]>={quote:['Approved quote','Citat aprobat'],prompt:['Invitation','Invitație'],city:['City','Oraș'],credits:['Credit','Credit'],title:['Title','Titlu'],date:['Date','Data'],question:['Question','Întrebare'],answer:['Answer','Răspuns']};
const spec=computed(()=>catalog[id.value-1]);
const lists=computed(()=>spec.value.roles.map(role=>eligible(role,props.assets,props.edit.cover)));
watch(id,()=>{
 inputs.value=lists.value.map((list,i)=>list[i%list.length]?.id??0);
 proof.value=false;issue.value='';
 values.value={title:props.title.length<=42?props.title:''};
},{immediate:true});
watch([inputs,values],()=>proof.value=false,{deep:true});
const next=computed(()=>composeFormat(props.edit,id.value,props.assets,inputs.value,values.value,proof.value,props.context.event,ro.value));
function apply(){
 if(!next.value)return;
 emit('select',{...next.value,sequence:respectPins(props.edit.sequence,next.value.sequence)});
}
async function importMockup(product:number){
 if(!proof.value||busy.value)return;
 busy.value=true;
 try{
  const asset=await request<{id:number}>(props.api+'/mockup','POST',{product,consent:true});
  const index=inputs.value.findIndex(v=>!v);
  inputs.value[index<0?0:index]=asset.id;
  emit('refresh');
 }catch(e){issue.value=(e as Error).message}
 finally{busy.value=false}
}
</script>
<template>
 <div class="catalog">
  <label>{{t('Format','Format')}} · 28
   <select v-model.number="id" aria-label="Creative format"><option v-for="(item,index) in catalog" :key="index" :value="index+1">{{String(index+1).padStart(2,'0')}} · {{ro?item.ro:item.name}}</option></select>
  </label>
  <label v-for="(role,i) in spec.roles" :key="i">{{role.replaceAll('_',' ')}} · {{i+1}}
    <select v-model.number="inputs[i]"><option :value="0">{{t('Choose source','Alege sursa')}}</option><option v-for="a in lists[i]" :key="a.id" :value="a.id">{{a.role}} #{{a.id}} {{a.duration_ms?(a.duration_ms/1000)+'s':''}}</option></select>
  </label>
  <label v-for="field in spec.fields" :key="field">{{fields[field][ro?1:0]}}<input v-model="values[field]" :type="field==='date'?'date':'text'" maxlength="42"/></label>
  <small v-if="[22,23,24].includes(id)">{{context.event?[context.event.city,context.event.date,context.event.venue].join(' · '):t('No published event','Niciun eveniment publicat')}}</small>
  <small v-if="id===23">{{context.event?.comparison?.join(' / ')??t('Two active tiers required','Sunt necesare două categorii active')}}</small>
  <small v-if="spec.native">{{t('Native action','Acțiune în platformă')}} · {{spec.native}}</small>
  <label v-if="spec.proof" class="agreement"><input type="checkbox" v-model="proof"/>{{t('I confirm the source, facts and usage rights.','Confirm proveniența, datele și drepturile de utilizare.')}}</label>
  <template v-if="spec.roles.includes('mockup')">
   <button v-for="product in context.products" :key="product.id" :disabled="busy||!proof" class="outline" @click="importMockup(product.id)"><Import/>{{product.product_type}} #{{product.id}}</button>
  </template>
  <small v-if="issue" role="alert">{{issue}}</small>
  <button class="primary" :disabled="!next||busy" @click="apply"><Play/>{{t('Preview','Previzualizare')}}</button>
  <template v-if="!next">
   <small v-if="id===14">{{t('Two 3s shots from the music cue','Două cadre de 3 s de la reperul muzical')}}</small>
   <a v-if="lists.some(list=>!list.length)" href="#release-media">{{t('Missing footage','Material lipsă')}} · Studio</a>
   <button class="outline" @click="emit('cover')"><Image/>{{t('Use artwork instead','Folosește coperta')}}</button>
  </template>
 </div>
</template>
<style scoped>
.catalog{display:grid;gap:12px;grid-template-columns:minmax(0,1fr)}
.catalog label{display:grid;gap:6px;font-size:12px;font-weight:650}
.catalog .agreement{display:flex;align-items:flex-start}
.catalog .agreement input[type=checkbox]{width:16px;height:16px;accent-color:var(--primary)}
</style>
