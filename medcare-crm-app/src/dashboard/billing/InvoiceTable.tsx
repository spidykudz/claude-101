import type { Invoice } from '../../api/dashboard/billing';
import { cx } from '../lib/cx';
import { formatDate, formatMoney, fullName, humanize } from '../lib/format';
import { invoiceTone } from '../lib/tones';
import { Badge } from '../ui/Badge';
import { EmptyState } from '../ui/EmptyState';
import { invoiceBalance } from './invoiceMath';

interface InvoiceTableProps {
  rows: Invoice[];
  selectedId: number | null;
  onSelect: (id: number) => void;
}

export function InvoiceTable({ rows, selectedId, onSelect }: InvoiceTableProps) {
  if (rows.length === 0) {
    return <EmptyState message="No invoices for this filter." />;
  }

  return (
    <div className="table-wrap">
      <table className="table">
        <thead>
          <tr>
            <th scope="col">Invoice</th>
            <th scope="col">Patient</th>
            <th scope="col" className="cell-num">Total</th>
            <th scope="col" className="cell-num">Paid</th>
            <th scope="col" className="cell-num">Balance</th>
            <th scope="col">Status</th>
            <th scope="col">Issued</th>
          </tr>
        </thead>
        <tbody>
          {rows.map((row) => (
            <tr key={row.id} className={cx(row.id === selectedId && 'row-selected')}>
              <td>
                <button type="button" className="link-button" onClick={() => onSelect(row.id)}>
                  {row.invoice_no}
                </button>
              </td>
              <td>{fullName(row.first_name, row.last_name)}</td>
              <td className="cell-num">{formatMoney(row.total_due)}</td>
              <td className="cell-num">{formatMoney(row.amount_paid)}</td>
              <td className="cell-num">{formatMoney(invoiceBalance(row))}</td>
              <td>
                <Badge tone={invoiceTone(row.status)}>{humanize(row.status)}</Badge>
              </td>
              <td>{formatDate(row.issued_date)}</td>
            </tr>
          ))}
        </tbody>
      </table>
    </div>
  );
}
