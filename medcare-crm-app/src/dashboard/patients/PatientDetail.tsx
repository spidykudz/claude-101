import { getPatient } from '../../api/dashboard/patients';
import { useAsync } from '../hooks/useAsync';
import { formatDate, humanize } from '../lib/format';
import { patientTone } from '../lib/tones';
import { AsyncCard } from '../ui/AsyncCard';
import { Badge } from '../ui/Badge';

interface PatientDetailProps {
  patientId: number;
}

/** The full record of one patient. The API never returns national ID numbers. */
export function PatientDetail({ patientId }: PatientDetailProps) {
  const state = useAsync(() => getPatient(patientId), [patientId]);

  return (
    <AsyncCard title="Patient details" subtitle="Personal and contact details" state={state}>
      {(patient) => (
        <dl className="kv">
          <dt>MRN</dt>
          <dd>{patient.mrn}</dd>
          <dt>Name</dt>
          <dd>{patient.full_name}</dd>
          <dt>Date of birth</dt>
          <dd>{patient.dob !== null ? formatDate(patient.dob) : '—'}</dd>
          <dt>Gender</dt>
          <dd>{patient.gender}</dd>
          <dt>Phone</dt>
          <dd>{patient.phone ?? '—'}</dd>
          <dt>Email</dt>
          <dd>{patient.email ?? '—'}</dd>
          <dt>Address</dt>
          <dd>{patient.address ?? '—'}</dd>
          <dt>Insurance</dt>
          <dd>{patient.insurance_provider ?? '—'}</dd>
          <dt>Status</dt>
          <dd>
            <Badge tone={patientTone(patient.status)}>{humanize(patient.status)}</Badge>
          </dd>
          <dt>Registered</dt>
          <dd>{formatDate(patient.created_at)}</dd>
        </dl>
      )}
    </AsyncCard>
  );
}
