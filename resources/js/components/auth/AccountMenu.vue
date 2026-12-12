<script setup lang="ts">
import { tr } from '@/lib/i18n';
import { computed, nextTick, onMounted, onUnmounted, ref, watch } from 'vue';
import { CircleUserRound, LogOut, ShieldCheck, X } from '@lucide/vue';
import { apiClient } from '../../api/apiClient';
import { useAuth } from '../../composables/useAuth';
import LoginForm from './LoginForm.vue';
import RegisterForm from './RegisterForm.vue';
import CaptchaField from './CaptchaField.vue';
import NewPassword from './NewPassword.vue';

const titles = computed(() => ({
  login: tr('Sign in', 'Autentificare', 'Iniciar sesión', 'Se connecter'),
  register: tr('Create account', 'Creează cont', 'Crear cuenta', 'Créer un compte'),
  forgot: tr('Forgot your password?', 'Ai uitat parola?', '¿Has olvidado tu contraseña?', 'Mot de passe oublié ?'),
  resend: tr('Resend verification', 'Retrimite verificarea', 'Reenviar verificación', 'Renvoyer le lien de vérification'),
  verify: tr('Verify your email address', 'Confirmă adresa de email', 'Verifica tu correo electrónico', 'Confirme ton adresse e-mail'),
  reset: tr('Reset password', 'Resetează parola', 'Restablecer contraseña', 'Réinitialiser le mot de passe'),
  account: tr('My account', 'Contul meu', 'Mi cuenta', 'Mon compte'),
  change: tr('Change password', 'Schimbă parola', 'Cambiar contraseña', 'Changer le mot de passe'),
  enable: tr('Enable 2FA', 'Activează 2FA', 'Activar 2FA', 'Activer la 2FA'),
  confirm: tr('Confirm setup', 'Confirmă configurarea', 'Confirmar configuración', 'Confirmer la configuration'),
  disable: tr('Disable 2FA', 'Dezactivează 2FA', 'Desactivar 2FA', 'Désactiver la 2FA'),
  regenerate: tr('Replace codes', 'Înlocuiește codurile', 'Reemplazar códigos', 'Remplacer les codes'),
  codes: tr('Recovery codes', 'Coduri de recuperare', 'Códigos de recuperación', 'Codes de secours'),
}));
type Page = keyof typeof titles.value;
const closeLabel = computed(() => tr('Close', 'Închide', 'Cerrar', 'Fermer'));

