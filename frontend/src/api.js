// Thin fetch wrapper: same-origin cookies (session), CSRF token handling, JSON errors.
export const API = '/api/v1';
export class ApiError extends Error { constructor(message, status) { super(message); this.status = status; } }

let csrf = null;
const listeners = new Set();
export const onUnauthorized = (fn) => { listeners.add(fn); return () => listeners.delete(fn); };
export const resetCsrf = () => { csrf = null; };

async function ensureCsrf() {
  if (csrf) return csrf;
  const r = await fetch(`${API}/auth/csrf`, { credentials: 'same-origin' });
  csrf = (await r.json()).csrf;
  return csrf;
}

export async function api(path, { method = 'GET', body, form, params, retry = true } = {}) {
  const url = new URL(API + path, window.location.origin);
  if (params) Object.entries(params).forEach(([k, v]) => { if (v !== undefined && v !== null && v !== '') url.searchParams.set(k, v); });
  const headers = {};
  const opts = { method, credentials: 'same-origin', headers };
  if (method !== 'GET') headers['X-CSRF-Token'] = await ensureCsrf();
  if (form) opts.body = form;
  else if (body !== undefined) { headers['Content-Type'] = 'application/json'; opts.body = JSON.stringify(body); }
  const res = await fetch(url, opts);
  const text = await res.text();
  let json = {}; try { json = text ? JSON.parse(text) : {}; } catch { /* non-JSON (e.g. CSV) */ }
  if (json.csrf) csrf = json.csrf;
  if (res.status === 403 && json.code === 'csrf_invalid' && retry) { csrf = null; return api(path, { method, body, form, params, retry: false }); }
  if (!res.ok) {
    if (res.status === 401 && !path.startsWith('/auth/')) listeners.forEach((fn) => fn());
    throw new ApiError(json.error || `Request failed (${res.status})`, res.status);
  }
  return json;
}
export const get = (path, params) => api(path, { params });
export const post = (path, body) => api(path, { method: 'POST', body });
export const patch = (path, body) => api(path, { method: 'PATCH', body });
export const put = (path, body) => api(path, { method: 'PUT', body });
export const del = (path) => api(path, { method: 'DELETE' });
