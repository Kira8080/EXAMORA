import { createContext, useCallback, useContext, useEffect, useId, useRef, useState } from 'react';
import { useI18n } from './i18n.jsx';

// ---------- Toasts (aria-live) ----------
const ToastContext = createContext(() => {});
export const useToast = () => useContext(ToastContext);
export function ToastProvider({ children }) {
  const [items, setItems] = useState([]);
  const push = useCallback((message, kind = 'info') => {
    const id = Math.random().toString(36).slice(2);
    setItems((l) => [...l.slice(-3), { id, message, kind }]);
    setTimeout(() => setItems((l) => l.filter((t) => t.id !== id)), 5000);
  }, []);
  return (
    <ToastContext.Provider value={push}>
      {children}
      <div className="toasts" role="status" aria-live="polite">{items.map((t) => <div key={t.id} className={`toast ${t.kind}`}>{t.message}</div>)}</div>
    </ToastContext.Provider>
  );
}

// ---------- Form field with live validation ----------
export function Field({ label, error, hint, children, ...rest }) {
  const id = useId();
  const child = typeof children === 'function' ? children({ id, 'aria-invalid': !!error, 'aria-describedby': error ? `${id}-err` : hint ? `${id}-hint` : undefined }) : null;
  return (
    <div className="field">
      <label htmlFor={id}>{label}</label>
      {child}
      {hint && !error && <small id={`${id}-hint`} className="muted">{hint}</small>}
      {error && <small id={`${id}-err`} className="error" role="alert">{error}</small>}
    </div>
  );
}
/** Text input that validates on change/blur once touched. */
export function TextField({ label, value, onChange, validate, type = 'text', hint, touched, ...props }) {
  const [blurred, setBlurred] = useState(false);
  const error = (blurred || touched) && validate ? validate(value) : '';
  return (
    <Field label={label} error={error} hint={hint}>
      {(a) => <input {...a} {...props} type={type} value={value} onChange={(e) => onChange(e.target.value)} onBlur={() => setBlurred(true)} />}
    </Field>
  );
}

// ---------- Small display pieces ----------
export const Spinner = ({ label = 'Loading…' }) => { const { t } = useI18n(); return <p className="center muted" role="status">{t(label)}</p>; };
export const ErrorBox = ({ message, onRetry }) => (
  <div className="alert error" role="alert">{message}{onRetry && <button className="btn small" onClick={onRetry}>Retry</button>}</div>
);
export const Empty = ({ children }) => <p className="empty">{children}</p>;
export const Badge = ({ kind = 'muted', children }) => <span className={`badge ${kind}`}>{children}</span>;
export const statusKind = { published: 'green', draft: 'yellow', closed: 'muted', graded: 'green', in_progress: 'yellow', active: 'green', inactive: 'red', queued: 'yellow', running: 'yellow', done: 'green', failed: 'red' };
export const StatusBadge = ({ status }) => { const { t } = useI18n(); return <Badge kind={statusKind[status] || 'muted'}>{t(String(status).replace('_', ' '))}</Badge>; };
export function StatCard({ label, value, hint }) {
  return <div className="card stat"><span className="muted">{label}</span><strong>{value}</strong>{hint && <small className="muted">{hint}</small>}</div>;
}
export function PageHeader({ title, children }) {
  return <div className="page-head"><h1>{title}</h1><div className="actions">{children}</div></div>;
}

// ---------- Server-side pagination controls ----------
export function Pagination({ meta, onPage }) {
  const { t } = useI18n();
  if (!meta || meta.pages <= 1) return meta ? <p className="muted small-text">{meta.total === 1 ? t('1 results') : t('{total} results', { total: meta.total })}</p> : null;
  return (
    <nav className="pagination" aria-label="Pagination">
      <button className="btn small" onClick={() => onPage(meta.page - 1)} disabled={meta.page <= 1} aria-label="Previous page">{t('‹ Prev')}</button>
      <span aria-live="polite">{t('Page {page} of {pages} · {total} results', { page: meta.page, pages: meta.pages, total: meta.total })}</span>
      <button className="btn small" onClick={() => onPage(meta.page + 1)} disabled={meta.page >= meta.pages} aria-label="Next page">{t('Next ›')}</button>
    </nav>
  );
}

// ---------- Modal / confirm dialog (Esc closes, Tab is trapped inside, focus returns to the opener) ----------
export function Modal({ title, onClose, children }) {
  const ref = useRef(null);
  useEffect(() => {
    const prev = document.activeElement; ref.current?.focus();
    const onKey = (e) => {
      if (e.key === 'Escape') { onClose(); return; }
      if (e.key !== 'Tab' || !ref.current) return;
      const f = [...ref.current.querySelectorAll('button,[href],input,select,textarea,[tabindex]:not([tabindex="-1"])')].filter((x) => !x.disabled);
      if (!f.length) { e.preventDefault(); return; }
      const first = f[0]; const last = f[f.length - 1]; const active = document.activeElement;
      if (e.shiftKey && (active === first || active === ref.current)) { e.preventDefault(); last.focus(); }
      else if (!e.shiftKey && active === last) { e.preventDefault(); first.focus(); }
    };
    document.addEventListener('keydown', onKey);
    return () => { document.removeEventListener('keydown', onKey); prev?.focus?.(); };
  }, [onClose]);
  return (
    <div className="modal-backdrop" onMouseDown={(e) => e.target === e.currentTarget && onClose()}>
      <div className="modal card" role="dialog" aria-modal="true" aria-label={title} tabIndex={-1} ref={ref}>
        <h2>{title}</h2>{children}
      </div>
    </div>
  );
}
export function Confirm({ title, message, confirmLabel = 'Confirm', danger, onConfirm, onClose }) {
  const { t } = useI18n();
  return (
    <Modal title={title} onClose={onClose}>
      <p>{message}</p>
      <div className="actions end"><button className="btn" onClick={onClose}>{t('Cancel')}</button><button className={`btn ${danger ? 'danger' : 'primary'}`} onClick={onConfirm}>{t(confirmLabel)}</button></div>
    </Modal>
  );
}
export function Avatar({ user, size = 36 }) {
  return user?.avatar_upload_id
    ? <img className="avatar" style={{ width: size, height: size }} src={`/api/v1/uploads/${user.avatar_upload_id}`} alt="" />
    : <span className="avatar" style={{ width: size, height: size, fontSize: size * 0.42 }} aria-hidden="true">{(user?.name || '?').slice(0, 1).toUpperCase()}</span>;
}
