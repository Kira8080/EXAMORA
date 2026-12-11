// Flow-level tests: the real <App/> with all providers, talking to a mocked fetch (no network, no PHP).
import { render, screen, waitFor, within, cleanup } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { MemoryRouter } from 'react-router-dom';
import { vi } from 'vitest';
import App from '../App.jsx';
import { AuthProvider } from '../auth.jsx';
import { NotificationsProvider } from '../notifications.jsx';
import { I18nProvider } from '../i18n.jsx';
import { ToastProvider } from '../ui.jsx';
import { resetCsrf } from '../api.js';
import { showDemo } from '../utils.js';

const STUDENT = { id: 3, name: 'Sara Mansour', email: 's@x.io', role: 'student' };
const STAFF = { id: 2, name: 'Dr. Layla', email: 'd@x.io', role: 'staff' };
let calls; let session;
function mockFetch(routes) {
  calls = [];
  global.fetch = vi.fn((input, init = {}) => {
    const url = new URL(String(input), 'http://localhost'); const method = (init.method || 'GET').toUpperCase();
    const body = init.body && typeof init.body === 'string' ? JSON.parse(init.body) : undefined; calls.push({ method, path: url.pathname.replace('/api/v1', ''), body });
    const key = `${method} ${url.pathname.replace('/api/v1', '')}`;
    let r = routes[key]; if (typeof r === 'function') r = r(body, url);
    if (key === 'GET /auth/csrf') r = { status: 200, json: { csrf: 'tok' } };
    if (!r) r = { status: 404, json: { error: `no mock for ${key}` } };
    return Promise.resolve({ ok: r.status < 400, status: r.status, text: () => Promise.resolve(JSON.stringify(r.json)), json: () => Promise.resolve(r.json) });
  });
}
const ok = (json) => ({ status: 200, json });
const meta = (n = 1) => ({ page: 1, per_page: 10, total: n, pages: 1 });
const renderApp = (path) => render(
  <MemoryRouter initialEntries={[path]}><I18nProvider><ToastProvider><AuthProvider><NotificationsProvider><App /></NotificationsProvider></AuthProvider></ToastProvider></I18nProvider></MemoryRouter>);
const notifs = { 'GET /notifications': ok({ data: [], unread_count: 0, latest_id: 0, meta: meta(0) }) };

beforeEach(() => { resetCsrf(); session = null; localStorage.clear(); document.documentElement.dir = 'ltr'; });
afterEach(cleanup);

describe('anonymous visitor and login flow', () => {
  it('is redirected to /login, signs in and returns to the page it asked for', async () => {
    mockFetch({ ...notifs,
      'GET /auth/me': () => (session ? ok({ user: session }) : { status: 401, json: { error: 'Authentication required' } }),
      'POST /auth/login': () => { session = STUDENT; return ok({ user: STUDENT, csrf: 'tok2' }); },
      'GET /analytics/me': ok({ attempts: 2, avg_percent: 75, best_percent: 90, passed: 2, upcoming: 1, recent: [] }), 'GET /exams': ok({ data: [], meta: meta(0) }) });
    renderApp('/exams');
    expect(await screen.findByRole('heading', { name: 'EXAMORA' })).toBeInTheDocument();
    await userEvent.type(screen.getByLabelText('Email'), 's@x.io'); await userEvent.type(screen.getByLabelText('Password'), 'Student12345');
    await userEvent.click(screen.getByRole('button', { name: 'Sign in' }));
    expect(await screen.findByRole('heading', { name: 'Exams' })).toBeInTheDocument();   // back to /exams, not the dashboard
    expect(calls.find((c) => c.path === '/auth/login').body).toEqual({ email: 's@x.io', password: 'Student12345' });
    expect(screen.queryByRole('link', { name: 'Users' })).toBeNull(); // student never sees admin navigation
  });
  it('hides the demo accounts in production builds', () => {
    expect(showDemo({ DEV: false, VITE_SHOW_DEMO: undefined })).toBe(false); expect(showDemo({ DEV: false, VITE_SHOW_DEMO: '0' })).toBe(false);
    expect(showDemo({ DEV: true })).toBe(true); expect(showDemo({ DEV: false, VITE_SHOW_DEMO: '1' })).toBe(true);
  });
});