// Keep the original response so a locale change also updates visible feedback.
function feedback(text: string) {
  switch (text) {
    case 'Failed to fetch':
    case 'NetworkError when attempting to fetch resource.':
    case 'Load failed':
    case 'Conexiunea a eșuat.':
      return tr('Connection failed. Check your internet connection.', 'Conexiunea a eșuat.', 'Error de conexión. Comprueba tu conexión a Internet.', 'Échec de la connexion. Vérifie ta connexion Internet.');
    case 'Cod invalid sau deja utilizat.':
      return tr('Invalid or already used code.', 'Cod invalid sau deja utilizat.', 'El código no es válido o ya se ha usado.', 'Code invalide ou déjà utilisé.');
    case 'Parola curentă este incorectă.':
      return tr('The current password is incorrect.', 'Parola curentă este incorectă.', 'La contraseña actual es incorrecta.', 'Le mot de passe actuel est incorrect.');
    case 'Deconectat local. Revocarea pe server nu a fost confirmată.':
      return tr('Signed out locally. Server revocation was not confirmed.', 'Deconectat local. Revocarea pe server nu a fost confirmată.', 'Sesión cerrada localmente. No se confirmó la revocación en el servidor.', 'Déconnexion locale effectuée. La révocation côté serveur n’a pas été confirmée.');
    case 'Sesiunea nu mai este validă. Autentifică-te din nou.':
      return tr('Your session is no longer valid. Sign in again.', 'Sesiunea nu mai este validă. Autentifică-te din nou.', 'Tu sesión ya no es válida. Vuelve a iniciar sesión.', 'Ta session n’est plus valide. Reconnecte-toi.');
    case 'Prea multe încercări. Încearcă mai târziu.':
      return tr('Too many attempts. Try again later.', 'Prea multe încercări. Încearcă mai târziu.', 'Demasiados intentos. Inténtalo más tarde.', 'Trop de tentatives. Réessaie plus tard.');
    case 'Server indisponibil. Încearcă din nou.':
      return tr('Server unavailable. Try again.', 'Server indisponibil. Încearcă din nou.', 'Servidor no disponible. Vuelve a intentarlo.', 'Serveur indisponible. Réessaie.');
    case 'Cererea nu a putut fi procesată.':
      return tr('Could not process the request.', 'Cererea nu a putut fi procesată.', 'No se pudo procesar la solicitud.', 'Impossible de traiter la demande.');
    case 'Verifică emailul pentru activare. Dacă ai deja cont, autentifică-te sau cere un link nou.':
      return tr('Check your email to activate your account. If you already have an account, sign in or request a new link.', 'Verifică emailul pentru activare. Dacă ai deja cont, autentifică-te sau cere un link nou.', 'Revisa tu correo para activar tu cuenta. Si ya tienes una, inicia sesión o solicita otro enlace.', 'Consulte tes e-mails pour activer ton compte. Si tu as déjà un compte, connecte-toi ou demande un nouveau lien.');
    case 'Dacă ai un cont neconfirmat, vei primi un link de verificare.':
      return tr('If your account is unverified, you will receive a verification link.', 'Dacă ai un cont neconfirmat, vei primi un link de verificare.', 'Si tu cuenta no está verificada, recibirás un enlace de verificación.', 'Si ton compte n’est pas confirmé, tu recevras un lien de vérification.');
    case 'Link invalid sau expirat. Cere un link nou.':
      return tr('Invalid or expired link. Request a new link.', 'Link invalid sau expirat. Cere un link nou.', 'Enlace no válido o caducado. Solicita uno nuevo.', 'Lien invalide ou expiré. Demande un nouveau lien.');
    case 'Email verificat. Te poți autentifica.':
      return tr('Email verified. You can sign in.', 'Email verificat. Te poți autentifica.', 'Correo verificado. Ya puedes iniciar sesión.', 'Adresse e-mail vérifiée. Tu peux te connecter.');
    case 'Email sau parolă incorectă.':
      return tr('Incorrect email or password.', 'Email sau parolă incorectă.', 'Correo o contraseña incorrectos.', 'Adresse e-mail ou mot de passe incorrect.');
    case 'Verifică emailul și starea contului înainte de autentificare.':
      return tr('Check your email and account status before signing in.', 'Verifică emailul și starea contului înainte de autentificare.', 'Comprueba tu correo y el estado de tu cuenta antes de iniciar sesión.', 'Vérifie tes e-mails et l’état de ton compte avant de te connecter.');
    case 'Sesiune expirată. Autentifică-te din nou.':
      return tr('Session expired. Sign in again.', 'Sesiune expirată. Autentifică-te din nou.', 'La sesión ha caducado. Vuelve a iniciar sesión.', 'Session expirée. Reconnecte-toi.');
    case 'Cod invalid, expirat sau deja utilizat.':
      return tr('Invalid, expired or already used code.', 'Cod invalid, expirat sau deja utilizat.', 'Código no válido, caducado o ya utilizado.', 'Code invalide, expiré ou déjà utilisé.');
    case 'Parola este incorectă.':
      return tr('Incorrect password.', 'Parola este incorectă.', 'Contraseña incorrecta.', 'Mot de passe incorrect.');
    case '2FA este deja activă.':
      return tr('2FA is already enabled.', '2FA este deja activă.', 'La 2FA ya está activada.', 'La 2FA est déjà activée.');
    case 'Cod incorect sau configurare expirată.':
      return tr('Incorrect code or expired setup.', 'Cod incorect sau configurare expirată.', 'Código incorrecto o configuración caducada.', 'Code incorrect ou configuration expirée.');
    case '2FA a fost dezactivată.':
      return tr('2FA has been disabled.', '2FA a fost dezactivată.', 'Se ha desactivado la 2FA.', 'La 2FA a été désactivée.');
    case 'Dacă ai cont, vei primi instrucțiuni de resetare.':
      return tr('If you have an account, you will receive reset instructions.', 'Dacă ai cont, vei primi instrucțiuni de resetare.', 'Si tienes una cuenta, recibirás instrucciones para restablecer la contraseña.', 'Si tu as un compte, tu recevras les instructions de réinitialisation.');
    case 'Link invalid sau expirat. Solicită unul nou.':
      return tr('Invalid or expired link. Request a new one.', 'Link invalid sau expirat. Solicită unul nou.', 'Enlace no válido o caducado. Solicita uno nuevo.', 'Lien invalide ou expiré. Demande un nouveau lien.');
    case 'Parola a fost resetată. Te poți autentifica.':
      return tr('Password reset. You can sign in.', 'Parola a fost resetată. Te poți autentifica.', 'Contraseña restablecida. Ya puedes iniciar sesión.', 'Mot de passe réinitialisé. Tu peux te connecter.');
    case 'Alege o parolă diferită.':
      return tr('Choose a different password.', 'Alege o parolă diferită.', 'Elige otra contraseña.', 'Choisis un autre mot de passe.');
    case 'Parola a fost schimbată.':
      return tr('Password changed.', 'Parola a fost schimbată.', 'Contraseña cambiada.', 'Mot de passe modifié.');
    case 'Parola poate avea cel mult 72 de octeți.':
      return tr('Your password cannot exceed 72 bytes.', 'Parola poate avea cel mult 72 de octeți.', 'La contraseña no puede superar los 72 bytes.', 'Le mot de passe ne doit pas dépasser 72 octets.');
    case 'hCaptcha nu este configurat.':
      return tr('hCaptcha is not configured.', 'hCaptcha nu este configurat.', 'hCaptcha no está configurado.', 'hCaptcha n’est pas configuré.');
    case 'hCaptcha nu răspunde. Încearcă din nou.':
      return tr('hCaptcha is not responding. Try again.', 'hCaptcha nu răspunde. Încearcă din nou.', 'hCaptcha no responde. Vuelve a intentarlo.', 'hCaptcha ne répond pas. Réessaie.');
    case 'Verificarea hCaptcha a eșuat.':
      return tr('hCaptcha verification failed.', 'Verificarea hCaptcha a eșuat.', 'La verificación de hCaptcha ha fallado.', 'La vérification hCaptcha a échoué.');
    case 'Adresa de email nu este verificată.':
      return tr('Email address not verified.', 'Adresa de email nu este verificată.', 'Correo electrónico sin verificar.', 'Adresse e-mail non vérifiée.');
    case 'Cont blocat.':
      return tr('Account locked.', 'Cont blocat.', 'Cuenta bloqueada.', 'Compte bloqué.');
    case 'The password field confirmation does not match.':
      return tr('The password field confirmation does not match.', 'Parolele nu coincid.', 'Las contraseñas no coinciden.', 'Les mots de passe ne correspondent pas.');
    case 'The email field must be a valid email address.':
      return tr('The email field must be a valid email address.', 'Introdu o adresă de email validă.', 'Introduce una dirección de correo válida.', 'Saisis une adresse e-mail valide.');
    case 'The given password has appeared in a data leak. Please choose a different password.':
      return tr('The given password has appeared in a data leak. Please choose a different password.', 'Această parolă a apărut într-o scurgere de date. Alege altă parolă.', 'Esta contraseña ha aparecido en una filtración de datos. Elige otra.', 'Ce mot de passe a été divulgué lors d’une fuite de données. Choisis-en un autre.');
    case 'The code field must be 6 digits.':
      return tr('The code field must be 6 digits.', 'Codul trebuie să aibă 6 cifre.', 'El código debe tener 6 dígitos.', 'Le code doit comporter 6 chiffres.');
    case 'The password field must be at least 12 characters.':
      return tr('The password field must be at least 12 characters.', 'Parola trebuie să aibă cel puțin 12 caractere.', 'La contraseña debe tener al menos 12 caracteres.', 'Le mot de passe doit contenir au moins 12 caractères.');
    case 'The password field must contain at least one uppercase and one lowercase letter.':
      return tr('The password field must contain at least one uppercase and one lowercase letter.', 'Parola trebuie să conțină o literă mare și una mică.', 'La contraseña debe incluir una mayúscula y una minúscula.', 'Le mot de passe doit contenir une majuscule et une minuscule.');
    case 'The password field must contain at least one number.':
      return tr('The password field must contain at least one number.', 'Parola trebuie să conțină cel puțin o cifră.', 'La contraseña debe incluir al menos un número.', 'Le mot de passe doit contenir au moins un chiffre.');
    case 'The password field must contain at least one symbol.':
      return tr('The password field must contain at least one symbol.', 'Parola trebuie să conțină cel puțin un simbol.', 'La contraseña debe incluir al menos un símbolo.', 'Le mot de passe doit contenir au moins un symbole.');
    case 'The name field format is invalid.':
      return tr('The name field format is invalid.', 'Formatul numelui nu este valid.', 'El formato del nombre no es válido.', 'Le format du nom est invalide.');
    default: return text;
  }
}

