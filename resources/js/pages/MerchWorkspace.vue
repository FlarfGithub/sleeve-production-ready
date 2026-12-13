<script setup lang="ts">
import { onMounted, ref } from 'vue';
import { request } from '@/lib/session';

type Product = {id: number; kind: string; price: number; mockup_url: string; print_url: string; dpi: number|null; width: number|null};
const releases = ref<Array<{id: number; title: string}>>([]);
const products = ref<Product[]>([]);
const release = ref<number>(), kind = ref('poster'), text = ref(''), color = ref('#153861'), price = ref(25);
const size = ref('medium'), position = ref('center'), pickup = ref(false), busy = ref(false), error = ref('');
async function refresh() {
  products.value = (await request<{products: Product[]}>('/api/v1/merch')).products;
}
async function generate() {
  if (busy.value) return;
  busy.value = true; error.value = '';
  try {
    await request('/api/v1/merch', 'POST', {release_id: release.value, kind: kind.value, title: text.value,
      design: {text: text.value, color: color.value, size: size.value, position: position.value}, price_eur: price.value, allow_pickup: pickup.value});
    await refresh();
  } catch (e) {error.value = e instanceof Error ? e.message : 'Generation failed.';}
  finally {busy.value = false;}
}
onMounted(async () => {
  try {
    releases.value = (await request<{releases: typeof releases.value}>('/api/v1/releases')).releases;
    release.value = releases.value[0]?.id;
    await refresh();
  } catch (e) {error.value = e instanceof Error ? e.message : 'Unable to load merch.';}
});
</script>
<template>
  <main>
    <nav><a href="/workspace">sleeve. / Studio</a><a href="/workspace/site">Site builder</a><a href="/workspace/shows">Shows</a></nav>
    <h1>Merch studio</h1>
    <p>Create a private poster or shirt design. Downloads contain the full 2480 × 3508 PNG; previews are illustrative. Manufacturing and checkout are not connected.</p>
    <p v-if="error" role="alert">{{ error }}</p>
    <p v-if="!releases.length">Create a release in Studio first.</p>
    <form v-else @submit.prevent="generate">
      <label>Release<select v-model.number="release" required><option v-for="r in releases" :key="r.id" :value="r.id">{{ r.title }}</option></select></label>
      <label>Product<select v-model="kind"><option value="poster">Poster</option><option value="shirt">Shirt</option></select></label>
      <label>Artwork text<input v-model="text" maxlength="120" required></label>
      <label>Artwork color<input type="color" v-model="color"></label>
      <label>Text size<select v-model="size"><option>small</option><option>medium</option><option>large</option></select></label>
      <label>Position<select v-model="position"><option>center</option><option>top-left</option><option>top-right</option></select></label>
      <label>Display price (EUR)<input v-model.number="price" type="number" min="5" max="200" required></label>
      <label><input type="checkbox" v-model="pickup">Allow concert pickup</label>
      <button :disabled="busy">{{ busy ? 'Rendering…' : 'Generate preview and print PNG' }}</button>
    </form>
    <section aria-label="Generated products">
      <article v-for="p in products" :key="p.id">
        <img :src="p.mockup_url" :alt="p.kind + ' layout preview'" loading="lazy">
        <h2>{{ p.kind }} · {{ p.price }} EUR</h2>
        <p v-if="p.dpi">Hub · {{ p.width }} mm · {{ p.dpi }} PPI</p>
        <a :href="p.print_url">Download print PNG</a>
      </article>
    </section>
  </main>
</template>
<style scoped>
main{max-width:1100px;margin:auto;padding:30px;color: var(--foreground)}nav{display:flex;gap:20px;flex-wrap:wrap}h1{font-size:clamp(40px,6vw,72px);margin:30px 0 10px}p{max-width:70ch;margin:14px 0}form{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:18px;padding:24px;border:1px solid var(--border);border-radius:12px;background: var(--card)}label{display:grid;gap:8px}input,select,button{padding:10px;border:1px solid var(--border);border-radius:6px}input[type=checkbox]{width:auto}button{background:var(--navy);color:white}button:disabled{opacity:.5}section{display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:20px;margin:30px 0}article{padding:16px;background: var(--card);border:1px solid var(--border);border-radius:12px}img{width:100%;aspect-ratio:3/2;object-fit:contain}h2{font-size:20px;margin:10px 0}a{text-decoration:underline}@media(max-width:600px){main{padding:18px}form{grid-template-columns:1fr}}
</style>
