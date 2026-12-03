import type { ReactNode } from 'react';
import type { AsyncState } from '../hooks/useAsync';
import { ErrorState } from './ErrorState';
import { Skeleton } from './Skeleton';

interface AsyncViewProps<T> {
  state: AsyncState<T>;
  /** Heading of the error message when the load failed. */
  errorTitle: string;
  children: (data: T) => ReactNode;
}

/** Shows a skeleton while loading, an error with "Try again", or the data. */
export function AsyncView<T>({ state, errorTitle, children }: AsyncViewProps<T>) {
  if (state.data !== undefined) {
    return <>{children(state.data)}</>;
  }
  if (state.error !== null) {
    return <ErrorState title={errorTitle} message={state.error} onRetry={state.reload} />;
  }
  return <Skeleton />;
}
