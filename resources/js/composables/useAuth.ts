import { ref } from 'vue';
import { apiClient, type User, type LoginCredentials } from '../api/apiClient';

const user = ref<User | null>(null);
const loading = ref(false);
const error = ref('');

export function useAuth() {
  async function attempt(action: () => Promise<void>) {
    if (loading.value) return;
    loading.value = true;
    error.value = '';
    try {
      await action();
    } catch (e) {
      error.value = e instanceof Error ? e.message : 'Conexiunea a eșuat.';
      if (!apiClient.getToken()) user.value = null;
    } finally {
      loading.value = false;
    }
  }
  async function checkAuth() {
    user.value = apiClient.getToken() ? (await apiClient.me()).user : null;
  }
  async function login(credentials: LoginCredentials) {
    const result = await apiClient.login(credentials);
    if ('requires_2fa' in result) return result.temp_token;
    user.value = result.user;
  }
  async function verify2FA(temp: string, code: string, remember: boolean) {
    user.value = (await apiClient.verify2FA(temp, code, remember)).user;
  }
  async function logout() {
    try { await apiClient.logout(); }
    catch { throw new Error('Deconectat local. Revocarea pe server nu a fost confirmată.'); }
    finally { user.value = null; }
  }
  return { user, loading, error, attempt, checkAuth, login, verify2FA, logout };
}
