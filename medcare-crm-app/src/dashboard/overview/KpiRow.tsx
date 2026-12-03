import { getRevenueReport, type RevenueReport } from '../../api/dashboard/reports';
import { listPatients, type PatientSummary } from '../../api/dashboard/patients';
import { formatMoney } from '../lib/format';
import { useAsync } from '../hooks/useAsync';
import { AsyncView } from '../ui/AsyncView';
import { StatCard } from '../ui/StatCard';

interface KpiData {
  patients: PatientSummary[];
  report: RevenueReport;
}

async function loadKpis(): Promise<KpiData> {
  const [patients, report] = await Promise.all([listPatients(), getRevenueReport()]);
  return { patients, report };
}

/** Four headline figures: patients, billed, collected and outstanding. */
export function KpiRow() {
  const state = useAsync(loadKpis, []);

  return (
    <AsyncView state={state} errorTitle="Couldn't load the summary">
      {({ patients, report }) => (
        <div className="kpi-row">
          <StatCard
            label="Patients"
            value={String(patients.length)}
            hint={`${patients.filter((patient) => patient.status === 'active').length} active`}
          />
          <StatCard label="Billed" value={formatMoney(report.total_billed)} />
          <StatCard label="Collected" value={formatMoney(report.total_collected)} />
          <StatCard label="Outstanding" value={formatMoney(report.outstanding)} accent />
        </div>
      )}
    </AsyncView>
  );
}
