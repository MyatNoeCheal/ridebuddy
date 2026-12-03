import { createContext, useContext, useEffect, useMemo, useCallback, useState } from 'react';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { authApi, tokenStore, setUnauthorizedHandler } from '../api/client';

const Ctx = createContext(null);
export const useAuth = () => useContext(Ctx);

export function AuthProvider({ children }) {
  const qc = useQueryClient(); const [token, setToken] = useState(() => tokenStore.get());
  const hasToken = !!token;
  const me = useQuery({ queryKey: ['me'], queryFn: authApi.me, enabled: hasToken, retry: false, staleTime: 30_000 });
  const [activeChildId, setActive] = useState(null);
  useEffect(() => { setUnauthorizedHandler(() => { tokenStore.clear(); setToken(null); qc.clear(); }); }, [qc]);
  const signIn = useCallback((value) => { tokenStore.set(value); setToken(value); qc.invalidateQueries({ queryKey: ['me'] }); }, [qc]);
  const signOut = useCallback(async () => { try { await authApi.logout(); } catch { /* already expired */ } tokenStore.clear(); setToken(null); qc.clear(); }, [qc]);
  const kids = me.data?.children ?? [];
  const value = useMemo(() => ({
    user: token ? me.data?.user ?? null : null, kids,
    activeChildId: kids.find((c) => c.id === activeChildId)?.id ?? kids[0]?.id ?? null, setActiveChild: setActive,
    isDriver: !!me.data?.is_driver,                    // UX hint only – backend re-checks every request
    loading: hasToken && me.isLoading, signIn, signOut, refresh: () => qc.invalidateQueries({ queryKey: ['me'] }),
  }), [me.data, me.isLoading, hasToken, token, activeChildId, signIn, signOut]);
  return <Ctx.Provider value={value}>{children}</Ctx.Provider>;
}
