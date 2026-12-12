import { ref } from "vue";

export const languages = { en: "English", ro: "Română", es: "Español", fr: "Français" } as const;
export type Locale = keyof typeof languages;
const key = "sleeve.locale";

export function loadLocale(value: string | null): Locale {
  return value && Object.hasOwn(languages, value) ? value as Locale : "en";
}

function preference() {
  try { return loadLocale(window.localStorage.getItem(key)); }
  catch { return "en"; }
}

export const locale = ref<Locale>(preference());
function apply(code: Locale) {
  locale.value = code;
  if (typeof document !== "undefined") document.documentElement.lang = code;
}
apply(locale.value);
if (typeof window !== "undefined") {
  window.addEventListener("storage", event => {
    if (event.key === key || event.key === null) apply(loadLocale(event.newValue));
  });
}

export function setLocale(code: string, persist: (value: Locale) => void = value => window.localStorage.setItem(key, value)) {
  const selected = loadLocale(code);
  apply(selected);
  try { persist(selected); } catch { /* Keep the current page usable without storage. */ }
}

export function tr(en: string, ro: string, es: string, fr: string): string {
  return { en, ro, es, fr }[locale.value] || en;
}
