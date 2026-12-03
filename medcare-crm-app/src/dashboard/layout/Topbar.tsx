import { useLocation } from 'react-router';
import { useAuth } from '../auth/useAuth';
import { findItemByPath } from '../navigation/navigation';

/** Breadcrumb with the current page, the signed-in user and sign out. */
export function Topbar() {
  const { pathname } = useLocation();
  const { user, signOut } = useAuth();
  const current = findItemByPath(pathname);

  return (
    <header className="topbar">
      <nav className="crumbs" aria-label="Breadcrumb">
        <span>Clinic</span>
        <span aria-hidden="true">›</span>
        <strong>{current?.label ?? 'Page'}</strong>
      </nav>

      <div className="topbar-user">
        {user !== null && <span className="user-chip">Hi, {user.full_name}</span>}
        <button type="button" className="btn btn-ghost btn-small" onClick={() => void signOut()}>
          Sign out
        </button>
      </div>
    </header>
  );
}
