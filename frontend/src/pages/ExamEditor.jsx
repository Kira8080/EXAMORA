import { useEffect, useRef, useState } from 'react';
import { Link, useNavigate, useParams } from 'react-router-dom';
import { api, del, get, patch, post } from '../api.js';
import { useAsync } from '../hooks.js';
import { Empty, ErrorBox, Field, PageHeader, Pagination, Spinner, TextField, useToast } from '../ui.jsx';
import { blankQuestion, fmtMarks, questionPayload, toLocalInput, validateQuestion, validators } from '../utils.js';

const TYPES = [['mcq', 'Multiple choice'], ['true_false', 'True / False'], ['short_answer', 'Short answer'], ['essay', 'Essay (manual grading)']];
let keySeq = 0; const newKey = () => `k${++keySeq}`;

function QuestionEditor({ q, index, onChange, onRemove, onSave, readOnly, showErrors }) {
  const errors = validateQuestion(q); const show = (k) => (showErrors || q.touched ? errors[k] : '');
  const set = (patch) => onChange({ ...q, ...patch, touched: true });
  const setType = (t) => onChange({ ...blankQuestion(t), id: q.id, key: q.key, prompt: q.prompt, marks: q.marks, touched: true });
  return (
    <li className="card qedit">
      <div className="q-head"><h3>Question {index + 1}</h3>{!readOnly && <button type="button" className="btn small danger" onClick={onRemove}>Remove</button>}</div>
      <fieldset disabled={readOnly} className="plain-fieldset">
        <div className="row">
          <Field label="Type">{(a) => <select {...a} value={q.question_type} onChange={(e) => setType(e.target.value)}>{TYPES.map(([v, l]) => <option key={v} value={v}>{l}</option>)}</select>}</Field>
          <Field label="Marks" error={show('marks')}>{(a) => <input {...a} type="number" min="0.5" step="0.5" value={q.marks} onChange={(e) => set({ marks: e.target.value })} />}</Field>
        </div>
        <Field label="Question" error={show('prompt')}>{(a) => <textarea {...a} rows={2} value={q.prompt} onChange={(e) => set({ prompt: e.target.value })} />}</Field>
        {q.question_type === 'mcq' && (
          <div className="field"><span className="label">Options (select the correct one)</span>
            {q.options.map((o, i) => (
              <div className="opt-row" key={i}>
                <input type="radio" name={`c-${q.key}`} aria-label={`Option ${i + 1} is correct`} checked={String(q.correct_answer) === String(i)} onChange={() => set({ correct_answer: String(i) })} />
                <input aria-label={`Option ${i + 1} text`} placeholder={`Option ${i + 1}`} value={o} onChange={(e) => set({ options: q.options.map((x, j) => (j === i ? e.target.value : x)) })} />
              </div>))}
            {q.options.length < 6 && !readOnly && <button type="button" className="btn small" onClick={() => set({ options: [...q.options, ''] })}>+ Add option</button>}
            {(show('options') || show('correct_answer')) && <small className="error" role="alert">{show('options') || show('correct_answer')}</small>}
          </div>)}
        {q.question_type === 'true_false' && (
          <div className="field"><span className="label">Correct answer</span>
            <div className="opt-row">{['true', 'false'].map((v) => <label key={v} className="inline"><input type="radio" name={`c-${q.key}`} checked={q.correct_answer === v} onChange={() => set({ correct_answer: v })} /> {v === 'true' ? 'True' : 'False'}</label>)}</div>
            {show('correct_answer') && <small className="error" role="alert">{show('correct_answer')}</small>}</div>)}
        {q.question_type === 'essay' && <Field label="Model answer / grading notes (optional, instructors only)">{(a) => <textarea {...a} rows={2} value={q.correct_answer} onChange={(e) => set({ correct_answer: e.target.value })} />}</Field>}
        {q.question_type === 'short_answer' && <Field label="Accepted answer" hint="Separate alternatives with |  (case-insensitive)" error={show('correct_answer')}>{(a) => <input {...a} value={q.correct_answer} onChange={(e) => set({ correct_answer: e.target.value })} />}</Field>}
      </fieldset>
      {onSave && !readOnly && <div className="actions end"><button type="button" className="btn small primary" onClick={onSave}>{q.id ? 'Save question' : 'Add question'}</button></div>}
    </li>
  );
}

