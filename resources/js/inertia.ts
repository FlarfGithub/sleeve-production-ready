import { createInertiaApp } from "@inertiajs/vue3";
import { createApp, h, defineComponent, type DefineComponent } from "vue";
import App from "./App.vue";
import "./style.css";

// The hash routes belong to the same workspace. Keep its local media and
// editor state mounted when Inertia restores a page from browser history.
const SleevePage: DefineComponent = defineComponent({
  layout: App,
  render: () => null,
});

const pages = import.meta.glob<{ default: DefineComponent }>([
  './pages/Albums.vue', './pages/Artist.vue', './pages/ArtistSettings.vue',
  './pages/Workspace.vue', './pages/Marketing.vue', './pages/Auth.vue',
  './pages/DistributionWorkspace.vue',
  './pages/Hub.vue', './pages/PublicEvent.vue', './pages/TicketsWorkspace.vue',
  './pages/ShowsWorkspace.vue', './pages/PublicShow.vue', './pages/SiteBuilder.vue', './pages/MerchWorkspace.vue',
]);

createInertiaApp({
  resolve: async (name) => {
    if (name === 'Sleeve') return SleevePage;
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
