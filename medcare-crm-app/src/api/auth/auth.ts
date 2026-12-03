import { apiRequest, clearAccessToken, setAccessToken } from '../jwt';

/** User returned by POST /auth/login (see api_current_user() in migrated/routes/api.php). */
export interface AuthUser {
  id: number;
  tenant_id: number;
  full_name: string;
  role: string;
}

interface LoginResponse {
  token_type: 'Bearer';
  access_token: string;
  /** Seconds until the token expires. */
  expires_in: number;
  user: AuthUser;
}

/**
 * POST /auth/login. Stores the access token in memory and returns the signed-in user.
 * The backend also sets the HttpOnly token cookie itself.
 */
export async function login(username: string, password: string): Promise<AuthUser> {
  const response = await apiRequest<LoginResponse>('/auth/login', {
    method: 'POST',
    body: { username, password },
  });

  setAccessToken(response.access_token);
  return response.user;
}

/**
 * POST /auth/logout. The backend only clears its cookie (tokens are stateless),
 * so the token is always dropped from memory, even if the request fails.
 */
export async function logout(): Promise<void> {
  try {
    await apiRequest<{ status: string }>('/auth/logout', { method: 'POST' });
  } finally {
    clearAccessToken();
  }
}
