import type { DoctorRevenue } from '../../api/dashboard/reports';
import { formatCompact, formatMoney } from '../lib/format';

const WIDTH = 640;
const HEIGHT = 300;
const MARGIN = { top: 16, right: 16, bottom: 48, left: 64 };
const TICK_FRACTIONS = [0, 0.25, 0.5, 0.75, 1];
const MAX_LABEL_LENGTH = 16;

interface RevenueBarChartProps {
  rows: DoctorRevenue[];
}

/** Grouped bars (billed and collected) for each doctor. Plain SVG, no chart library. */
export function RevenueBarChart({ rows }: RevenueBarChartProps) {
  if (rows.length === 0) {
    return <p className="empty">No revenue in this period.</p>;
  }

  const innerWidth = WIDTH - MARGIN.left - MARGIN.right;
  const innerHeight = HEIGHT - MARGIN.top - MARGIN.bottom;
  const baseline = MARGIN.top + innerHeight;
  const maxValue = Math.max(1, ...rows.flatMap((row) => [row.billed, row.collected]));
  const groupWidth = innerWidth / rows.length;
  const barWidth = Math.min(36, groupWidth * 0.32);
  const heightOf = (value: number) => (value / maxValue) * innerHeight;

  return (
    <figure className="chart">
      <svg viewBox={`0 0 ${WIDTH} ${HEIGHT}`} role="img" aria-label="Billed and collected revenue by doctor">
        {TICK_FRACTIONS.map((fraction) => {
          const y = baseline - fraction * innerHeight;
          return (
            <g key={fraction}>
              <line className="chart-grid" x1={MARGIN.left} x2={WIDTH - MARGIN.right} y1={y} y2={y} />
              <text className="chart-tick" x={MARGIN.left - 8} y={y + 4} textAnchor="end">
                {formatCompact(maxValue * fraction)}
              </text>
            </g>
          );
        })}

        {rows.map((row, index) => {
          const centre = MARGIN.left + groupWidth * index + groupWidth / 2;
          const label = row.doctor.length > MAX_LABEL_LENGTH ? `${row.doctor.slice(0, MAX_LABEL_LENGTH - 1)}…` : row.doctor;
          return (
            <g key={`${row.doctor}-${index}`}>
              <rect
                className="bar bar-billed"
                x={centre - barWidth - 2}
                y={baseline - heightOf(row.billed)}
                width={barWidth}
                height={heightOf(row.billed)}
                rx={4}
              >
                <title>{`Billed: ${formatMoney(row.billed)}`}</title>
              </rect>
              <rect
                className="bar bar-collected"
                x={centre + 2}
                y={baseline - heightOf(row.collected)}
                width={barWidth}
                height={heightOf(row.collected)}
                rx={4}
              >
                <title>{`Collected: ${formatMoney(row.collected)}`}</title>
              </rect>
              <text className="chart-label" x={centre} y={baseline + 22} textAnchor="middle">
                {label}
              </text>
            </g>
          );
        })}
      </svg>

      <figcaption className="legend">
        <span>
          <i className="swatch swatch-billed" aria-hidden="true" /> Billed
        </span>
        <span>
          <i className="swatch swatch-collected" aria-hidden="true" /> Collected
        </span>
      </figcaption>
    </figure>
  );
}
