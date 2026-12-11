import { useEffect, useState } from 'react';
import { get, patch, post } from '../api.js';
import { useAuth } from '../auth.jsx';
import { useAsync, useDebounce } from '../hooks.js';
import { Empty, ErrorBox, Field, Modal, PageHeader, Pagination, Spinner, StatusBadge, TextField, useToast } from '../ui.jsx';
import { fmtDate, validators } from '../utils.js';

function NewUser({ onClose, onDone }) {
  const toast = useToast(); const [f, setF] = useState({ name: '', email: '', password: '', role: 'staff' }); const [tried, setTried] = useState(false);
  const set = (k) => (v) => setF((s) => ({ ...s, [k]: v }));
  const submit = async (e) => {
    e.preventDefault(); setTried(true); if (validators.required('Name')(f.name) || validators.email(f.email) || validators.password(f.password)) return;
    try { await post('/users', f); toast('User created', 'success'); onDone(); } catch (err) { toast(err.message, 'error'); }
  };
  return (
    <Modal title="Add user" onClose={onClose}><form onSubmit={submit} noValidate>
      <TextField label="Full name" value={f.name} onChange={set('name')} validate={validators.required('Name')} touched={tried} />
      <TextField label="Email" type="email" value={f.email} onChange={set('email')} validate={validators.email} touched={tried} />
      <TextField label="Temporary password" type="password" value={f.password} onChange={set('password')} validate={validators.password} touched={tried} />
      <Field label="Role">{(a) => <select {...a} value={f.role} onChange={(e) => set('role')(e.target.value)}><option value="staff">Instructor</option><option value="admin">Admin</option><option value="student">Student</option></select>}</Field>
      <div className="actions end"><button type="button" className="btn" onClick={onClose}>Cancel</button><button className="btn primary">Create</button></div>
    </form></Modal>
  );
}
function ResetPassword({ user, onClose }) {
  const toast = useToast(); const [pw, setPw] = useState(''); const [tried, setTried] = useState(false);
  const submit = async (e) => {
    e.preventDefault(); setTried(true); if (validators.password(pw)) return;
    try { await patch(`/users/${user.id}`, { password: pw }); toast(`Password reset for ${user.name}. The account is unlocked.`, 'success'); onClose(); } catch (err) { toast(err.message, 'error'); }
  };
  return (
    <Modal title={`Reset password — ${user.name}`} onClose={onClose}><form onSubmit={submit} noValidate>
      <TextField label="New temporary password" type="password" autoComplete="new-password" value={pw} onChange={setPw} validate={validators.password} touched={tried} />
      <div className="actions end"><button type="button" className="btn" onClick={onClose}>Cancel</button><button className="btn primary">Reset password</button></div>
    </form></Modal>
  );
}
export default function Users() {
  const { user } = useAuth(); const toast = useToast();
  const [q, setQ] = useState(''); const [role, setRole] = useState(''); const [status, setStatus] = useState(''); const [page, setPage] = useState(1); const [adding, setAdding] = useState(false); const [resetFor, setResetFor] = useState(null);
  const dq = useDebounce(q); useEffect(() => setPage(1), [dq, role, status]);
  const { data, error, loading, reload } = useAsync(() => get('/users', { q: dq, role, status, page, per_page: 10 }), [dq, role, status, page]);
  const update = async (id, body, msg) => { try { await patch(`/users/${id}`, body); toast(msg, 'success'); reload(); } catch (e) { toast(e.message, 'error'); } };
  return (
    <>
      <PageHeader title="Users"><button className="btn primary" onClick={() => setAdding(true)}>+ Add user</button></PageHeader>
      <section className="card filters" aria-label="Filters">
        <div className="field"><label htmlFor="u-q">Search</label><input id="u-q" type="search" placeholder="Name or email…" value={q} onChange={(e) => setQ(e.target.value)} /></div>
        <div className="field"><label htmlFor="u-r">Role</label><select id="u-r" value={role} onChange={(e) => setRole(e.target.value)}><option value="">All</option><option value="admin">Admin</option><option value="staff">Instructor</option><option value="student">Student</option></select></div>
        <div className="field"><label htmlFor="u-s">Status</label><select id="u-s" value={status} onChange={(e) => setStatus(e.target.value)}><option value="">All</option><option value="active">Active</option><option value="inactive">Inactive</option></select></div>
      </section>
      {loading && !data ? <Spinner /> : error ? <ErrorBox message={error} onRetry={reload} /> : !data.data.length ? <Empty>No users found.</Empty> : (
        <section className="card"><div className="table-wrap"><table>
          <thead><tr><th>Name</th><th>Role</th><th>Status</th><th>Last login</th><th><span className="sr-only">Actions</span></th></tr></thead>
          <tbody>{data.data.map((u) => { const me = u.id === user.id; return (
            <tr key={u.id}><td data-label="Name"><strong>{u.name}</strong>{me && ' (you)'}<br /><small className="muted">{u.email}</small></td>
              <td data-label="Role"><select aria-label={`Role for ${u.name}`} value={u.role} disabled={me} onChange={(e) => update(u.id, { role: e.target.value }, 'Role updated')}><option value="admin">Admin</option><option value="staff">Instructor</option><option value="student">Student</option></select></td>
              <td data-label="Status"><StatusBadge status={u.status} /></td><td data-label="Last login">{fmtDate(u.last_login_at)}</td>
              <td className="row-actions"><button className="btn small" disabled={me} onClick={() => setResetFor(u)}>Reset password</button><button className={`btn small ${u.status === 'active' ? 'danger' : ''}`} disabled={me} onClick={() => update(u.id, { status: u.status === 'active' ? 'inactive' : 'active' }, u.status === 'active' ? 'User deactivated' : 'User activated')}>{u.status === 'active' ? 'Deactivate' : 'Activate'}</button></td></tr>); })}
          </tbody></table></div><Pagination meta={data.meta} onPage={setPage} /></section>)}
      {resetFor && <ResetPassword user={resetFor} onClose={() => setResetFor(null)} />}
      {adding && <NewUser onClose={() => setAdding(false)} onDone={() => { setAdding(false); reload(); }} />}
    </>
  );
}
