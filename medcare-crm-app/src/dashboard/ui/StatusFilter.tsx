import { humanize } from '../lib/format';
import { Field } from './Field';

interface StatusFilterProps<T extends string> {
  label: string;
  value: T | '';
  options: readonly T[];
  onChange: (value: T | '') => void;
}

/** Drop-down that filters a list by status. '' means all. */
export function StatusFilter<T extends string>({ label, value, options, onChange }: StatusFilterProps<T>) {
  return (
    <Field label={label}>
      <select
        className="input"
        value={value}
        onChange={(event) => onChange(options.find((option) => option === event.target.value) ?? '')}
      >
        <option value="">All</option>
        {options.map((option) => (
          <option key={option} value={option}>
            {humanize(option)}
          </option>
        ))}
      </select>
    </Field>
  );
}
