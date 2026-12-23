import { Fragment, useState } from 'react';
import { ChevronDown, ChevronRight, PackageOpen, Wrench } from 'lucide-react';
import InstrumentResourceDetails from './InstrumentResourceDetails';
import type { InstrumentResourceRow } from '../Types';

interface Props {
  rows: InstrumentResourceRow[];
  storeId: number | null;
  asOf: string | null;
  reportDate: string;
  loading?: boolean;
  currency?: string;
}

const formatQty = (value: number) =>
  new Intl.NumberFormat('uk-UA', {
    maximumFractionDigits: 6,
  }).format(value);

const formatMoney = (value: number, currency: string) =>
  new Intl.NumberFormat('uk-UA', {
    style: 'currency',
    currency,
    minimumFractionDigits: 2,
    maximumFractionDigits: 2,
  }).format(value);

const formatPercent = (value: number | null) => (value === null ? '—' : `${formatQty(value)}%`);
const thClass = 'px-4 py-3 text-xs font-semibold text-slate-500 whitespace-nowrap text-left';
const tdClass = 'px-4 py-3.5 text-sm text-slate-700 tabular-nums align-top';

function ResourceIndicator({ value }: { value: number | null }) {
  if (value === null || !Number.isFinite(value)) {
    return <span className="text-slate-400">—</span>;
  }
  const valid = value >= 0 && value <= 100;
  const color = !valid ? 'bg-slate-400' : value <= 20 ? 'bg-amber-500' : 'bg-teal-500';
  return (
    <div className="min-w-[110px] space-y-1.5">
      <div className={`font-semibold ${valid ? 'text-slate-900' : 'text-rose-600'}`}>
        {formatPercent(value)}
      </div>
      {valid && (
        <div
          className="h-1.5 rounded-full bg-slate-100 overflow-hidden"
          role="progressbar"
          aria-label="Залишок ресурсу партій із невичерпаним ресурсом"
          aria-valuemin={0}
          aria-valuemax={100}
          aria-valuenow={value}
        >
          <div className={`h-full rounded-full ${color}`} style={{ width: `${value}%` }} />
        </div>
      )}
    </div>
  );
}

