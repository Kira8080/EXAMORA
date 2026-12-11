import { useState } from 'react';
import { Link, Navigate, useNavigate } from 'react-router-dom';
import { useAuth } from '../auth.jsx';
import { Field, TextField } from '../ui.jsx';
import { validators } from '../utils.js';
import { LangToggle, useI18n } from '../i18n.jsx';

export default function Register() {
  const { user, register } = useAuth(); const nav = useNavigate(); const { t } = useI18n();
  const [f, setF] = useState({ name: '', email: '', password: '', role: 'student' });
  const [error, setError] = useState(''); const [busy, setBusy] = useState(false); const [touched, setTouched] = useState(false);
  if (user) return <Navigate to="/" replace />;
  const set = (k) => (v) => setF((s) => ({ ...s, [k]: v }));
  const submit = async (e) => {
    e.preventDefault(); setTouched(true); setError('');
    if (validators.required('Name')(f.name) || validators.email(f.email) || validators.password(f.password)) return;
    setBusy(true);
    try { await register({ ...f, name: f.name.trim(), email: f.email.trim() }); nav('/', { replace: true }); }
    catch (err) { setError(err.message); } finally { setBusy(false); }
  };
  return (
    <div className="auth-wrap">
      <form className="card auth" onSubmit={submit} noValidate aria-labelledby="reg-title">
        <div className="actions end"><LangToggle /></div>
        <h1 id="reg-title" className="brand big">{t('Create account')}</h1>
        {error && <div className="alert error" role="alert">{error}</div>}
        <TextField label={t('Full name')} autoComplete="name" value={f.name} onChange={set('name')} validate={validators.required('Name')} touched={touched} />
        <TextField label={t('Email')} type="email" autoComplete="email" value={f.email} onChange={set('email')} validate={validators.email} touched={touched} />
        <TextField label={t('Password')} type="password" autoComplete="new-password" hint={t('At least 8 characters, letters and numbers')} value={f.password} onChange={set('password')} validate={validators.password} touched={touched} />
        <Field label={t('I am a…')}>{(a) => <select {...a} value={f.role} onChange={(e) => set('role')(e.target.value)}><option value="student">{t('Student')}</option><option value="staff">{t('Instructor')}</option></select>}</Field>
        <button className="btn primary block" disabled={busy}>{busy ? t('Creating…') : t('Create account')}</button>
        <p className="muted center">{t('Already registered?')} <Link to="/login">{t('Sign in')}</Link></p>
      </form>
    </div>
  );
}
