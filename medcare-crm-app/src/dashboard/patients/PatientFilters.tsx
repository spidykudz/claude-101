import { useState, type FormEvent } from 'react';
import type { PatientSearchParams, PatientStatus } from '../../api/dashboard/patients';
import { StatusFilter } from '../ui/StatusFilter';

const PATIENT_STATUSES: readonly PatientStatus[] = ['active', 'pending', 'inactive', 'archived'];

interface PatientFiltersProps {
  onSearch: (params: PatientSearchParams) => void;
}

/** Search box and status filter. The list changes only when the form is submitted. */
export function PatientFilters({ onSearch }: PatientFiltersProps) {
  const [query, setQuery] = useState('');
  const [status, setStatus] = useState<PatientStatus | ''>('');

  function handleSubmit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    onSearch({ q: query.trim() || undefined, status });
  }

  return (
    <form className="toolbar" onSubmit={handleSubmit} role="search">
      <label className="field field-grow">
        <span className="field-label">Name or MRN</span>
        <input
          className="input"
          type="search"
          placeholder="e.g. Maria or MRN-0001"
          value={query}
          onChange={(event) => setQuery(event.target.value)}
        />
      </label>
      <StatusFilter label="Status" value={status} options={PATIENT_STATUSES} onChange={setStatus} />
      <button type="submit" className="btn btn-primary">
        Search
      </button>
    </form>
  );
}
