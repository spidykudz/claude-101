import type { Appointment } from '../../api/dashboard/appointments';
import { formatTime, fullName, humanize, toDateKey } from '../lib/format';
import { appointmentTone } from '../lib/tones';
import { Badge } from '../ui/Badge';
import { EmptyState } from '../ui/EmptyState';

interface AgendaListProps {
  rows: Appointment[];
}

/** The appointments that fall on today, earliest first. */
export function AgendaList({ rows }: AgendaListProps) {
  const today = toDateKey(new Date());
  const todays = rows
    .filter((row) => row.appointment_date.startsWith(today))
    .sort((a, b) => a.appointment_date.localeCompare(b.appointment_date));

  if (todays.length === 0) {
    return <EmptyState message="No appointments today." />;
  }

  return (
    <ul className="list">
      {todays.map((row) => (
        <li className="list-item" key={row.id}>
          <div className="list-main">
            <strong>{formatTime(row.appointment_date)} · {fullName(row.first_name, row.last_name)}</strong>
            <span>{row.doctor_name} · {humanize(row.visit_type)}</span>
          </div>
          <div className="list-side">
            <Badge tone={appointmentTone(row.status)}>{humanize(row.status)}</Badge>
          </div>
        </li>
      ))}
    </ul>
  );
}
