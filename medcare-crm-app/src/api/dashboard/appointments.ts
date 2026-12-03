import { apiRequest } from '../jwt';

export type AppointmentStatus = 'scheduled' | 'completed' | 'cancelled' | 'no_show';
export type VisitType = 'consultation' | 'follow_up' | 'lab_review' | 'vaccination';

/** A row of GET /appointments (AppointmentManager::listAppointments() in migrated/classes/AppointmentManager.php). */
export interface Appointment {
  id: number;
  patient_id: number;
  doctor_id: number;
  /** "YYYY-MM-DD HH:MM:SS" */
  appointment_date: string;
  duration_minutes: number;
  visit_type: VisitType;
  status: AppointmentStatus;
  /** DECIMAL columns are returned by PHP as strings. */
  consultation_fee: string;
  mrn: string;
  first_name: string;
  last_name: string;
  doctor_name: string;
}

/** Body of POST /appointments. */
export interface NewAppointment {
  patient_id: number;
  doctor_id: number;
  /** "YYYY-MM-DD HH:MM" (a "T" separator is accepted too). */
  appointment_date: string;
  visit_type?: VisitType;
  chief_complaint?: string;
  consultation_fee?: number;
}

/** GET /appointments?status= (status omitted or '' = all). Newest first. */
export async function listAppointments(status: AppointmentStatus | '' = ''): Promise<Appointment[]> {
  const response = await apiRequest<{ data: Appointment[] }>('/appointments', {
    query: { status },
  });
  return response.data;
}

/** POST /appointments. Resolves with the new appointment id (HTTP 201). */
export async function scheduleAppointment(input: NewAppointment): Promise<{ id: number }> {
  const response = await apiRequest<{ data: { id: number } }>('/appointments', {
    method: 'POST',
    body: input,
  });
  return response.data;
}
