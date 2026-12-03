import { useState, type FormEvent } from 'react';
import { createPatient, type NewPatient, type PatientGender } from '../../api/dashboard/patients';
import { errorMessage } from '../lib/errors';
import { Card } from '../ui/Card';
import { Field } from '../ui/Field';

interface Draft {
  mrn: string;
  first_name: string;
  last_name: string;
  dob: string;
  gender: PatientGender | '';
  phone: string;
  email: string;
  insurance_provider: string;
}

const EMPTY_DRAFT: Draft = {
  mrn: '',
  first_name: '',
  last_name: '',
  dob: '',
  gender: '',
  phone: '',
  email: '',
  insurance_provider: '',
};

const GENDERS: ReadonlyArray<{ value: PatientGender; label: string }> = [
  { value: 'F', label: 'Female' },
  { value: 'M', label: 'Male' },
  { value: 'O', label: 'Other' },
];

/** Builds the POST body. Empty optional fields are left out, so the API does not receive "". */
function toPayload(draft: Draft): NewPatient {
  const optional = (value: string): string | undefined => (value.trim() === '' ? undefined : value.trim());

  return {
    mrn: draft.mrn.trim(),
    first_name: draft.first_name.trim(),
    last_name: draft.last_name.trim(),
    dob: optional(draft.dob),
    gender: draft.gender === '' ? undefined : draft.gender,
    phone: optional(draft.phone),
    email: optional(draft.email),
    insurance_provider: optional(draft.insurance_provider),
  };
}

interface NewPatientFormProps {
  onCreated: (id: number) => void;
  onCancel: () => void;
}

export function NewPatientForm({ onCreated, onCancel }: NewPatientFormProps) {
  const [draft, setDraft] = useState<Draft>(EMPTY_DRAFT);
  const [error, setError] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);

  function update<K extends keyof Draft>(key: K, value: Draft[K]) {
    setDraft((current) => ({ ...current, [key]: value }));
  }

  async function handleSubmit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    setError(null);
    setBusy(true);
    try {
      const created = await createPatient(toPayload(draft));
      onCreated(created.id);
    } catch (caught) {
      setError(errorMessage(caught));
    } finally {
      setBusy(false);
    }
  }

  return (
    <Card title="New patient" subtitle="MRN, first name and last name are required.">
      <form className="form-stack" onSubmit={handleSubmit}>
        <div className="form-grid">
          <Field label="MRN *">
            <input className="input" required value={draft.mrn} onChange={(e) => update('mrn', e.target.value)} />
          </Field>
          <Field label="Date of birth">
            <input className="input" type="date" value={draft.dob} onChange={(e) => update('dob', e.target.value)} />
          </Field>
          <Field label="First name *">
            <input
              className="input"
              required
              value={draft.first_name}
              onChange={(e) => update('first_name', e.target.value)}
            />
          </Field>
          <Field label="Last name *">
            <input
              className="input"
              required
              value={draft.last_name}
              onChange={(e) => update('last_name', e.target.value)}
            />
          </Field>
          <Field label="Gender">
            <select
              className="input"
              value={draft.gender}
              onChange={(e) => update('gender', GENDERS.find((g) => g.value === e.target.value)?.value ?? '')}
            >
              <option value="">Not given</option>
              {GENDERS.map((gender) => (
                <option key={gender.value} value={gender.value}>
                  {gender.label}
                </option>
              ))}
            </select>
          </Field>
          <Field label="Phone">
            <input className="input" type="tel" value={draft.phone} onChange={(e) => update('phone', e.target.value)} />
          </Field>
          <Field label="Email">
            <input className="input" type="email" value={draft.email} onChange={(e) => update('email', e.target.value)} />
          </Field>
          <Field label="Insurance provider">
            <input
              className="input"
              value={draft.insurance_provider}
              onChange={(e) => update('insurance_provider', e.target.value)}
            />
          </Field>
        </div>

        {error !== null && <p className="form-error" role="alert">{error}</p>}

        <div className="form-actions">
          <button type="button" className="btn btn-ghost" onClick={onCancel}>
            Cancel
          </button>
          <button type="submit" className="btn btn-primary" disabled={busy}>
            {busy ? 'Saving…' : 'Save patient'}
          </button>
        </div>
      </form>
    </Card>
  );
}
