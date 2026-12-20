import { Fragment, useState } from 'react';
import { ChevronDown, ChevronRight, PackageOpen, Wrench } from 'lucide-react';
import LossesDetails from './LossesDetails';
import type { LossesRow, LossType, ReportPeriod } from '../Types';

interface Props {
  rows: LossesRow[];
  storeId: number | null;
  period: ReportPeriod;
  lossType: LossType | null;
  isInstrument: boolean | null;
  loading?: boolean;
  currency?: string;
}
const qty = (value: number) =>
  new Intl.NumberFormat('uk-UA', { maximumFractionDigits: 6 }).format(value);
const date = (value: string | null) =>
  value ? value.split(/[T ]/)[0].split('-').reverse().join('.') : '—';
const td = 'px-4 py-3 text-sm text-slate-700 align-top tabular-nums';
export default function LossesTable({
  rows,
  storeId,
  period,
  lossType,
  isInstrument,
  loading = false,
  currency = 'UAH',
}: Props) {
  const [expanded, setExpanded] = useState<string | null>(null);
  const money = (value: number) =>
    new Intl.NumberFormat('uk-UA', { style: 'currency', currency }).format(value);
  return (
    <div className="rounded-2xl border border-slate-200 bg-white overflow-hidden">
      <div className="overflow-x-auto">
        <table className="w-full text-left">
          <thead className="bg-slate-50 border-b border-slate-100">
            <tr>
              {['Номенклатура', 'Операції', 'Списана кількість', 'Період списань', 'Втрати'].map(
                (label) => (
                  <th
                    key={label}
                    scope="col"
                    className="px-4 py-3 text-xs font-semibold text-slate-500 whitespace-nowrap"
                  >
                    {label}
                  </th>
                )
              )}
            </tr>
          </thead>
          <tbody className="divide-y divide-slate-100">
            {rows.map((row) => {
              const key = `${row.store_id}-${row.material_id}-${row.is_instrument}`;
              const open = expanded === key;
              const canExpand =
                storeId !== null && row.store_id === storeId && row.operations_count > 0;
              const detailsId = `losses-details-${key}`;
              return (
                <Fragment key={key}>
                  <tr className={open ? 'bg-teal-50/40' : 'hover:bg-slate-50/70'}>
                    <td className={td}>
                      <div className="flex items-start gap-2 min-w-[200px]">
                        <button
                          type="button"
                          disabled={loading || !canExpand}
                          aria-expanded={open}
                          aria-controls={open ? detailsId : undefined}
                          aria-label={`${open ? 'Згорнути' : 'Розгорнути'} списання: ${row.material_name}`}
                          onClick={() => setExpanded(open ? null : key)}
                          className="rounded p-1 text-teal-700 hover:bg-teal-100 disabled:opacity-30"
                        >
                          {open ? (
                            <ChevronDown className="w-4 h-4" />
                          ) : (
                            <ChevronRight className="w-4 h-4" />
                          )}
                        </button>
                        <div className="space-y-1">
                          <div className="flex items-center gap-1.5 font-medium text-slate-900">
                            {row.is_instrument && (
                              <Wrench className="w-4 h-4 text-amber-500 shrink-0" />
                            )}
                            {row.material_name}
                          </div>
                          <div className="text-xs text-slate-400">{row.category_name ?? '—'}</div>
                          <div className="text-xs text-slate-500">
                            {row.is_instrument ? 'Інструмент' : 'Матеріал'}
                          </div>
                        </div>
                      </div>
                    </td>
                    <td className={`${td} whitespace-nowrap`}>
                      <div className="font-semibold">{qty(row.operations_count)}</div>
                      <div className="text-xs text-slate-500">
                        Документів: {qty(row.documents_count)}
                      </div>
                      <div className="text-xs text-slate-500">Партій: {qty(row.batches_count)}</div>
                    </td>
                    <td className={`${td} whitespace-nowrap`}>
                      <div>
                        {qty(row.fact_qty)}{' '}
                        {row.weight_unit_short_name ?? row.weight_unit_name ?? ''}
                      </div>
                      <div className="text-xs text-slate-500">
                        Облікова к-сть: {qty(row.qty)} {row.unit_short_name ?? row.unit_name ?? ''}
                      </div>
                      {row.is_instrument && (
                        <div className="text-xs text-rose-600">
                          Втрачено ресурсу: {qty(row.uses_qty)} вик.
                        </div>
                      )}
                    </td>
                    <td className={`${td} whitespace-nowrap`}>
                      <div>{date(row.first_loss_at)}</div>
                      {row.last_loss_at && date(row.first_loss_at) !== date(row.last_loss_at) && (
                        <div className="text-xs text-slate-500">{date(row.last_loss_at)}</div>
                      )}
                    </td>
                    <td className={`${td} whitespace-nowrap font-semibold text-rose-700`}>
                      {money(row.loss_amount)}
                    </td>
                  </tr>
                  {open && canExpand && storeId !== null && (
                    <tr>
                      <td colSpan={5} className="p-0 bg-slate-50">
                        <div id={detailsId} className="p-4 border-y border-teal-100">
                          <LossesDetails
                            key={JSON.stringify([
                              key,
                              period.date_from,
                              period.date_to,
                              lossType,
                              isInstrument,
                            ])}
                            storeId={storeId}
                            material={row}
                            period={period}
                            lossType={lossType}
                            isInstrument={row.is_instrument}
                            currency={currency}
                          />
                        </div>
                      </td>
                    </tr>
                  )}
                </Fragment>
              );
            })}
            {!rows.length && (
              <tr>
                <td colSpan={5}>
                  <div className="flex flex-col items-center py-16 px-4 text-center">
                    <PackageOpen className="w-10 h-10 text-slate-400 mb-4" />
                    <div className="font-medium text-slate-700">Втрат не знайдено</div>
                    <div className="text-sm text-slate-400 mt-1">
                      За вибраними параметрами немає операцій списання
                    </div>
                  </div>
                </td>
              </tr>
            )}
          </tbody>
        </table>
      </div>
    </div>
  );
}
