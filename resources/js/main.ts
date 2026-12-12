import { createApp } from "vue";
import App from "./App.vue";
import LoadingScreen from "./components/LoadingScreen.vue";
import { api } from "./data";
import demo from "../../contracts/demo.json";
import "./style.css";
import { initTheme } from './lib/themeMode';
initTheme();

async function start() {
  const offline = import.meta.env.MODE !== "api";
  if (offline) {
    createApp(App, { initial: demo, offline }).mount("#app");
    return;
  }
  const element = document.getElementById("app")!;
  const loading = createApp(LoadingScreen);
  loading.mount(element);
  try {
    const initial = await api.load();
    loading.unmount();
    createApp(App, { initial, offline }).mount(element);
  } catch {
    loading.unmount();
    const failed = createApp(LoadingScreen, {
      error: true,
      onRetry: () => {
        failed.unmount();
        void start();
      },
    });
    failed.mount(element);
  }
}
void start();
