import { createContext } from 'react';
import type { AuthUser } from '../../api/auth/auth';

export interface AuthContextValue {
  /** Signed-in user, or null on the login screen. */
  user: AuthUser | null;
  signIn: (username: string, password: string) => Promise<void>;
  signOut: () => Promise<void>;
}

export const AuthContext = createContext<AuthContextValue | null>(null);
