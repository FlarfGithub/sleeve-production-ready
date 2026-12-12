import { createInertiaApp } from "@inertiajs/vue3";
import { createApp, h, defineComponent, type DefineComponent } from "vue";
import "./style.css";

// Keep the local demo's hash navigation and editor state mounted across history restores.
let sleevePage: Promise<DefineComponent> | undefined;

const pages = import.meta.glob<{ default: DefineComponent }>([
  './pages/Albums.vue', './pages/Artist.vue', './pages/ArtistSettings.vue',
  './pages/Workspace.vue', './pages/Marketing.vue', './pages/Auth.vue',
  './pages/DistributionWorkspace.vue',
  './pages/Hub.vue', './pages/PublicEvent.vue', './pages/TicketsWorkspace.vue',
  './pages/ShowsWorkspace.vue', './pages/PublicShow.vue', './pages/SiteBuilder.vue', './pages/MerchWorkspace.vue',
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
    return (await load()).default;
  },
  setup({ el, App, props, plugin }) {
    createApp({ render: () => h(App, props) })
      .use(plugin)
      .mount(el!);
  },
});
