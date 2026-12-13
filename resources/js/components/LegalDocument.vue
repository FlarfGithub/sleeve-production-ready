<script setup lang="ts">
import { computed } from 'vue';
import { Head } from '@inertiajs/vue3';
import { locale, tr } from '@/lib/i18n';
import { terms, privacy } from '@/lib/legal';

const props = defineProps<{ kind: 'terms' | 'privacy'; operator?: string | null; contact?: string | null }>();
const title = computed(() => props.kind === 'terms'
  ? tr('Terms of Service','Termeni și condiții','Términos del servicio','Conditions d’utilisation')
  : tr('Privacy Policy','Politica de confidențialitate','Política de privacidad','Politique de confidentialité'));
const sections = computed(() => props.kind === 'terms' ? terms() : privacy());
const date = computed(() => new Intl.DateTimeFormat(locale.value, { dateStyle:'long', timeZone:'UTC' }).format(new Date('2026-12-13')));
</script>

<template>
  <Head :title="title + ' · Sleeve Studio'" />
  <main class="document">
    <div class="sheet">
      <header>
        <span>Sleeve Studio · {{ tr('Hackstage prototype','Prototip Hackstage','Prototipo Hackstage','Prototype Hackstage') }}</span>
        <h1>{{ title }}</h1>
        <p>{{ tr('Updated','Actualizat la','Actualizado el','Mise à jour le') }} <time datetime="2026-12-13">{{ date }}</time></p>
      </header>
      <div class="reading">
        <nav aria-labelledby="contents">
          <h2 id="contents">{{ tr('On this page','Cuprins','En esta página','Sommaire') }}</h2>
          <a v-for="(entry,index) in sections" :key="entry.id" :href="'#' + entry.id">
            <span aria-hidden="true">0{{ index+1 }}</span>{{ entry.title }}
          </a>
          <a href="#contact"><span aria-hidden="true">{{ String(sections.length + 1).padStart(2, '0') }}</span>{{ tr('Contact','Contact','Contacto','Contact') }}</a>
        </nav>
        <article>
          <section v-for="entry in sections" :id="entry.id" :key="entry.id" tabindex="-1">
            <h2>{{ entry.title }}</h2>
            <p>{{ entry.text }}</p>
          </section>
          <section id="contact" tabindex="-1">
            <h2>{{ tr('Contact','Contact','Contacto','Contact') }}</h2>
            <p v-if="operator">{{ operator }}</p>
            <p v-if="contact"><a :href="'mailto:'+contact">{{ contact }}</a></p>
            <p v-else>{{ tr(
              'For questions about your rights or personal data, contact the Sleeve team through the organizer who gave you access to the Hackstage prototype.',
              'Pentru întrebări despre drepturile tale sau datele personale, contactează echipa Sleeve prin organizatorul care ți-a oferit acces la prototipul Hackstage.',
              'Para consultas sobre tus derechos o datos personales, contacta con el equipo de Sleeve a través de quien te dio acceso al prototipo Hackstage.',
              'Pour toute question concernant vos droits ou vos données personnelles, contactez l’équipe Sleeve via la personne qui vous a donné accès au prototype Hackstage.'
            ) }}</p>
          </section>
        </article>
      </div>
    </div>
  </main>
</template>

<style scoped>
.document {color:var(--foreground);background:var(--background);letter-spacing:0;overflow-wrap:anywhere;hyphens:auto}
.sheet {max-width:1150px;margin:auto;padding:56px 32px 72px}
header {border-bottom:1px solid var(--border);padding-bottom:32px;margin-bottom:36px}
header span {font-size:14px;color:var(--deep-blue);font-weight:800}
h1,h2 {font-weight:850;letter-spacing:0;line-height:1.22;text-wrap:balance}
h1 {margin:12px 0 16px;font-size:46px}
h2 {font-size:22px;margin-bottom:12px}
header p {font-size:14px;color:var(--muted-foreground)}
.reading {display:grid;grid-template-columns:minmax(0,1fr) minmax(0,2.4fr);gap:8%}
nav h2 {font-size:16px}
nav a {display:flex;gap:12px;font-size:14px;font-weight:650;line-height:1.5;min-height:42px;align-items:baseline;padding-block:9px}
nav span {color:var(--muted-foreground);font-variant-numeric:tabular-nums;font-size:12px}
section {scroll-margin:28px}
section+section {margin-top:32px;padding-top:28px;border-top:1px solid var(--border)}
article p {line-height:1.8;font-size:16px}
article a,nav a:hover {color:var(--deep-blue);text-decoration:underline;text-underline-offset:4px}
a:focus-visible {outline:2px solid var(--ring);outline-offset:3px}
@media(max-width:760px) {
  .sheet {padding:32px 20px 44px}
  header {margin-bottom:20px;padding-bottom:22px}
  h1 {font-size:32px}
  h2 {font-size:20px}
  .reading {grid-template-columns:minmax(0,1fr);gap:28px}
  nav a {min-height:44px}
}
@media(max-width:380px) {h1 {font-size:26px}}
</style>
