import { useState, type FormEvent } from 'react';
import { errorMessage } from '../lib/errors';
import { Field } from '../ui/Field';
import { useAuth } from './useAuth';

/** Sign-in screen. Shown until the API has issued a token. */
export function LoginForm() {
  const { signIn } = useAuth();
  const [username, setUsername] = useState('');
  const [password, setPassword] = useState('');
  const [error, setError] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);

  async function handleSubmit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    setError(null);
    setBusy(true);
    try {
      await signIn(username.trim(), password);
    } catch (caught) {
      setError(errorMessage(caught));
      setPassword('');
    } finally {
      setBusy(false);
    }
  }

  return (
    <div className="login-page">
      <section className="login-card" aria-labelledby="login-title">
        <span className="brand-mark" aria-hidden="true" />
        <h1 id="login-title">MedCare CRM</h1>
        <p className="page-subtitle">Sign in with your clinic account.</p>

        <form className="form-stack" onSubmit={handleSubmit}>
          <Field label="Username">
            <input
              className="input"
              autoComplete="username"
              required
              value={username}
              onChange={(event) => setUsername(event.target.value)}
            />
          </Field>
          <Field label="Password">
            <input
              className="input"
              type="password"
              autoComplete="current-password"
              required
              value={password}
              onChange={(event) => setPassword(event.target.value)}
            />
          </Field>
          {error !== null && <p className="form-error" role="alert">{error}</p>}
          <button className="btn btn-primary btn-block" type="submit" disabled={busy}>
            {busy ? 'Signing in…' : 'Sign in'}
          </button>
        </form>
      </section>
    </div>
  );
}
