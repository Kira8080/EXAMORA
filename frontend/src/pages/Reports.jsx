import { useEffect, useState } from 'react';
import { get, post } from '../api.js';
import { useAuth } from '../auth.jsx';
import { useAsync } from '../hooks.js';
import { Empty, ErrorBox, Field, PageHeader, Pagination, Spinner, StatusBadge, useToast } from '../ui.jsx';
import { fmtDate } from '../utils.js';

export default function Reports() {
  const { user } = useAuth(); const toast = useToast(); const [page, setPage] = useState(1); const [examId, setExamId] = useState('');
  const exams = useAsync(() => get('/exams', { per_page: 100 }), []);
  const jobs = useAsync(() => get('/jobs', { page, per_page: 8 }), [page]);
  const pending = (jobs.data?.data || []).some((j) => j.status === 'queued' || j.status === 'running');
  useEffect(() => { if (!pending) return undefined; const t = setInterval(jobs.reload, 3000); return () => clearInterval(t); }, [pending, jobs.reload]);
  const queue = async () => { if (!examId) return toast('Choose an exam first.', 'error'); try { await post('/jobs/reports', { exam_id: Number(examId) }); toast('Report queued', 'success'); setPage(1); jobs.reload(); } catch (e) { toast(e.message, 'error'); } };
  const runWorker = async () => { try { const r = await post('/jobs/run'); toast(`Worker ran: ${r.jobs_processed} job(s), ${r.attempts_auto_submitted} overdue attempt(s) submitted.`, 'success'); jobs.reload(); } catch (e) { toast(e.message, 'error'); } };
  const examTitle = (j) => (exams.data?.data || []).find((e) => e.id === j.payload?.exam_id)?.title || `Exam #${j.payload?.exam_id}`;
  return (
    <>
      <PageHeader title="Reports">{user.role === 'admin' && <button className="btn" onClick={runWorker}>Run worker now</button>}</PageHeader>
      <section className="card"><h2>Generate exam report</h2><p className="muted">Reports are built in the background by the job queue and appear below when ready.</p>
        <div className="row end"><Field label="Exam">{(a) => <select {...a} value={examId} onChange={(e) => setExamId(e.target.value)}><option value="">Select an exam…</option>{(exams.data?.data || []).map((e) => <option key={e.id} value={e.id}>{e.title}</option>)}</select>}</Field>
          <div className="field"><button className="btn primary" onClick={queue}>Generate CSV</button></div></div></section>
      {jobs.loading && !jobs.data ? <Spinner /> : jobs.error ? <ErrorBox message={jobs.error} onRetry={jobs.reload} /> : !jobs.data.data.length ? <Empty>No reports yet.</Empty> : (
        <section className="card" aria-live="polite"><div className="table-wrap"><table>
          <thead><tr><th>#</th><th>Exam</th><th>Requested</th><th>Status</th><th><span className="sr-only">Actions</span></th></tr></thead>
          <tbody>{jobs.data.data.map((j) => <tr key={j.id}><td data-label="#">{j.id}</td><td data-label="Exam">{examTitle(j)}</td><td data-label="Requested">{fmtDate(j.created_at)}</td>
            <td data-label="Status"><StatusBadge status={j.status} />{j.error && <small className="error"> {j.error}</small>}</td>
            <td className="row-actions">{j.status === 'done' && <a className="btn small primary" href={`/api/v1/jobs/${j.id}/download`}>Download CSV</a>}</td></tr>)}</tbody></table></div>
          <Pagination meta={jobs.data.meta} onPage={setPage} /></section>)}
    </>
  );
}