export default function InstrumentResourceTable({
  rows,
  storeId,
  asOf,
  reportDate,
  loading = false,
  currency = 'UAH',
}: Props) {
  const [expandedMaterialId, setExpandedMaterialId] = useState<number | null>(null);
  const money = (value: number) => formatMoney(value, currency);

  return (
    <div className="rounded-2xl border border-slate-200 bg-white overflow-hidden">
      <div className="overflow-x-auto">
        <table className="w-full text-left">
          <thead className="bg-slate-50 border-b border-slate-100">
            <tr>
              {['Інструмент', 'Стан партій', 'Ресурс, вик.', 'Залишок ресурсу', 'Собівартість'].map(
                (label) => (
                  <th key={label} scope="col" className={thClass}>
                    {label}
                  </th>
                )
              )}
            </tr>
          </thead>
          <tbody className="divide-y divide-slate-100">
            {rows.map((row) => {
              const expanded = expandedMaterialId === row.material_id;
              const canExpand =
                storeId !== null && row.store_id === storeId && row.batches_count > 0;
              const detailsId = `instrument-resource-details-${row.store_id}-${row.material_id}`;
              const statuses = [
                {
                  label: 'Нові',
                  count: row.new_batches_count,
                  color: 'text-emerald-700 bg-emerald-50',
                },
                {
                  label: 'Частковий ресурс',
                  count: row.working_batches_count,
                  color: 'text-teal-700 bg-teal-50',
                },
                {
                  label: 'Низький ресурс',
                  count: row.low_resource_batches_count,
                  color: 'text-amber-700 bg-amber-50',
                },
                {
                  label: 'Повністю амортизовані',
                  count: row.fully_depreciated_batches_count,
                  color: 'text-blue-700 bg-blue-50',
                },
                {
                  label: 'Фізично списані',
                  count: row.depleted_batches_count,
                  color: 'text-slate-600 bg-slate-100',
                },
                {
                  label: 'Невизначений стан',
                  count: row.unknown_batches_count,
                  color: 'text-rose-700 bg-rose-50',
                },
              ];
              return (
                <Fragment key={`${row.store_id}:${row.material_id}`}>
                  <tr className={expanded ? 'bg-teal-50/40' : 'hover:bg-slate-50/70'}>
                    <td className={tdClass}>
                      <div className="flex items-start gap-2 min-w-[200px]">
                        <button
                          type="button"
                          disabled={loading || !canExpand}
                          aria-expanded={expanded}
                          aria-controls={expanded ? detailsId : undefined}
                          aria-label={`${expanded ? 'Згорнути' : 'Розгорнути'} партії: ${row.material_name}`}
                          onClick={() =>
                            setExpandedMaterialId((current) =>
                              current === row.material_id ? null : row.material_id
                            )
                          }
                          className="mt-0.5 rounded p-1 text-teal-700 hover:bg-teal-100 disabled:opacity-30 disabled:cursor-not-allowed"
                        >
                          {expanded ? (
                            <ChevronDown className="w-4 h-4" />
                          ) : (
                            <ChevronRight className="w-4 h-4" />
                          )}
                        </button>
                        <div className="space-y-1">
                          <div className="flex items-center gap-1.5 font-medium text-slate-900">
                            <Wrench className="w-4 h-4 shrink-0 text-amber-500" />
                            {row.material_name}
                          </div>
                          <div className="text-xs text-slate-400">{row.category_name ?? '—'}</div>
                          <div className="text-xs font-medium text-slate-700">
                            Фізичний залишок: {formatQty(row.fact_qty_left)} / {formatQty(row.fact_qty)} шт.
                          </div>
                          <div className="text-xs text-slate-500">
                            Партій із залишком ресурсу: {formatQty(row.active_batches_count)} /{' '}
                            {formatQty(row.batches_count)}
                          </div>
                        </div>
                      </div>
                    </td>
                    <td className={tdClass}>
                      <div className="flex flex-col items-start gap-1 whitespace-nowrap">
                        {statuses
                          .filter((status) => status.count > 0)
                          .map((status) => (
                            <span
                              key={status.label}
                              className={`rounded-md px-2 py-0.5 text-xs font-medium ${status.color}`}
                            >
                              {status.label}: {formatQty(status.count)}
                            </span>
                          ))}
                      </div>
                    </td>
                    <td className={`${tdClass} whitespace-nowrap`}>
                      <div className="space-y-1">
                        <div className="font-semibold text-teal-700">
                          {formatQty(row.uses_left)}{' '}
                          <span className="font-normal text-slate-400">
                            / {formatQty(row.uses_total)}
                          </span>
                        </div>
                        <div className="text-xs">Використано: {formatQty(row.uses_consumed)}</div>
                        <div
                          className={`text-xs ${row.uses_written_off > 0 ? 'text-rose-600' : 'text-slate-400'}`}
                        >
                          Списано: {formatQty(row.uses_written_off)}
                        </div>
                      </div>
                    </td>
                    <td className={`${tdClass} whitespace-nowrap`}>
                      <ResourceIndicator value={row.active_resource_left_percent} />
                      <div className="mt-1 text-xs text-slate-500">
                        Мін. із залишком: {formatPercent(row.min_active_resource_percent)}
                      </div>
                      <div className="text-xs text-slate-400">
                        Загальний: {formatPercent(row.resource_left_percent)}
                      </div>
                    </td>
                    <td className={`${tdClass} whitespace-nowrap`}>
                      <div className="space-y-1">
                        <div className="font-semibold text-slate-900">{money(row.cost_left)}</div>
                        <div className="text-xs text-slate-500">
                          Початкова: {money(row.cost_total)}
                        </div>
                        <div className="text-xs">Використано: {money(row.consumed_cost)}</div>
                        <div
                          className={`text-xs ${row.written_off_cost > 0 ? 'text-rose-600' : 'text-slate-400'}`}
                        >
                          Списано: {money(row.written_off_cost)}
                        </div>
                      </div>
                    </td>
                  </tr>
                  {expanded && canExpand && storeId !== null && (
                    <tr>
                      <td colSpan={5} className="p-0 bg-slate-50">
                        <div id={detailsId} className="p-4 border-y border-teal-100">
                          <InstrumentResourceDetails
                            key={JSON.stringify([storeId, row.material_id, asOf, reportDate])}
                            storeId={storeId}
                            material={row}
                            asOf={asOf}
                            reportDate={reportDate}
                            currency={currency}
                          />
                        </div>
                      </td>
                    </tr>
                  )}
                </Fragment>
              );
            })}
            {rows.length === 0 && (
              <tr>
                <td colSpan={5}>
                  <div className="flex flex-col items-center justify-center py-16 px-4 text-center">
                    <div className="w-14 h-14 rounded-2xl bg-slate-100 text-slate-400 flex items-center justify-center mb-4">
                      <PackageOpen className="w-7 h-7" />
                    </div>
                    <div className="font-medium text-slate-700">Інструментів не знайдено</div>
                    <div className="mt-1 text-sm text-slate-400">
                      Спробуйте змінити параметри звіту
                    </div>
                  </div>
                </td>
              </tr>
            )}
          </tbody>
        </table>
      </div>
      {rows.length > 0 && (
        <div className="border-t border-slate-100 px-4 py-3 text-xs text-slate-500">
          Індикатор показує залишок нормативного ресурсу партій із невичерпаним ресурсом.
          Мінімальний відсоток наведено для цих партій, загальний — для всіх партій.
          Статуси відображають усі партії вибраної номенклатури.
          Нульовий ресурс не означає відсутність інструмента на складі.
        </div>
      )}
    </div>
  );
}
