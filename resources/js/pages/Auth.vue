<script setup lang="ts">
import LegalLinks from '@/components/LegalLinks.vue';
import { locale, tr } from '@/lib/i18n';
import ThemeToggle from '@/components/ThemeToggle.vue';
import LanguagePicker from '@/components/LanguagePicker.vue';
import { computed, onMounted, onBeforeUnmount, ref, watch } from "vue";
import { request, navigate } from "../lib/session";
import cover from "../assets/mira.webp";
const props=defineProps<{mode:string;captchaSiteKey?:string;captchaLocalBypass?:boolean;resetToken?:string;email?:string;mfaEnabled?:boolean}>();
const title = computed(() => {
  switch (props.mode) {
    case 'login': return tr('Welcome back.', 'Bine ai revenit.', 'Te damos la bienvenida.', 'Heureux de te revoir.');
    case 'register': return tr('Make it yours.', 'Creează-ți propriul spațiu.', 'Hazlo tuyo.', 'Crée ton espace.');
    case 'forgot': return tr('Reset your password.', 'Resetează parola.', 'Restablece tu contraseña.', 'Réinitialise ton mot de passe.');
    case 'reset': return tr('Choose a new password.', 'Alege o parolă nouă.', 'Elige una nueva contraseña.', 'Choisis un nouveau mot de passe.');
    case 'challenge': return tr('One more step.', 'Încă un pas.', 'Un paso más.', 'Encore une étape.');
    case 'verify': return tr('Check your inbox.', 'Verifică-ți emailul.', 'Revisa tu correo.', 'Consulte tes e-mails.');
    case 'account': return tr('Account security.', 'Securitatea contului.', 'Seguridad de la cuenta.', 'Sécurité du compte.');
    default: return tr('Artist access.', 'Acces artiști.', 'Acceso para artistas.', 'Accès artistes.');
  }
});

