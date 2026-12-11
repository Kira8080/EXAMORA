import { useState } from 'react';
import { Link } from 'react-router-dom';
import { get } from '../api.js';
import { useAsync } from '../hooks.js';
import { Badge, Empty, ErrorBox, PageHeader, Pagination, Spinner, StatusBadge } from '../ui.jsx';
import { fmtDate, fmtMarks } from '../utils.js';
import { useI18n } from '../i18n.jsx';

export default function MyResults() {
  const { t } = useI18n();
  const [page, setPage] = useState(1);
  const { data, error, loading, reload } = useAsync(() => get('/submissions/mine', { page, per_page: 10 }), [page]);
  return (
    <>
      <PageHeader title={t('My results')} />
      {loading && !data ? <Spinner /> : error ? <ErrorBox message={error} onRetry={reload} /> : !data.data.length ? <Empty>{t('You have not taken any exams yet.')}</Empty> : (
        <section className="card"><div className="table-wrap"><table>
          <thead><tr><th>{t('Exam')}</th><th>{t('Course')}</th><th>{t('Submitted')}</th><th>{t('Score')}</th><th>{t('Result')}</th><th><span className="sr-only">Actions</span></th></tr></thead>
          <tbody>{data.data.map((r) => (
            <tr key={r.id}><td data-label="Exam"><strong>{r.exam_title}</strong></td><td data-label="Course">{r.course_code || '—'}</td><td data-label="Submitted">{fmtDate(r.submitted_at)}</td>
              <td data-label="Score">{r.score !== null ? `${fmtMarks(r.score)} / ${fmtMarks(r.total_marks)} (${r.percent}%)` : '—'}</td>
              <td data-label="Result">{r.status === 'graded' ? <Badge kind={r.passed ? 'green' : 'red'}>{r.passed ? t('Passed') : t('Failed')}</Badge> : r.status === 'submitted' ? <Badge kind="yellow">{t('Awaiting grading')}</Badge> : <StatusBadge status={r.status} />}</td>
              <td className="row-actions">{r.status !== 'in_progress' ? <Link className="btn small" to={`/attempts/${r.id}`}>{t('Review')}</Link> : <Link className="btn small primary" to={`/exams/${r.exam_id}/take`}>Resume</Link>}</td></tr>))}
          </tbody></table></div><Pagination meta={data.meta} onPage={setPage} /></section>)}
    </>
  );
}
