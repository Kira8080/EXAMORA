import { useEffect, useState } from 'react';
import { useNavigate, useParams } from 'react-router-dom';
import { get, put } from '../api.js';
import { useAuth } from '../auth.jsx';
import { useAsync } from '../hooks.js';
import { Badge, ErrorBox, PageHeader, Spinner, useToast } from '../ui.jsx';
import { fmtMarks } from '../utils.js';

const show = (q, v) => {
  if (v === null || v === undefined || v === '') return <em className="muted">No answer</em>;
  return q.question_type === 'mcq' ? (q.options?.[Number(v)] ?? v) : q.question_type === 'true_false' ? (v === 'true' ? 'True' : 'False') : v;
};
export default function AttemptReview() {
  const { id } = useParams(); const nav = useNavigate(); const { user } = useAuth(); const toast = useToast();
  const { data, error, loading, reload } = useAsync(() => get(`/submissions/${id}`), [id]);
  const [marks, setMarks] = useState({}); const [notes, setNotes] = useState({}); const [busy, setBusy] = useState(false);
  const a = data?.attempt; const grader = user.role !== 'student';
  useEffect(() => {
    if (!a) return;
    const m = {}; const n = {};
    a.questions.filter((q) => q.question_type === 'essay').forEach((q) => { m[q.id] = q.awarded_marks ?? ''; n[q.id] = q.feedback ?? ''; });
    setMarks(m); setNotes(n);
  }, [a]);
  if (loading) return <Spinner />; if (error) return <ErrorBox message={error} onRetry={reload} />;
  const essays = a.questions.filter((q) => q.question_type === 'essay' && (q.answer ?? '') !== '');
  const saveGrades = async () => {
    const body = { marks: {}, feedback: {} };
    for (const q of essays) {
      if (marks[q.id] !== '' && marks[q.id] !== null) { const v = Number(marks[q.id]); if (!(v >= 0 && v <= q.marks)) return toast(`Marks for “${q.prompt.slice(0, 30)}…” must be 0–${q.marks}`, 'error'); body.marks[q.id] = v; }
      if (notes[q.id]) body.feedback[q.id] = notes[q.id];
    }
    if (!Object.keys(body.marks).length && !Object.keys(body.feedback).length) return toast('Enter marks first.', 'error');
    setBusy(true);
    try { const r = await put(`/submissions/${id}/grade`, body); toast(r.message, 'success'); reload(); } catch (e) { toast(e.message, 'error'); } finally { setBusy(false); }
  };
  return (
    <>
      <PageHeader title={a.exam_title}><button className="btn" onClick={() => nav(-1)}>Back</button></PageHeader>
      <section className="card result-head">
        <div><span className="muted">Score</span><strong className="big">{a.score !== null ? `${fmtMarks(a.score)} / ${fmtMarks(a.total_marks)}` : '—'}</strong></div>
        <div><span className="muted">Percent</span><strong className="big">{a.percent !== null ? `${a.percent}%` : '—'}</strong></div>
        {a.pending_manual ? <Badge kind="yellow">Awaiting manual grading</Badge> : a.passed !== null && <Badge kind={a.passed ? 'green' : 'red'}>{a.passed ? 'Passed' : 'Failed'}</Badge>}
      </section>
      <ol className="review">
        {a.questions.map((q, i) => {
          const pending = q.question_type === 'essay' && q.awarded_marks === null && (q.answer ?? '') !== '';
          return (
            <li key={q.id} className={`card ${pending ? 'wait' : q.is_correct ? 'ok' : 'bad'}`}>
              <div className="q-head"><strong>Q{i + 1}. {q.prompt}</strong>{pending ? <Badge kind="yellow">to be graded · {fmtMarks(q.marks)}</Badge> : <Badge kind={q.is_correct ? 'green' : 'red'}>{fmtMarks(q.awarded_marks)} / {fmtMarks(q.marks)}</Badge>}</div>
              <p className={q.question_type === 'essay' ? 'essay-answer' : ''}><span className="muted">Your answer: </span>{show(q, q.answer)}</p>
              {q.question_type !== 'essay' && !q.is_correct && <p><span className="muted">Correct answer: </span>{show(q, (q.correct_answer || '').split('|')[0])}</p>}
              {q.question_type === 'essay' && grader && q.correct_answer && <p className="small-text"><span className="muted">Model answer / notes: </span>{q.correct_answer}</p>}
              {q.feedback && !grader && <p className="alert info"><span><strong>Instructor feedback:</strong> {q.feedback}</span></p>}
              {q.question_type === 'essay' && grader && (q.answer ?? '') !== '' && (
                <div className="row end grade-row">
                  <div className="field"><label htmlFor={`m-${q.id}`}>Marks (0–{fmtMarks(q.marks)})</label><input id={`m-${q.id}`} type="number" min="0" max={q.marks} step="0.5" value={marks[q.id] ?? ''} onChange={(e) => setMarks({ ...marks, [q.id]: e.target.value })} /></div>
                  <div className="field" style={{ flex: 3 }}><label htmlFor={`f-${q.id}`}>Feedback (optional)</label><input id={`f-${q.id}`} value={notes[q.id] ?? ''} onChange={(e) => setNotes({ ...notes, [q.id]: e.target.value })} /></div>
                </div>)}
            </li>);
        })}
      </ol>
      {grader && essays.length > 0 && <div className="actions end sticky-actions"><button className="btn primary" disabled={busy} onClick={saveGrades}>{busy ? 'Saving…' : 'Save grades'}</button></div>}
    </>
  );
}