// Keep the original response so a locale change also updates visible feedback.
function feedback(text: string) {
  switch (text) {
    case 'Cod invalid sau deja utilizat.':
      return tr('Invalid or already used code.', 'Cod invalid sau deja utilizat.', 'El código no es válido o ya se ha usado.', 'Code invalide ou déjà utilisé.');
    case 'Parola curentă este incorectă.':
      return tr('The current password is incorrect.', 'Parola curentă este incorectă.', 'La contraseña actual es incorrecta.', 'Le mot de passe actuel est incorrect.');
    case 'Parola depășește limita de 72 bytes.':
      return tr('Password exceeds the 72-byte limit.', 'Parola depășește limita de 72 bytes.', 'La contraseña supera el límite de 72 bytes.', 'Le mot de passe dépasse la limite de 72 octets.');
    case 'Verificarea CAPTCHA a eșuat. Încearcă din nou.':
      return tr('CAPTCHA verification failed. Try again.', 'Verificarea CAPTCHA a eșuat. Încearcă din nou.', 'La verificación CAPTCHA ha fallado. Vuelve a intentarlo.', 'La vérification CAPTCHA a échoué. Réessaie.');
    case 'Dacă ai deja un cont, autentifică-te sau resetează parola.':
      return tr('If you already have an account, sign in or reset your password.', 'Dacă ai deja un cont, autentifică-te sau resetează parola.', 'Si ya tienes una cuenta, inicia sesión o restablece tu contraseña.', 'Si tu as déjà un compte, connecte-toi ou réinitialise ton mot de passe.');
    case 'Datele de autentificare sunt incorecte.':
      return tr('Incorrect sign-in details.', 'Datele de autentificare sunt incorecte.', 'Los datos de acceso son incorrectos.', 'Identifiants incorrects.');
    case 'Configurarea a expirat.':
      return tr('Setup expired.', 'Configurarea a expirat.', 'La configuración ha caducado.', 'La configuration a expiré.');
    case 'Cod invalid.':
      return tr('Invalid code.', 'Cod invalid.', 'Código no válido.', 'Code invalide.');
    case 'Autentificarea în doi pași a fost dezactivată.':
      return tr('Two-factor authentication has been disabled.', 'Autentificarea în doi pași a fost dezactivată.', 'Se ha desactivado la autenticación en dos pasos.', 'L’authentification à deux facteurs a été désactivée.');
    case 'Verifică inbox-ul și folderul spam.':
      return tr('Check your inbox and spam folder.', 'Verifică inbox-ul și folderul spam.', 'Revisa tu bandeja de entrada y la carpeta de correo no deseado.', 'Vérifie ta boîte de réception et tes courriers indésirables.');
    case 'Dacă adresa este înregistrată, vei primi un link de resetare.':
      return tr('If this address is registered, you will receive a password reset link.', 'Dacă adresa este înregistrată, vei primi un link de resetare.', 'Si la dirección está registrada, recibirás un enlace para restablecer tu contraseña.', 'Si cette adresse est enregistrée, tu recevras un lien pour réinitialiser ton mot de passe.');
    case 'Link invalid sau expirat.':
      return tr('Invalid or expired link.', 'Link invalid sau expirat.', 'Enlace no válido o caducado.', 'Lien invalide ou expiré.');
    case 'Parola a fost actualizată.':
      return tr('Password updated.', 'Parola a fost actualizată.', 'Contraseña actualizada.', 'Mot de passe mis à jour.');
    case 'The password field confirmation does not match.':
      return tr('The password field confirmation does not match.', 'Parolele nu coincid.', 'Las contraseñas no coinciden.', 'Les mots de passe ne correspondent pas.');
    case 'The email field must be a valid email address.':
      return tr('The email field must be a valid email address.', 'Introdu o adresă de email validă.', 'Introduce una dirección de correo válida.', 'Saisis une adresse e-mail valide.');
    case 'The given password has appeared in a data leak. Please choose a different password.':
      return tr('The given password has appeared in a data leak. Please choose a different password.', 'Această parolă a apărut într-o scurgere de date. Alege altă parolă.', 'Esta contraseña ha aparecido en una filtración de datos. Elige otra.', 'Ce mot de passe a été divulgué lors d’une fuite de données. Choisis-en un autre.');
    case 'The code field must be 6 digits.':
      return tr('The code field must be 6 digits.', 'Codul trebuie să aibă 6 cifre.', 'El código debe tener 6 dígitos.', 'Le code doit comporter 6 chiffres.');
    case 'The password field must be at least 15 characters.':
      return tr('The password field must be at least 15 characters.', 'Parola trebuie să aibă cel puțin 15 caractere.', 'La contraseña debe tener al menos 15 caracteres.', 'Le mot de passe doit contenir au moins 15 caractères.');
    case 'CAPTCHA could not load. Try again.':
      return tr('CAPTCHA could not load. Try again.', 'CAPTCHA nu s-a încărcat. Încearcă din nou.', 'No se pudo cargar el CAPTCHA. Vuelve a intentarlo.', 'Impossible de charger le CAPTCHA. Réessaie.');
    case 'CAPTCHA is not configured.':
      return tr('CAPTCHA is not configured.', 'Verificarea CAPTCHA nu este configurată.', 'El CAPTCHA no está configurado.', 'Le CAPTCHA n’est pas configuré.');
    case 'CAPTCHA could not load. Reload the page.':
      return tr('CAPTCHA could not load. Reload the page.', 'CAPTCHA nu s-a încărcat. Reîncarcă pagina.', 'No se pudo cargar el CAPTCHA. Recarga la página.', 'Impossible de charger le CAPTCHA. Recharge la page.');
    case 'Complete the CAPTCHA first.':
      return tr('Complete the CAPTCHA first.', 'Mai întâi, completează verificarea CAPTCHA.', 'Primero completa el CAPTCHA.', 'Effectue d’abord la vérification CAPTCHA.');
    case 'Session unavailable. Reload the page.':
      return tr('Session unavailable. Reload the page.', 'Sesiune indisponibilă. Reîncarcă pagina.', 'Sesión no disponible. Recarga la página.', 'Session indisponible. Recharge la page.');
    case 'Session expired. Reload the page.':
      return tr('Session expired. Reload the page.', 'Sesiunea a expirat. Reîncarcă pagina.', 'La sesión ha caducado. Recarga la página.', 'La session a expiré. Recharge la page.');
    case 'Sign in again.':
      return tr('Sign in again.', 'Autentifică-te din nou.', 'Vuelve a iniciar sesión.', 'Reconnecte-toi.');
    case 'Too many requests. Try again later.':
      return tr('Too many requests. Try again later.', 'Prea multe cereri. Încearcă mai târziu.', 'Demasiadas solicitudes. Inténtalo más tarde.', 'Trop de demandes. Réessaie plus tard.');
    case 'Service temporarily unavailable.':
      return tr('Service temporarily unavailable.', 'Serviciu temporar indisponibil.', 'Servicio temporalmente no disponible.', 'Service temporairement indisponible.');
    case 'Failed to fetch':
    case 'NetworkError when attempting to fetch resource.':
    case 'Load failed':
    case 'Request failed.':
      return tr('Request failed.', 'Cererea a eșuat.', 'La solicitud ha fallado.', 'La demande a échoué.');
    default: return text;
  }
}

