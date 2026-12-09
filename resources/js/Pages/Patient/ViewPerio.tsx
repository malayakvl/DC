import React, { useMemo } from 'react';
import PerioView from './PerioNew/PerioView';
import { calculatePerioMetrics } from '@/lib/calculatePerioMetrics';

export default function ViewPerio({ periodData }: { periodData: any }) {
  const pDia = useMemo(
    () =>
      typeof periodData.formula === 'string'
        ? JSON.parse(periodData.formula || '{}')
        : (periodData.formula ?? {}),
    [periodData.formula]
  );
  const pValues = useMemo(
    () =>
      typeof periodData.perioValues === 'string'
        ? JSON.parse(periodData.perioValues || '{}')
        : (periodData.perioValues ?? {}),
    [periodData.perioValues]
  );

  // Расчёт всех 6 клинических индексов по обеим челюстям
  const metrics = useMemo(
    () =>
      calculatePerioMetrics(
        {
          yk1828Vest: pValues.yk1828Vest || [],
          yk1828Oral: pValues.yk1828Oral || [],
          yk4838Vest: pValues.yk4838Vest || [],
          yk4838Oral: pValues.yk4838Oral || [],
          z1828Vest: pValues.z1828Vest || [],
          z1828Oral: pValues.z1828Oral || [],
          z4838Vest: pValues.z4838Vest || [],
          z4838Oral: pValues.z4838Oral || [],
        },
        pDia
      ),
    [pValues, pDia]
  );

  return (
    <div className="py-0 w-full mt-4 mb-4">
      {/* Полоска клинических индексов и легенды */}
      <div className="mb-4 px-4 py-3 bg-white border border-slate-200 rounded-xl shadow-xs flex flex-wrap items-center justify-between gap-4">
        <div className="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-3 flex-1">
          <div className="px-3 py-1.5 rounded-lg bg-rose-50/70 border border-rose-100">
            <div className="text-[11px] font-medium text-slate-500">Кровоточивість (BOP)</div>
            <div className="text-sm font-semibold text-rose-700">{metrics.bopPercent}%</div>
          </div>

          <div className="px-3 py-1.5 rounded-lg bg-rose-50/70 border border-rose-100">
            <div className="text-[11px] font-medium text-slate-500">BOP у кишенях ≥ 5 мм</div>
            <div className="text-sm font-semibold text-rose-700">{metrics.bopDeepPercent}%</div>
          </div>

          <div className="px-3 py-1.5 rounded-lg bg-amber-50/70 border border-amber-100">
            <div className="text-[11px] font-medium text-slate-500">Гноєтеча</div>
            <div className="text-sm font-semibold text-amber-700">
              {metrics.suppurationPercent}%
            </div>
          </div>

          <div className="px-3 py-1.5 rounded-lg bg-slate-100/80 border border-slate-200">
            <div className="text-[11px] font-medium text-slate-500">Зубні відкладення</div>
            <div className="text-sm font-semibold text-slate-800">{metrics.plaquePercent}%</div>
          </div>

          <div className="px-3 py-1.5 rounded-lg bg-teal-50/70 border border-teal-100">
            <div className="text-[11px] font-medium text-slate-500">Сер. глибина (PPD)</div>
            <div className="text-sm font-semibold text-teal-800">{metrics.meanPpd} мм</div>
          </div>

          <div className="px-3 py-1.5 rounded-lg bg-teal-50/70 border border-teal-100">
            <div className="text-[11px] font-medium text-slate-500">Сер. прикріплення (CAL)</div>
            <div className="text-sm font-semibold text-teal-800">{metrics.meanCal} мм</div>
          </div>
        </div>

        <div className="flex items-center gap-3 text-xs text-slate-500 border-l border-slate-200 pl-4">
          <span>
            Кишені ≥ 5 мм: <strong className="text-slate-800">{metrics.deepPocketsCount}</strong>
          </span>
          <span>
            Поверхонь: <strong className="text-slate-800">{metrics.totalSites}</strong>
          </span>
        </div>
      </div>

      <PerioView treatmentData={periodData} />
    </div>
  );
}
