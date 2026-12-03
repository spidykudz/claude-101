import { useState } from 'react';
import { listPatients, type PatientSearchParams } from '../../api/dashboard/patients';
import { useAsync } from '../hooks/useAsync';
import { AsyncCard } from '../ui/AsyncCard';
import { Card } from '../ui/Card';
import { EmptyState } from '../ui/EmptyState';
import { PageHeader } from '../ui/PageHeader';
import { NewPatientForm } from './NewPatientForm';
import { PatientDetail } from './PatientDetail';
import { PatientFilters } from './PatientFilters';
import { PatientTable } from './PatientTable';

/** Search and list patients, open a record, or register a new one. */
export function PatientsPage() {
  const [filter, setFilter] = useState<PatientSearchParams>({});
  const [selectedId, setSelectedId] = useState<number | null>(null);
  const [creating, setCreating] = useState(false);
  const patients = useAsync(() => listPatients(filter), [filter]);

  function handleCreated(id: number) {
    setCreating(false);
    setSelectedId(id);
    patients.reload();
  }

  return (
    <>
      <PageHeader
        title="Patients"
        subtitle="Search, open and register patients."
        actions={
          <button type="button" className="btn btn-primary" onClick={() => setCreating((value) => !value)}>
            {creating ? 'Close form' : 'New patient'}
          </button>
        }
      />

      <div className="split">
        <div className="stack">
          <div className="card">
            <PatientFilters onSearch={setFilter} />
          </div>
          <AsyncCard title="Patients" subtitle="Select a name to open the record" state={patients}>
            {(rows) => <PatientTable rows={rows} selectedId={selectedId} onSelect={setSelectedId} />}
          </AsyncCard>
        </div>

        <div className="split-side">
          {creating ? (
            <NewPatientForm onCreated={handleCreated} onCancel={() => setCreating(false)} />
          ) : selectedId === null ? (
            <Card title="Patient details">
              <EmptyState message="Select a patient to see the details." />
            </Card>
          ) : (
            <PatientDetail key={selectedId} patientId={selectedId} />
          )}
        </div>
      </div>
    </>
  );
}
