import { cx } from '../lib/cx';

interface StatCardProps {
  label: string;
  value: string;
  hint?: string;
  /** Filled cyan card for the figure that needs attention. */
  accent?: boolean;
}

/** One headline figure. */
export function StatCard({ label, value, hint, accent = false }: StatCardProps) {
  return (
    <div className={cx('stat-card', accent && 'stat-card-accent')}>
      <p className="stat-label">{label}</p>
      <p className="stat-value">{value}</p>
      {hint !== undefined && <p className="stat-hint">{hint}</p>}
    </div>
  );
}
