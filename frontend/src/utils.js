// Small pure helpers (unit-tested).
/** Postgres timestamps ("2026-12-13 22:30:35+00") -> Date, Safari-safe. */
export function parseTs(s) {
  if (!s) return null;
  if (s instanceof Date) return s;
  const iso = String(s).replace(' ', 'T').replace(/([+-]\d\d)$/, '$1:00');
  const d = new Date(iso);
  return Number.isNaN(d.getTime()) ? null : d;
}
export function fmtDate(s, withTime = true) {
  const d = parseTs(s); if (!d) return '—';
  return withTime ? d.toLocaleString([], { dateStyle: 'medium', timeStyle: 'short' }) : d.toLocaleDateString([], { dateStyle: 'medium' });
}
export function toLocalInput(s) {
  const d = parseTs(s); if (!d) return '';
  const p = (n) => String(n).padStart(2, '0');
  return `${d.getFullYear()}-${p(d.getMonth() + 1)}-${p(d.getDate())}T${p(d.getHours())}:${p(d.getMinutes())}`;
}
export const num = (v) => (v === null || v === undefined || v === '' ? 0 : Number(v));
export const fmtMarks = (v) => { const n = num(v); return Number.isInteger(n) ? String(n) : n.toFixed(1); };
export function fmtDuration(totalSeconds) {
  const s = Math.max(0, Math.floor(totalSeconds)); const m = Math.floor(s / 60);
  return `${String(m).padStart(2, '0')}:${String(s % 60).padStart(2, '0')}`;
}

// ---- Client-side validation (mirrors the server rules for instant feedback) ----
export const validators = {
  email: (v) => (!v.trim() ? 'Email is required' : /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(v) ? '' : 'Enter a valid email address'),
  password: (v) => (v.length < 8 ? 'At least 8 characters' : !/[A-Za-z]/.test(v) || !/[0-9]/.test(v) ? 'Use letters and numbers' : ''),
  required: (label) => (v) => (String(v ?? '').trim() ? '' : `${label} is required`),
  range: (label, min, max) => (v) => { const n = Number(v); return Number.isFinite(n) && n >= min && n <= max ? '' : `${label} must be ${min}–${max}`; },
};
export function validateQuestion(q) {
  const e = {};
  if (!q.prompt.trim()) e.prompt = 'Question text is required';
  if (!(Number(q.marks) > 0 && Number(q.marks) <= 100)) e.marks = 'Marks must be between 0 and 100';
  if (q.question_type === 'mcq') {
    const filled = q.options.filter((o) => o.trim());
    if (filled.length < 2) e.options = 'Add at least two options';
    else if (q.correct_answer === '' || !q.options[Number(q.correct_answer)]?.trim()) e.correct_answer = 'Select the correct option';
  } else if (q.question_type === 'true_false') {
    if (!['true', 'false'].includes(q.correct_answer)) e.correct_answer = 'Select true or false';
  } else if (q.question_type === 'short_answer' && !q.correct_answer.trim()) e.correct_answer = 'Provide the accepted answer';
  return e;
}
export const blankQuestion = (type = 'mcq') => ({ question_type: type, prompt: '', options: type === 'mcq' ? ['', '', '', ''] : [], correct_answer: '', marks: 1 });
/** Removes empty options and remaps the correct index (so the API receives a clean list). */
export function questionPayload(q) {
  if (q.question_type !== 'mcq') return { question_type: q.question_type, prompt: q.prompt, correct_answer: q.correct_answer, marks: Number(q.marks) };
  const kept = []; let correct = '';
  q.options.forEach((o, i) => { if (o.trim()) { if (String(i) === String(q.correct_answer)) correct = String(kept.length); kept.push(o); } });
  return { question_type: 'mcq', prompt: q.prompt, options: kept, correct_answer: correct, marks: Number(q.marks) };
}

/** Demo-account shortcuts: dev builds, or production only when built with VITE_SHOW_DEMO=1. */
export const showDemo = (env) => Boolean(env.DEV) || env.VITE_SHOW_DEMO === '1';