const email=ref(props.email??""),name=ref(""),password=ref(""),confirmation=ref(""),current=ref(""),code=ref(""),terms=ref(false),remember=ref(false),captcha=ref(""),error=ref(""),message=ref(""),busy=ref(false),secret=ref(""),recovery=ref<string[]>([]),mfa=ref(!!props.mfaEnabled);
const needsCaptcha=computed(()=>["login","register","forgot"].includes(props.mode)&&!props.captchaLocalBypass);
const captchaEl=ref<HTMLElement|null>(null);
type Captcha={render:(el:HTMLElement,options:Record<string,unknown>)=>string;reset:(id:string)=>void;remove:(id:string)=>void};
let widget:string|undefined,script:HTMLScriptElement|undefined;
const captchaApi=()=> (window as Window & {hcaptcha?:Captcha}).hcaptcha;
function mountCaptcha(){if(!captchaEl.value||!props.captchaSiteKey||!captchaApi()||widget!==undefined)return;widget=captchaApi()!.render(captchaEl.value,{sitekey:props.captchaSiteKey,hl:locale.value,size: captchaEl.value.clientWidth < 310 ? 'compact' : 'normal',callback:(token:string)=>captcha.value=token,"expired-callback":()=>captcha.value="","error-callback":()=>{captcha.value="";error.value="CAPTCHA could not load. Try again."}});}
onMounted(()=>{if(!needsCaptcha.value)return;if(!props.captchaSiteKey){error.value="CAPTCHA is not configured.";return;}if(captchaApi()){mountCaptcha();return;}script=document.createElement("script");script.src="https://js.hcaptcha.com/1/api.js?render=explicit";script.async=true;script.defer=true;script.onload=mountCaptcha;script.onerror=()=>error.value="CAPTCHA could not load. Reload the page.";document.head.appendChild(script);});
watch(locale, () => {
  if (widget === undefined) return;
  captchaApi()?.remove(widget);
  widget = undefined;
  captcha.value = '';
  mountCaptcha();
});
onBeforeUnmount(()=>{if(widget!==undefined)captchaApi()?.remove(widget);if(script){script.onload=null;script.onerror=null;}});
type Result={redirect?:string;message?:string;secret?:string;recovery_codes?:string[]};
async function run(action:string,data:object={}){if(busy.value)return;busy.value=true;error.value="";message.value="";try{const result=await request<Result>("/api/auth/"+action,"POST",data);message.value=result.message??"";if(result.redirect)navigate(result.redirect);if(action==="mfa/begin")secret.value=result.secret??"";if(action==="mfa/enable"){recovery.value=result.recovery_codes??[];secret.value="";mfa.value=true;current.value="";code.value="";}if(action==="mfa/disable"){mfa.value=false;recovery.value=[];current.value="";code.value="";}if(action==="password"){current.value="";password.value="";confirmation.value="";code.value="";}}catch(e){error.value=e instanceof Error?e.message:"Request failed.";}finally{busy.value=false;if(needsCaptcha.value){captcha.value="";if(widget!==undefined)captchaApi()?.reset(widget);}}}
function submit(){const mode=props.mode;if(mode==="challenge")return run("challenge",{code:code.value.trim()});if(mode==="reset")return run("reset",{email:email.value,token:props.resetToken,password:password.value,password_confirmation:confirmation.value});if(needsCaptcha.value&&!captcha.value){error.value="Complete the CAPTCHA first.";return;}return run(mode,{email:email.value,...(mode!=="forgot"?{password:password.value}:{}),...(mode==="register"?{name:name.value,password_confirmation:confirmation.value,terms_accepted:terms.value}:{}),...(mode==="login"?{remember:remember.value}:{}),captcha_token:captcha.value});}
</script>
<template>
 <div class="auth-shell" :lang="locale"><aside><a class="logo" href="/">sleeve<span>.</span></a><div class="art"><img :src="cover" alt=""><div class="art-copy"><span>{{ tr('THE INDEPENDENT ARTIST WORKSPACE', 'SPAȚIUL DE LUCRU AL ARTIȘTILOR INDEPENDENȚI', 'EL ESPACIO DE TRABAJO DEL ARTISTA INDEPENDIENTE', 'L’ESPACE DE TRAVAIL DES ARTISTES INDÉPENDANTS') }}</span><strong>{{ tr('Your music.', 'Muzica ta.', 'Tu música.', 'Ta musique.') }}<br><em>{{ tr('Your move.', 'Tu decizi.', 'Tú decides.', 'À toi de jouer.') }}</em></strong></div></div><p>{{ tr('Independent by nature. Creative by choice.', 'Independent prin natură. Creativ prin alegere.', 'Independiente por naturaleza. Creativo por elección.', 'Indépendant par nature. Créatif par choix.') }}</p></aside><main><header><a class="mobile-logo logo" href="/">sleeve<span>.</span></a><LanguagePicker /><ThemeToggle v-if="mode !== 'account'" /></header><div class="panel"><div class="eyebrow">{{ tr('SLEEVE / ARTIST ACCESS', 'SLEEVE / ACCES ARTIȘTI', 'SLEEVE / ACCESO PARA ARTISTAS', 'SLEEVE / ACCÈS ARTISTES') }}</div><h1>{{title}}</h1>
 <p v-if="mode==='verify'">{{ tr('Follow the verification link we sent to your email address to unlock your workspace.', 'Accesează linkul de verificare trimis prin email pentru a debloca spațiul de lucru.', 'Usa el enlace de verificación que te enviamos por correo para desbloquear tu espacio de trabajo.', 'Suis le lien de vérification reçu par e-mail pour débloquer ton espace de travail.') }}</p><p v-else-if="mode==='challenge'">{{ tr('Enter your authenticator code or an unused recovery code.', 'Introdu codul din aplicația de autentificare sau un cod de recuperare nefolosit.', 'Introduce el código de tu aplicación de autenticación o un código de recuperación sin usar.', 'Saisis le code de ton application d’authentification ou un code de secours inutilisé.') }}</p><p v-else-if="mode==='account'">{{email}}</p><p v-else>{{ tr('Manage your music and your next release in one place.', 'Gestionează-ți muzica și următoarea lansare într-un singur loc.', 'Gestiona tu música y tu próximo lanzamiento en un solo lugar.', 'Gère ta musique et ta prochaine sortie au même endroit.') }}</p>
 <div v-if="error" class="alert" role="alert">{{ feedback(error) }}</div><div v-if="message" class="notice" role="status">{{ feedback(message) }}</div>
 <div v-if="mode==='verify'" class="form"><button :disabled="busy" @click="run('resend')">{{ tr('Resend verification email', 'Retrimite emailul de verificare', 'Reenviar correo de verificación', 'Renvoyer l’e-mail de vérification') }}</button><button class="outline" :disabled="busy" @click="run('logout')">{{ tr('Sign out', 'Deconectare', 'Cerrar sesión', 'Se déconnecter') }}</button></div>
 <template v-else-if="mode==='account'"><a class="back" href="/workspace">{{ tr('← Workspace', '← Spațiu de lucru', '← Espacio de trabajo', '← Espace de travail') }}</a><section class="security"><h2>{{ tr('Two-factor authentication', 'Autentificare în doi pași', 'Autenticación en dos pasos', 'Authentification à deux facteurs') }}</h2><p>{{mfa?tr('Enabled', 'Activată', 'Activada', 'Activée'):tr('Protect your account with an authenticator app.', 'Protejează-ți contul cu o aplicație de autentificare.', 'Protege tu cuenta con una aplicación de autenticación.', 'Protège ton compte avec une application d’authentification.')}}</p><form class="form" @submit.prevent="run(mfa?'mfa/disable':secret?'mfa/enable':'mfa/begin',{current_password:current,code:code.trim()})"><label>{{ tr('Current password', 'Parolă curentă', 'Contraseña actual', 'Mot de passe actuel') }}<input v-model="current" type="password" autocomplete="current-password" required></label><div v-if="secret" class="notice">{{ tr('Add this setup key to your authenticator app (time-based):', 'Adaugă această cheie în aplicația de autentificare (coduri bazate pe timp):', 'Añade esta clave a tu aplicación de autenticación (códigos basados en el tiempo):', 'Ajoute cette clé à ton application d’authentification (codes basés sur le temps) :') }} <code>{{secret}}</code></div><label v-if="secret||mfa">{{ tr('Authenticator or recovery code', 'Cod din aplicația de autentificare sau cod de recuperare', 'Código de la aplicación o de recuperación', 'Code de l’application ou code de secours') }}<input v-model="code" autocomplete="one-time-code" required maxlength="32"></label><button :disabled="busy">{{mfa?tr('Disable two-factor authentication', 'Dezactivează autentificarea în doi pași', 'Desactivar la autenticación en dos pasos', 'Désactiver l’authentification à deux facteurs'):secret?tr('Verify and enable', 'Verifică și activează', 'Verificar y activar', 'Vérifier et activer'):tr('Set up two-factor authentication', 'Configurează autentificarea în doi pași', 'Configurar la autenticación en dos pasos', 'Configurer l’authentification à deux facteurs')}}</button></form><div v-if="recovery.length" class="notice"><b>{{ tr('Save these recovery codes now. They will only be displayed once.', 'Salvează acum aceste coduri de recuperare. Vor fi afișate o singură dată.', 'Guarda estos códigos de recuperación ahora. Solo se mostrarán una vez.', 'Enregistre ces codes de secours maintenant. Ils ne s’afficheront qu’une fois.') }}</b><code v-for="item in recovery" :key="item">{{item}}</code></div></section><section class="security"><h2>{{ tr('Change password', 'Schimbă parola', 'Cambiar contraseña', 'Changer le mot de passe') }}</h2><form class="form" @submit.prevent="run('password',{current_password:current,password,password_confirmation:confirmation,code:code.trim()})"><label>{{ tr('Current password', 'Parolă curentă', 'Contraseña actual', 'Mot de passe actuel') }}<input v-model="current" type="password" autocomplete="current-password" required></label><label>{{ tr('New password (at least 15 characters)', 'Parolă nouă (cel puțin 15 caractere)', 'Nueva contraseña (al menos 15 caracteres)', 'Nouveau mot de passe (au moins 15 caractères)') }}<input v-model="password" type="password" autocomplete="new-password" minlength="15" maxlength="128" required></label><label>{{ tr('Confirm password', 'Confirmă parola', 'Confirmar contraseña', 'Confirme ton mot de passe') }}<input v-model="confirmation" type="password" autocomplete="new-password" required></label><label v-if="mfa">{{ tr('Authenticator or recovery code', 'Cod din aplicația de autentificare sau cod de recuperare', 'Código de la aplicación o de recuperación', 'Code de l’application ou code de secours') }}<input v-model="code" autocomplete="one-time-code" required maxlength="32"></label><button :disabled="busy">{{ tr('Update password', 'Actualizează parola', 'Actualizar contraseña', 'Mettre à jour le mot de passe') }}</button></form></section><button class="outline" :disabled="busy" @click="run('logout')">{{ tr('Sign out', 'Deconectare', 'Cerrar sesión', 'Se déconnecter') }}</button></template>
 <form v-else class="form" @submit.prevent="submit"><label v-if="mode==='register'">{{ tr('Name / artist name', 'Nume / nume de artist', 'Nombre / nombre artístico', 'Nom / nom d’artiste') }}<input v-model="name" autocomplete="name" required maxlength="100"></label><label v-if="mode!=='challenge'">{{ tr('Email address', 'Adresă de email', 'Correo electrónico', 'Adresse e-mail') }}<input v-model="email" type="email" autocomplete="email" required maxlength="254"></label><label v-if="['login','register','reset'].includes(mode)">{{ tr('Password', 'Parolă', 'Contraseña', 'Mot de passe') }} <span v-if="mode!=='login'">{{ tr('(at least 15 characters)', '(cel puțin 15 caractere)', '(al menos 15 caracteres)', '(au moins 15 caractères)') }}</span><input v-model="password" type="password" :autocomplete="mode==='login'?'current-password':'new-password'" :minlength="mode==='login'?undefined:15" maxlength="128" required></label><label v-if="['register','reset'].includes(mode)">{{ tr('Confirm password', 'Confirmă parola', 'Confirmar contraseña', 'Confirme ton mot de passe') }}<input v-model="confirmation" type="password" autocomplete="new-password" required></label><label v-if="mode==='challenge'">{{ tr('Security code', 'Cod de securitate', 'Código de seguridad', 'Code de sécurité') }}<input v-model="code" autocomplete="one-time-code" required maxlength="32"></label><label v-if="mode==='register'" class="check"><input v-model="terms" type="checkbox" required> {{ tr('I accept the Terms of Service and confirm I may use the music and artwork I upload.', 'Accept termenii și condițiile și confirm că am dreptul să folosesc muzica și grafica încărcate.', 'Acepto los términos del servicio y confirmo que puedo usar la música y las imágenes que subo.', 'J’accepte les conditions d’utilisation et confirme avoir les droits sur la musique et les visuels importés.') }}</label><label v-if="mode==='login'" class="check"><input v-model="remember" type="checkbox"> {{ tr('Keep me signed in on this device', 'Păstrează-mă autentificat pe acest dispozitiv', 'Mantener la sesión iniciada en este dispositivo', 'Rester connecté sur cet appareil') }}</label><a v-if="mode==='login'" class="back" href="/forgot-password">{{ tr('Forgot your password?', 'Ai uitat parola?', '¿Has olvidado tu contraseña?', 'Mot de passe oublié ?') }}</a><LegalLinks v-if="mode==='register' || mode==='login'" new-tab /><div v-if="needsCaptcha" ref="captchaEl" class="captcha"></div><button :disabled="busy||(needsCaptcha&&!captcha)">{{busy?tr('Please wait…', 'Te rugăm să aștepți…', 'Espera un momento…', 'Un instant…'):mode==='register'?tr('Create account', 'Creează cont', 'Crear cuenta', 'Créer un compte'):mode==='forgot'?tr('Send reset link', 'Trimite linkul de resetare', 'Enviar enlace de restablecimiento', 'Envoyer le lien de réinitialisation'):mode==='reset'?tr('Set password', 'Setează parola', 'Establecer contraseña', 'Définir le mot de passe'):mode==='challenge'?tr('Verify code', 'Verifică codul', 'Verificar código', 'Vérifier le code'):tr('Sign in', 'Autentificare', 'Iniciar sesión', 'Se connecter')}} ↗</button></form>
 <div v-if="mode==='login'" class="foot">{{ tr('New to Sleeve?', 'Ești la prima vizită pe Sleeve?', '¿Primera vez en Sleeve?', 'Première visite sur Sleeve ?') }} <a href="/register">{{ tr('Create an account', 'Creează un cont', 'Crear una cuenta', 'Créer un compte') }}</a></div><div v-else-if="['register','forgot','reset','challenge'].includes(mode)" class="foot"><a href="/login">{{ tr('← Back to sign in', '← Înapoi la autentificare', '← Volver al inicio de sesión', '← Retour à la connexion') }}</a></div>
 </div></main></div>
