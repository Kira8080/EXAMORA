import { useRef, useState } from 'react';
import { api, post } from '../api.js';
import { useAuth } from '../auth.jsx';
import { Avatar, PageHeader, TextField, useToast } from '../ui.jsx';
import { validators } from '../utils.js';

function ChangePassword() {
  const toast = useToast(); const [f, setF] = useState({ current: '', next: '' }); const [tried, setTried] = useState(false); const [busy, setBusy] = useState(false);
  const submit = async (e) => {
    e.preventDefault(); setTried(true); if (!f.current || validators.password(f.next)) return; setBusy(true);
    try { await post('/auth/password', { current_password: f.current, new_password: f.next }); toast('Password changed', 'success'); setF({ current: '', next: '' }); setTried(false); }
    catch (err) { toast(err.message, 'error'); } finally { setBusy(false); }
  };
  return (
    <form className="card" onSubmit={submit} noValidate aria-labelledby="pw-title"><h2 id="pw-title">Change password</h2>
      <TextField label="Current password" type="password" autoComplete="current-password" value={f.current} onChange={(v) => setF({ ...f, current: v })} validate={(v) => (v ? '' : 'Required')} touched={tried} />
      <TextField label="New password" type="password" autoComplete="new-password" hint="At least 8 characters, letters and numbers" value={f.next} onChange={(v) => setF({ ...f, next: v })} validate={validators.password} touched={tried} />
      <div className="actions end"><button className="btn primary" disabled={busy}>Update password</button></div>
    </form>
  );
}
export default function Profile() {
  const { user, refresh } = useAuth(); const toast = useToast(); const ref = useRef(null); const [busy, setBusy] = useState(false); const [version, setVersion] = useState(0);
  const onFile = async (e) => {
    const file = e.target.files?.[0]; if (!file) return;
    if (file.size > 2 * 1024 * 1024) { toast('Image is larger than 2 MB.', 'error'); e.target.value = ''; return; }
    const form = new FormData(); form.append('kind', 'avatar'); form.append('file', file); setBusy(true);
    try { await api('/uploads', { method: 'POST', form }); await refresh(); setVersion((v) => v + 1); toast('Profile photo updated', 'success'); } catch (err) { toast(err.message, 'error'); } finally { setBusy(false); e.target.value = ''; }
  };
  return (
    <>
      <PageHeader title="Profile" />
      <section className="card profile">
        <Avatar key={version} user={user} size={96} />
        <div><h2>{user.name}</h2><p className="muted">{user.email}</p><p><span className="badge purple">{user.role}</span></p>
          <button type="button" className="btn" onClick={() => ref.current?.click()} disabled={busy}>{busy ? 'Uploading…' : 'Change photo'}</button>
          <input ref={ref} type="file" hidden accept="image/png,image/jpeg,image/webp" onChange={onFile} aria-label="Profile photo file" />
          <p className="muted small-text">PNG, JPEG or WebP, up to 2 MB.</p></div>
      </section>
      <ChangePassword />
    </>
  );
}
