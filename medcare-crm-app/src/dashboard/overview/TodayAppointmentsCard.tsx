import { listAppointments } from '../../api/dashboard/appointments';
import { useAsync } from '../hooks/useAsync';
import { formatLongDate } from '../lib/format';
import { AsyncCard } from '../ui/AsyncCard';
import { AgendaList } from './AgendaList';

/** Today's appointments, filtered from the full list. */
export function TodayAppointmentsCard() {
  const state = useAsync(() => listAppointments(), []);

  return (
    <AsyncCard title="Today's agenda" subtitle={formatLongDate(new Date())} state={state}>
      {(rows) => <AgendaList rows={rows} />}
    </AsyncCard>
  );
}
