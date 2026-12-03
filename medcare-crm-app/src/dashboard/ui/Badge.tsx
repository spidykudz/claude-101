import type { ReactNode } from 'react';
import type { Tone } from '../lib/tones';

interface BadgeProps {
  tone: Tone;
  children: ReactNode;
}

/** Small coloured status label. */
export function Badge({ tone, children }: BadgeProps) {
  return <span className={`badge badge-${tone}`}>{children}</span>;
}
