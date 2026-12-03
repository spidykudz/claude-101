import type { PatientSummary } from '../../api/dashboard/patients';
import { cx } from '../lib/cx';
import { humanize } from '../lib/format';
import { patientTone } from '../lib/tones';
import { Badge } from '../ui/Badge';
import { EmptyState } from '../ui/EmptyState';

interface PatientTableProps {
  rows: PatientSummary[];
  selectedId: number | null;
  onSelect: (id: number) => void;
}

export function PatientTable({ rows, selectedId, onSelect }: PatientTableProps) {
  if (rows.length === 0) {
    return <EmptyState message="No patients match these filters." />;
  }

  return (
    <div className="table-wrap">
      <table className="table">
        <thead>
          <tr>
            <th scope="col">MRN</th>
            <th scope="col">Name</th>
            <th scope="col">Gender</th>
            <th scope="col">Phone</th>
            <th scope="col">Insurance</th>
            <th scope="col">Status</th>
          </tr>
        </thead>
        <tbody>
          {rows.map((row) => (
            <tr key={row.id} className={cx(row.id === selectedId && 'row-selected')}>
              <td className="cell-muted">{row.mrn}</td>
              <td>
                <button type="button" className="link-button" onClick={() => onSelect(row.id)}>
                  {row.full_name}
                </button>
              </td>
              <td>{row.gender}</td>
              <td>{row.phone ?? '—'}</td>
              <td>{row.insurance_provider ?? '—'}</td>
              <td>
                <Badge tone={patientTone(row.status)}>{humanize(row.status)}</Badge>
              </td>
            </tr>
          ))}
        </tbody>
      </table>
    </div>
  );
}
