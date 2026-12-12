<script setup lang="ts">
import { tr } from '@/lib/i18n';
import { ref } from 'vue';
import { useAuth } from '../../composables/useAuth';
import CaptchaField from './CaptchaField.vue';

const emit = defineEmits<{ success: []; navigate: [page: 'register' | 'forgot' | 'resend'] }>();
const { attempt, loading, login, verify2FA, error } = useAuth();
const email = ref(''), password = ref(''), captcha = ref(''), code = ref('');
const remember = ref(false), challenge = ref(''), retry = ref(0);
function submit() {
  attempt(async () => {
    if (challenge.value) {
      await verify2FA(challenge.value, code.value, remember.value);
    } else {
      try {
        challenge.value = await login({email: email.value, password: password.value, remember: remember.value, captcha_token: captcha.value}) || '';
        password.value = '';
      } finally { captcha.value = ''; retry.value++; }
      if (challenge.value) return;
    }
    emit('success');
  });
}
</script>
<template>
  <form @submit.prevent="submit">
    <template v-if="!challenge">
      <label>{{ tr('Email', 'Email', 'Correo electrónico', 'E-mail') }}<input v-model.trim="email" type="email" autocomplete="username" required /></label>
      <label>{{ tr('Password', 'Parolă', 'Contraseña', 'Mot de passe') }}<input v-model="password" type="password" autocomplete="current-password" required /></label>
      <label class="check"><input v-model="remember" type="checkbox" />{{ tr('Remember me for 30 days', 'Ține-mă minte 30 de zile', 'Recordarme durante 30 días', 'Se souvenir de moi pendant 30 jours') }}</label>
      <CaptchaField v-model="captcha" :key="retry" />
      <button class="primary" :disabled="loading || !captcha">{{ tr('Sign in', 'Autentificare', 'Iniciar sesión', 'Se connecter') }}</button>
      <button type="button" @click="emit('navigate', 'forgot')">{{ tr('Forgot your password?', 'Ai uitat parola?', '¿Has olvidado tu contraseña?', 'Mot de passe oublié ?') }}</button>
      <button type="button" @click="emit('navigate', 'resend')">{{ tr('Resend verification email', 'Retrimite emailul de verificare', 'Reenviar correo de verificación', 'Renvoyer l’e-mail de vérification') }}</button>
      <button type="button" @click="emit('navigate', 'register')">{{ tr('Create account', 'Creează cont', 'Crear cuenta', 'Créer un compte') }}</button>
    </template>
    <template v-else>
      <label>{{ tr('2FA or recovery code', 'Cod 2FA sau cod de recuperare', 'Código de 2FA o de recuperación', 'Code 2FA ou code de secours') }}<input v-model.trim="code" autocomplete="one-time-code" maxlength="32" required /></label>
      <button class="primary">{{ tr('Verify code', 'Verifică codul', 'Verificar código', 'Vérifier le code') }}</button>
      <button type="button" @click="challenge = ''; code = ''; error = ''">{{ tr('Back', 'Înapoi', 'Volver', 'Retour') }}</button>
    </template>
  </form>
</template>
