import { createContext, useContext, useEffect, useState, useCallback } from 'react';
import { Navigate, Outlet, useLocation } from 'react-router-dom';
import { get, post, onUnauthorized, resetCsrf } from './api.js';

const AuthContext = createContext(null);
export const useAuth = () => useContext(AuthContext);

export function AuthProvider({ children }) {
  const [user, setUser] = useState(null);
  const [loading, setLoading] = useState(true);
  useEffect(() => {
    get('/auth/me').then((r) => setUser(r.user)).catch(() => setUser(null)).finally(() => setLoading(false));
    return onUnauthorized(() => setUser(null));
  }, []);
  const login = useCallback(async (email, password) => { const r = await post('/auth/login', { email, password }); setUser(r.user); return r.user; }, []);
  const register = useCallback(async (data) => { const r = await post('/auth/register', data); setUser(r.user); return r.user; }, []);
  const logout = useCallback(async () => { try { await post('/auth/logout'); } finally { resetCsrf(); setUser(null); } }, []);
  const refresh = useCallback(() => get('/auth/me').then((r) => setUser(r.user)), []);
  return <AuthContext.Provider value={{ user, loading, login, register, logout, refresh }}>{children}</AuthContext.Provider>;
}

/** Route guard: redirects anonymous visitors to /login and users without the required role to "/". */
export function ProtectedRoute({ roles }) {
  const { user, loading } = useAuth();
  const location = useLocation();
  if (loading) return <p className="center muted" role="status">Loading…</p>;
  if (!user) return <Navigate to="/login" replace state={{ from: location.pathname }} />;
  if (roles && !roles.includes(user.role)) return <Navigate to="/" replace />;
  return <Outlet />;
}