const { user, loading, error, attempt, checkAuth, logout } = useAuth();
const start = computed(() => user.value ? 'account' : 'login');
const page = ref<Page>('login'), open = ref(false), notice = ref('');
const trigger = ref<HTMLButtonElement>(), panel = ref<HTMLElement>();
const email = ref(''), captcha = ref(''), retry = ref(0), token = ref('');
const current = ref(''), password = ref(''), confirmation = ref(''), code = ref('');
const secret = ref(''), codes = ref<string[]>([]);

function navigate(to: Page, message = '') {
  current.value = password.value = confirmation.value = code.value = captcha.value = '';
  email.value = token.value = error.value = '';
  if (to !== 'confirm') secret.value = '';
  if (to !== 'codes') codes.value = [];
  notice.value = message;
  page.value = to;
  nextTick(() => { if (panel.value) { panel.value.scrollTop = 0; panel.value.focus(); } });
}
function show(to: Page) {
  open.value = true;
  navigate(to);
}
function close() {
  open.value = false;
  navigate(start.value);
  nextTick(() => trigger.value?.focus());
}
function done(message: string) { navigate(start.value, message); }
function emailLink() {
  const [action, query] = location.hash.slice(1).split('?');
  if (action !== 'reset-password' && action !== 'verify-email') return;
  const params = new URLSearchParams(query);
  history.replaceState(history.state, '', location.pathname + location.search);
  show(action === 'reset-password' ? 'reset' : 'verify');
  token.value = params.get('token') || '';
  email.value = params.get('email') || '';
}
function storageChanged(event: StorageEvent) {
  if (event.key !== 'auth_token' || sessionStorage.getItem('auth_token')) return;
  close();
  user.value = null;
  attempt(checkAuth);
}
onMounted(() => {
  emailLink();
  attempt(checkAuth);
  window.addEventListener('hashchange', emailLink);
  window.addEventListener('storage', storageChanged);
});
onUnmounted(() => {
  window.removeEventListener('hashchange', emailLink);
  window.removeEventListener('storage', storageChanged);
});
watch(user, (value, previous) => {
  if (previous && !value && open.value) navigate('login', error.value);
});
watch(error, value => { if (value && panel.value) panel.value.scrollTop = 0; });

