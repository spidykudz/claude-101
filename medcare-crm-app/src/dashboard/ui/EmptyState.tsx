interface EmptyStateProps {
  message: string;
}

/** Text shown when a list has nothing to display. */
export function EmptyState({ message }: EmptyStateProps) {
  return <p className="empty">{message}</p>;
}
