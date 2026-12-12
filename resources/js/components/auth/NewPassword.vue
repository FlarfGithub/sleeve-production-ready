<script setup lang="ts">
import { tr } from '@/lib/i18n';
const password = defineModel<string>('password', { required: true });
const confirmation = defineModel<string>('confirmation', { required: true });
</script>
<template>
  <label>{{ tr('New password', 'Parolă nouă', 'Nueva contraseña', 'Nouveau mot de passe') }}<input v-model="password" type="password" autocomplete="new-password" minlength="12" required /></label>
  <p>{{ tr('At least 12 characters, including uppercase and lowercase letters, a number and a symbol.', 'Minimum 12 caractere, cu litere mari și mici, o cifră și un simbol.', 'Al menos 12 caracteres con mayúsculas, minúsculas, un número y un símbolo.', 'Au moins 12 caractères, dont une majuscule, une minuscule, un chiffre et un symbole.') }}</p>
  <label>{{ tr('Confirm password', 'Confirmă parola', 'Confirmar contraseña', 'Confirme ton mot de passe') }}<input v-model="confirmation" type="password" autocomplete="new-password" required /></label>
  <p v-if="confirmation && password !== confirmation" role="alert">{{ tr('Passwords do not match.', 'Parolele nu coincid.', 'Las contraseñas no coinciden.', 'Les mots de passe ne correspondent pas.') }}</p>
</template>
