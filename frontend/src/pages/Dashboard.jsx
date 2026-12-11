import { Link } from 'react-router-dom';
import { Bar, BarChart, CartesianGrid, Line, LineChart, ResponsiveContainer, Tooltip, XAxis, YAxis } from 'recharts';
import { get } from '../api.js';
import { useAuth } from '../auth.jsx';
import { useAsync } from '../hooks.js';
import { Empty, ErrorBox, PageHeader, Spinner, StatCard, StatusBadge } from '../ui.jsx';
import { fmtDate, parseTs } from '../utils.js';
import { useI18n } from '../i18n.jsx';

const C = { purple: '#a56bff', teal: '#1fc8c8', grid: '#2a3558', text: '#aab4d0' };
const ChartBox = ({ title, children, empty }) => (
  <section className="card chart" aria-label={title}><h2>{title}</h2>{empty ? <Empty>No data yet.</Empty> : <div className="chart-area"><ResponsiveContainer width="100%" height="100%">{children}</ResponsiveContainer></div>}</section>
);
const axis = { stroke: C.text, tick: { fill: C.text, fontSize: 12 } };

function StaffDashboard() {
  const { t } = useI18n();
  const { data, error, loading, reload } = useAsync(() => get('/analytics/overview'), []);
  if (loading) return <Spinner />; if (error) return <ErrorBox message={error} onRetry={reload} />;
  const tt = data.totals;
  return (
    <>
      <div className="grid stats">
        <StatCard label={t('Students')} value={tt.students} /><StatCard label={t('Exams')} value={tt.exams} hint={`${tt.published_exams} ${t('published')}`} />
        <StatCard label={t('Graded attempts')} value={tt.graded_attempts} /><StatCard label={t('Average score')} value={`${tt.avg_percent}%`} /><StatCard label={t('Pass rate')} value={`${tt.pass_rate}%`} />
      </div>
      <div className="grid two">
        <ChartBox title={t('Score distribution')} empty={!tt.graded_attempts}>
          <BarChart data={data.distribution}><CartesianGrid stroke={C.grid} vertical={false} /><XAxis dataKey="band" {...axis} /><YAxis allowDecimals={false} {...axis} /><Tooltip contentStyle={{ background: '#0d1428', border: '1px solid #1b2542' }} /><Bar dataKey="count" name="Attempts" fill={C.purple} radius={[4, 4, 0, 0]} /></BarChart>
        </ChartBox>
        <ChartBox title={t('Average score by month (%)')} empty={!data.trend.length}>
          <LineChart data={data.trend}><CartesianGrid stroke={C.grid} vertical={false} /><XAxis dataKey="month" {...axis} /><YAxis domain={[0, 100]} {...axis} /><Tooltip contentStyle={{ background: '#0d1428', border: '1px solid #1b2542' }} /><Line type="monotone" dataKey="avg_percent" name="Average %" stroke={C.teal} strokeWidth={2} dot /></LineChart>
        </ChartBox>
      </div>
      <section className="card"><h2>{t('Exam performance')}</h2>
        {data.per_exam.length ? <div className="table-wrap"><table><thead><tr><th>Exam</th><th>Attempts</th><th>Average</th></tr></thead><tbody>
          {data.per_exam.map((e) => <tr key={e.id}><td><Link to={`/exams/${e.id}/results`}>{e.title}</Link></td><td>{e.attempts}</td><td>{e.avg_percent ?? '—'}{e.avg_percent !== null && '%'}</td></tr>)}
        </tbody></table></div> : <Empty>No exams yet. <Link to="/exams/new">Create your first exam</Link>.</Empty>}
      </section>
      {data.users_by_role && <p className="muted">Accounts: {data.users_by_role.map((r) => `${r.count} ${r.role}`).join(' · ')}</p>}
    </>
  );
}

function StudentDashboard() {
  const { t } = useI18n();
  const me = useAsync(() => get('/analytics/me'), []);
  const upcoming = useAsync(() => get('/exams', { per_page: 20 }), []);
  if (me.loading || upcoming.loading) return <Spinner />; if (me.error) return <ErrorBox message={me.error} onRetry={me.reload} />;
  const d = me.data; const todo = (upcoming.data?.data || []).filter((e) => !e.my_status || e.my_status === 'in_progress');
  return (
    <>
      <div className="grid stats">
        <StatCard label={t('Exams taken')} value={d.attempts} /><StatCard label={t('Average score')} value={`${d.avg_percent}%`} /><StatCard label={t('Best score')} value={`${d.best_percent}%`} /><StatCard label={t('Passed')} value={d.passed} /><StatCard label={t('Waiting for you')} value={d.upcoming} />
      </div>
      <div className="grid two">
        <ChartBox title={t('Your recent results (%)')} empty={!d.recent.length}>
          <LineChart data={d.recent}><CartesianGrid stroke={C.grid} vertical={false} /><XAxis dataKey="date" {...axis} /><YAxis domain={[0, 100]} {...axis} /><Tooltip contentStyle={{ background: '#0d1428', border: '1px solid #1b2542' }} /><Line type="monotone" dataKey="percent" name="Score %" stroke={C.purple} strokeWidth={2} dot /></LineChart>
        </ChartBox>
        <section className="card"><h2>{t('Exams to take')}</h2>
          {todo.length ? <ul className="plain">{todo.map((e) => <li key={e.id}><div><strong>{e.title}</strong><br /><small className="muted">{e.course_code} · {e.duration_minutes} min · {fmtDate(e.exam_date)}</small></div>
            {e.exam_date && parseTs(e.exam_date) > new Date() ? <StatusBadge status="upcoming" /> : <Link className="btn small primary" to={`/exams/${e.id}/take`}>{e.my_status ? t('Resume') : t('Start')}</Link>}</li>)}</ul> : <Empty>{t('You are all caught up 🎉')}</Empty>}
        </section>
      </div>
    </>
  );
}

export default function Dashboard() {
  const { user } = useAuth(); const { t } = useI18n();
  return (<><PageHeader title={t('Welcome, {name}', { name: user.name.split(' ')[0] })}>{user.role !== 'student' && <Link className="btn primary" to="/exams/new">{t('+ New exam')}</Link>}</PageHeader>{user.role === 'student' ? <StudentDashboard /> : <StaffDashboard />}</>);
}
