<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { ArrowDownToLine, ArrowUpRight, Image, Package, Shirt } from '@lucide/vue';
import { onMounted, ref } from 'vue';
import ActivityPulse from '@/components/ActivityPulse.vue';
import { locale } from '@/lib/i18n';
import { request } from '@/lib/session';

type Product = {
  id: number;
  kind: string;
  price: number;
  release_title: string;
  pickup: boolean;
  mockup_url: string | null;
  print_url: string | null;
  dpi: number | null;
  width: number | null;
};

const api = '/api/v1/merch';
const t = (en: string, ro: string) => locale.value === 'ro' ? ro : en;
function productName(kind: string) {
  if (kind === 'shirt') return t('T-shirt', 'Tricou');
  if (kind === 'poster') return 'Poster';
  return kind;
}
const releases = ref<{ id: number; title: string }[]>([]);
const products = ref<Product[]>([]);
const release = ref<number>();
const kind = ref<'poster' | 'shirt'>('poster');
const artwork = ref('');
const color = ref('#153861');
const price = ref<number | ''>(25);
const size = ref('medium');
const position = ref('center');
const pickup = ref(false);
const loading = ref(true);
const loaded = ref(false);
const generating = ref(false);
const error = ref('');
const notice = ref('');

async function load() {
  error.value = '';
  loading.value = true;
  try {
    const [catalog, library] = await Promise.all([
      request<{ releases: typeof releases.value }>('/api/v1/releases'),
      request<{ products: Product[] }>(api),
    ]);
    releases.value = catalog.releases;
    products.value = library.products;
    release.value ??= releases.value[0]?.id;
    loaded.value = true;
  } catch (failure) {
    error.value = failure instanceof Error ? failure.message : t('Unable to load the studio.', 'Studioul nu a putut fi încărcat.');
  } finally {
    loading.value = false;
  }
}

async function generate() {
  const title = artwork.value.trim();
  if (generating.value || release.value === undefined || !title) return;
  generating.value = true;
  error.value = notice.value = '';
  try {
    const { product } = await request<{ product: Product }>(api, 'POST', {
      release_id: release.value,
      kind: kind.value,
      title,
      design: { text: title, color: color.value, size: size.value, position: position.value },
      price_eur: price.value,
      allow_pickup: pickup.value,
    });
    products.value.unshift(product);
    notice.value = t('Mockup and print PNG are ready below.', 'Macheta și fișierul PNG de tipar sunt gata mai jos.');
  } catch (failure) {
    error.value = failure instanceof Error ? failure.message : t('Rendering failed.', 'Randarea a eșuat.');
  } finally {
    generating.value = false;
  }
}

function currency(value: number) {
  return new Intl.NumberFormat(locale.value, { style: 'currency', currency: 'EUR', maximumFractionDigits: 2 }).format(value);
}

onMounted(load);
</script>

<template>
  <Head title="Merch Studio" />
  <main class="merch-studio">
    <header class="studio-heading">
      <div>
        <h1>Merch Studio</h1>
        <p>{{ t('Create a poster or T-shirt design for a release. Review the mockup and download the separate print file.', 'Creează un poster sau un tricou pentru o lansare. Verifică macheta și descarcă separat fișierul de tipar.') }}</p>
      </div>
      <a class="secondary" href="/workspace/site#merch">Website Builder <ArrowUpRight :size="16" /></a>
    </header>

    <ActivityPulse v-if="loading">{{ t('Loading Merch Studio…', 'Se încarcă Merch Studio…') }}</ActivityPulse>
    <p v-if="error" class="feedback failure" role="alert">{{ error }}</p>
    <button v-if="!loaded && !loading" class="secondary" @click="load">{{ t('Try again', 'Încearcă din nou') }}</button>

    <template v-if="loaded">
      <div class="studio-body">
        <section class="studio-card" aria-labelledby="create-merch">
          <h2 id="create-merch">{{ t('New design', 'Design nou') }}</h2>
          <form v-if="releases.length" @submit.prevent="generate">
            <fieldset :disabled="generating" :aria-label="t('Product and artwork settings', 'Setări produs și grafică')">
              <label class="wide">{{ t('Release', 'Lansare') }}
                <select v-model="release" required>
                  <option v-for="item in releases" :key="item.id" :value="item.id">{{ item.title }}</option>
                </select>
              </label>
              <label>{{ t('Product', 'Produs') }}
                <select v-model="kind"><option value="poster">{{ productName('poster') }}</option><option value="shirt">{{ productName('shirt') }}</option></select>
              </label>
              <label>{{ t('Artwork background', 'Fundal grafică') }}<input v-model="color" type="color"></label>
              <label class="wide">{{ t('Artwork text', 'Text pentru grafică') }}<input v-model.trim="artwork" maxlength="120" required></label>
              <label>{{ t('Text size', 'Mărime text') }}
                <select v-model="size">
                  <option value="small">{{ t('Small', 'Mică') }}</option><option value="medium">{{ t('Medium', 'Medie') }}</option><option value="large">{{ t('Large', 'Mare') }}</option>
                </select>
              </label>
              <label>{{ t('Position', 'Poziție') }}
                <select v-model="position">
                  <option value="center">{{ t('Center', 'Centru') }}</option><option value="top-left">{{ t('Top left', 'Stânga sus') }}</option><option value="top-right">{{ t('Top right', 'Dreapta sus') }}</option>
                </select>
              </label>
              <label>{{ t('Display price (EUR)', 'Preț afișat (EUR)') }}<input v-model="price" type="number" min="5" max="200" step="1" required></label>
              <label class="pickup wide">
                <input v-model="pickup" type="checkbox">
                <span>{{ t('Allow concert pickup', 'Permite ridicarea la concert') }}</span>
              </label>
              <button class="primary wide" :disabled="!artwork">
                <Image :size="18" />{{ generating ? t('Rendering…', 'Se generează…') : t('Generate mockup and print PNG', 'Generează macheta și PNG-ul de tipar') }}
              </button>
            </fieldset>
          </form>
          <div v-else class="empty">
            <p>{{ t('Create a release to start a merch design.', 'Creează o lansare pentru a începe un design.') }}</p>
            <a class="secondary" href="/workspace">{{ t('Open Release Studio', 'Deschide studioul de lansări') }} <ArrowUpRight :size="16" /></a>
          </div>
          <p v-if="notice" class="feedback" role="status">{{ notice }}</p>
        </section>

        <section class="library" aria-labelledby="merch-library">
          <header class="library-heading">
            <h2 id="merch-library">{{ t('Product library', 'Bibliotecă de produse') }}</h2>
            <p>{{ t('Print files stay private. Products from public releases can be selected in Website Builder.', 'Fișierele de tipar rămân private. Produsele din lansările publice pot fi selectate în Website Builder.') }}</p>
          </header>
          <div v-if="products.length" class="products">
            <article v-for="product in products" :key="product.id" class="studio-card product">
              <img v-if="product.mockup_url" :src="product.mockup_url" :alt="t('Product mockup', 'Machetă produs')" loading="lazy" decoding="async">
              <div v-else class="missing-image"><Package :size="30" /></div>
              <div class="product-details">
                <div class="product-heading">
                  <h3>{{ productName(product.kind) }}</h3>
                  <strong>{{ currency(product.price) }}</strong>
                </div>
                <p>{{ product.release_title }}</p>
                <p v-if="product.dpi && product.width">{{ product.width }} mm · {{ product.dpi }} PPI</p>
                <p v-if="product.pickup">{{ t('Concert pickup', 'Ridicare la concert') }}</p>
                <a v-if="product.print_url" class="secondary" :href="product.print_url">
                  <ArrowDownToLine :size="16" />{{ t('Download print PNG', 'Descarcă PNG-ul de tipar') }}
                </a>
              </div>
            </article>
          </div>
          <div v-else class="studio-card empty library-empty">
            <Shirt :size="30" aria-hidden="true" />
            <p>{{ t('Generated posters and T-shirts will appear here.', 'Posterele și tricourile generate vor apărea aici.') }}</p>
          </div>
        </section>
      </div>
    </template>
  </main>
