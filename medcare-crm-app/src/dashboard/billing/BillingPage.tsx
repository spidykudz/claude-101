import { useState } from 'react';
import { listInvoices, type InvoiceStatus } from '../../api/dashboard/billing';
import { useAsync } from '../hooks/useAsync';
import { AsyncCard } from '../ui/AsyncCard';
import { Card } from '../ui/Card';
import { EmptyState } from '../ui/EmptyState';
import { PageHeader } from '../ui/PageHeader';
import { StatusFilter } from '../ui/StatusFilter';
import { InvoicePreviewForm } from './InvoicePreviewForm';
import { InvoiceTable } from './InvoiceTable';
import { RecordPaymentForm } from './RecordPaymentForm';

const INVOICE_STATUSES: readonly InvoiceStatus[] = ['unpaid', 'partial', 'paid', 'void'];

/** Invoices on the left; the payment form and the total calculator on the right. */
export function BillingPage() {
  const [status, setStatus] = useState<InvoiceStatus | ''>('');
  const [selectedId, setSelectedId] = useState<number | null>(null);
  const invoices = useAsync(() => listInvoices(status), [status]);
  const selected = invoices.data?.find((invoice) => invoice.id === selectedId);

  return (
    <>
      <PageHeader title="Billing" subtitle="Invoices, payments and totals." />

      <div className="split">
        <AsyncCard
          title="Invoices"
          subtitle="Highest total first"
          actions={<StatusFilter label="Status" value={status} options={INVOICE_STATUSES} onChange={setStatus} />}
          state={invoices}
        >
          {(rows) => <InvoiceTable rows={rows} selectedId={selectedId} onSelect={setSelectedId} />}
        </AsyncCard>

        <div className="split-side">
          {selected !== undefined ? (
            <RecordPaymentForm key={selected.id} invoice={selected} onPaid={invoices.reload} />
          ) : (
            <Card title="Record payment">
              <EmptyState message="Select an invoice to record a payment." />
            </Card>
          )}
          <InvoicePreviewForm />
        </div>
      </div>
    </>
  );
}