describe('student takes an exam', () => {
  const attempt = { id: 9, exam_id: 5, exam_title: 'Midterm', status: 'in_progress', server_time: new Date().toISOString(), deadline_at: new Date(Date.now() + 30 * 60000).toISOString(),
    questions: [{ id: 11, question_type: 'mcq', prompt: 'Pick B', options: ['A', 'B', 'C'], marks: 2, answer: null }, { id: 12, question_type: 'short_answer', prompt: 'Name a queue', marks: 1, answer: null }] };
  it('answers, autosaves and submits, then sees the graded review', async () => {
    mockFetch({ ...notifs, 'GET /auth/me': ok({ user: STUDENT }), 'POST /exams/5/start': ok({ attempt }),
      'PUT /submissions/9/answers': ok({ saved: 1 }), 'POST /submissions/9/submit': ok({ result: { score: 2, total_marks: 3, percent: 66.7, passed: true, pending_manual: false } }),
      'GET /submissions/9': ok({ attempt: { ...attempt, status: 'graded', score: 2, percent: 66.7, passed: true, pending_manual: false, questions: [{ ...attempt.questions[0], answer: '1', is_correct: true, awarded_marks: 2, correct_answer: '1' }, { ...attempt.questions[1], answer: 'x', is_correct: false, awarded_marks: 0, correct_answer: 'queue' }] } }) });
    renderApp('/exams/5/take');
    expect(await screen.findByText('Pick B')).toBeInTheDocument(); expect(screen.getByRole('timer')).toBeInTheDocument();
    await userEvent.click(screen.getByLabelText('B'));
    await waitFor(() => expect(calls.some((c) => c.method === 'PUT' && c.path === '/submissions/9/answers' && c.body.answers['11'] === '1')).toBe(true), { timeout: 4000 });
    await userEvent.click(screen.getByRole('button', { name: 'Submit' }));
    await userEvent.click(within(await screen.findByRole('dialog')).getByRole('button', { name: 'Submit now' }));
    expect(await screen.findByText('Passed')).toBeInTheDocument();
    expect(calls.find((c) => c.path === '/submissions/9/submit').body.answers['11']).toBe('1');
    expect(screen.getByText(/Correct answer:/)).toBeInTheDocument();
  }, 15000);
  it('shows an essay box and sends the text', async () => {
    const essay = { ...attempt, questions: [{ id: 21, question_type: 'essay', prompt: 'Discuss BFS', marks: 5, answer: null }] };
    mockFetch({ ...notifs, 'GET /auth/me': ok({ user: STUDENT }), 'POST /exams/5/start': ok({ attempt: essay }), 'PUT /submissions/9/answers': ok({ saved: 1 }) });
    renderApp('/exams/5/take'); const box = await screen.findByLabelText(/Your answer/); expect(box.tagName).toBe('TEXTAREA');
    await userEvent.type(box, 'Levels'); await waitFor(() => expect(calls.some((c) => c.method === 'PUT' && c.body.answers['21'] === 'Levels')).toBe(true), { timeout: 4000 });
  }, 12000);
  it('redirects a student away from instructor pages', async () => {
    mockFetch({ ...notifs, 'GET /auth/me': ok({ user: STUDENT }), 'GET /analytics/me': ok({ attempts: 0, avg_percent: 0, best_percent: 0, passed: 0, upcoming: 0, recent: [] }), 'GET /exams': ok({ data: [], meta: meta(0) }) });
    renderApp('/exams/new'); expect(await screen.findByRole('heading', { name: /Welcome/ })).toBeInTheDocument();
  });
});

