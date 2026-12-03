import { useCallback, useEffect, useState, type DependencyList } from 'react';
import { errorMessage } from '../lib/errors';

export interface AsyncState<T> {
  /** Last successful result. It stays visible while a reload runs. */
  data: T | undefined;
  /** Message to show when the last load failed. */
  error: string | null;
  /** True while a load is running. */
  isPending: boolean;
  /** Runs the task again. */
  reload: () => void;
}

interface Snapshot<T> {
  data: T | undefined;
  error: string | null;
  isPending: boolean;
}

/**
 * Runs `task` when `deps` change or when reload() is called.
 * Results of runs that were superseded are ignored.
 */
export function useAsync<T>(task: () => Promise<T>, deps: DependencyList): AsyncState<T> {
  const [snapshot, setSnapshot] = useState<Snapshot<T>>({ data: undefined, error: null, isPending: true });
  const [version, setVersion] = useState(0);

  useEffect(() => {
    let active = true;
    setSnapshot((previous) => ({ ...previous, error: null, isPending: true }));

    task()
      .then((data) => {
        if (active) {
          setSnapshot({ data, error: null, isPending: false });
        }
      })
      .catch((error: unknown) => {
        if (active) {
          setSnapshot({ data: undefined, error: errorMessage(error), isPending: false });
        }
      });

    return () => {
      active = false;
    };
    // `deps` is chosen by the caller; `version` makes reload() run the task again.
  }, [...deps, version]);

  const reload = useCallback(() => setVersion((value) => value + 1), []);

  return { ...snapshot, reload };
}
