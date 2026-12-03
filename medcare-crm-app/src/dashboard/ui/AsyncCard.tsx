import type { ReactNode } from 'react';
import type { AsyncState } from '../hooks/useAsync';
import { AsyncView } from './AsyncView';
import { Card } from './Card';

interface AsyncCardProps<T> {
  title: string;
  subtitle?: string;
  actions?: ReactNode;
  className?: string;
  state: AsyncState<T>;
  children: (data: T) => ReactNode;
}

/** A card that loads its own data. Each card fails or loads on its own. */
export function AsyncCard<T>({ title, subtitle, actions, className, state, children }: AsyncCardProps<T>) {
  return (
    <Card title={title} subtitle={subtitle} actions={actions} className={className}>
      <AsyncView state={state} errorTitle={`Couldn't load ${title.toLowerCase()}`}>
        {children}
      </AsyncView>
    </Card>
  );
}
