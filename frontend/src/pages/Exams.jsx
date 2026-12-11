import { useEffect, useState } from 'react';
import { Link } from 'react-router-dom';
import { del, get, patch } from '../api.js';
import { useAuth } from '../auth.jsx';
import { useAsync, useDebounce } from '../hooks.js';
import { Confirm, Empty, ErrorBox, PageHeader, Pagination, Spinner, StatusBadge, useToast } from '../ui.jsx';
import { fmtDate, fmtMarks } from '../utils.js';
import { useI18n } from '../i18n.jsx';

export default function Exams() {
  const { user } = useAuth(); const toast = useToast(); const staff = user.role !== 'student'; const { t } = useI18n();
  const [q, setQ] = useState(''); const [status, setStatus] = useState(''); const [course, setCourse] = useState(''); const [sort, setSort] = useState('recent'); const [page, setPage] = useState(1);
  const dq = useDebounce(q); const [toDelete, setToDelete] = useState(null);
  useEffect(() => setPage(1), [dq, status, course, sort]);
  const courses = useAsync(() => get('/courses', { per_page: 100 }), []);
  const { data, error, loading, reload } = useAsync(() => get('/exams', { q: dq, status, course, sort, page, per_page: 8 }), [dq, status, course, sort, page]);
  const act = async (fn, msg) => { try { await fn(); toast(msg, 'success'); reload(); } catch (e) { toast(e.message, 'error'); } };
  return (
    <>
      <PageHeader title={t('Exams')}>{staff && <Link className="btn primary" to="/exams/new">{t('+ New exam')}</Link>}</PageHeader>
      <section className="card filters" aria-label="Filters">
        <div className="field"><label htmlFor="f-q">{t('Search')}</label><input id="f-q" type="search" placeholder={t('Exam title…')} value={q} onChange={(e) => setQ(e.target.value)} /></div>
        {staff && <div className="field"><label htmlFor="f-s">{t('Status')}</label><select id="f-s" value={status} onChange={(e) => setStatus(e.target.value)}><option value="">{t('All')}</option><option value="draft">{t('Draft')}</option><option value="published">{t('Published')}</option><option value="closed">{t('Closed')}</option></select></div>}
        <div className="field"><label htmlFor="f-c">{t('Course')}</label><select id="f-c" value={course} onChange={(e) => setCourse(e.target.value)}><option value="">{t('All courses')}</option>{(courses.data?.courses || []).map((c) => <option key={c.id} value={c.code}>{c.code}</option>)}</select></div>
        <div className="field"><label htmlFor="f-o">{t('Sort by')}</label><select id="f-o" value={sort} onChange={(e) => setSort(e.target.value)}><option value="recent">{t('Newest')}</option><option value="name">{t('Title')}</option><option value="date">{t('Exam date')}</option></select></div>
      </section>
      {loading && !data ? <Spinner /> : error ? <ErrorBox message={error} onRetry={reload} /> : !data.data.length ? <Empty>{t('No exams match your filters.')}</Empty> : (
        <section className="card" aria-busy={loading}>
          <div className="table-wrap"><table>
            <thead><tr><th>{t('Title')}</th><th>{t('Course')}</th><th>{t('Date')}</th><th>{t('Duration')}</th><th>{t('Marks')}</th><th>{t('Status')}</th><th><span className="sr-only">Actions</span></th></tr></thead>
            <tbody>{data.data.map((e) => (
              <tr key={e.id}>
                <td data-label={t('Title')}><strong>{e.title}</strong><br /><small className="muted">{e.question_count} questions{staff ? ` · ${e.submissions_count} submissions` : ''}</small></td>
                <td data-label={t('Course')}>{e.course_code || '—'}</td><td data-label={t('Date')}>{fmtDate(e.exam_date)}</td><td data-label={t('Duration')}>{e.duration_minutes} min</td><td data-label={t('Marks')}>{fmtMarks(e.total_marks)}</td>
                <td data-label={t('Status')}><StatusBadge status={staff ? e.status : e.my_status || 'published'} /></td>
                <td className="row-actions">
                  {staff ? <>
                    <Link className="btn small" to={`/exams/${e.id}/edit`}>{t('Edit')}</Link>
                    <Link className="btn small" to={`/exams/${e.id}/results`}>{t('Results')}</Link>
                    {e.status === 'draft' ? <button className="btn small" onClick={() => act(() => patch(`/exams/${e.id}`, { status: 'published' }), 'Exam published')}>{t('Publish')}</button>
                      : e.status === 'published' ? <button className="btn small" onClick={() => act(() => patch(`/exams/${e.id}`, { status: 'closed' }), 'Exam closed')}>{t('Close')}</button> : null}
                    <button className="btn small danger" onClick={() => setToDelete(e)}>{t('Delete')}</button>
                  </> : e.my_status === 'graded' ? <Link className="btn small" to="/results">{t('View result')}</Link>
                    : <Link className="btn small primary" to={`/exams/${e.id}/take`}>{e.my_status ? t('Resume') : t('Start')}</Link>}
                </td>
              </tr>))}
            </tbody></table></div>
          <Pagination meta={data.meta} onPage={setPage} />
        </section>)}
      {toDelete && <Confirm danger title={t('Delete exam?')} message={`“${toDelete.title}” and all its questions and attempts will be permanently deleted.`} confirmLabel="Delete" onClose={() => setToDelete(null)}
        onConfirm={() => { const id = toDelete.id; setToDelete(null); act(() => del(`/exams/${id}`), 'Exam deleted'); }} />}
    </>
  );
}
