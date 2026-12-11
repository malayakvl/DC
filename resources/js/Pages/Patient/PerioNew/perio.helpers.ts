import type { Measurement } from './types';
export const UPPER = [18, 17, 16, 15, 14, 13, 12, 11, 21, 22, 23, 24, 25, 26, 27, 28];
export const LOWER = [48, 47, 46, 45, 44, 43, 42, 41, 31, 32, 33, 34, 35, 36, 37, 38];
export const COLUMN = 84;
export const SCALE = 5;
export const HEIGHT = 220;
export const BASE = 110;
export const pointX = (index: number) =>
  Math.floor(index / 3) * COLUMN + (((index % 3) + 0.5) * COLUMN) / 3;
export const unavailable = (status: unknown) => status === 'absent' || status === 'middlepart';
export function measurement(value: unknown): Measurement {
  if (typeof value !== 'number' && typeof value !== 'string') return '';
  if (String(value).trim() === '') return '';
  const n = Number(value);
  return Number.isFinite(n) ? n : '';
}
// Pilot convention: positive GM is apical to CEJ. Clinical sign convention must be approved.
export function pocketBottom(gm: Measurement, ppd: Measurement): Measurement {
  return gm === '' || ppd === '' || ppd < 0 ? '' : gm + ppd;
}

// Transitional export for the existing Laravel endpoint and legacy viewer.
// Derived from the same signed GM convention as the new graph.
export function legacyChart(
  gmValues: unknown[],
  ppdValues: unknown[],
  teeth: number[],
  diagnosis: import('./types').Diagnosis,
  direction: 1 | -1
) {
  const gm: (number | null)[] = [],
    bottom: (number | null)[] = [],
    bar: (number | null)[][] = [];
  const points = Array.from({ length: 48 }, (_, i) => {
    const g = unavailable(diagnosis[`tooth${teeth[Math.floor(i / 3)]}`]?.status)
      ? ''
      : measurement(gmValues?.[i]);
    const b = pocketBottom(g, measurement(ppdValues?.[i]));
    return { g: g === '' ? null : direction * g, b: b === '' ? null : direction * b };
  });
  const push = (g: number | null, b: number | null, spacer = false) => {
    gm.push(g);
    bottom.push(b);
    bar.push(spacer ? [0, 0] : [b, g]);
  };
  const mean = (a: number | null, b: number | null) =>
    a === null || b === null ? null : (a + b) / 2;
  push(null, null, true);
  points.forEach((v, i) => {
    push(v.g, v.b);
    const n = points[i + 1];
    if (n && (i + 1) % 3 === 0) push(mean(v.g, n.g), mean(v.b, n.b), true);
  });
  push(null, null, true);
  return { gm, bottom, bar };
}
