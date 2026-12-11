import { createContext, useCallback, useContext, useEffect, useRef, useState } from 'react';
import { get, post, API } from './api.js';
import { useAuth } from './auth.jsx';
import { useToast } from './ui.jsx';

const Ctx = createContext({ unread: 0, refresh: () => {}, markAllRead: () => {}, version: 0 });
export const useNotifications = () => useContext(Ctx);

/** Loads the unread count and subscribes to the SSE stream so new notifications arrive in real time. */
export function NotificationsProvider({ children }) {
  const { user } = useAuth();
  const toast = useToast();
  const [unread, setUnread] = useState(0);
  const [version, setVersion] = useState(0); // bumps on every pushed notification so lists can refresh
  const latest = useRef(0);
  const refresh = useCallback(() => get('/notifications', { per_page: 1 }).then((r) => { setUnread(r.unread_count); latest.current = r.latest_id; }).catch(() => {}), []);
  const markAllRead = useCallback(() => post('/notifications/read', {}).then(() => { setUnread(0); setVersion((v) => v + 1); }), []);

  useEffect(() => {
    if (!user || typeof EventSource === 'undefined') return undefined;
    let es; let cancelled = false;
    refresh().then(() => {
      if (cancelled) return;
      es = new EventSource(`${API}/notifications/stream?after=${latest.current}`);
      es.addEventListener('notification', (ev) => {
        const n = JSON.parse(ev.data); latest.current = Math.max(latest.current, n.id);
        setUnread((c) => c + 1); setVersion((v) => v + 1); toast(`${n.title}: ${n.body}`, 'info');
      });
    });
    return () => { cancelled = true; es?.close(); };
  }, [user?.id]); // eslint-disable-line react-hooks/exhaustive-deps
  return <Ctx.Provider value={{ unread, refresh, markAllRead, version }}>{children}</Ctx.Provider>;
}
