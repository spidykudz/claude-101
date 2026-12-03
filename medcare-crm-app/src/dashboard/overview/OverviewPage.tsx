import { formatLongDate } from '../lib/format';
import { PageHeader } from '../ui/PageHeader';
import { KpiRow } from './KpiRow';
import { OpenInvoicesCard } from './OpenInvoicesCard';
import { RevenueCard } from './RevenueCard';
import { TodayAppointmentsCard } from './TodayAppointmentsCard';

/** Dashboard home: headline figures, then one card per data source. */
export function OverviewPage() {
  return (
    <>
      <PageHeader title="Overview" subtitle={formatLongDate(new Date())} />
      <KpiRow />
      <div className="overview-grid">
        <RevenueCard />
        <TodayAppointmentsCard />
        <OpenInvoicesCard />
      </div>
    </>
  );
}
