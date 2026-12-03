import type { AppointmentStatus } from '../../api/dashboard/appointments';
import type { InvoiceStatus } from '../../api/dashboard/billing';
import type { PatientStatus } from '../../api/dashboard/patients';

/** Colour of a status badge. */
export type Tone = 'cyan' | 'amber' | 'green' | 'red' | 'grey';

export function appointmentTone(status: AppointmentStatus): Tone {
  switch (status) {
    case 'scheduled':
      return 'cyan';
    case 'completed':
      return 'green';
    case 'cancelled':
      return 'red';
    case 'no_show':
      return 'amber';
  }
}

export function invoiceTone(status: InvoiceStatus): Tone {
  switch (status) {
    case 'unpaid':
      return 'red';
    case 'partial':
      return 'amber';
    case 'paid':
      return 'green';
    case 'void':
      return 'grey';
  }
}

export function patientTone(status: PatientStatus): Tone {
  switch (status) {
    case 'active':
      return 'green';
    case 'pending':
      return 'amber';
    case 'inactive':
    case 'archived':
      return 'grey';
  }
}
