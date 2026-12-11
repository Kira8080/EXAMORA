import { useState } from 'react';
import { Link, Navigate, useLocation, useNavigate } from 'react-router-dom';
import { useAuth } from '../auth.jsx';
import { TextField } from '../ui.jsx';
import { showDemo, validators } from '../utils.js';
import { LangToggle, useI18n } from '../i18n.jsx';

// Demo shortcuts are shown in dev builds, or in production only when built with VITE_SHOW_DEMO=1.
const SHOW_DEMO = showDemo(import.meta.env);
export const DEMO = [['Admin', 'admin@examora.local', 'Admin12345'], ['Staff', 'doctor@examora.local', 'Doctor12345'], ['Student', 'student@examora.local', 'Student12345']];

export default function Login() {
  const { user, login } = useAuth(); const { t } = useI18n();
  const nav = useNavigate(); const loc = useLocation();
  const [email, setEmail] = useState(''); const [password, setPassword] = useState('');
  const [error, setError] = useState(''); const [busy, setBusy] = useState(false); const [touched, setTouched] = useState(false);
  if (user) return <Navigate to={loc.state?.from || '/'} replace />;
  const submit = async (e) => {
    e.preventDefault(); setTouched(true); setError('');
    if (validators.email(email) || !password) return;
    setBusy(true);
    try { await login(email.trim(), password); nav(loc.state?.from || '/', { replace: true }); }
    catch (err) { setError(err.message); } finally { setBusy(false); }
  };
  return (
    <div className="auth-wrap">
      <form className="card auth" onSubmit={submit} noValidate aria-labelledby="login-title">
        <div className="actions end"><LangToggle /></div>
        <h1 id="login-title" className="brand big">EXAMORA</h1>
        <p className="muted">{t('Sign in to your account')}</p>
        {error && <div className="alert error" role="alert">{error}</div>}
        <TextField label={t('Email')} type="email" autoComplete="email" value={email} onChange={setEmail} validate={validators.email} touched={touched} />
        <TextField label={t('Password')} type="password" autoComplete="current-password" value={password} onChange={setPassword} validate={(v) => (v ? '' : 'Password is required')} touched={touched} />
        <button className="btn primary block" disabled={busy}>{busy ? t('Signing in…') : t('Sign in')}</button>
        <p className="muted center">{t('New here?')} <Link to="/register">{t('Create an account')}</Link></p>
        {SHOW_DEMO && <details className="demo"><summary>Demo accounts</summary>
          {DEMO.map(([r, e, p]) => <button type="button" key={r} className="btn small block" onClick={() => { setEmail(e); setPassword(p); }}>{r}: {e}</button>)}
        </details>}
      </form>
    </div>
  );
}
