<script setup lang="ts">
import { computed } from 'vue';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { ChevronDown, Download, Monitor, Smartphone, Laptop } from '@lucide/vue';
import { locale, tr } from '@/lib/i18n';

type Platform = 'android' | 'linux' | 'windows' | 'linux-deb' | 'linux-rpm';
const props = defineProps<{
  packages: {platform: Platform; name: string; bytes: number; url: string}[];
  version?: string;
}>();
const formats = {
  android: { icon: Smartphone, label: 'APK', target: 'Android 8+' },
  linux: { icon: Laptop, label: 'AppImage', target: 'Linux x64' },
  'linux-deb': { icon: Laptop, label: 'DEB', target: 'Debian / Ubuntu' },
  'linux-rpm': { icon: Laptop, label: 'RPM', target: 'Fedora / openSUSE' },
  windows: { icon: Monitor, label: 'Setup.exe', target: 'Windows x64' },
};
const linux = computed(() => props.packages.filter(item => item.platform.startsWith('linux')));
const buttons = computed(() => props.packages.filter(item =>
  !item.platform.startsWith('linux') || item === linux.value[0]));
const downloadFor = computed(() => tr('Download for','Descarcă pentru','Descargar para','Télécharger pour'));
function size(bytes: number) {
  const mb = bytes >= 1_000_000;
  return new Intl.NumberFormat(locale.value, {maximumFractionDigits: 1}).format(bytes / (mb ? 1_000_000 : 1000)) + (mb ? ' MB' : ' kB');
}
</script>

<template>
  <section id="downloads" aria-labelledby="downloads-title">
    <h2 id="downloads-title"><Download :size="15" aria-hidden="true" /> Sleeve Studio
      <span>{{tr('Prototype','Prototip','Prototipo','Prototype')}} {{version}}</span>
    </h2>
    <div class="platforms">
      <template v-for="item in buttons" :key="item.platform">
        <DropdownMenu v-if="item === linux[0]">
          <DropdownMenuTrigger class="platform linux">
            <Laptop :size="20" aria-hidden="true" />
            <span>
              <small>{{ downloadFor }}</small>
              <strong>Linux <span>x64</span></strong>
              <small>{{ linux.map(pkg => formats[pkg.platform].label).join(' · ') }}</small>
            </span>
            <ChevronDown class="chevron" :size="15" aria-hidden="true" />
          </DropdownMenuTrigger>
          <DropdownMenuContent :side-offset="6" :collision-padding="10" class="w-64 max-w-[calc(100vw-20px)]">
            <DropdownMenuItem v-for="pkg in linux" :key="pkg.platform" as-child>
              <a class="package" :href="pkg.url" download>
                <Download :size="16" aria-hidden="true" />
                <span>
                  <b>{{ formats[pkg.platform].label }}</b>
                  <small>{{ formats[pkg.platform].target }}</small>
                </span>
                <small>{{ size(pkg.bytes) }}</small>
              </a>
            </DropdownMenuItem>
          </DropdownMenuContent>
        </DropdownMenu>
        <a v-else class="platform" :href="item.url" download
          :title="formats[item.platform].target+' · '+formats[item.platform].label+' · '+size(item.bytes)">
          <component :is="formats[item.platform].icon" :size="20" aria-hidden="true" />
          <span>
            <small>{{ downloadFor }}</small>
            <strong>{{item.name}} <span>{{item.platform === 'android' ? '8+' : 'x64'}}</span></strong>
            <small>{{formats[item.platform].label}} · {{size(item.bytes)}}</small>
          </span>
        </a>
      </template>
    </div>
  </section>
</template>

<style scoped>
#downloads { margin-top:24px;max-width:530px;container-type:inline-size }
h2 { font-size:13px;display:flex;align-items:center;gap:7px;line-height:1.5;font-weight:800;letter-spacing:0;margin:0 0 10px }
h2 span { margin-left:auto;font-size:11px;font-weight:650;opacity:.8 }
.platforms { display:flex;flex-wrap:wrap;gap:8px }
.platform {
  cursor:pointer;text-align:left;
  flex:1 1 140px;min-height:76px;display:flex;align-items:center;justify-content:center;gap:9px;padding:10px 6px;
  color:inherit;border:1px solid color-mix(in srgb,currentColor 30%,transparent);border-radius:8px;
  background:#08132980;text-decoration:none;transition:background .2s,border-color .2s,transform .2s;
}
[data-theme="light"] .platform { background:#ffffffad }
.platform:is(:hover,:focus-visible,[data-state=open]) { border-color:currentColor;background:#192e50;transform:translateY(-2px) }
[data-theme="light"] .platform:is(:hover,:focus-visible,[data-state=open]) { background:white }
.linux { gap:5px }
.linux[data-state=open] .chevron { transform:rotate(180deg) }
.package { min-height:50px;gap:10px;cursor:pointer;letter-spacing:0 }
.package > small { margin-left:auto }
.package small { font-size:12px }
svg { flex:none }
span { min-width:0 }
small,strong { display:block;line-height:1.35 }
strong { font-size:16px;font-weight:850 }
strong span { font-size:10px;font-weight:700;vertical-align:middle }
small { font-size:10px;font-weight:650;opacity:.83 }
@container(max-width:445px) {
  .platforms { display:grid;grid-template-columns:minmax(0,1fr);gap:6px }
  .platform { min-height:49px;justify-content:start;padding:7px 12px;gap:12px }
  .platform > span { flex:1;display:grid;grid-template-columns:1fr auto;align-items:center }
  .platform small:last-child { grid-column:2;grid-row:1/3 }
  strong { font-size:15px }
}
@container(max-width:340px) {
  .platform > span { display:block }
}
</style>
