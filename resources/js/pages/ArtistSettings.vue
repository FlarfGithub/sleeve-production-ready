<script setup lang="ts">
import { computed, ref } from 'vue';
import { tr } from '@/lib/i18n';
import LanguagePicker from '@/components/LanguagePicker.vue';
import { Head } from '@inertiajs/vue3';
import { ArrowLeft, ArrowUpRight, Eye, Globe, Save, X } from '@lucide/vue';
import Artist from './Artist.vue';
import { defaults, colors, mainRelease, storeLink, theme, type ArtistSite } from '../lib/artist';
import { request } from '../lib/session';

import type { SiteLayout, Block, Product } from '@/lib/siteBuilder';
const props = defineProps<ArtistSite & { url: string | null; site?: ArtistSite & {
  layout: SiteLayout; blocks: Block[]; products: Product[];
} }>();
const saved = ref(props.profile);
const savedDesign = ref({ ...defaults, ...props.design });
const design = ref({ ...savedDesign.value });
const selected = computed(() => props.releases[mainRelease(props.releases, design.value.featured)]);
const shopError = computed(() => !!design.value.shop && !storeLink(design.value.shop));
const automatic = computed(() => tr('Automatic', 'Automat', 'Automático', 'Automatique'));
const swatches = computed(() => ({
  auto: automatic.value, scarlet: tr('Scarlet','Stacojiu','Escarlata','Écarlate'),
  coast: tr('Coast','Litoral','Costa','Côte'), mint: tr('Mint','Mentă','Menta','Menthe'),
  ink: tr('Ink','Cerneală','Tinta','Encre'),
}));
const name = ref(saved.value.name);
const bio = ref(saved.value.bio ?? '');
const profile = computed(() => ({ name: name.value.trim(), bio: bio.value.trim() || null }));
const dirty = computed(() => JSON.stringify(design.value) !== JSON.stringify(savedDesign.value) || profile.value.name !== saved.value.name || profile.value.bio !== saved.value.bio);
const url = ref(props.url);
const publicUrl = computed(() => url.value ? new URL(url.value, location.origin).href : '');
const consent = ref(false);
const preview = ref<HTMLDialogElement>();
const showing = ref(false);
const busy = ref(false);
const failure = ref('');
const error = computed(() => {
  switch (failure.value) {
    case '': return '';
    case 'The name field is required.':
      return tr('Artist name is required.', 'Numele de artist este obligatoriu.', 'El nombre artístico es obligatorio.', 'Le nom d’artiste est obligatoire.');
    case 'Session unavailable. Reload the page.':
      return tr('Session unavailable. Reload the page.', 'Sesiune indisponibilă. Reîncarcă pagina.', 'Sesión no disponible. Recarga la página.', 'Session indisponible. Rechargez la page.');
    case 'Session expired. Reload the page.':
      return tr('Session expired. Reload the page.', 'Sesiunea a expirat. Reîncarcă pagina.', 'La sesión ha caducado. Recarga la página.', 'La session a expiré. Rechargez la page.');
    case 'Sign in again.':
      return tr('Sign in again.', 'Autentifică-te din nou.', 'Vuelve a iniciar sesión.', 'Reconnectez-vous.');
    case 'Too many requests. Try again later.':
      return tr('Too many requests. Try again later.', 'Prea multe cereri. Încearcă mai târziu.', 'Demasiadas solicitudes. Inténtalo más tarde.', 'Trop de requêtes. Réessayez plus tard.');
    case 'Service temporarily unavailable.':
      return tr('Service temporarily unavailable.', 'Serviciul este temporar indisponibil.', 'Servicio temporalmente no disponible.', 'Service temporairement indisponible.');
    default: return tr('Could not update the website.', 'Nu s-a putut actualiza site-ul.', 'No se pudo actualizar el sitio web.', 'Impossible de mettre à jour le site.');
  }
});
const actionDone = ref<'save' | 'publish' | 'unpublish' | ''>('');
const notice = computed(() => {
  switch (actionDone.value) {
    case 'save': return tr('Profile saved.', 'Profil salvat.', 'Perfil guardado.', 'Profil enregistré.');
    case 'publish': return tr('Your website is live.', 'Site-ul tău este public.', 'Tu sitio web está publicado.', 'Votre site est en ligne.');
    case 'unpublish': return tr('Website unpublished. The old link no longer works.', 'Site retras. Vechiul link nu mai funcționează.', 'Sitio retirado. El enlace anterior ya no funciona.', 'Site retiré. L’ancien lien ne fonctionne plus.');
    default: return '';
  }
});

