<script setup lang="ts">
import { tr } from '@/lib/i18n';

defineProps<{ newTab?: boolean; current?: string }>();
</script>

<template>
  <div class="legal-links">
    <a href="/terms" :aria-current="current === 'terms' ? 'page' : undefined" :target="newTab ? '_blank' : undefined" rel="noopener">{{ tr('Terms of Service','Termeni și condiții','Términos del servicio','Conditions d’utilisation') }}</a>
    <a href="/privacy" :aria-current="current === 'privacy' ? 'page' : undefined" :target="newTab ? '_blank' : undefined" rel="noopener">{{ tr('Privacy Policy','Politica de confidențialitate','Política de privacidad','Politique de confidentialité') }}</a>
  </div>
</template>

<style scoped>
.legal-links {display:flex;flex-wrap:wrap;align-items:center;gap:4px 20px;font-size:13px;line-height:1.5;letter-spacing:0}
.legal-links a {display:inline-flex;align-items:center;min-height:34px;color:inherit;text-decoration:underline;text-underline-offset:4px;text-decoration-color:color-mix(in srgb,currentColor 44%,transparent)}
.legal-links a:is(:hover,:focus-visible,[aria-current]) {text-decoration-color:currentColor}
</style>