function submit() {
  attempt(async () => {
    switch (page.value) {
      case 'forgot': case 'resend': {
        try {
          const result = page.value === 'forgot'
            ? await apiClient.forgotPassword(email.value, captcha.value)
            : await apiClient.resendVerification(email.value, captcha.value);
          done(result.message);
        } finally { captcha.value = ''; retry.value++; }
        break;
      }
      case 'verify': done((await apiClient.verifyEmail(token.value)).message); break;
      case 'reset': {
        const result = await apiClient.resetPassword(token.value, email.value, password.value, confirmation.value);
        if (user.value?.email === email.value.toLowerCase()) {
          apiClient.clearToken();
          user.value = null;
        }
        done(result.message);
        break;
      }
      case 'change': done((await apiClient.changePassword(current.value, password.value, confirmation.value)).message); break;
      case 'enable':
        secret.value = (await apiClient.enable2FA(current.value)).secret;
        navigate('confirm');
        break;
      case 'confirm': case 'regenerate': {
        const result = page.value === 'confirm'
          ? await apiClient.confirm2FA(code.value)
          : await apiClient.regenerateRecoveryCodes(current.value, code.value);
        codes.value = result.recovery_codes;
        if (user.value) user.value.two_factor_enabled = true;
        navigate('codes');
        break;
      }
      case 'disable': {
        const result = await apiClient.disable2FA(current.value, code.value);
        if (user.value) user.value.two_factor_enabled = false;
        done(result.message);
        break;
      }
    }
  });
}
</script>

