import { Link } from 'react-router';
import { ROUTES } from '../routes';
import { PageHeader } from './PageHeader';

/** Shown for any path that is not in the menu. */
export function NotFoundPage() {
  return (
    <>
      <PageHeader title="Page not found" subtitle="This page does not exist." />
      <Link className="btn btn-ghost" to={ROUTES.overview}>
        Back to overview
      </Link>
    </>
  );
}
