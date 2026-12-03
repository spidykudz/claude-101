import { useCallback, useMemo, useState, type ReactNode } from 'react';
import { login, logout, type AuthUser } from '../../api/auth/auth';
import { AuthContext, type AuthContextValue } from './AuthContext';

interface AuthProviderProps {
  children: ReactNode;
}

/** Keeps the signed-in user. The access token itself stays in memory (api/jwt.tsx). */
export function AuthProvider({ children }: AuthProviderProps) {
  const [user, setUser] = useState<AuthUser | null>(null);

  const signIn = useCallback(async (username: string, password: string) => {
    const signedIn = await login(username, password);
    setUser(signedIn);
  }, []);

  const signOut = useCallback(async () => {
    try {
      await logout();
    } catch {
      // The token is dropped in memory even when the request fails (see logout()).
    }
    setUser(null);
  }, []);

  const value = useMemo<AuthContextValue>(() => ({ user, signIn, signOut }), [user, signIn, signOut]);

  return <AuthContext.Provider value={value}>{children}</AuthContext.Provider>;
}
