export type ThemeMode = 'light' | 'dark';
const themeKey = 'sleeve:theme';

export function readTheme(): ThemeMode {
  try {
    const saved = localStorage.getItem(themeKey);
    if (saved === 'dark' || saved === 'light') return saved;
  } catch { /* Storage can be disabled. */ }
  return window.matchMedia?.('(prefers-color-scheme: dark)').matches ? 'dark' : 'light';
}

function renderTheme(mode: ThemeMode): void {
  document.documentElement.dataset.theme = mode;
  document.documentElement.classList.toggle('dark', mode === 'dark');
  document.documentElement.style.colorScheme = mode;
  window.dispatchEvent(new CustomEvent('sleeve-theme', { detail: mode }));
}

export function applyTheme(mode: ThemeMode): void {
  try { localStorage.setItem(themeKey, mode); } catch { /* Apply for this session. */ }
  renderTheme(mode);
}

export function initTheme(): void {
  const sync = () => renderTheme(readTheme());
  sync();
  window.matchMedia?.('(prefers-color-scheme: dark)').addEventListener('change', sync);
  window.addEventListener('storage', event => {
    if (event.key === themeKey || event.key === null) sync();
  });
}