</template>
<style scoped>
.auth-shell{min-height:100vh;display:grid;grid-template-columns:minmax(320px,44%) 1fr;background:var(--background);color: var(--foreground)}aside{position:sticky;top:0;height:100vh;padding:38px;display:flex;flex-direction:column;justify-content:space-between;background:var(--navy);color:white;overflow:hidden}.logo{font-size:42px;font-weight:850;letter-spacing:-.09em;line-height:1}.logo span{color:var(--light-blue)}.art{position:relative;aspect-ratio:4/5;border-radius:14px;overflow:hidden;max-height:70vh}.art img{width:100%;height:100%;object-fit:cover}.art-copy{position:absolute;inset:auto 0 0;padding:25px;background:linear-gradient(transparent,#101f3ef0)}.art-copy span,.eyebrow{font-size:10px;letter-spacing:.16em;font-weight:850}.art-copy strong{display:block;font-size:clamp(40px,5vw,78px);line-height:.95;letter-spacing:-.08em;margin-top:10px}.art-copy em{font-family:Allison,cursive;color:var(--light-blue);font-weight:400;font-size:1.2em;letter-spacing:0}aside p{color:#a6bad7;font-size:12px}main{display:grid;place-items:center;padding:50px 25px}.panel{width:100%;max-width:440px}.eyebrow{color:var(--deep-blue)}h1{font-weight:850;font-size:clamp(36px,5vw,55px);letter-spacing:-.07em;line-height:1.06;margin:12px 0}p{color:var(--muted-foreground);line-height:1.6;margin:0 0 24px}.form{display:grid;gap:15px;margin-top:24px}label{display:grid;gap:7px;font-size:13px;font-weight:750}label span{font-size:11px;color:var(--muted-foreground)}input:not([type=checkbox]){background: var(--card);border:1px solid var(--input);border-radius:8px;padding:12px;min-width:0;width:100%;font-size:15px}.check{display:flex;align-items:flex-start;gap:9px;font-weight:500;line-height:1.5}.check input{margin-top:3px;accent-color:var(--deep-blue)}button{background:var(--navy);color:white;font-weight:800;padding:14px;border:1px solid var(--navy);border-radius:8px;width:100%;transition:background .2s}button:disabled{opacity:.5;cursor:not-allowed}button:hover:not(:disabled){background: #234f87}.outline{background:transparent;color: var(--foreground)}.outline:hover:not(:disabled){background:var(--ice-blue)}.back,.foot a{color:var(--deep-blue);font-weight:800;text-decoration:underline;text-underline-offset:3px}.foot{margin-top:25px;color:var(--muted-foreground)}.alert,.notice{padding:13px;border-radius:8px;line-height:1.5;margin:12px 0;overflow-wrap:anywhere}.alert{background:var(--error-bg);color:var(--destructive)}.notice{background:var(--ice-blue);color:var(--deep-blue)}code{display:block;margin:7px 0;font-size:12px;user-select:all}.security{border-top:1px solid var(--border);padding:20px 0}.security h2{font-size:19px;font-weight:850}.security p{margin:5px 0}.mobile-logo{display:none}.captcha{min-height:78px;max-width:100%;overflow:auto}@media(max-width:760px){.auth-shell{grid-template-columns:1fr}aside{display:none}main{display:block;padding:28px 20px}.mobile-logo{display:block;margin-bottom:50px}.panel{margin:auto}}

main { min-width: 0; grid-template-rows: auto 1fr; padding-top: 24px; gap: 24px; }
header { display: flex; align-items: center; justify-content: flex-end; width: 100%; }
.panel { min-width: 0; overflow-wrap: anywhere; }
.form { grid-template-columns: minmax(0, 1fr); }
@media (max-width: 760px) {
  .auth-shell { grid-template-columns: minmax(0, 1fr); }
  header { justify-content: space-between; margin-bottom: 40px; }
  .mobile-logo { margin-bottom: 0; }
}

header .sleeve-theme-toggle { width:auto; background:var(--card); color:var(--foreground); border-color:var(--border); }
header .sleeve-theme-toggle:hover:not(:disabled) { background:var(--muted); }
</style>
