import { vi } from 'vitest';
import { api, resetCsrf, ApiError } from '../api.js';

const res = (status, body) => Promise.resolve({ ok: status < 400, status, json: () => Promise.resolve(body), text: () => Promise.resolve(JSON.stringify(body)) });
describe('api client', () => {
  beforeEach(() => { resetCsrf(); global.fetch = vi.fn(); });
  it('sends the CSRF token on mutating requests', async () => {
    fetch.mockImplementationOnce(() => res(200, { csrf: 'tok1' })).mockImplementationOnce(() => res(200, { ok: true }));
    await api('/exams', { method: 'POST', body: { a: 1 } });
    expect(fetch.mock.calls[1][1].headers['X-CSRF-Token']).toBe('tok1'); expect(fetch.mock.calls[1][1].credentials).toBe('same-origin');
  });
  it('does not need a token for GET and builds query params', async () => {
    fetch.mockImplementationOnce(() => res(200, { data: [] })); await api('/exams', { params: { page: 2, q: '', status: 'draft' } });
    const url = String(fetch.mock.calls[0][0]); expect(url).toContain('/api/v1/exams?page=2&status=draft'); expect(url).not.toContain('q=');
  });
  it('refreshes the token once when the server rejects the CSRF token', async () => {
    fetch.mockImplementationOnce(() => res(200, { csrf: 'old' })).mockImplementationOnce(() => res(403, { error: 'Invalid token', code: 'csrf_invalid' }))
      .mockImplementationOnce(() => res(200, { csrf: 'new' })).mockImplementationOnce(() => res(200, { done: true }));
    expect(await api('/x', { method: 'POST', body: {} })).toEqual({ done: true });
  });
  it('throws ApiError with the server message', async () => {
    fetch.mockImplementationOnce(() => res(422, { error: 'Bad title' }));
    await expect(api('/exams')).rejects.toMatchObject({ message: 'Bad title', status: 422 }); await expect(Promise.reject(new ApiError('x', 1))).rejects.toBeInstanceOf(ApiError);
  });
});
