export interface User {
  id: number;
  name: string;
  email: string;
  email_verified: boolean;
  two_factor_enabled: boolean;
  locale: string;
  timezone: string;
  last_login_at: string | null;
}

export interface LoginCredentials {
  email: string;
  password: string;
  captcha_token: string;
  remember?: boolean;
}

export interface RegisterData {
  name: string;
  email: string;
  password: string;
  password_confirmation: string;
  terms_accepted: boolean;
  captcha_token: string;
}

type Message = { message: string };
type Session = { user: User; token: string };
type Challenge = { requires_2fa: true; temp_token: string };
type Codes = { recovery_codes: string[] };
const key = 'auth_token';

class ApiClient {
  getToken() {
    return sessionStorage.getItem(key) ?? localStorage.getItem(key);
  }

  private setToken(token: string, remember = false) {
    this.clearToken();
    (remember ? localStorage : sessionStorage).setItem(key, token);
  }

  clearToken() {
    sessionStorage.removeItem(key);
    localStorage.removeItem(key);
  }

  private async request<T>(path: string, body?: object, authenticated = false): Promise<T> {
    const token = authenticated ? this.getToken() : null;
    const headers = new Headers({ Accept: 'application/json' });
    if (body) headers.set('Content-Type', 'application/json');
    if (token) headers.set('Authorization', `Bearer ${token}`);
    const response = await fetch(`/api/token/auth/${path}`, {
      headers, method: body ? 'POST' : 'GET', body: JSON.stringify(body),
      credentials: 'omit', cache: 'no-store', redirect: 'error', signal: AbortSignal.timeout(45000),
    });
    if (token && [401,403].includes(response.status) && token === this.getToken()) {
      this.clearToken();
      throw new Error('Sesiunea nu mai este validă. Autentifică-te din nou.');
    }
    const data = await response.json().catch(() => null);
    if (response.status === 429) throw new Error('Prea multe încercări. Încearcă mai târziu.');
    if (!data || response.status >= 500 && response.status !== 503) throw new Error('Server indisponibil. Încearcă din nou.');
    if (!response.ok) throw new Error(data.message || 'Cererea nu a putut fi procesată.');
    return data;
  }

  captcha() { return this.request<{site_key:string}>('captcha'); }
  register(data: RegisterData) { return this.request<Message>('register', data); }
  async login(data: LoginCredentials) {
    const result = await this.request<Session | Challenge>('login', data);
    if ('token' in result) this.setToken(result.token, data.remember);
    return result;
  }
  async verify2FA(temp_token: string, code: string, remember = false) {
    const result = await this.request<Session>('verify-2fa', {temp_token, code});
    this.setToken(result.token, remember);
    return result;
  }
  verifyEmail(token: string) { return this.request<Message>('verify-email', {token}); }
  resendVerification(email: string, captcha_token: string) {
    return this.request<Message>('resend-verification', {email, captcha_token});
  }
  forgotPassword(email: string, captcha_token: string) {
    return this.request<Message>('forgot-password', {email, captcha_token});
  }
  resetPassword(token: string, email: string, password: string, password_confirmation: string) {
    return this.request<Message>('reset-password', {token, email, password, password_confirmation});
  }
  me() { return this.request<{user:User}>('me', undefined, true); }
  async logout() {
    try { await this.request<Message>('logout', {}, true); }
    finally { this.clearToken(); }
  }
  changePassword(current_password: string, password: string, password_confirmation: string) {
    return this.request<Message>('change-password', {current_password, password, password_confirmation}, true);
  }
  enable2FA(password: string) { return this.request<{secret:string}>('2fa/enable', {password}, true); }
  confirm2FA(code: string) { return this.request<Codes>('2fa/confirm', {code}, true); }
  disable2FA(password: string, code: string) {
    return this.request<Message>('2fa/disable', {password, code}, true);
  }
  regenerateRecoveryCodes(password: string, code: string) {
    return this.request<Codes>('2fa/recovery-codes/regenerate', {password, code}, true);
  }
}

export const apiClient = new ApiClient();