<template>
  <button ref="trigger" aria-haspopup="dialog" :disabled="loading" @click="show(start)">
    <CircleUserRound />{{ titles[start] }}
  </button>
  <!-- hCaptcha appends its challenge iframe to body, outside the panel. -->
  <Teleport to="body">
    <div v-if="open" class="account-shade" @keydown.esc="!loading && close()">
      <div ref="panel" class="account" tabindex="-1" role="dialog" aria-labelledby="account-title" aria-modal="true">
        <div class="account-title">
          <h2 id="account-title">{{ titles[page] }}</h2>
          <button :aria-label="closeLabel" :title="closeLabel" :disabled="loading" @click="close"><X /></button>
        </div>
        <p role="alert" v-if="error">{{ feedback(error) }}</p>
        <p role="status" v-if="notice">{{ feedback(notice) }}</p>
        <fieldset :disabled="loading" :aria-busy="loading">
          <LoginForm v-if="page === 'login'" @success="close" @navigate="navigate" />
          <RegisterForm v-else-if="page === 'register'" @success="done" />
          <template v-else-if="page === 'account' && user">
            <strong>{{ user.name }}</strong><p>{{ user.email }}</p>
            <button @click="navigate('change')">{{ titles.change }}</button>
            <template v-if="user.two_factor_enabled">
              <button @click="navigate('regenerate')">{{ tr('Replace recovery codes', 'Înlocuiește codurile de recuperare', 'Reemplazar códigos de recuperación', 'Remplacer les codes de secours') }}</button>
              <button @click="navigate('disable')">{{ titles.disable }}</button>
            </template>
            <button v-else @click="navigate('enable')"><ShieldCheck />{{ titles.enable }}</button>
            <button class="primary" @click="attempt(async () => { await logout(); close(); })"><LogOut />{{ tr('Sign out', 'Deconectare', 'Cerrar sesión', 'Se déconnecter') }}</button>
          </template>
          <template v-else-if="page === 'codes'">
            <p>{{ tr('Save these codes now. Each can only be used once. Previous codes are no longer valid.', 'Salvează aceste coduri acum. Fiecare poate fi folosit o singură dată. Codurile anterioare nu mai sunt valabile.', 'Guarda estos códigos ahora. Solo puedes usar cada uno una vez. Los anteriores ya no son válidos.', 'Enregistre ces codes maintenant. Chacun ne peut servir qu’une fois. Les anciens codes ne sont plus valides.') }}</p>
            <pre>{{ codes.join('\n') }}</pre>
            <button class="primary" @click="navigate('account')">{{ tr('I saved the codes', 'Am salvat codurile', 'He guardado los códigos', 'J’ai enregistré les codes') }}</button>
          </template>
          <form v-else @submit.prevent="submit">
            <label v-if="['forgot','resend','reset'].includes(page)">{{ tr('Email', 'Email', 'Correo electrónico', 'E-mail') }}
              <input v-model.trim="email" type="email" autocomplete="username" required />
            </label>
            <label v-if="['change','enable','disable','regenerate'].includes(page)">{{ tr('Current password', 'Parolă curentă', 'Contraseña actual', 'Mot de passe actuel') }}
              <input v-model="current" type="password" autocomplete="current-password" required />
            </label>
            <NewPassword v-if="page === 'change' || page === 'reset'" v-model:password="password" v-model:confirmation="confirmation" />
            <template v-if="page === 'confirm'">
              <p>{{ tr('Enter the key in your authenticator app (TOTP), then confirm within 10 minutes.', 'Introdu cheia în aplicația de autentificare (TOTP), apoi confirmă în 10 minute.', 'Introduce la clave en tu aplicación de autenticación (TOTP) y confirma en un plazo de 10 minutos.', 'Saisis la clé dans ton application d’authentification (TOTP), puis confirme dans les 10 minutes.') }}</p>
              <code>{{ secret }}</code>
            </template>
            <label v-if="['confirm','disable','regenerate'].includes(page)">
              {{ page === 'confirm' ? tr('6-digit code', 'Cod de 6 cifre', 'Código de 6 dígitos', 'Code à 6 chiffres') : tr('2FA or recovery code', 'Cod 2FA sau cod de recuperare', 'Código de 2FA o de recuperación', 'Code 2FA ou code de secours') }}
              <input v-model.trim="code" autocomplete="one-time-code" maxlength="32" required />
            </label>
            <CaptchaField v-if="page === 'forgot' || page === 'resend'" v-model="captcha" :key="retry" />
            <button class="primary" :disabled="password !== confirmation || (['forgot','resend'].includes(page) && !captcha)">
              {{ page === 'forgot' ? tr('Send link', 'Trimite linkul', 'Enviar enlace', 'Envoyer le lien') : titles[page] }}
            </button>
          </form>
          <button v-if="page !== start && page !== 'codes'" @click="navigate(start)">{{ tr('Back', 'Înapoi', 'Volver', 'Retour') }}</button>
        </fieldset>
      </div>
    </div>
  </Teleport>
