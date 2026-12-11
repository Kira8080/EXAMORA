import { useCallback, useEffect, useRef, useState } from 'react';

export function useDebounce(value, delay = 350) {
  const [v, setV] = useState(value);
  useEffect(() => { const t = setTimeout(() => setV(value), delay); return () => clearTimeout(t); }, [value, delay]);
  return v;
}
/** Loads data with loading / error state; reload() re-runs it. */
export function useAsync(fn, deps) {
  const [state, setState] = useState({ data: null, error: '', loading: true });
  const seq = useRef(0);
  const run = useCallback(() => {
    const id = ++seq.current;
    setState((s) => ({ ...s, loading: true, error: '' }));
    return Promise.resolve().then(fn).then(
      (data) => { if (id === seq.current) setState({ data, error: '', loading: false }); },
      (e) => { if (id === seq.current) setState({ data: null, error: e.message || 'Something went wrong', loading: false }); });
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, deps);
  useEffect(() => { run(); }, [run]);
  return { ...state, reload: run };
}
