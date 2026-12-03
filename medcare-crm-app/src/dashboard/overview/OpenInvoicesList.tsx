import type { Invoice } from '../../api/dashboard/billing';
import { invoiceBalance, isOpenInvoice } from '../billing/invoiceMath';
import { formatMoney, fullName, humanize } from '../lib/format';
import { invoiceTone } from '../lib/tones';
import { Badge } from '../ui/Badge';
import { EmptyState } from '../ui/EmptyState';

const PREVIEW_COUNT = 5;

interface OpenInvoicesListProps {
  rows: Invoice[];
}

/** The first few open invoices with their balance. */
export function OpenInvoicesList({ rows }: OpenInvoicesListProps) {
  const open = rows.filter((invoice) => isOpenInvoice(invoice)).slice(0, PREVIEW_COUNT);

  if (open.length === 0) {
    return <EmptyState message="Nothing is owed right now." />;
  }

  return (
    <ul className="list">
      {open.map((invoice) => (
        <li className="list-item" key={invoice.id}>
          <div className="list-main">
            <strong>{invoice.invoice_no}</strong>
            <span>{fullName(invoice.first_name, invoice.last_name)}</span>
          </div>
          <div className="list-side">
            <strong>{formatMoney(invoiceBalance(invoice))}</strong>
            <Badge tone={invoiceTone(invoice.status)}>{humanize(invoice.status)}</Badge>
          </div>
        </li>
      ))}
    </ul>
  );
}