</template>

<style scoped>
.account-shade { position: fixed; inset: 0; z-index: 100; background: #17171588; display: grid; place-items: center; }
.account { width: min(420px, 94vw); max-height: 94dvh; overflow: auto; overscroll-behavior: contain; padding: 24px; background: var(--card); border-radius: 19px; overflow-wrap: anywhere; outline: none; }
.account-title { display: flex; align-items: center; justify-content: space-between; margin-bottom: 16px; }
.account-title h2 { margin: 0; letter-spacing: 0; }
.account :deep(form), fieldset { display: grid; grid-template-columns: minmax(0, 1fr); gap: 12px; min-width: 0; }
.account :deep(label) { display: grid; gap: 6px; font-size: 14px; font-weight: 700; }
.account :deep(input:not([type=checkbox])) { width: 100%; padding: 12px; font-size: 16px; font-weight: 500; }
.account :deep(.check) { display: flex; align-items: center; gap: 10px; }
.account :deep(input[type=checkbox]) { accent-color: var(--accent); width: 18px; height: 18px; flex-shrink: 0; }
.account :deep(input:focus-visible) { outline: 2px solid var(--accent); }
.account code, .account pre { background: #f6f6f2; padding: 12px; font-size: 13px; user-select: all; white-space: pre-wrap; }
</style>