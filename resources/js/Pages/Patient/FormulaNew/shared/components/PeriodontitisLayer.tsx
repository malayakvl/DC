import React from 'react';
interface Props {
  stage: string;
  apices: readonly { x: number; y: number }[];
  direction?: 'up' | 'down';
}
const STAGES = {
  st1: { radius: 10, offset: 5, opacity: 0.55, strokeWidth: 1.8 },
  st2: { radius: 15, offset: 3, opacity: 0.6, strokeWidth: 1.8 },
  st3: { radius: 23, offset: 0, opacity: 0.75, strokeWidth: 2 },
} as const;
export default function PeriodontitisLayer({ stage, apices, direction = 'down' }: Props) {
  const config = STAGES[stage as keyof typeof STAGES];
  if (!config) return null;
  return (
    <g pointerEvents="none">
      {apices.map(({ x, y }, i) => (
        <circle
          key={i}
          cx={x}
          cy={y + (direction === 'up' ? -1 : 1) * config.offset}
          r={config.radius}
          className="tooth-periodontitis"
          style={{ fillOpacity: config.opacity, strokeWidth: config.strokeWidth }}
        />
      ))}
    </g>
  );
}
