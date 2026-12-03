import type { RevenueReport } from '../../api/dashboard/reports';
import { formatMoney } from '../lib/format';
import { StatCard } from '../ui/StatCard';

interface ReportSummaryProps {
  report: RevenueReport;
}

/** Totals of the report: billed, collected and what is still outstanding. */
export function ReportSummary({ report }: ReportSummaryProps) {
  return (
    <div className="kpi-row">
      <StatCard label="Total billed" value={formatMoney(report.total_billed)} />
      <StatCard label="Total collected" value={formatMoney(report.total_collected)} />
      <StatCard label="Outstanding" value={formatMoney(report.outstanding)} accent />
    </div>
  );
}
