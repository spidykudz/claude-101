interface SkeletonProps {
  lines?: number;
}

/** Grey shimmer lines shown while a card loads. */
export function Skeleton({ lines = 4 }: SkeletonProps) {
  return (
    <div className="skeleton" aria-busy="true" aria-label="Loading">
      {Array.from({ length: lines }, (_, index) => (
        <span key={index} className="skeleton-line" />
      ))}
    </div>
  );
}
