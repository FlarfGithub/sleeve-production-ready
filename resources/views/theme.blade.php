{{-- Standalone pages do not load the Vue entrypoint. Share its saved preference. --}}
<script>
(() => {
    const key = 'sleeve:theme';
    let mode;
    try { mode = localStorage.getItem(key); } catch {}
    if (!['light', 'dark'].includes(mode)) mode = matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light';
    const apply = () => {
        document.documentElement.style.colorScheme = mode;
        document.documentElement.dataset.theme = mode;
        const toggle = document.querySelector('[data-theme-toggle]');
        if (toggle) toggle.textContent = mode === 'dark' ? 'Light' : 'Dark';
    };
    apply();
    document.addEventListener('DOMContentLoaded', () => {
        apply();
        document.querySelector('[data-theme-toggle]')?.addEventListener('click', () => {
            mode = mode === 'dark' ? 'light' : 'dark';
            try { localStorage.setItem(key, mode); } catch {}
            apply();
        });
    });
})();
</script>
<style>
:root {
    --background:#f6f7fa; --foreground:#10213e; --card:white; --border:#cbd8e9; --muted:#eef1f5;
    --hint:#50637d; --link:#173f79; --danger:#a3213b; --success:#126344; --warning:#834913;
}
:root[data-theme="dark"] {
    --background:#101216; --foreground:#f2f4f8; --card:#1a1e25; --border:#4c596b; --muted:#242a34;
    --hint:#b0baca; --link:#95c5ff; --danger:#ff94a4; --success:#86e2b2; --warning:#ffcd85;
}
</style>
