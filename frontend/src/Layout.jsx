import { useState } from 'react';
import { NavLink, Outlet, useNavigate } from 'react-router-dom';
import { useAuth } from './auth.jsx';
import { useNotifications } from './notifications.jsx';
import { Avatar } from './ui.jsx';
import { LangToggle, useI18n } from './i18n.jsx';

const NAV = [
  { to: '/', label: 'Dashboard', roles: ['admin', 'staff', 'student'], end: true },
  { to: '/exams', label: 'Exams', roles: ['admin', 'staff', 'student'] },
  { to: '/results', label: 'My results', roles: ['student'] },
  { to: '/courses', label: 'Courses', roles: ['admin', 'staff', 'student'] },
  { to: '/reports', label: 'Reports', roles: ['admin', 'staff'] },
  { to: '/users', label: 'Users', roles: ['admin'] },
  { to: '/notifications', label: 'Notifications', roles: ['admin', 'staff', 'student'] },
];

export default function Layout() {
  const { user, logout } = useAuth();
  const { unread } = useNotifications();
  const [open, setOpen] = useState(false);
  const nav = useNavigate(); const { t } = useI18n();
  const doLogout = async () => { await logout(); nav('/login'); };
  return (
    <div className="shell">
      <a className="skip" href="#main">{t('Skip to content')}</a>
      <header className="topbar">
        <button className="btn icon menu-btn" aria-label={t('Toggle navigation')} aria-expanded={open} aria-controls="sidenav" onClick={() => setOpen(!open)}>☰</button>
        <span className="brand">EXAMORA</span>
        <div className="spacer" />
        <LangToggle />
        <NavLink to="/notifications" className="bell" aria-label={`Notifications, ${unread} unread`}>🔔{unread > 0 && <span className="dot">{unread > 99 ? '99+' : unread}</span>}</NavLink>
        <NavLink to="/profile" className="me" aria-label={t('Your profile')}><Avatar user={user} /><span className="me-name">{user.name}</span></NavLink>
        <button className="btn small" onClick={doLogout}>{t('Sign out')}</button>
      </header>
      <nav id="sidenav" className={`sidenav ${open ? 'open' : ''}`} aria-label={t('Main')}>
        {NAV.filter((n) => n.roles.includes(user.role)).map((n) => (
          <NavLink key={n.to} to={n.to} end={n.end} onClick={() => setOpen(false)} className={({ isActive }) => (isActive ? 'active' : '')}>{t(n.label)}</NavLink>
        ))}
        <span className="role-chip">{t('Signed in as {role}', { role: user.role })}</span>
      </nav>
      <main id="main" className="content" tabIndex={-1}><Outlet /></main>
    </div>
  );
}
