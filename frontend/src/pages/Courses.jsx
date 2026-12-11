import { useEffect, useState } from 'react';
import { del, get, patch, post } from '../api.js';
import { useAuth } from '../auth.jsx';
import { useAsync, useDebounce } from '../hooks.js';
import { Badge, Empty, ErrorBox, PageHeader, Pagination, Spinner, TextField, useToast } from '../ui.jsx';
import { validators } from '../utils.js';

function Roster({ course, onChange }) {
  const toast = useToast();
  const { data, error, loading, reload } = useAsync(() => get(`/courses/${course.id}/students`), [course.id]);
  const act = async (fn, msg) => { try { await fn(); toast(msg, 'success'); reload(); onChange(); } catch (e) { toast(e.message, 'error'); } };
  if (loading) return <Spinner />; if (error) return <ErrorBox message={error} />;
  return data.students.length ? (
    <ul className="plain small-text">{data.students.map((s) => (
      <li key={s.id}><div>{s.name} <small className="muted">{s.email}</small>{s.status === 'pending' && <> <Badge kind="yellow">pending</Badge></>}</div>
        <span className="actions">
          {s.status === 'pending' && <button className="btn small primary" onClick={() => act(() => post(`/courses/${course.id}/students/${s.id}/approve`), 'Student approved')}>Approve</button>}
          <button className="btn small danger" aria-label={`Remove ${s.name}`} onClick={() => act(() => del(`/courses/${course.id}/students/${s.id}`), 'Student removed')}>{s.status === 'pending' ? 'Reject' : 'Remove'}</button>
        </span></li>))}</ul>
  ) : <Empty>No students yet.</Empty>;
}
export default function Courses() {
  const { user } = useAuth(); const toast = useToast(); const staff = user.role !== 'student';
  const [q, setQ] = useState(''); const dq = useDebounce(q); const [page, setPage] = useState(1);
  useEffect(() => setPage(1), [dq]);
  const { data, error, loading, reload } = useAsync(() => get('/courses', { q: dq, page, per_page: 9 }), [dq, page]);
  const [f, setF] = useState({ code: '', title: '', description: '', requires_approval: false }); const [tried, setTried] = useState(false); const [open, setOpen] = useState(null);
  const create = async (e) => {
    e.preventDefault(); setTried(true); if (!/^[A-Za-z0-9-]{2,30}$/.test(f.code) || !f.title.trim()) return;
    try { await post('/courses', f); toast('Course created', 'success'); setF({ code: '', title: '', description: '', requires_approval: false }); setTried(false); reload(); } catch (err) { toast(err.message, 'error'); }
  };
  const toggleEnrol = async (c) => { try { const r = c.enrollment_status ? await del(`/courses/${c.id}/enroll`) : await post(`/courses/${c.id}/enroll`); toast(r.message, 'success'); reload(); } catch (err) { toast(err.message, 'error'); } };
  const toggleApproval = async (c) => { try { await patch(`/courses/${c.id}`, { requires_approval: !c.requires_approval }); toast(c.requires_approval ? 'Open enrolment' : 'Enrolment now needs your approval', 'success'); reload(); } catch (err) { toast(err.message, 'error'); } };
  return (
    <>
      <PageHeader title="Courses" />
      {staff && <form className="card" onSubmit={create} noValidate aria-label="Create course"><h2>New course</h2>
        <div className="row"><TextField label="Code" value={f.code} onChange={(v) => setF({ ...f, code: v })} validate={(v) => (/^[A-Za-z0-9-]{2,30}$/.test(v) ? '' : 'Letters, digits and dashes (2–30)')} touched={tried} placeholder="CS-301" />
          <TextField label="Title" value={f.title} onChange={(v) => setF({ ...f, title: v })} validate={validators.required('Title')} touched={tried} /></div>
        <TextField label="Description" value={f.description} onChange={(v) => setF({ ...f, description: v })} />
        <label className="inline"><input type="checkbox" checked={f.requires_approval} onChange={(e) => setF({ ...f, requires_approval: e.target.checked })} /> Students need my approval to join</label>
        <div className="actions end"><button className="btn primary">Create course</button></div></form>}
      <section className="card filters" aria-label="Search"><div className="field"><label htmlFor="c-q">Search courses</label><input id="c-q" type="search" placeholder="Code or title…" value={q} onChange={(e) => setQ(e.target.value)} /></div></section>
      {loading && !data ? <Spinner /> : error ? <ErrorBox message={error} onRetry={reload} /> : !data.courses.length ? <Empty>No courses found.</Empty> : (
        <>
          <div className="grid cards">{data.courses.map((c) => (
            <article className="card course" key={c.id}><div className="q-head"><Badge kind="purple">{c.code}</Badge><span>{c.requires_approval && <Badge kind="muted">approval</Badge>} {c.enrolled && <Badge kind="green">Enrolled</Badge>}{c.pending && <Badge kind="yellow">Pending</Badge>}</span></div>
              <h3>{c.title}</h3><p className="muted">{c.description || 'No description'}</p><p className="small-text muted">{c.owner_name ? `Instructor: ${c.owner_name} · ` : ''}{c.student_count} students · {c.exam_count} exams{staff && c.pending_count > 0 ? ` · ${c.pending_count} waiting` : ''}</p>
              {user.role === 'student' && <button className={`btn small ${c.enrollment_status ? '' : 'primary'}`} onClick={() => toggleEnrol(c)}>{c.enrolled ? 'Leave course' : c.pending ? 'Cancel request' : c.requires_approval ? 'Request to join' : 'Enrol'}</button>}
              {staff && <div className="actions"><button className="btn small" aria-expanded={open === c.id} onClick={() => setOpen(open === c.id ? null : c.id)}>{open === c.id ? 'Hide students' : 'Students'}</button>
                <button className="btn small" onClick={() => toggleApproval(c)}>{c.requires_approval ? 'Make open' : 'Require approval'}</button></div>}
              {staff && open === c.id && <Roster course={c} onChange={reload} />}
            </article>))}</div>
          <Pagination meta={data.meta} onPage={setPage} /></>)}
    </>
  );
}
