import { useState, type FormEvent } from 'react';
import { recordPayment, type Invoice, type PaymentResult } from '../../api/dashboard/billing';
import { errorMessage } from '../lib/errors';
import { formatMoney, humanize } from '../lib/format';
import { Card } from '../ui/Card';
import { Field } from '../ui/Field';
import { invoiceBalance } from './invoiceMath';

const PAYMENT_METHODS = [
  { value: 'cash', label: 'Cash' },
  { value: 'card', label: 'Card' },
  { value: 'bank_transfer', label: 'Bank transfer' },
  { value: 'insurance', label: 'Insurance' },
];

interface RecordPaymentFormProps {
  invoice: Invoice;
  onPaid: () => void;
}

/** Records a payment against one invoice. Card numbers are never entered here (PCI DSS). */
export function RecordPaymentForm({ invoice, onPaid }: RecordPaymentFormProps) {
  const balance = invoiceBalance(invoice);
  const [amount, setAmount] = useState(balance.toFixed(2));
  const [method, setMethod] = useState('cash');
  const [receipt, setReceipt] = useState<PaymentResult | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);

  async function handleSubmit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const value = Number(amount);
    if (!Number.isFinite(value) || value <= 0) {
      setError('Enter an amount greater than zero.');
      return;
    }

    setError(null);
    setReceipt(null);
    setBusy(true);
    try {
      const result = await recordPayment(invoice.id, { amount: value, payment_method: method });
      setReceipt(result);
      onPaid();
    } catch (caught) {
      setError(errorMessage(caught));
    } finally {
      setBusy(false);
    }
  }

  return (
    <Card title="Record payment" subtitle={`${invoice.invoice_no} · balance ${formatMoney(balance)}`}>
      <form className="form-stack" onSubmit={handleSubmit}>
        <div className="form-grid">
          <Field label="Amount">
            <input
              className="input"
              type="number"
              min="0.01"
              step="0.01"
              required
              value={amount}
              onChange={(event) => setAmount(event.target.value)}
            />
          </Field>
          <Field label="Method">
            <select className="input" value={method} onChange={(event) => setMethod(event.target.value)}>
              {PAYMENT_METHODS.map((item) => (
                <option key={item.value} value={item.value}>
                  {item.label}
                </option>
              ))}
            </select>
          </Field>
        </div>

        {error !== null && <p className="form-error" role="alert">{error}</p>}
        {receipt !== null && (
          <p className="form-success" role="status">
            Payment recorded. Reference {receipt.reference_no}. Invoice is now {humanize(receipt.status)}.
          </p>
        )}

        <button type="submit" className="btn btn-primary" disabled={busy}>
          {busy ? 'Recording…' : 'Record payment'}
        </button>
      </form>
    </Card>
  );
}
