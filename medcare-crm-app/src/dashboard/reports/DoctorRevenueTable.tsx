import type { DoctorRevenue } from '../../api/dashboard/reports';
import { formatMoney } from '../lib/format';
import { Card } from '../ui/Card';
import { EmptyState } from '../ui/EmptyState';

interface DoctorRevenueTableProps {
  rows: DoctorRevenue[];
}

/** Billed, collected and invoice count for each doctor. */
export function DoctorRevenueTable({ rows }: DoctorRevenueTableProps) {
  return (
    <Card title="Doctor breakdown" subtitle="Billed, collected and number of invoices">
      {rows.length === 0 ? (
        <EmptyState message="No invoices in this period." />
      ) : (
        <div className="table-wrap">
          <table className="table">
            <thead>
              <tr>
                <th scope="col">Doctor</th>
                <th scope="col" className="cell-num">Billed</th>
                <th scope="col" className="cell-num">Collected</th>
                <th scope="col" className="cell-num">Invoices</th>
              </tr>
            </thead>
            <tbody>
              {rows.map((row, index) => (
                <tr key={`${row.doctor}-${index}`}>
                  <td>{row.doctor}</td>
                  <td className="cell-num">{formatMoney(row.billed)}</td>
                  <td className="cell-num">{formatMoney(row.collected)}</td>
                  <td className="cell-num">{row.invoices.length}</td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      )}
    </Card>
  );
}
