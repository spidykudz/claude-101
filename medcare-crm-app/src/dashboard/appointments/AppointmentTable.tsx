import type { Appointment } from '../../api/dashboard/appointments';
import { formatDate, formatMoney, formatTime, fullName, humanize } from '../lib/format';
import { appointmentTone } from '../lib/tones';
import { Badge } from '../ui/Badge';
import { EmptyState } from '../ui/EmptyState';

interface AppointmentTableProps {
  rows: Appointment[];
}

export function AppointmentTable({ rows }: AppointmentTableProps) {
  if (rows.length === 0) {
    return <EmptyState message="No appointments for this filter." />;
  }

  return (
    <div className="table-wrap">
      <table className="table">
        <thead>
          <tr>
            <th scope="col">Date</th>
            <th scope="col">Time</th>
            <th scope="col">Patient</th>
            <th scope="col">Doctor</th>
            <th scope="col">Visit</th>
            <th scope="col" className="cell-num">Fee</th>
            <th scope="col">Status</th>
          </tr>
        </thead>
        <tbody>
          {rows.map((row) => (
            <tr key={row.id}>
              <td>{formatDate(row.appointment_date)}</td>
              <td>{formatTime(row.appointment_date)}</td>
              <td>
                {fullName(row.first_name, row.last_name)}
                <span className="cell-muted"> · {row.mrn}</span>
              </td>
              <td>{row.doctor_name}</td>
              <td>{humanize(row.visit_type)}</td>
              <td className="cell-num">{formatMoney(row.consultation_fee)}</td>
              <td>
                <Badge tone={appointmentTone(row.status)}>{humanize(row.status)}</Badge>
              </td>
            </tr>
          ))}
        </tbody>
      </table>
    </div>
  );
}