function openPreview() {
  showing.value = true;
  preview.value?.showModal();
}

async function change(action: 'save' | 'publish' | 'unpublish') {
  if (busy.value) return;
  busy.value = true;
  failure.value = actionDone.value = '';
  try {
    if (action === 'save') {
      const result = await request<Pick<ArtistSite, 'profile'> & { url: string | null }>('/api/v1/artist', 'PUT', { ...profile.value, design: design.value });
      savedDesign.value = { ...design.value };
      saved.value = result.profile;
      name.value = result.profile.name;
      bio.value = result.profile.bio ?? '';
      url.value = result.url;
    } else {
      const publish = action === 'publish';
      const result = await request<{ url: string | null }>('/api/v1/artist/publish', publish ? 'POST' : 'DELETE',
        publish ? { publication_consent: consent.value } : undefined);
      url.value = result.url;
    }
    actionDone.value = action;
    consent.value = false;
  } catch (e) {
    failure.value = e instanceof Error && e.message || 'unknown';
  } finally {
    busy.value = false;
  }
}
</script>

<template>
  <Head :title="tr('Artist website', 'Site de artist', 'Sitio web del artista', 'Site de l’artiste')" />
  <main class="editor">
    <header>
      <a href="/workspace"><ArrowLeft :size="18" /> {{ tr('Workspace', 'Spațiu de lucru', 'Espacio de trabajo', 'Espace de travail') }}</a>
      <a href="/workspace/site"><Globe :size="18" /> Site builder</a>
      <LanguagePicker v-if="!showing" />
      <button class="secondary" :disabled="!profile.name || busy" @click="openPreview"><Eye :size="18" /> {{ tr('Preview', 'Previzualizare', 'Vista previa', 'Aperçu') }}</button>
    </header>
    <h1>{{ tr('Artist website', 'Site de artist', 'Sitio web del artista', 'Site de l’artiste') }}</h1>
    <p v-if="error" role="alert">{{ error }}</p>
    <p v-if="notice" role="status">{{ notice }}</p>
    <div class="columns">
      <form @submit.prevent="change('save')" @input="actionDone = ''; consent = false">
        <h2>{{ tr('Profile', 'Profil', 'Perfil', 'Profil') }}</h2>
        <label for="artist-name">{{ tr('Artist name', 'Nume de artist', 'Nombre artístico', 'Nom d’artiste') }}</label>
        <input id="artist-name" v-model="name" :disabled="busy" maxlength="120" required aria-describedby="name-note" />
        <p id="name-note">{{ tr('This name also appears on your published Hubs and events.', 'Acest nume apare și pe paginile Hub și la evenimentele publicate.', 'Este nombre también aparece en tus Hubs y eventos publicados.', 'Ce nom apparaît aussi sur vos Hubs et événements publiés.') }}</p>
        <label for="artist-bio">{{ tr('Bio', 'Biografie', 'Biografía', 'Biographie') }}</label>
        <textarea id="artist-bio" v-model="bio" :disabled="busy" maxlength="1200" rows="6" />
        <p class="counter">{{ bio.length }} / 1200</p>
        <fieldset :disabled="busy">
          <legend>{{ tr('Art direction','Direcție vizuală','Dirección visual','Direction artistique') }}</legend>
          <a v-if="site" href="/workspace/site">Site builder <ArrowUpRight :size="16" /></a>
          <template v-else>
          <div class="sample" :style="theme(selected?.identity,design)">
            <b>{{ profile.name || 'Sleeve' }}</b><span>{{ selected?.title }}</span>
          </div>
          <label>{{ tr('Main release','Lansarea principală','Lanzamiento principal','Sortie principale') }}
            <select v-model="design.featured">
              <option :value="null">{{ tr('Latest published Hub','Ultimul Hub publicat','Último Hub publicado','Dernier Hub publié') }}</option>
              <option v-for="r in releases" :key="r.url" :value="r.url">{{ r.title }}</option>
            </select>
          </label>
          <div class="choices">
            <label v-for="(label,key) in swatches" :key="key">
              <input type="radio" name="palette" v-model="design.palette" :value="key" />
              <i :style="{background:key==='auto' ? theme(selected?.identity)['--signal'] : colors[key]}" />{{ label }}
            </label>
          </div>
          <label>{{ tr('Typography','Tipografie','Tipografía','Typographie') }}
            <select v-model="design.font"><option value="auto">{{ automatic }}</option><option value="display">Manrope</option><option value="serif">Georgia</option><option value="mono">Mono</option></select>
          </label>
          <label>{{ tr('First section','Prima secțiune','Primera sección','Première rubrique') }}
            <select v-model="design.layout"><option value="music">{{ tr('Music','Muzică','Música','Musique') }}</option><option value="tour">{{ tr('Shows','Concerte','Conciertos','Concerts') }}</option><option value="bio">{{ tr('Bio','Biografie','Biografía','Biographie') }}</option></select>
          </label>
          <label class="consent"><input type="checkbox" v-model="design.popup" />{{ tr('Release pop-up · once per session','Anunț lansare · o dată pe sesiune','Anuncio de lanzamiento · una vez por sesión','Annonce de sortie · une fois par session') }}</label>
          </template>
          <label>{{ tr('Merch link','Link magazin','Enlace de tienda','Lien boutique') }}
            <input type="url" v-model.trim="design.shop" placeholder="https://artist.bandcamp.com/merch" maxlength="300" :aria-invalid="shopError" />
          </label>
          <p :class="{danger:shopError}">{{ tr('Direct store links only','Doar linkuri directe','Solo enlaces directos','Liens directs uniquement') }}: Bandcamp /merch · myshopify.com/products/… · bigcartel.com/product/…</p>
        </fieldset>
        <button :disabled="busy || !dirty || !profile.name || shopError"><Save :size="18" /> {{ url
          ? tr('Save live changes', 'Salvează modificările pe site', 'Guardar cambios en el sitio público', 'Enregistrer les modifications en ligne')
          : tr('Save profile', 'Salvează profilul', 'Guardar perfil', 'Enregistrer le profil') }}</button>
      </form>
      <section>
        <h2>{{ url ? tr('Published', 'Publicat', 'Publicado', 'Publié') : tr('Private', 'Privat', 'Privado', 'Privé') }}</h2>
        <p>{{ tr('Only published release Hubs and events appear here. The list updates automatically.', 'Aici apar doar paginile Hub ale lansărilor și evenimentele publicate. Lista se actualizează automat.', 'Aquí solo aparecen los Hubs de lanzamientos y los eventos publicados. La lista se actualiza automáticamente.', 'Seuls les Hubs de sorties et les événements publiés apparaissent ici. La liste se met à jour automatiquement.') }}</p>
        <div class="counts">
          <a href="/workspace">{{ tr('Releases', 'Lansări', 'Lanzamientos', 'Sorties') }} <b>{{ releases.length }}</b></a>
          <a href="/workspace/tickets">{{ tr('Events', 'Evenimente', 'Eventos', 'Événements') }} <b>{{ events.length }}</b></a>
        </div>
        <template v-if="url">
          <a class="site-link" :href="url" target="_blank" rel="noopener noreferrer">{{ publicUrl }} <ArrowUpRight :size="18" /></a>
          <p>{{ tr('Unpublishing retires this link. Your Hubs and events stay live.', 'Dacă retragi site-ul, acest link nu va mai funcționa. Paginile Hub și evenimentele rămân publice.', 'Al retirar el sitio, este enlace dejará de funcionar. Tus Hubs y eventos seguirán publicados.', 'Le retrait du site désactive ce lien. Vos Hubs et événements restent en ligne.') }}</p>
          <button class="secondary danger" :disabled="busy" @click="change('unpublish')">{{ tr('Unpublish website', 'Retrage site-ul', 'Retirar sitio web', 'Retirer le site') }}</button>
        </template>
        <template v-else>
          <p v-if="dirty || !saved.name">{{ tr('Save your profile before publishing.', 'Salvează profilul înainte de publicare.', 'Guarda tu perfil antes de publicar.', 'Enregistrez votre profil avant de publier.') }}</p>
          <label class="consent">
            <input v-model="consent" type="checkbox" :disabled="busy || dirty || !saved.name" />
            {{ tr('Make my profile public and link this site from my release Hubs.', 'Fă-mi profilul public și adaugă un link către acest site pe paginile Hub ale lansărilor mele.', 'Haz público mi perfil y añade un enlace a este sitio en mis Hubs de lanzamientos.', 'Rendre mon profil public et ajouter un lien vers ce site sur les Hubs de mes sorties.') }}
          </label>
          <button :disabled="busy || dirty || !saved.name || !consent" @click="change('publish')"><Globe :size="18" /> {{ tr('Publish website', 'Publică site-ul', 'Publicar sitio web', 'Publier le site') }}</button>
        </template>
      </section>
    </div>
    <dialog ref="preview" :aria-label="tr('Artist website preview', 'Previzualizarea site-ului de artist', 'Vista previa del sitio web del artista', 'Aperçu du site de l’artiste')" @close="showing = false">
      <div class="bar">
        <b>{{ dirty
          ? tr('Preview with unsaved edits', 'Previzualizare cu modificări nesalvate', 'Vista previa con cambios sin guardar', 'Aperçu avec modifications non enregistrées')
          : tr('Website preview', 'Previzualizarea site-ului', 'Vista previa del sitio web', 'Aperçu du site') }}</b>
        <button autofocus class="secondary" @click="preview?.close()"><X :size="18" /> {{ tr('Close', 'Închide', 'Cerrar', 'Fermer') }}</button>
      </div>
      <Artist v-if="showing && site" v-bind="site" :design="design" preview :profile="profile" :city-url="null" />
      <Artist v-else-if="showing" :design="design" preview :profile="profile" :releases="releases" :events="events" />
    </dialog>
  </main>