</template>

<style scoped>
.merch-studio{max-width:1280px;margin:auto;padding:clamp(20px,4vw,48px) clamp(16px,4vw,48px);color:var(--foreground)}
.studio-heading,.product-heading{display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap}
.studio-heading{margin-bottom:26px}
.studio-heading h1{font-size:clamp(34px,5vw,58px);line-height:1.04}
.studio-heading p,.library-heading p,.product p,.empty p{color:var(--muted-foreground);line-height:1.5}
.studio-heading p{margin-top:10px;max-width:64ch}
.studio-body{display:grid;grid-template-columns:minmax(290px,380px) minmax(0,1fr);align-items:start;gap:clamp(18px,3vw,34px)}
.studio-card{border:1px solid var(--border);border-radius:14px;background:var(--card);min-width:0}
.studio-body>section.studio-card,.library-empty{padding:clamp(16px,2.4vw,24px)}
h2{font-size:21px}
form{margin-top:18px}
fieldset{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:15px;min-width:0}
label{display:grid;gap:6px;font-size:13px;font-weight:650;min-width:0}
input:not([type=checkbox]),select{border:1px solid var(--input);background:var(--background);color:var(--foreground);width:100%;min-width:0;height:42px;padding:8px 10px;border-radius:7px;font:inherit}
input[type=color]{cursor:pointer;padding:5px}
.wide{grid-column:1/-1}
.pickup{display:flex;align-items:center;justify-content:flex-start;gap:10px;min-height:44px;padding:8px 12px;border:1px solid var(--border);border-radius:7px;cursor:pointer}
.pickup input{width:18px;height:18px;flex:none;accent-color:var(--deep-blue)}
.primary,.secondary{display:inline-flex;align-items:center;justify-content:center;gap:7px;min-height:42px;padding:8px 12px;border-radius:8px;font-size:13px;font-weight:750}
.primary{background:var(--primary);color:var(--primary-foreground)}
.primary:disabled{opacity:.55}
.secondary{width:fit-content;border:1px solid var(--border);background:var(--card)}
.secondary:hover{background:var(--accent);color:var(--accent-foreground)}
.library-heading{margin-bottom:16px}
.library-heading p{font-size:14px;margin-top:5px}
.products{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,210px),1fr));gap:14px}
.product{overflow:hidden}
.product img,.missing-image{width:100%;aspect-ratio:1;object-fit:contain;background:#e6e6e3}
.missing-image{display:grid;place-items:center;color:#383a3d}
.product-details{display:grid;gap:6px;padding:14px}
.product h3{font-size:16px}
.product p{font-size:13px;overflow-wrap:anywhere}
.product a{margin-top:4px}
.empty{display:grid;justify-items:start;gap:10px;margin-top:10px}
.feedback{margin:12px 0;color:var(--success);overflow-wrap:anywhere}
.failure{color:var(--destructive)}
@media(max-width:740px){.studio-body{grid-template-columns:1fr}}
</style>
