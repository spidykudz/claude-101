import { listInvoices } from '../../api/dashboard/billing';
import { useAsync } from '../hooks/useAsync';
import { AsyncCard } from '../ui/AsyncCard';
import { OpenInvoicesList } from './OpenInvoicesList';

/** Invoices that still need payment. */
export function OpenInvoicesCard() {
  const state = useAsync(() => listInvoices(), []);

  return (
    <AsyncCard title="Open invoices" subtitle="Unpaid and partly paid" state={state}>
      {(rows) => <OpenInvoicesList rows={rows} />}
    </AsyncCard>
  );
}
