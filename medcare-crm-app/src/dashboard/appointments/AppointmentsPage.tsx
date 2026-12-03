import { useState } from 'react';
import { listAppointments, type AppointmentStatus } from '../../api/dashboard/appointments';
import { useAsync } from '../hooks/useAsync';
import { AsyncCard } from '../ui/AsyncCard';
import { PageHeader } from '../ui/PageHeader';
import { StatusFilter } from '../ui/StatusFilter';
import { AppointmentTable } from './AppointmentTable';

const APPOINTMENT_STATUSES: readonly AppointmentStatus[] = ['scheduled', 'completed', 'cancelled', 'no_show'];

/** Every appointment, newest first, filtered by status. */
export function AppointmentsPage() {
  const [status, setStatus] = useState<AppointmentStatus | ''>('');
  const appointments = useAsync(() => listAppointments(status), [status]);

  return (
    <>
      <PageHeader title="Appointments" subtitle="Newest first. Filter by status." />
      <AsyncCard
        title="Appointments"
        subtitle="All visits of this clinic"
        actions={
          <StatusFilter label="Status" value={status} options={APPOINTMENT_STATUSES} onChange={setStatus} />
        }
        state={appointments}
      >
        {(rows) => <AppointmentTable rows={rows} />}
      </AsyncCard>
    </>
  );
}