export default function ExamEditor() {
  const { id } = useParams(); const editing = Boolean(id); const nav = useNavigate(); const toast = useToast();
  const courses = useAsync(() => get('/courses', { per_page: 100 }), []);
  const exam = useAsync(() => (editing ? get(`/exams/${id}`) : Promise.resolve(null)), [id]);
  const [meta, setMeta] = useState({ title: '', course_code: '', exam_date: '', duration_minutes: 60, passing_percent: 50, status: 'draft', shuffle_questions: false });
  const [qs, setQs] = useState([]); const [tried, setTried] = useState(false); const [busy, setBusy] = useState(false);
  const [locked, setLocked] = useState(false); const fileRef = useRef(null);
  const [matPage, setMatPage] = useState(1); const [importFrom, setImportFrom] = useState('');
  const materials = useAsync(() => (editing ? get(`/exams/${id}/materials`, { page: matPage, per_page: 5 }) : Promise.resolve(null)), [id, matPage]);
  const others = useAsync(() => (editing ? get('/exams', { per_page: 100 }) : Promise.resolve(null)), [id]);

  useEffect(() => {
    const e = exam.data?.exam; if (!e) return;
    setMeta({ title: e.title, course_code: e.course_code || '', exam_date: toLocalInput(e.exam_date), duration_minutes: e.duration_minutes, passing_percent: e.passing_percent, status: e.status, shuffle_questions: !!e.shuffle_questions });
    setQs(e.questions.map((q) => ({ ...q, key: newKey(), options: q.options || [], marks: q.marks, touched: false }))); setLocked(e.has_submissions);
  }, [exam.data]);
  useEffect(() => { if (!editing && !qs.length) setQs([{ ...blankQuestion(), key: newKey() }]); }, [editing]); // eslint-disable-line react-hooks/exhaustive-deps

  const setM = (k) => (v) => setMeta((m) => ({ ...m, [k]: v }));
  const metaErrors = validators.required('Title')(meta.title) || validators.range('Duration', 1, 600)(meta.duration_minutes) || validators.range('Pass mark', 0, 100)(meta.passing_percent);
  const metaBody = () => ({ title: meta.title.trim(), course_code: meta.course_code, exam_date: meta.exam_date ? new Date(meta.exam_date).toISOString() : '', duration_minutes: Number(meta.duration_minutes), passing_percent: Number(meta.passing_percent), shuffle_questions: meta.shuffle_questions });

  const create = async (status) => {
    setTried(true);
    if (metaErrors || qs.some((q) => Object.keys(validateQuestion(q)).length)) return toast('Please fix the highlighted fields.', 'error');
    setBusy(true);
    try { const r = await post('/exams', { ...metaBody(), status, questions: qs.map(questionPayload) }); toast(status === 'published' ? 'Exam published' : 'Draft saved', 'success'); nav(`/exams/${r.id}/edit`, { replace: true }); }
    catch (e) { toast(e.message, 'error'); } finally { setBusy(false); }
  };
  const saveMeta = async (e) => {
    e.preventDefault(); setTried(true); if (metaErrors) return;
    const body = { ...metaBody(), status: meta.status }; if (locked) { delete body.duration_minutes; delete body.course_code; }
    setBusy(true); try { await patch(`/exams/${id}`, body); toast('Exam updated', 'success'); exam.reload(); } catch (err) { toast(err.message, 'error'); } finally { setBusy(false); }
  };
  const saveQuestion = async (q) => {
    if (Object.keys(validateQuestion(q)).length) { setQs((l) => l.map((x) => (x.key === q.key ? { ...x, touched: true } : x))); return; }
    try { if (q.id) await patch(`/questions/${q.id}`, questionPayload(q)); else await post(`/exams/${id}/questions`, questionPayload(q)); toast('Question saved', 'success'); exam.reload(); }
    catch (e) { toast(e.message, 'error'); }
  };
  const removeQuestion = async (q) => {
    if (editing && q.id) { try { await del(`/questions/${q.id}`); toast('Question deleted', 'success'); exam.reload(); } catch (e) { toast(e.message, 'error'); } }
    else setQs((l) => l.filter((x) => x.key !== q.key));
  };
  const importQuestions = async () => {
    if (!importFrom) return;
    try { const r = await post(`/exams/${id}/questions/import`, { from_exam_id: Number(importFrom) }); toast(r.message, 'success'); setImportFrom(''); exam.reload(); } catch (e) { toast(e.message, 'error'); }
  };
  const upload = async (ev) => {
    const file = ev.target.files?.[0]; if (!file) return; const form = new FormData(); form.append('kind', 'exam_material'); form.append('exam_id', id); form.append('file', file);
    try { await api('/uploads', { method: 'POST', form }); toast('File uploaded', 'success'); materials.reload(); } catch (e) { toast(e.message, 'error'); } finally { ev.target.value = ''; }
  };

  if (editing && exam.loading && !exam.data) return <Spinner />; if (exam.error) return <ErrorBox message={exam.error} onRetry={exam.reload} />;
  const total = qs.reduce((s, q) => s + (Number(q.marks) || 0), 0);
  const form = (
    <section className="card" aria-labelledby="details">
      <h2 id="details">Exam details</h2>
      <TextField label="Title" value={meta.title} onChange={setM('title')} validate={validators.required('Title')} touched={tried} maxLength={180} />
      <div className="row">
        <Field label="Course">{(a) => <select {...a} value={meta.course_code} disabled={locked} onChange={(e) => setM('course_code')(e.target.value)}><option value="">No course (all students)</option>{(courses.data?.courses || []).map((c) => <option key={c.id} value={c.code}>{c.code} — {c.title}</option>)}</select>}</Field>
        <Field label="Opens at" hint="Leave empty to open immediately">{(a) => <input {...a} type="datetime-local" value={meta.exam_date} onChange={(e) => setM('exam_date')(e.target.value)} />}</Field>
      </div>
      <div className="row">
        <TextField label="Duration (minutes)" type="number" value={meta.duration_minutes} onChange={setM('duration_minutes')} validate={validators.range('Duration', 1, 600)} touched={tried} disabled={locked} />
        <TextField label="Pass mark (%)" type="number" value={meta.passing_percent} onChange={setM('passing_percent')} validate={validators.range('Pass mark', 0, 100)} touched={tried} />
      </div>
      <label className="inline"><input type="checkbox" checked={meta.shuffle_questions} onChange={(e) => setM('shuffle_questions')(e.target.checked)} /> Shuffle question order for each student</label>
      {editing && <Field label="Status">{(a) => <select {...a} value={meta.status} onChange={(e) => setM('status')(e.target.value)}><option value="draft">Draft (hidden)</option><option value="published">Published</option><option value="closed">Closed</option></select>}</Field>}
      {locked && <p className="alert info">Students have already started this exam, so its questions, duration and course are locked.</p>}
    </section>
  );
  return (
    <>
      <PageHeader title={editing ? 'Edit exam' : 'New exam'}><Link className="btn" to="/exams">Back to exams</Link></PageHeader>
      {editing ? <form onSubmit={saveMeta} noValidate>{form}<div className="actions end"><button className="btn primary" disabled={busy}>Save details</button></div></form> : form}
      <section aria-labelledby="qs-title">
        <div className="page-head"><h2 id="qs-title">Questions <small className="muted">({qs.length} · {fmtMarks(total)} marks)</small></h2></div>
        {!qs.length && <Empty>No questions yet.</Empty>}
        <ol className="plain">{qs.map((q, i) => <QuestionEditor key={q.key} q={q} index={i} readOnly={locked} showErrors={tried}
          onChange={(nq) => setQs((l) => l.map((x) => (x.key === q.key ? nq : x)))} onRemove={() => removeQuestion(q)} onSave={editing ? () => saveQuestion(q) : null} />)}</ol>
        {!locked && <div className="actions"><button type="button" className="btn" onClick={() => setQs((l) => [...l, { ...blankQuestion(), key: newKey() }])}>+ Add question</button>
          {editing && <><label htmlFor="imp" className="sr-only">Import questions from another exam</label><select id="imp" value={importFrom} onChange={(e) => setImportFrom(e.target.value)} style={{ width: 'auto' }}><option value="">Import from another exam…</option>{(others.data?.data || []).filter((x) => String(x.id) !== String(id) && x.question_count > 0).map((x) => <option key={x.id} value={x.id}>{x.title} ({x.question_count})</option>)}</select><button type="button" className="btn" disabled={!importFrom} onClick={importQuestions}>Import</button></>}</div>}
      </section>
      {!editing && <div className="actions end sticky-actions"><button className="btn" disabled={busy} onClick={() => create('draft')}>Save as draft</button><button className="btn primary" disabled={busy} onClick={() => create('published')}>Save &amp; publish</button></div>}
      {editing && (
        <section className="card" aria-labelledby="mat"><h2 id="mat">Study materials</h2>
          <p className="muted">PNG, JPEG, WebP or PDF, up to 2 MB. Stored in Supabase Storage when configured.</p>
          <input ref={fileRef} type="file" accept="image/png,image/jpeg,image/webp,application/pdf" onChange={upload} aria-label="Upload material" />
          <ul className="plain">{(materials.data?.materials || []).map((m) => <li key={m.id}><a href={`/api/v1/uploads/${m.id}`} target="_blank" rel="noreferrer">{m.original_name}</a><small className="muted">{Math.round(m.size_bytes / 1024)} KB</small></li>)}</ul>
          <Pagination meta={materials.data?.meta} onPage={setMatPage} />
        </section>)}
    </>
  );
}
