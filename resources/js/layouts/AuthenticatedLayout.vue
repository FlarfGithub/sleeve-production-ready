<script setup lang="ts">
import { computed, ref } from 'vue';
import { onClickOutside, onKeyStroke } from '@vueuse/core';
import { usePage } from '@inertiajs/vue3';
import { tr } from '@/lib/i18n';
import LegalLinks from '@/components/LegalLinks.vue';
import LanguagePicker from '@/components/LanguagePicker.vue';
import ThemeToggle from '@/components/ThemeToggle.vue';
import { request, navigate } from '@/lib/session';

const page = usePage();
const path = computed(() => page.url.split('?')[0]);
const signingOut = ref(false);
const navigation = ref<HTMLElement>();
function closeMenu(restoreFocus = false) {
  const menu = navigation.value?.querySelector<HTMLDetailsElement>('details[open]');
  if (!menu) return;
  menu.open = false;
  if (restoreFocus) menu.querySelector('summary')?.focus();
}
onClickOutside(navigation, () => closeMenu());
onKeyStroke('Escape', () => closeMenu(true));
const groups = computed(() => [
  { title: tr('Create', 'Creație', 'Crear', 'Création'), links: [
    { href: '/workspace', label: 'Release Studio' },
    { href: '/workspace/albums', label: 'Album Engine' },
    { href: '/workspace/jackpot', label: 'Jackpot Studio' },
    { href: '/workspace/distribution', label: tr('Distribution', 'Distribuție', 'Distribución', 'Distribution') },
  ] },
  { title: tr('Promote', 'Promovare', 'Promoción', 'Promotion'), links: [
    { href: '/workspace/pitch', label: 'Playlist Pitcher' },
    { href: '/workspace/marketing', label: 'Sleeve Marketing AI' },
    { href: '/workspace/artist', label: tr('Artist website', 'Site artist', 'Sitio de artista', 'Site artiste') },
    { href: '/workspace/site', label: 'Site builder' },
    { href: '/workspace/merch', label: 'Merch studio' },
  ] },
  { title: tr('Live & account', 'Live și cont', 'Directo y cuenta', 'Live et compte'), links: [
    { href: '/tickets/artist', label: 'Sleeve Tickets' },
    { href: '/workspace/subscription', label: tr('Subscription', 'Abonament', 'Suscripción', 'Abonnement') },
    { href: '/workspace/royalties', label: tr('Royalties', 'Venituri muzicale', 'Regalías', 'Redevances') },
    { href: '/account', label: tr('Account security', 'Securitatea contului', 'Seguridad de la cuenta', 'Sécurité du compte') },
  ] },
]);
function destination(href:string){
  const release=new URLSearchParams(location.search).get('release');
  return href==='/workspace/jackpot'&&release&&/^\d+$/.test(release)?href+'?release='+release:href;
}
async function logout() {
  if (signingOut.value) return;
  signingOut.value = true;
  try {
    const result = await request<{ redirect: string }>('/api/auth/logout', 'POST');
    navigate(result.redirect);
  } catch {
    signingOut.value = false;
  }
}
</script>

