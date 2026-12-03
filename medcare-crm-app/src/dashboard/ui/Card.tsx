import type { ReactNode } from 'react';
import { cx } from '../lib/cx';

interface CardProps {
  title: string;
  subtitle?: string;
  actions?: ReactNode;
  className?: string;
  children: ReactNode;
}

/** The basic dark card: title, optional subtitle and actions, then content. */
export function Card({ title, subtitle, actions, className, children }: CardProps) {
  return (
    <section className={cx('card', className)}>
      <header className="card-header">
        <div>
          <h2 className="card-title">{title}</h2>
          {subtitle !== undefined && <p className="card-subtitle">{subtitle}</p>}
        </div>
        {actions}
      </header>
      {children}
    </section>
  );
}
