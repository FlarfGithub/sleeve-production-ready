<script setup lang="ts">
import { locale, tr } from '@/lib/i18n';
import { onMounted, onBeforeUnmount, ref, watch } from 'vue';
import { apiClient } from '../../api/apiClient';
import { loadCaptcha } from '../../api/hcaptcha';

const token = defineModel<string>({ required: true });
const container = ref<HTMLElement>();
const error = ref<'failed' | 'unavailable' | 'configuration' | 'connection' | ''>('');
const loading = ref(false);
let widget: string | undefined;
let disposed = false;
function remove() {
  if (widget !== undefined) window.hcaptcha?.remove(widget);
  widget = undefined;
}
async function render() {
  remove();
  token.value = error.value = '';
  loading.value = true;
  try {
    const { site_key } = await apiClient.captcha();
    if (disposed) return;
    const sdk = await loadCaptcha();
    if (!container.value || disposed) return;
    const options = {
      hl: locale.value,
      sitekey: site_key,
      size: container.value.clientWidth < 310 ? 'compact' as const : 'normal' as const,
      callback: (value: string) => { token.value = value; error.value = ''; },
      'expired-callback': () => { token.value = ''; },
      'error-callback': () => { token.value = ''; error.value = 'failed'; },
    };
    widget = sdk.render(container.value, options);
  } catch (e) {
    if (disposed) return;
    const message = e instanceof Error ? e.message : '';
    error.value = message === 'hCaptcha nu este configurat.' ? 'configuration'
      : message === 'hCaptcha nu s-a încărcat. Verifică conexiunea.' ? 'connection' : 'unavailable';
  }
  finally { loading.value = false; }
}
onMounted(render);
watch(locale, () => { if (widget !== undefined) render(); });
onBeforeUnmount(() => { disposed = true; remove(); });
</script>
<template>
  <div ref="container"></div>
  <p v-if="loading">{{ tr('Loading hCaptcha…', 'Se încarcă hCaptcha…', 'Cargando hCaptcha…', 'Chargement de hCaptcha…') }}</p>
  <p v-if="error" role="alert">
    <template v-if="error === 'failed'">{{ tr('hCaptcha verification failed.', 'Verificarea hCaptcha a eșuat.', 'La verificación de hCaptcha ha fallado.', 'La vérification hCaptcha a échoué.') }}</template>
    <template v-else-if="error === 'configuration'">{{ tr('hCaptcha is not configured.', 'hCaptcha nu este configurat.', 'hCaptcha no está configurado.', 'hCaptcha n’est pas configuré.') }}</template>
    <template v-else-if="error === 'connection'">{{ tr('hCaptcha could not load. Check your connection.', 'hCaptcha nu s-a încărcat. Verifică conexiunea.', 'No se pudo cargar hCaptcha. Comprueba tu conexión.', 'Impossible de charger hCaptcha. Vérifie ta connexion.') }}</template>
    <template v-else>{{ tr('hCaptcha unavailable.', 'hCaptcha indisponibil.', 'hCaptcha no disponible.', 'hCaptcha indisponible.') }}</template>
  </p>
  <button v-if="error" type="button" @click="render">{{ tr('Retry verification', 'Reîncearcă verificarea', 'Reintentar la verificación', 'Réessayer la vérification') }}</button>
</template>
