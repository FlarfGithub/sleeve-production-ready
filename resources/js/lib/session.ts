import { tr } from './i18n.ts';

export class AiCreditError extends Error {}

export async function request<T = Record<string, unknown>>(path: string, method = "GET", data?: object, signal?: AbortSignal, extraHeaders?: Record<string, string>): Promise<T> {
  const meta = document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]');
  const token = meta?.content;
  const headers: Record<string, string> = { Accept: "application/json", ...extraHeaders };
  if (method !== "GET") {
    if (!token) throw new Error("Session unavailable. Reload the page.");
    headers["X-CSRF-TOKEN"] = token;
  }
  if (data instanceof Blob) headers["Content-Type"] = "application/octet-stream";
  else if (data && !(data instanceof FormData)) headers["Content-Type"] = "application/json";
  const body = data instanceof FormData || data instanceof Blob ? data : data ? JSON.stringify(data) : undefined;
  const response = await fetch(path, { signal, method, headers, credentials: "same-origin", redirect: "error", body });
  const result = await response.json().catch(() => ({}));
  if (!response.ok) {
    if (response.status === 429 && result.errors?.credits) {
      throw new AiCreditError(tr('Insufficient AI credits. Check your subscription limits.', 'Credite AI insuficiente. Verifică limitele abonamentului.', 'Créditos IA insuficientes. Revisa los límites de tu plan.', 'Crédits IA insuffisants. Vérifiez les plafonds de votre offre.'));
    }
    const errors = Object.values(result.errors ?? {}).flat().filter((x): x is string => typeof x === "string");
    throw new Error(errors.join(" ") || (response.status === 419 ? "Session expired. Reload the page." : response.status === 401 ? "Sign in again." : response.status === 429 ? "Too many requests. Try again later." : response.status >= 500 ? "Service temporarily unavailable." : result.message || "Request failed."));
  }
  if (path === '/api/auth/password' && method === 'POST' && meta && typeof result.csrf_token === 'string') {
    meta.content = result.csrf_token;
  }
  return result as T;
}
export function canNavigate(path: string) {
  return ["/", "/workspace", "/workspace/subscription", "/verify-email", "/two-factor", "/login", "/account"].includes(path)
    || /^\/(?:events|shows)\/[A-Za-z0-9]{32}(?:\?via=[A-Za-z0-9]{32})?$/.test(path)
    || /^\/verify-email\/[1-9]\d*\/[a-f0-9]{40}\?expires=\d+&signature=[a-f0-9]{64}$/.test(path);
}
export function navigate(path: string) {
  if (!canNavigate(path)) throw new Error("Unexpected sign-in destination. Reload the page.");
  location.assign(path);
}
