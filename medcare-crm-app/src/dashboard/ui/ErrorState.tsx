interface ErrorStateProps {
  title: string;
  message: string;
  onRetry: () => void;
}

/** "Couldn't load …" message with a retry button. */
export function ErrorState({ title, message, onRetry }: ErrorStateProps) {
  return (
    <div className="error-state" role="alert">
      <p className="error-title">{title}</p>
      <p className="error-message">{message}</p>
      <button type="button" className="btn btn-ghost btn-small" onClick={onRetry}>
        Try again
      </button>
    </div>
  );
}
