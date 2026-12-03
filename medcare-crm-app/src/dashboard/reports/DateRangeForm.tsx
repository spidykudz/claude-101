import { useState, type FormEvent } from 'react';
import type { RevenueReportParams } from '../../api/dashboard/reports';
import { Field } from '../ui/Field';

interface DateRangeFormProps {
  onApply: (range: RevenueReportParams) => void;
}

/** From and to dates. The API needs both or neither. */
export function DateRangeForm({ onApply }: DateRangeFormProps) {
  const [from, setFrom] = useState('');
  const [to, setTo] = useState('');
  const [error, setError] = useState<string | null>(null);

  function handleSubmit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    if ((from === '') !== (to === '')) {
      setError('Give both dates, or neither.');
      return;
    }
    setError(null);
    onApply({ from: from || undefined, to: to || undefined });
  }

  function handleClear() {
    setFrom('');
    setTo('');
    setError(null);
    onApply({});
  }

  return (
    <section className="card">
      <form className="toolbar" onSubmit={handleSubmit}>
        <Field label="From">
          <input className="input" type="date" value={from} onChange={(event) => setFrom(event.target.value)} />
        </Field>
        <Field label="To">
          <input className="input" type="date" value={to} onChange={(event) => setTo(event.target.value)} />
        </Field>
        <button type="submit" className="btn btn-primary">
          Apply
        </button>
        <button type="button" className="btn btn-ghost" onClick={handleClear}>
          Clear
        </button>
      </form>
      {error !== null && <p className="form-error" role="alert">{error}</p>}
    </section>
  );
}
