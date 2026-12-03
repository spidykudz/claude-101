import type { ReactNode } from 'react';

interface FieldProps {
  label: string;
  children: ReactNode;
}

/** A labelled form control. The control sits inside the label, so it is named by it. */
export function Field({ label, children }: FieldProps) {
  return (
    <label className="field">
      <span className="field-label">{label}</span>
      {children}
    </label>
  );
}
