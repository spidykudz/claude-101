import { apiRequest } from '../jwt';

export type InvoiceStatus = 'unpaid' | 'partial' | 'paid' | 'void';

/**
 * A row of GET /invoices (see BillingManager::listInvoices() in migrated/classes/BillingManager.php).
 * DECIMAL columns are returned by PHP as strings, so money fields are typed as string.
 */
export interface Invoice {
  id: number;
  tenant_id: number;
  invoice_no: string;
  patient_id: number;
  appointment_id: number | null;
  mrn: string;
  first_name: string;
  last_name: string;
  subtotal: string;
  discount_percent: string;
  insurance_coverage: string;
  tax_amount: string;
  total_due: string;
  amount_paid: string;
  payment_method: string | null;
  status: InvoiceStatus;
  issued_date: string;
  paid_at: string | null;
}

/** Body of POST /invoices/preview. Nothing is stored. */
export interface InvoicePreviewInput {
  subtotal: number;
  discount_percent?: number;
  insurance_coverage?: number;
}

/** Response of POST /invoices/preview (calculate_invoice_total() in migrated/includes/helpers.php). */
export interface InvoicePreview {
  subtotal: number;
  discount_amount: number;
  insurance_coverage: number;
  tax_amount: number;
  total_due: number;
}

/** Body of POST /invoices/{id}/payments. payment_method is a code such as "cash" or "card". */
export interface PaymentInput {
  amount: number;
  payment_method: string;
}

/** Response of POST /invoices/{id}/payments (HTTP 201). */
export interface PaymentResult {
  reference_no: string;
  new_paid: number;
  status: 'partial' | 'paid';
}

/** GET /invoices?status= (status omitted or '' = all). Highest total first. */
export async function listInvoices(status: InvoiceStatus | '' = ''): Promise<Invoice[]> {
  const response = await apiRequest<{ data: Invoice[] }>('/invoices', {
    query: { status },
  });
  return response.data;
}

/** POST /invoices/preview */
export async function previewInvoice(input: InvoicePreviewInput): Promise<InvoicePreview> {
  const response = await apiRequest<{ data: InvoicePreview }>('/invoices/preview', {
    method: 'POST',
    body: input,
  });
  return response.data;
}

/** POST /invoices/{id}/payments. Resolves with the payment result (HTTP 201). */
export async function recordPayment(invoiceId: number, input: PaymentInput): Promise<PaymentResult> {
  const response = await apiRequest<{ data: PaymentResult }>(
    `/invoices/${encodeURIComponent(String(invoiceId))}/payments`,
    { method: 'POST', body: input },
  );
  return response.data;
}