</template>

<style scoped>
fieldset{min-width:0;margin-top:28px}legend{font-size:1.35rem;font-weight:800;margin-bottom:12px}
select{display:block;width:100%;font-weight:600;border:1px solid #9ab0cc;border-radius:6px;background: var(--card);padding:10px;margin-top:6px}
.sample{display:grid;gap:18px;padding:22px;background:var(--paper);color:var(--ink);border-left:10px solid var(--signal);overflow-wrap:anywhere}
.sample b{font:var(--slant) var(--weight) 2rem/1.1 var(--display)}.sample span{color:var(--highlight)}
.choices{display:flex;gap:12px;flex-wrap:wrap}.choices label{position:relative;display:grid;justify-items:center;gap:6px;cursor:pointer;font-size:13px}
.choices i{height:34px;width:34px;border-radius:50%;border:1px solid #0002}.choices input{position:absolute;opacity:0;inset:0;cursor:pointer}
.choices input:checked+i{outline:2px solid var(--foreground);outline-offset:3px}.choices input:focus-visible+i{outline:3px dashed var(--deep-blue);outline-offset:3px}

.editor { width:min(1050px, 90%); margin:auto; padding:26px 0 80px; }
header, .bar, .counts a, button, a, .consent { display:flex; align-items:center; gap:10px; }
header, .bar { flex-wrap:wrap; }
header, .bar, .counts a { justify-content:space-between; }
h1, h2 { letter-spacing:0; }
h1 { margin:42px 0 28px; font-size:2.25rem; }
h2 { margin-bottom:18px; }
.columns { display:grid; grid-template-columns:1.45fr 1fr; gap:42px; }
form, section { min-width:0; padding-top:24px; border-top:2px solid var(--navy); }
label { display:block; font-weight:800; margin:18px 0 8px; }
input:not([type=checkbox]), textarea { display:block; width:100%; border:1px solid #9ab0cc; padding:12px; border-radius:6px; background: var(--card); }
input[type=checkbox] { width:20px; height:20px; flex-shrink:0; accent-color:var(--ring); }
textarea { resize:vertical; }
p { margin:8px 0; color:var(--muted-foreground); }
.counter { text-align:right; font-size:.8rem; }
.counts { margin:18px 0; }
.counts a { border-bottom:1px solid var(--border); }
.consent { font-weight:600; }
a { min-height:44px; color:var(--deep-blue); font-weight:800; }
a:hover, .site-link { text-decoration:underline; }
.site-link { overflow-wrap:anywhere; }
button { padding:10px 16px; border-radius:8px; min-height:44px; font-weight:800; background:var(--navy); color:white; border:1px solid; }
form button, section button { margin-top:16px; }
.secondary { background: var(--card); color: var(--foreground); }
button:hover:not(:disabled) { background: #234f87; color:white; }
button:disabled { opacity:.5; }
.danger, [role=alert] { color:var(--destructive); background:var(--error-bg); }
[role=status] { color:var(--success); }
[role] { margin-bottom:24px; font-weight:700; }
dialog { width:100%; height:100dvh; max-width:none; max-height:none; overscroll-behavior:contain; }
.bar { background: var(--card); padding:8px 5%; position:sticky; top:0; z-index:2; }
@media (max-width:740px) {
  .columns { grid-template-columns:1fr; }
  h1 { font-size:1.8rem; margin:26px 0; }
}
</style>
