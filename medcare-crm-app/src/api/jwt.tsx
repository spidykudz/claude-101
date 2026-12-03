import { jwtDecode, type JwtPayload } from 'jwt-decode';

// ---------------------------------------------------------------------------
// Base URL
// VITE_BACKEND_URL comes from .env. Vite only exposes VITE_* variables to the browser.
// "/" means same origin: vite.config.ts proxies /api to the PHP server in development.
// ---------------------------------------------------------------------------
const BACKEND_URL: string | undefined = import.meta.env.VITE_BACKEND_URL;

/** Route prefix of the PHP JSON API (migrated/routes/routes.php). */
const API_PREFIX = '/api/v1';

export function getApiBaseUrl(): string {
  if (!BACKEND_URL) {
    throw new Error('BACKEND_URL is not set. Check the .env file.');
  }
  return `${BACKEND_URL.replace(/\/+$/, '')}${API_PREFIX}`;
}

// ---------------------------------------------------------------------------
// Access token
// SECURITY: the JWT lives ONLY in memory. It is never written to localStorage,
// sessionStorage, cookies set by JavaScript, or the URL.
// ---------------------------------------------------------------------------
let accessToken: string | null = null;

export function setAccessToken(token: string): void {
  accessToken = token;
}

export function getAccessToken(): string | null {
  return accessToken;
}

export function clearAccessToken(): void {
  accessToken = null;
}

// ---------------------------------------------------------------------------
// JWT helpers (jwt-decode v4)
// ---------------------------------------------------------------------------

/** Reads the claims of a token. This does NOT verify the signature; only PHP does that. */
export function decodeToken(token: string): JwtPayload {
  return jwtDecode<JwtPayload>(token);
}

/** True when the token expires within `marginSeconds` (default 30 s), or cannot be read. */
export function isTokenExpired(token: string, marginSeconds = 30): boolean {
  try {
    const { exp } = decodeToken(token);
    return typeof exp !== 'number' || exp * 1000 - Date.now() < marginSeconds * 1000;
  } catch {
    return true;
  }
}

// ---------------------------------------------------------------------------
// Errors
// ---------------------------------------------------------------------------

/** Error thrown for every failed API call. `message` is safe to show to the user. */
export class ApiError extends Error {
  readonly status: number;
  readonly code: string;

  constructor(status: number, code: string, message: string) {
    super(message);
    this.name = 'ApiError';
    this.status = status;
    this.code = code;
  }
}

/** Reads { "error": { "code", "message" } } from a failed response, with a safe fallback. */
function readErrorPayload(data: unknown, status: number): { code: string; message: string } {
  if (data && typeof data === 'object' && 'error' in data) {
    const error = data.error;
    if (error && typeof error === 'object' && 'code' in error && 'message' in error) {
      if (typeof error.code === 'string' && typeof error.message === 'string') {
        return { code: error.code, message: error.message };
      }
    }
  }
  return { code: 'http_error', message: `Request failed (${status}).` };
}

// ---------------------------------------------------------------------------
// Request helper used by every API module
// ---------------------------------------------------------------------------

export interface ApiRequestOptions {
  method?: 'GET' | 'POST';
  /** Query string values. Entries that are undefined or '' are left out. */
  query?: Record<string, string | undefined>;
  /** JSON body (POST only). */
  body?: unknown;
}

/**
 * Calls the PHP API and returns the parsed JSON body.
 * Adds "Authorization: Bearer <jwt>" when a token is in memory.
 * Throws ApiError for network failures and for every non-2xx response.
 */
export async function apiRequest<T>(path: string, options: ApiRequestOptions = {}): Promise<T> {
  const method = options.method ?? 'GET';

  const params = new URLSearchParams();
  for (const [key, value] of Object.entries(options.query ?? {})) {
    if (value !== undefined && value !== '') {
      params.set(key, value);
    }
  }
  const queryString = params.toString();
  const url = `${getApiBaseUrl()}${path}${queryString ? `?${queryString}` : ''}`;

  const headers: Record<string, string> = { Accept: 'application/json' };

  // The gateway rejects every POST that is not application/json, even without a body.
  if (method === 'POST') {
    headers['Content-Type'] = 'application/json; charset=utf-8';
  }

  const token = getAccessToken();
  if (token) {
    if (isTokenExpired(token)) {
      clearAccessToken();
      throw new ApiError(401, 'token_expired', 'Your session has expired. Please sign in again.');
    }
    headers.Authorization = `Bearer ${token}`;
  }

  let response: Response;
  try {
    response = await fetch(url, {
      method,
      headers,
      body: options.body === undefined ? undefined : JSON.stringify(options.body),
      cache: 'no-store',
    });
  } catch {
    throw new ApiError(0, 'network_error', 'Cannot reach the server. Check your connection.');
  }

  const text = await response.text();
  let data: unknown = null;
  if (text !== '') {
    try {
      data = JSON.parse(text);
    } catch {
      data = null;
    }
  }

  if (!response.ok) {
    // The server has rejected the token: forget it so the user signs in again.
    if (response.status === 401) {
      clearAccessToken();
    }
    const { code, message } = readErrorPayload(data, response.status);
    throw new ApiError(response.status, code, message);
  }

  return data as T;
}
