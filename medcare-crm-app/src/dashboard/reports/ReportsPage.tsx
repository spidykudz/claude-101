import { useState } from 'react';
import { getRevenueReport, type RevenueReportParams } from '../../api/dashboard/reports';
import { RevenueBarChart } from '../charts/RevenueBarChart';
import { useAsync } from '../hooks/useAsync';
import { AsyncView } from '../ui/AsyncView';
import { Card } from '../ui/Card';
import { PageHeader } from '../ui/PageHeader';
import { DateRangeForm } from './DateRangeForm';
import { DoctorRevenueTable } from './DoctorRevenueTable';
import { ReportSummary } from './ReportSummary';

/** Revenue report with a date range, a chart and a table per doctor. */
export function ReportsPage() {
  const [range, setRange] = useState<RevenueReportParams>({});
  const report = useAsync(() => getRevenueReport(range), [range]);

  return (
    <>
      <PageHeader title="Reports" subtitle="Revenue by doctor. Leave the dates empty for all time." />
      <DateRangeForm onApply={setRange} />

      <AsyncView state={report} errorTitle="Couldn't load the revenue report">
        {(data) => (
          <>
            <ReportSummary report={data} />
            <Card title="Billed against collected" subtitle="Per doctor">
              <RevenueBarChart rows={data.doctors} />
            </Card>
            <DoctorRevenueTable rows={data.doctors} />
          </>
        )}
      </AsyncView>
    </>
  );
}
