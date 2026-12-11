import { useCallback, useEffect, useRef, useState } from 'react';
import { useNavigate, useParams } from 'react-router-dom';
import { post, put } from '../api.js';
import { Confirm, ErrorBox, Spinner, useToast } from '../ui.jsx';
import { fmtDuration, fmtMarks, parseTs } from '../utils.js';
import { useI18n } from '../i18n.jsx';

export default function TakeExam() {
  const { id } = useParams(); const nav = useNavigate(); const toast = useToast(); const { t } = useI18n();
  const [attempt, setAttempt] = useState(null); const [error, setError] = useState('');
  const [answers, setAnswers] = useState({}); const [current, setCurrent] = useState(0);
  const [left, setLeft] = useState(null); const [saving, setSaving] = useState('saved'); const [confirm, setConfirm] = useState(false);
  const offset = useRef(0); const dirty = useRef(false); const done = useRef(false); const answersRef = useRef({});

  useEffect(() => {
    let alive = true;
    post(`/exams/${id}/start`).then((r) => {
      if (!alive) return; const a = r.attempt;
      offset.current = (parseTs(a.server_time)?.getTime() ?? Date.now()) - Date.now(); // align with the server clock
      const init = {}; a.questions.forEach((q) => { if (q.answer !== null) init[q.id] = q.answer; });
      setAnswers(init); answersRef.current = init; setAttempt(a);
    }).catch((e) => alive && setError(e.message));
    return () => { alive = false; };
  }, [id]);

  const save = useCallback(async () => {
    if (!attempt || !dirty.current || done.current) return;
    dirty.current = false; setSaving('saving');
    try { await put(`/submissions/${attempt.id}/answers`, { answers: answersRef.current }); setSaving('saved'); }
    catch (e) { dirty.current = true; setSaving('error'); }
  }, [attempt]);

  const submit = useCallback(async (auto = false) => {
    if (done.current) return; done.current = true; setConfirm(false);
    try { await post(`/submissions/${attempt.id}/submit`, { answers: answersRef.current }); toast(auto ? 'Time is up — your exam was submitted.' : 'Exam submitted.', 'success'); nav(`/attempts/${attempt.id}`, { replace: true }); }
    catch (e) { if (e.status === 409) nav(`/attempts/${attempt.id}`, { replace: true }); else { done.current = false; toast(e.message, 'error'); } }
  }, [attempt, nav, toast]);

  useEffect(() => { // countdown
    if (!attempt) return undefined;
    const deadline = parseTs(attempt.deadline_at).getTime();
    const tick = () => { const s = (deadline - (Date.now() + offset.current)) / 1000; setLeft(s); if (s <= 0) submit(true); };
    tick(); const t = setInterval(tick, 1000); return () => clearInterval(t);
  }, [attempt, submit]);
  useEffect(() => { const t = setInterval(save, 15000); return () => clearInterval(t); }, [save]); // periodic autosave

  const setAnswer = (qid, v) => { const next = { ...answersRef.current, [qid]: v }; answersRef.current = next; setAnswers(next); dirty.current = true; setSaving('unsaved'); };
  useEffect(() => { if (saving !== 'unsaved') return undefined; const t = setTimeout(save, 1000); return () => clearTimeout(t); }, [saving, answers, save]);

  if (error) return <><ErrorBox message={error} /><button className="btn" onClick={() => nav('/exams')}>{t('Back to exams')}</button></>;
  if (!attempt) return <Spinner label="Preparing your exam…" />;
  const q = attempt.questions[current]; const answered = attempt.questions.filter((x) => (answers[x.id] ?? '') !== '').length;
  const urgent = left !== null && left < 60;
  return (
    <div className="take">
      <header className="card take-bar">
        <div><strong>{attempt.exam_title}</strong><br /><small className="muted">{answered}/{attempt.questions.length} answered · {saving === 'saving' ? t('Saving…') : saving === 'error' ? 'Save failed — retrying' : saving === 'unsaved' ? t('Unsaved changes') : t('All changes saved')}</small></div>
        <div className={`timer ${urgent ? 'urgent' : ''}`} role="timer" aria-label={t('Time remaining')}>{left === null ? '--:--' : fmtDuration(left)}</div>
        <button className="btn primary" onClick={() => { save(); setConfirm(true); }}>{t('Submit')}</button>
      </header>
      <div className="take-body">
        <nav className="qnav card" aria-label="Questions">
          {attempt.questions.map((x, i) => <button key={x.id} className={`qdot ${i === current ? 'current' : ''} ${(answers[x.id] ?? '') !== '' ? 'done' : ''}`} onClick={() => setCurrent(i)} aria-label={`Question ${i + 1}${(answers[x.id] ?? '') !== '' ? ', answered' : ''}`} aria-current={i === current}>{i + 1}</button>)}
        </nav>
        <section className="card question" aria-labelledby="q-title">
          <p className="muted">{t('Question {n} of {total} · {marks} mark(s)', { n: current + 1, total: attempt.questions.length, marks: fmtMarks(q.marks) })}</p>
          <h2 id="q-title">{q.prompt}</h2>
          {q.question_type === 'essay'
            ? <div className="field"><label htmlFor="ans">Your answer (graded by your instructor)</label><textarea id="ans" rows={9} maxLength={2000} value={answers[q.id] ?? ''} onChange={(e) => setAnswer(q.id, e.target.value)} /><small className="muted">{(answers[q.id] ?? '').length}/2000</small></div>
            : q.question_type === 'short_answer'
            ? <div className="field"><label htmlFor="ans">{t('Your answer')}</label><input id="ans" value={answers[q.id] ?? ''} onChange={(e) => setAnswer(q.id, e.target.value)} autoComplete="off" /></div>
            : <fieldset className="choices"><legend className="sr-only">{t('Choose one answer')}</legend>
              {(q.question_type === 'true_false' ? [['true', t('True')], ['false', t('False')]] : q.options.map((o, i) => [String(i), o])).map(([val, label]) => (
                <label key={val} className={`choice ${answers[q.id] === val ? 'picked' : ''}`}><input type="radio" name={`q${q.id}`} value={val} checked={answers[q.id] === val} onChange={() => setAnswer(q.id, val)} /><span>{label}</span></label>))}
            </fieldset>}
          <div className="actions between">
            <button className="btn" disabled={current === 0} onClick={() => setCurrent(current - 1)}>{t('‹ Previous')}</button>
            {current < attempt.questions.length - 1 ? <button className="btn primary" onClick={() => setCurrent(current + 1)}>{t('Next ›')}</button> : <button className="btn primary" onClick={() => { save(); setConfirm(true); }}>{t('Finish')}</button>}
          </div>
        </section>
      </div>
      {confirm && <Confirm title={t('Submit exam?')} message={answered < attempt.questions.length ? `You have ${attempt.questions.length - answered} unanswered question(s). You cannot change your answers after submitting.` : 'You cannot change your answers after submitting.'} confirmLabel="Submit now" onClose={() => setConfirm(false)} onConfirm={() => submit(false)} />}
    </div>
  );
}