<template>
  <div class="sleeve-auth-layout">
    <a class="sleeve-skip" href="#sleeve-content">{{ tr('Skip to content', 'Sari la conținut', 'Saltar al contenido', 'Aller au contenu') }}</a>
    <div class="sleeve-shell-bar">
      <a class="sleeve-shell-logo" href="/workspace" aria-label="Sleeve Studio">sleeve<span>.</span></a>
      <nav ref="navigation" class="sleeve-shell-nav" :aria-label="tr('Account navigation', 'Navigare cont', 'Navegación de cuenta', 'Navigation du compte')">
        <a href="/workspace" :aria-current="path === '/workspace' ? 'page' : undefined">Studio</a>
        <details v-for="group in groups" :key="group.title" name="sleeve-workspace-nav" class="sleeve-shell-menu">
          <summary>{{ group.title }} <span aria-hidden="true">⌄</span></summary>
          <div class="sleeve-shell-options">
            <a v-for="link in group.links" :key="link.href" :href="destination(link.href)" :aria-current="path === link.href ? 'page' : undefined">{{ link.label }}</a>
          </div>
        </details>
      </nav>
      <div class="sleeve-shell-end"><LanguagePicker /><ThemeToggle /><a href="/account" :aria-current="path === '/account' ? 'page' : undefined" class="sleeve-account-link">{{ tr('Account', 'Cont', 'Cuenta', 'Compte') }}</a></div>
    </div>
    <div id="sleeve-content" class="sleeve-auth-body" tabindex="-1"><slot /></div>
    <footer class="sleeve-shell-footer">
      <div class="sleeve-footer-heading"><a href="/workspace" class="sleeve-shell-logo">sleeve<span>.</span></a><p>{{ tr('Your music, your space.', 'Muzica ta, spațiul tău.', 'Tu música, tu espacio.', 'Ta musique, ton espace.') }}</p></div>
      <nav class="sleeve-footer-links" :aria-label="tr('Footer navigation', 'Navigare subsol', 'Navegación del pie', 'Navigation de pied de page')">
        <details v-for="group in groups" :key="group.title">
          <summary>{{ group.title }} <span aria-hidden="true">⌄</span></summary>
          <div><a v-for="link in group.links" :key="link.href" :href="destination(link.href)">{{ link.label }}</a></div>
        </details>
        <details>
          <summary>{{ tr('Help & session', 'Ajutor și sesiune', 'Ayuda y sesión', 'Aide et session') }} <span aria-hidden="true">⌄</span></summary>
          <div><a href="/">{{ tr('Public website', 'Site public', 'Sitio público', 'Site public') }}</a><a href="/account">{{ tr('Account settings', 'Setări cont', 'Ajustes de cuenta', 'Paramètres du compte') }}</a><button type="button" :disabled="signingOut" @click="logout">{{ tr('Sign out', 'Deconectare', 'Cerrar sesión', 'Déconnexion') }}</button></div>
        </details>
      </nav>
      <div class="sleeve-footer-bottom"><span>© {{ new Date().getFullYear() }} Sleeve</span><LegalLinks new-tab /><span>Creat de Stan Eric Andrei și Stan David Alexandru</span></div>
    </footer>
  </div>
</template>

