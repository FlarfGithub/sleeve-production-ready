import { defineConfig } from "vite";
import vue from "@vitejs/plugin-vue";
import tailwind from "@tailwindcss/vite";
import { resolve } from "node:path";

// Default build emits the Inertia manifest into public/build (Laravel Cloud).
// `pnpm dev` stays the offline standalone demo served from index.html.
export default defineConfig(({ mode }) => ({
  plugins: [vue(), tailwind()],
  publicDir: false,
  resolve: { alias: { "@": resolve("resources/js") } },
  server: {
    fs: { allow: [resolve(".")] },
    proxy: Object.fromEntries(
      ["/api", "/album-demo", "/jackpot-demo", "/storage/", "/r/", "/fan/"].map(
        (prefix) => [prefix, process.env.SLEEVE_API || "http://127.0.0.1:8000"],
      ),
    ),
  },
  ...(mode === "desktop" ? { base: "./", build: { outDir: "dist-desktop" } } : {}),
  ...(mode === "inertia"
    ? {
        base: "/build/",
        build: {
          outDir: "public/build",
          emptyOutDir: true,
          manifest: "manifest.json",
          rollupOptions: { input: "resources/js/inertia.ts" },
        },
      }
    : {}),
}));
