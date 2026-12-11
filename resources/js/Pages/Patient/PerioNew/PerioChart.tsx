import React from 'react';
import { COLUMN, SCALE, pointX, pocketBottom, measurement, unavailable } from './perio.helpers';
import type { Diagnosis, Surface } from './types';
export default function PerioChart({
  teeth,
  data,
  diagnosis,
  direction,
  axisMin,
  axisMax,
}: {
  teeth: number[];
  data: Surface;
  diagnosis: Diagnosis;
  direction: 1 | -1;
  axisMin: number;
  axisMax: number;
}) {
  const width = teeth.length * COLUMN;
  const points = Array.from({ length: teeth.length * 3 }, (_, i) => {
    const status = diagnosis[`tooth${teeth[Math.floor(i / 3)]}`]?.status;
    const gm = unavailable(status) ? '' : measurement(data.gm[i]);
    const bottom = pocketBottom(gm, measurement(data.ppd[i]));
    return { x: pointX(i), gm, bottom };
  });
  const height = (axisMax - axisMin) * SCALE + 12;
  const y = (v: number) => 6 + (direction === 1 ? v - axisMin : axisMax - v) * SCALE;
  const path = (key: 'gm' | 'bottom') => {
    let open = false;
    return points
      .map((p) => {
        const v = p[key];
        if (v === '') {
          open = false;
          return '';
        }
        const cmd = open ? 'L' : 'M';
        open = true;
        return `${cmd}${p.x},${y(v)}`;
      })
      .join(' ');
  };
  return (
    <svg
      className="pn-chart"
      viewBox={`0 0 ${width} ${height}`}
      width="100%"
      height={height}
      preserveAspectRatio="none"
      aria-label="Графік пародонтальних вимірювань"
    >
      {teeth.map((t, i) => (
        <rect
          key={t}
          x={i * COLUMN}
          y={0}
          width={COLUMN}
          height={height}
          fill={
            unavailable(diagnosis[`tooth${t}`]?.status) ? '#e2e8f0' : i % 2 ? '#f8fafc' : '#fff'
          }
          stroke="#e2e8f0"
        />
      ))}
      {Array.from({ length: (axisMax - axisMin) / 5 + 1 }, (_, i) => axisMin + i * 5).map((v) => (
        <line
          key={v}
          x1={0}
          x2={width}
          y1={y(v)}
          y2={y(v)}
          stroke={v === 0 ? '#64748b' : '#e2e8f0'}
          strokeDasharray={v === 0 ? undefined : '3 4'}
        />
      ))}
      {points.map((p, i) => {
        const q = points[i + 1];
        return q && p.gm !== '' && p.bottom !== '' && q.gm !== '' && q.bottom !== '' ? (
          <polygon
            key={i}
            points={`${p.x},${y(p.gm)} ${q.x},${y(q.gm)} ${q.x},${y(q.bottom)} ${p.x},${y(p.bottom)}`}
            fill="#f43f5e"
            opacity={0.16}
          />
        ) : null;
      })}
      <path d={path('gm')} fill="none" stroke="#2563eb" strokeWidth={2} />
      <path d={path('bottom')} fill="none" stroke="#e11d48" strokeWidth={2} />
      {points.map((p, i) => (
        <g key={i}>
          {p.gm !== '' && <circle cx={p.x} cy={y(p.gm)} r={2} fill="#2563eb" />}
          {p.bottom !== '' && <circle cx={p.x} cy={y(p.bottom)} r={2} fill="#e11d48" />}
        </g>
      ))}
    </svg>
  );
}
