export type ThemeMode = 'light' | 'dark';
const themeKey = 'sleeve:theme';

export function readTheme(): ThemeMode {
  try {
    const saved = localStorage.getItem(themeKey);
    if (saved === 'dark' || saved === 'light') return saved;
  } catch { /* Storage can be disabled. */ }
  return window.matchMedia?.('(prefers-color-scheme: dark)').matches ? 'dark' : 'light';
}

export function applyTheme(mode: ThemeMode): void {
  document.documentElement.dataset.theme = mode;
  document.documentElement.classList.toggle('dark', mode === 'dark');
  document.documentElement.style.colorScheme = mode;
  try { localStorage.setItem(themeKey, mode); } catch { /* Still apply for this session. */ }
  window.dispatchEvent(new CustomEvent('sleeve-theme', { detail: mode }));
}

export function initTheme(): void { applyTheme(readTheme()); }
