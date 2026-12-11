import { useState } from 'react';
import { Link, useParams } from 'react-router-dom';
import { get, post } from '../api.js';
import { useAsync } from '../hooks.js';
import { Badge, Empty, ErrorBox, PageHeader, Pagination, Spinner, useToast } from '../ui.jsx';
import { fmtDate, fmtMarks } from '../utils.js';

export default function ExamResults() {
  const { id } = useParams(); const toast = useToast(); const [page, setPage] = useState(1);
  const exam = useAsync(() => get(`/exams/${id}`), [id]);
  const { data, error, loading, reload } = useAsync(() => get(`/exams/${id}/results`, { page, per_page: 10 }), [id, page]);
  const report = async () => { try { await post('/jobs/reports', { exam_id: Number(id) }); toast('Report queued — find it under Reports.', 'success'); } catch (e) { toast(e.message, 'error'); } };
  return (
    <>
      <PageHeader title={`Results — ${exam.data?.exam.title ?? ''}`}><button className="btn" onClick={report}>Generate CSV report</button><Link className="btn" to="/exams">Back</Link></PageHeader>
      {data?.pending_grading > 0 && <p className="alert info" role="status">{data.pending_grading} attempt(s) are waiting for manual grading.</p>}
      {loading && !data ? <Spinner /> : error ? <ErrorBox message={error} onRetry={reload} /> : !data.data.length ? <Empty>No submissions yet.</Empty> : (
        <section className="card"><div className="table-wrap"><table>
          <thead><tr><th>Student</th><th>Submitted</th><th>Score</th><th>Result</th><th><span className="sr-only">Actions</span></th></tr></thead>
          <tbody>{data.data.map((r) => <tr key={r.id}><td data-label="Student"><strong>{r.student_name}</strong><br /><small className="muted">{r.student_email}</small></td><td data-label="Submitted">{fmtDate(r.submitted_at)}</td>
            <td data-label="Score">{r.score !== null ? `${fmtMarks(r.score)} / ${fmtMarks(exam.data?.exam.total_marks)} (${r.percent}%)` : '—'}</td><td data-label="Result">{r.status === 'submitted' ? <Badge kind="yellow">Needs grading</Badge> : <Badge kind={r.passed ? 'green' : 'red'}>{r.passed ? 'Passed' : 'Failed'}</Badge>}</td>
            <td className="row-actions"><Link className={`btn small ${r.status === 'submitted' ? 'primary' : ''}`} to={`/attempts/${r.id}`}>{r.status === 'submitted' ? 'Grade' : 'Review'}</Link></td></tr>)}</tbody></table></div>
          <Pagination meta={data.meta} onPage={setPage} /></section>)}
    </>
  );
}
