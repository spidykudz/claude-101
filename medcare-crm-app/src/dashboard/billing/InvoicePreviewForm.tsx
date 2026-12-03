import { useState, type FormEvent } from 'react';
import { previewInvoice, type InvoicePreview } from '../../api/dashboard/billing';
import { formatMoney } from '../lib/format';
import { errorMessage } from '../lib/errors';
import { Card } from '../ui/Card';
import { Field } from '../ui/Field';

/** Calculates the total of an invoice without storing it (POST /invoices/preview). */
export function InvoicePreviewForm() {
  const [subtotal, setSubtotal] = useState('');
  const [discount, setDiscount] = useState('0');
  const [coverage, setCoverage] = useState('0');
  const [result, setResult] = useState<InvoicePreview | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);

  async function handleSubmit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    if (subtotal.trim() === '') {
      setError('Enter the subtotal.');
      return;
    }

    setError(null);
    setBusy(true);
    try {
      const preview = await previewInvoice({
        subtotal: Number(subtotal),
        discount_percent: Number(discount),
        insurance_coverage: Number(coverage),
      });
      setResult(preview);
    } catch (caught) {
      setResult(null);
      setError(errorMessage(caught));
    } finally {
      setBusy(false);
    }
  }

  return (
    <Card title="Total calculator" subtitle="Nothing is saved.">
      <form className="form-stack" onSubmit={handleSubmit}>
        <div className="form-grid">
          <Field label="Subtotal">
            <input
              className="input"
              type="number"
              min="0"
              step="0.01"
              value={subtotal}
              onChange={(event) => setSubtotal(event.target.value)}
            />
          </Field>
          <Field label="Discount %">
            <input
              className="input"
              type="number"
              min="0"
              max="100"
              step="0.01"
              value={discount}
              onChange={(event) => setDiscount(event.target.value)}
            />
          </Field>
          <Field label="Insurance coverage">
            <input
              className="input"
              type="number"
              min="0"
              step="0.01"
              value={coverage}
              onChange={(event) => setCoverage(event.target.value)}
            />
          </Field>
        </div>

        {error !== null && <p className="form-error" role="alert">{error}</p>}

        <button type="submit" className="btn btn-primary" disabled={busy}>
          {busy ? 'Calculating…' : 'Calculate'}
        </button>

        {result !== null && (
          <dl className="kv">
            <dt>Subtotal</dt>
            <dd>{formatMoney(result.subtotal)}</dd>
            <dt>Discount</dt>
            <dd>−{formatMoney(result.discount_amount)}</dd>
            <dt>Insurance</dt>
            <dd>−{formatMoney(result.insurance_coverage)}</dd>
            <dt>Tax</dt>
            <dd>{formatMoney(result.tax_amount)}</dd>
            <dt>Total due</dt>
            <dd>
              <strong>{formatMoney(result.total_due)}</strong>
            </dd>
          </dl>
        )}
      </form>
    </Card>
  );
}
