import React from 'react';
import { PerioTable } from './index';
import { measurement } from './perio.helpers';
import type { Diagnosis, Surface, Jaw, Side } from './types';

type SavedTreatment = { formula?: unknown; perioValues?: unknown };
function object(value: unknown): Record<string, unknown> {
  const parsed = typeof value === 'string' ? JSON.parse(value) : value;
  if (!parsed || typeof parsed !== 'object' || Array.isArray(parsed))
    throw new Error('Invalid perio record');
  return parsed as Record<string, unknown>;
}
export default function PerioView({ treatmentData }: { treatmentData: SavedTreatment }) {
  if (!treatmentData?.formula || !treatmentData?.perioValues)
    return <div className="pn-warning">Пародонтальна карта не заповнена.</div>;
  try {
    const diagnosis = object(treatmentData.formula) as Diagnosis;
    const values = object(treatmentData.perioValues);
    const normalize = (key: string) => {
      const a = values[key];
      if (!Array.isArray(a)) throw new Error(`Missing ${key}`);
      return Array.from({ length: 48 }, (_, i) => measurement(a[i]));
    };
    const surface = (suffix: string): Surface => ({
      gm: normalize(`yk${suffix}`),
      ppd: normalize(`z${suffix}`),
    });
    const data: Record<Jaw, Record<Side, Surface>> = {
      upper: { vest: surface('1828Vest'), oral: surface('1828Oral') },
      lower: { vest: surface('4838Vest'), oral: surface('4838Oral') },
    };
    return <PerioTable data={data} diagnosis={diagnosis} readOnly />;
  } catch {
    return (
      <div role="alert" className="pn-warning">
        Не вдалося прочитати збережені дані пародонтальної карти.
      </div>
    );
  }
}
