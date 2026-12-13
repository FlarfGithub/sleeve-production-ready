<script setup lang="ts">
import { ArrowUp, ArrowUpRight } from '@lucide/vue';
import { tr } from '@/lib/i18n';
import LegalLinks from './LegalLinks.vue';

defineProps<{ current: string; workspaceUrl: string | null; workspaceLabel: string }>();
</script>

<template>
  <footer id="footer">
    <div class="inner">
      <div class="columns">
        <div class="identity">
          <a class="wordmark" href="/" aria-label="Sleeve"><i aria-hidden="true"></i>sleeve<span>.</span></a>
          <p>{{ tr('Independent by nature.', 'Independent prin natură.', 'Independiente por naturaleza.', 'Indépendant par nature.') }}</p>
        </div>
        <nav aria-labelledby="explore-title">
          <h2 id="explore-title">{{ tr('Explore','Explorează','Explora','Explorer') }}</h2>
          <a href="/studio">Sleeve Studio</a>
          <a href="/jackpot">Jackpot Engine</a>
          <a href="/tickets">Sleeve Tickets</a>
        </nav>
        <nav aria-labelledby="artists-title">
          <h2 id="artists-title">{{ tr('For artists','Pentru artiști','Para artistas','Pour les artistes') }}</h2>
          <a href="/distribution">{{ tr('Distribution','Distribuție','Distribución','Distribution') }}</a>
          <a href="/pricing">{{ tr('Plans','Abonamente','Planes','Offres') }}</a>
          <a :href="workspaceUrl ?? '/login'">{{ workspaceUrl ? workspaceLabel : tr('Artist access','Acces artiști','Acceso para artistas','Accès artistes') }} <ArrowUpRight :size="15" aria-hidden="true" /></a>
        </nav>
        <a class="up" href="#top" :title="tr('Back to top','Înapoi sus','Volver arriba','Haut de page')" :aria-label="tr('Back to top','Înapoi sus','Volver arriba','Haut de page')"><ArrowUp :size="19" /></a>
      </div>
      <div class="base">
        <span>© {{ new Date().getFullYear() }} Sleeve Studio</span>
        <LegalLinks :current="current" />
      </div>
    </div>
  </footer>
</template>

<style scoped>
footer {background:#09182c;color:#c1d2e6;letter-spacing:0;border-top:1px solid #ffffff20}
.inner {max-width:1450px;margin:auto;padding:46px clamp(18px,6vw,88px) 20px}
.columns {display:grid;grid-template-columns:2fr 1fr 1fr auto;align-items:start;gap:32px}
a {display:inline-flex;align-items:center;gap:5px;text-decoration:none;min-height:36px;font-size:14px;font-weight:600}
a:focus-visible {outline:2px solid #89cbff;outline-offset:4px}
.wordmark {gap:0;font-size:44px;line-height:1.2;color:white;font-weight:850}
.wordmark span {color:#9dd6ff}
.wordmark i {position:relative;display:grid;place-items:center;margin-right:14px;width:46px;aspect-ratio:1;border:1px solid #83abc9;border-radius:50%;background:repeating-radial-gradient(circle,#101e37 0 2px,#456387 2px 3px)}
.wordmark i:before {content:'';width:17px;aspect-ratio:1;background:#ff9876;border-radius:50%;border:2px solid #09182c}
.wordmark i:after {content:'';position:absolute;width:3px;height:3px;background:#09182c;border-radius:50%}
p {font-size:14px;margin:10px 0}
nav {display:grid;justify-items:start;overflow-wrap:anywhere}
h2 {font-size:14px;line-height:1.6;margin-bottom:10px;font-weight:800;color:white;letter-spacing:0}
.up {width:44px;height:44px;border-radius:50%;border:1px solid #69819d;justify-content:center}
.up:hover {background:#203754}
#footer nav a,#footer .identity p {color:#c1d2e6}
#footer nav a:hover,a:hover {color:white}
.base {display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:8px 22px;margin-top:34px;padding-top:18px;border-top:1px solid #ffffff30;font-size:13px}
@media(prefers-reduced-motion:no-preference) {
  nav a,.up {transition:color .2s,background .2s,transform .2s}
  nav a:hover {transform:translateX(3px)}
  .up:hover {transform:translateY(-3px)}
}
@media(max-width:760px) {
  .inner {padding-block:28px 20px}
  .columns {position:relative;grid-template-columns:repeat(2,minmax(0,1fr));gap:20px 14px}
  .identity {grid-column:1/-1;padding-right:48px}
  .wordmark {font-size:33px}
  .wordmark i {width:36px;margin-right:10px}
  .up {position:absolute;top:0;right:0}
  .base {margin-top:22px;flex-direction:column-reverse;align-items:start}
  nav a {min-height:42px;font-size:13px}
  nav svg {flex:none}
}
</style>
