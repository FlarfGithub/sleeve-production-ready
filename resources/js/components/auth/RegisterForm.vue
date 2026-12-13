<script setup lang="ts">
import { tr } from '@/lib/i18n';
import { ref } from 'vue';
import { apiClient } from '../../api/apiClient';
import { useAuth } from '../../composables/useAuth';
import LegalLinks from '../LegalLinks.vue';
import CaptchaField from './CaptchaField.vue';
import NewPassword from './NewPassword.vue';

const emit = defineEmits<{ success: [message: string] }>();
const { attempt } = useAuth();
const retry = ref(0);
const form = ref({name:'', email:'', password:'', password_confirmation:'', terms_accepted:false, captcha_token:''});
function submit() {
  attempt(async () => {
    try { emit('success', (await apiClient.register(form.value)).message); }
    finally { form.value.captcha_token = ''; retry.value++; }
  });
}
</script>
<template>
  <form @submit.prevent="submit">
    <label>{{ tr('Full name', 'Nume complet', 'Nombre completo', 'Nom complet') }}<input v-model.trim="form.name" autocomplete="name" required maxlength="255" /></label>
    <label>{{ tr('Email', 'Email', 'Correo electrónico', 'E-mail') }}<input v-model.trim="form.email" type="email" autocomplete="username" required /></label>
    <NewPassword v-model:password="form.password" v-model:confirmation="form.password_confirmation" />
    <label class="check"><input v-model="form.terms_accepted" type="checkbox" required />{{ tr('I accept the Terms of Service.', 'Accept termenii și condițiile.', 'Acepto los términos del servicio.', 'J’accepte les conditions d’utilisation.') }}</label>
    <LegalLinks new-tab />
    <CaptchaField v-model="form.captcha_token" :key="retry" />
    <button class="primary" :disabled="!form.captcha_token || form.password !== form.password_confirmation">{{ tr('Create account', 'Creează cont', 'Crear cuenta', 'Créer un compte') }}</button>
  </form>
</template>
