import { useEffect, useState } from 'react';
import { get } from '../api.js';
import { useNotifications } from '../notifications.jsx';
import { useAsync } from '../hooks.js';
import { Badge, Empty, ErrorBox, PageHeader, Pagination, Spinner } from '../ui.jsx';
import { fmtDate } from '../utils.js';

export default function Notifications() {
  const { unread, markAllRead, refresh, version } = useNotifications(); const [page, setPage] = useState(1);
  const { data, error, loading, reload } = useAsync(() => get('/notifications', { page, per_page: 10 }), [page, version]);
  useEffect(() => { refresh(); }, [version]); // eslint-disable-line react-hooks/exhaustive-deps
  return (
    <>
      <PageHeader title="Notifications">{unread > 0 && <button className="btn" onClick={markAllRead}>Mark all as read ({unread})</button>}</PageHeader>
      {loading && !data ? <Spinner /> : error ? <ErrorBox message={error} onRetry={reload} /> : !data.data.length ? <Empty>You have no notifications.</Empty> : (
        <section className="card"><ul className="plain notif">{data.data.map((n) => (
          <li key={n.id} className={n.is_read ? '' : 'unread'}><div><strong>{n.title}</strong><br /><span>{n.body}</span></div><div className="end-col"><Badge kind="muted">{n.type}</Badge><small className="muted">{fmtDate(n.created_at)}</small></div></li>))}</ul>
          <Pagination meta={data.meta} onPage={setPage} /></section>)}
    </>
  );
}
