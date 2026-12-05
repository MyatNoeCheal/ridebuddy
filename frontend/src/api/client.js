import { t } from '../i18n';
const mk = (key) => ({ get: () => sessionStorage.getItem(key), set: (v) => sessionStorage.setItem(key, v), clear: () => sessionStorage.removeItem(key) });
export const tokenStore = mk('rb_token');            // per-tab sessionStorage, as specified
export const adminTokenStore = mk('rb_admin_token');
export class ApiError extends Error {
  constructor(status, code, message, fields = {}, extra = {}) { super(message); Object.assign(this, { status, code, fields, extra }); }
}
const handlers = { user: () => {}, admin: () => {} };
export const setUnauthorizedHandler = (fn, kind = 'user') => { handlers[kind] = fn; };

/** body: object → JSON, FormData → multipart. admin:true uses the staff session. */
export async function api(path, { method = 'GET', body, admin = false } = {}) {
  const store = admin ? adminTokenStore : tokenStore; const tok = store.get();
  const headers = { Accept: 'application/json' }; if (tok) headers['X-Auth-Token'] = tok;
  let payload;
  if (body instanceof FormData) payload = body;
  else if (body !== undefined) { headers['Content-Type'] = 'application/json'; payload = JSON.stringify(body); }
  let res;
  try { res = await fetch((admin ? '/api/admin' : '/api') + path.replace(/^\/admin/, ''), { method, headers, body: payload }); }
  catch { throw new ApiError(0, 'network', t('Cannot reach RideBuddy right now. Check your connection and try again.')); }
  const json = await res.json().catch(() => null);
  if (!res.ok || !json?.ok) {
    const e = json?.error ?? {};
    if (res.status === 401 && tok && e.code !== 'bad_credentials') { store.clear(); (admin ? handlers.admin : handlers.user)(); }
    const fields = Object.fromEntries(Object.entries(e.fields ?? {}).map(([field, message]) => [field, typeof message === 'string' ? t(message) : message]));
    throw new ApiError(res.status, e.code ?? 'error', t(e.message ?? 'Something went wrong. Please try again.'), fields, e);
  }
  return json.data;
}
export async function apiBlob(path, admin = false) {
  const tok = (admin ? adminTokenStore : tokenStore).get();
  const res = await fetch('/api' + path, { headers: tok ? { 'X-Auth-Token': tok } : {} });
  if (!res.ok) throw new ApiError(res.status, 'error', t('Could not load the file.'));
  return URL.createObjectURL(await res.blob());
}
export const authApi = {
  register: (b) => api('/auth/register', { method: 'POST', body: b }),
  verify: (b) => api('/auth/verify-otp', { method: 'POST', body: b }),
  login: (b) => api('/auth/login', { method: 'POST', body: b }),
  childLogin: (b) => api('/auth/child-login', { method: 'POST', body: b }),
  childDevice: (b) => api('/auth/child-device', { method: 'POST', body: b }),
  requestOtp: (b) => api('/auth/otp/request', { method: 'POST', body: b }),
  reset: (b) => api('/auth/password-reset', { method: 'POST', body: b }),
  logout: () => api('/auth/logout', { method: 'POST' }),
  me: () => api('/me'),
};
