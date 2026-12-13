import { createInertiaApp } from "@inertiajs/vue3";
import { createApp, h, defineComponent, type DefineComponent } from "vue";
import "./style.css";
import AuthenticatedLayout from './layouts/AuthenticatedLayout.vue';
import { initTheme } from './lib/themeMode';
initTheme();

// Keep the local demo's hash navigation and editor state mounted across history restores.
let sleevePage: Promise<DefineComponent> | undefined;

const pages = import.meta.glob<{ default: DefineComponent }>([
  './pages/Albums.vue', './pages/Artist.vue', './pages/ArtistSettings.vue',
  './pages/Workspace.vue', './pages/Marketing.vue', './pages/Auth.vue',
  './pages/Promotion.vue',
  './pages/DistributionWorkspace.vue', './pages/Royalties.vue',
  './pages/Hub.vue', './pages/PublicEvent.vue', './pages/TicketsWorkspace.vue',
  './pages/TicketPlanet.vue', './pages/ShowsWorkspace.vue', './pages/PublicShow.vue', './pages/SiteBuilder.vue', './pages/MerchWorkspace.vue',
  './pages/Account.vue', './pages/Subscription.vue',
]);

const authenticatedPages = new Set([
  'Workspace', 'Albums', 'DistributionWorkspace', 'Royalties', 'ArtistSettings', 'Promotion',
  'TicketsWorkspace', 'SiteBuilder', 'MerchWorkspace', 'Account', 'Subscription',
]);

createInertiaApp({
  resolve: async (name) => {
    if (name === 'Sleeve') {
      sleevePage ??= import('./App.vue').then(({ default: layout }) =>
        defineComponent({ layout, render: () => null }),
      );
      return sleevePage;
    }
    const load = pages[`./pages/${name}.vue`];
    if (!load) throw new Error('Unknown page: ' + name);
    const page = (await load()).default;
    if (authenticatedPages.has(name)) page.layout = AuthenticatedLayout;
    return page;
  },
  setup({ el, App, props, plugin }) {
    createApp({ render: () => h(App, props) })
      .use(plugin)
      .mount(el!);
  },
});
