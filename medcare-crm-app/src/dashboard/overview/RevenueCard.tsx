import { getRevenueReport } from '../../api/dashboard/reports';
import { RevenueBarChart } from '../charts/RevenueBarChart';
import { useAsync } from '../hooks/useAsync';
import { AsyncCard } from '../ui/AsyncCard';

/** The revenue chart on the overview: billed against collected, per doctor. */
export function RevenueCard() {
  const state = useAsync(() => getRevenueReport(), []);

  return (
    <AsyncCard title="Revenue by doctor" subtitle="Billed against collected, all time" state={state}>
      {(report) => <RevenueBarChart rows={report.doctors} />}
    </AsyncCard>
  );
}
