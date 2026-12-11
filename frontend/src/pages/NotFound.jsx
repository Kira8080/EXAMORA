import { Link } from 'react-router-dom';
export default function NotFound({ standalone }) {
  return <div className={standalone ? 'auth-wrap' : ''}><div className="card center"><h1>Page not found</h1><p className="muted">The page you are looking for does not exist.</p><Link className="btn primary" to="/">Back to home</Link></div></div>;
}
