import { apiRequest } from '../jwt';

export type PatientStatus = 'active' | 'pending' | 'inactive' | 'archived';
export type PatientGender = 'M' | 'F' | 'O';

/** A row of GET /patients (see searchPatients() in migrated/classes/PatientManager.php). */
export interface PatientSummary {
  id: number;
  tenant_id: number;
  mrn: string;
  first_name: string;
  last_name: string;
  full_name: string;
  dob: string | null;
  gender: PatientGender;
  phone: string | null;
  email: string | null;
  insurance_provider: string | null;
  status: PatientStatus;
}

/** GET /patients/{id}: the full record, without national_id. */
export interface Patient extends PatientSummary {
  address: string | null;
  created_at: string;
  updated_at: string | null;
}

/** Body of POST /patients. Only mrn, first_name and last_name are required. */
export interface NewPatient {
  mrn: string;
  first_name: string;
  last_name: string;
  dob?: string;
  gender?: PatientGender;
  national_id?: string;
  phone?: string;
  email?: string;
  address?: string;
  insurance_provider?: string;
  insurance_policy_no?: string;
}

export interface PatientSearchParams {
  /** Part of the first or last name, or an exact MRN. */
  q?: string;
  /** Omit or '' for all statuses. */
  status?: PatientStatus | '';
}

/** GET /patients?q=&status= */
export async function listPatients(params: PatientSearchParams = {}): Promise<PatientSummary[]> {
  const response = await apiRequest<{ data: PatientSummary[] }>('/patients', {
    query: { q: params.q, status: params.status },
  });
  return response.data;
}

/** GET /patients/{id} */
export async function getPatient(id: number): Promise<Patient> {
  const response = await apiRequest<{ data: Patient }>(`/patients/${encodeURIComponent(String(id))}`);
  return response.data;
}

/** POST /patients. Resolves with the new patient id (HTTP 201). */
export async function createPatient(input: NewPatient): Promise<{ id: number }> {
  const response = await apiRequest<{ data: { id: number } }>('/patients', {
    method: 'POST',
    body: input,
  });
  return response.data;
}