<style scoped>
.sleeve-auth-layout{min-height:100vh;display:flex;flex-direction:column;background:var(--background,#f5f8fc);color: var(--foreground)}
.sleeve-auth-body{flex:1;min-width:0}
.sleeve-skip{position:absolute;left:8px;top:-100px;z-index:1000;background: var(--card);padding:10px}.sleeve-skip:focus{top:8px}
.sleeve-shell-bar{position:relative;z-index:20;display:flex;align-items:center;gap:clamp(12px,2vw,30px);padding:11px clamp(16px,3vw,42px);min-height:65px;background:var(--card);color:var(--foreground);border-bottom:1px solid var(--border);flex-wrap:wrap}
.sleeve-shell-logo{font-size:27px;font-weight:900;letter-spacing:-.08em;color:inherit;text-decoration:none;line-height:1}.sleeve-shell-logo span{color:#8acbfc}.sleeve-shell-bar .sleeve-shell-logo span{color:var(--deep-blue)}
.sleeve-shell-nav{display:flex;align-items:center;gap:8px;flex-wrap:wrap;flex:1}.sleeve-shell-nav>a,.sleeve-shell-menu>summary,.sleeve-account-link{padding:10px 12px;color:var(--foreground);text-decoration:none;border-radius:8px;font-size:13px;font-weight:750;cursor:pointer}
.sleeve-shell-menu{position:relative}.sleeve-shell-menu summary,.sleeve-footer-links summary{list-style:none}.sleeve-shell-menu summary::-webkit-details-marker,.sleeve-footer-links summary::-webkit-details-marker{display:none}
.sleeve-shell-menu summary span{margin-left:5px}.sleeve-shell-nav>a:hover,.sleeve-shell-menu>summary:hover,.sleeve-account-link:hover,.sleeve-shell-nav>[aria-current=page]{background:var(--accent);color:var(--accent-foreground)}
.sleeve-shell-options{position:absolute;top:calc(100% + 7px);left:0;min-width:205px;background: var(--card);color:var(--foreground);border:1px solid var(--border);border-radius:10px;box-shadow:0 12px 28px #081c3440;padding:7px;display:grid;gap:2px}
.sleeve-shell-menu:not([open]) .sleeve-shell-options,.sleeve-footer-links details:not([open])>div{display:none}
.sleeve-shell-options a{display:block;color:var(--foreground);padding:10px 12px;text-decoration:none;border-radius:7px;font-size:13px}.sleeve-shell-options a:hover,.sleeve-shell-options [aria-current=page]{background:var(--accent);color:var(--accent-foreground)}
.sleeve-shell-end{display:flex;align-items:center;gap:14px}.sleeve-shell-end :deep(select){max-width:145px}
.sleeve-shell-footer{background:#10243d;color:#edf4fc;padding:clamp(28px,4vw,48px) clamp(18px,4vw,60px) 20px;display:grid;gap:25px}
.sleeve-footer-heading p{color:#afc2d7;margin:12px 0 0;font-size:13px}
.sleeve-footer-links{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:18px}
.sleeve-footer-links details{border-top:1px solid #426080;padding-top:12px}.sleeve-footer-links summary{font-weight:750;cursor:pointer;display:flex;justify-content:space-between;align-items:center;gap:6px;padding:8px 0}.sleeve-footer-links details[open] summary span{transform:rotate(180deg)}
.sleeve-footer-links details>div{display:grid;gap:9px;padding:10px 0}.sleeve-footer-links a,.sleeve-footer-links button{color:#c4d6eb;text-align:left;font:inherit;font-size:13px;text-decoration:none;background:none;border:0;padding:4px 0;cursor:pointer}.sleeve-footer-links a:hover,.sleeve-footer-links button:hover{text-decoration:underline;color:white}
.sleeve-footer-bottom{align-items:center;border-top:1px solid #426080;padding-top:20px;display:flex;justify-content:space-between;gap:12px;flex-wrap:wrap;color:#b9cee2;font-size:12px}
.sleeve-shell-bar :is(a,summary,button):focus-visible,.sleeve-shell-footer :is(a,summary,button):focus-visible{outline:2px solid #9ed5ff;outline-offset:3px}
@media(max-width:850px){.sleeve-shell-end{margin-left:auto}.sleeve-shell-nav{order:3;flex-basis:100%;flex-wrap:wrap}.sleeve-shell-menu{flex:none}.sleeve-footer-links{grid-template-columns:repeat(2,minmax(0,1fr))}}
@media(max-width:480px){.sleeve-shell-bar{gap:7px}.sleeve-shell-menu:last-child .sleeve-shell-options{left:auto;right:0}.sleeve-shell-nav{gap:1px;justify-content:space-between}.sleeve-shell-nav .sleeve-shell-menu>summary,.sleeve-shell-nav>a{font-size:12px;padding:7px 4px}.sleeve-shell-end{gap:6px}.sleeve-shell-nav>a,.sleeve-shell-menu>summary,.sleeve-account-link{padding:8px}.sleeve-footer-links{grid-template-columns:1fr}}
@media(max-width:850px) {
  .sleeve-shell-nav { position:relative }
  .sleeve-shell-menu { position:static }
  .sleeve-shell-nav .sleeve-shell-menu .sleeve-shell-options {
    inset:calc(100% + 5px) 0 auto;
    min-width:0;
    max-height:60dvh;
    overflow:auto;
  }
  .sleeve-shell-options a { min-height:44px;overflow-wrap:anywhere }
}
@media(max-width:480px) {
  .sleeve-shell-nav { display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:2px 6px }
  .sleeve-shell-nav .sleeve-shell-menu>summary,.sleeve-shell-nav>a { padding:10px 8px;min-height:40px;overflow-wrap:anywhere }
  .sleeve-shell-end :deep(.sleeve-theme-toggle span) { display:none }
}
</style>