describe('instructor flows', () => {
  it('builds an exam with a question and publishes it (validation, then POST body)', async () => {
    mockFetch({ ...notifs, 'GET /auth/me': ok({ user: STAFF }), 'GET /courses': ok({ courses: [{ id: 1, code: 'CS-301', title: 'Graphs' }], meta: meta(1) }),
      'POST /exams': (b) => ok({ id: 7, message: 'Exam created' }), 'GET /exams/7': ok({ exam: { id: 7, title: 'Quiz 1', status: 'published', duration_minutes: 30, passing_percent: 50, questions: [], has_submissions: false } }),
      'GET /exams/7/materials': ok({ materials: [], meta: meta(0) }), 'GET /exams': ok({ data: [], meta: meta(0) }) });
    renderApp('/exams/new');
    await userEvent.click(await screen.findByRole('button', { name: 'Save & publish' }));
    expect(calls.some((c) => c.method === 'POST' && c.path === '/exams')).toBe(false);           // blocked by client validation
    expect(await screen.findAllByText('Question text is required')).not.toHaveLength(0);
    await userEvent.type(screen.getByLabelText('Title'), 'Quiz 1'); await userEvent.type(screen.getByLabelText('Question'), '2+2?');
    await userEvent.type(screen.getByLabelText('Option 1 text'), '3'); await userEvent.type(screen.getByLabelText('Option 2 text'), '4');
    await userEvent.click(screen.getByLabelText('Option 2 is correct'));
    await userEvent.click(screen.getByRole('button', { name: 'Save & publish' }));
    await waitFor(() => expect(calls.some((c) => c.method === 'POST' && c.path === '/exams')).toBe(true));
    const body = calls.find((c) => c.method === 'POST' && c.path === '/exams').body;
    expect(body).toMatchObject({ title: 'Quiz 1', status: 'published', questions: [{ question_type: 'mcq', prompt: '2+2?', options: ['3', '4'], correct_answer: '1' }] });
  }, 15000);
  it('grades an essay answer', async () => {
    const att = { id: 9, exam_id: 5, exam_title: 'Essay exam', status: 'submitted', score: null, percent: null, passed: null, pending_manual: true, total_marks: 5,
      questions: [{ id: 21, question_type: 'essay', prompt: 'Discuss BFS', marks: 5, answer: 'Levels', awarded_marks: null, is_correct: null, correct_answer: 'queue' }] };
    mockFetch({ ...notifs, 'GET /auth/me': ok({ user: STAFF }), 'GET /submissions/9': ok({ attempt: att }), 'PUT /submissions/9/grade': ok({ message: 'Attempt fully graded', result: {} }) });
    renderApp('/attempts/9');
    expect(await screen.findByText('Awaiting manual grading')).toBeInTheDocument();
    await userEvent.type(screen.getByLabelText(/Marks \(0–5\)/), '4'); await userEvent.type(screen.getByLabelText(/Feedback/), 'Good');
    await userEvent.click(screen.getByRole('button', { name: 'Save grades' }));
    await waitFor(() => expect(calls.find((c) => c.method === 'PUT' && c.path === '/submissions/9/grade')?.body).toEqual({ marks: { 21: 4 }, feedback: { 21: 'Good' } }));
  });
  it('rejects marks above the maximum without calling the API', async () => {
    const att = { id: 9, exam_id: 5, exam_title: 'E', status: 'submitted', score: null, percent: null, passed: null, pending_manual: true, total_marks: 5,
      questions: [{ id: 21, question_type: 'essay', prompt: 'Discuss BFS', marks: 5, answer: 'x', awarded_marks: null, is_correct: null }] };
    mockFetch({ ...notifs, 'GET /auth/me': ok({ user: STAFF }), 'GET /submissions/9': ok({ attempt: att }) });
    renderApp('/attempts/9'); await userEvent.type(await screen.findByLabelText(/Marks/), '9'); await userEvent.click(screen.getByRole('button', { name: 'Save grades' }));
    expect(calls.some((c) => c.method === 'PUT')).toBe(false);
  });
});

describe('language and accessibility', () => {
  it('switches to Arabic with right-to-left layout and back', async () => {
    mockFetch({ ...notifs, 'GET /auth/me': ok({ user: STUDENT }), 'GET /analytics/me': ok({ attempts: 0, avg_percent: 0, best_percent: 0, passed: 0, upcoming: 0, recent: [] }), 'GET /exams': ok({ data: [], meta: meta(0) }) });
    renderApp('/'); await screen.findByRole('heading', { name: /Welcome/ });
    await userEvent.click(screen.getByRole('button', { name: 'التبديل إلى العربية' }));
    expect(document.documentElement.dir).toBe('rtl'); expect(document.documentElement.lang).toBe('ar');
    expect(await screen.findByRole('heading', { name: 'مرحبًا، Sara' })).toBeInTheDocument(); expect(screen.getByRole('link', { name: 'الامتحانات' })).toBeInTheDocument();
    await userEvent.click(screen.getByRole('button', { name: 'Switch to English' })); expect(document.documentElement.dir).toBe('ltr');
  });
  it('exposes a skip link and landmark regions', async () => {
    mockFetch({ ...notifs, 'GET /auth/me': ok({ user: STUDENT }), 'GET /analytics/me': ok({ attempts: 0, avg_percent: 0, best_percent: 0, passed: 0, upcoming: 0, recent: [] }), 'GET /exams': ok({ data: [], meta: meta(0) }) });
    renderApp('/'); await screen.findByRole('heading', { name: /Welcome/ });
    expect(screen.getByText('Skip to content')).toHaveAttribute('href', '#main'); expect(screen.getByRole('main')).toBeInTheDocument(); expect(screen.getByRole('navigation', { name: 'Main' })).toBeInTheDocument();
  });
});
