import type { Invoice } from '../../api/dashboard/billing';

/** Amount still owed on an invoice. DECIMAL columns arrive as strings, so they are converted here. */
export function invoiceBalance(invoice: Invoice): number {
  return Math.max(0, Number(invoice.total_due) - Number(invoice.amount_paid));
}

/** True for invoices that still need money (unpaid or partly paid). */
export function isOpenInvoice(invoice: Invoice): boolean {
  return invoice.status === 'unpaid' || invoice.status === 'partial';
}
