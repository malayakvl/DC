import { Fragment, useState } from 'react';

import { PackageOpen, Wrench, Box, ChevronDown, ChevronRight } from 'lucide-react';

import TurnoverDetails from './TurnoverDetails';

import type { TurnoverRow, ReportPeriod } from '../Types';

interface Props {
  rows: TurnoverRow[];
  storeId: number | null;
  period: ReportPeriod;
  loading?: boolean;
  currency?: string;
}

type TurnoverPhase = 'opening' | 'income' | 'outcome' | 'closing';

interface TurnoverCellProps {
  row: TurnoverRow;
  phase: TurnoverPhase;
  currency: string;
}

const columns: {
  key: TurnoverPhase;
  label: string;
}[] = [
  {
    key: 'opening',
    label: 'Початковий залишок',
  },
  {
    key: 'income',
    label: 'Надходження',
  },
  {
    key: 'outcome',
    label: 'Вибуття',
  },
  {
    key: 'closing',
    label: 'Кінцевий залишок',
  },
];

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

const thClass = `
  px-4 py-3 text-xs font-semibold
  text-slate-500 whitespace-nowrap
`;

const tdClass = `
  px-4 py-3.5 text-sm text-slate-700
  tabular-nums align-top
`;

function TurnoverCell({ row, phase, currency }: TurnoverCellProps) {
  const qty = row[`${phase}_qty`];
  const factQty = row[`${phase}_fact_qty`];
  const uses = row[`${phase}_uses`];
  const cost = row[`${phase}_cost`];

  const unit = row.unit_short_name ?? row.unit_name;

  const factUnit = row.weight_unit_short_name ?? row.weight_unit_name;

  const quantityClass = (value: number) =>
    value < 0 ? 'text-rose-600' : value === 0 ? 'text-slate-400' : 'text-slate-700';

  const costClass =
    cost < 0
      ? 'text-rose-600'
      : cost === 0
        ? 'text-slate-400'
        : phase === 'income'
          ? 'text-emerald-700'
          : phase === 'outcome'
            ? 'text-rose-600'
            : 'text-slate-900';

  return (
    <div className="space-y-1 whitespace-nowrap">
      {/* Фізична кількість */}
      <div className={`font-medium ${quantityClass(qty)}`} title="Фізична кількість">
        {formatQty(qty)}

        {unit && <span className="ml-1 text-xs font-normal text-slate-400">{unit}</span>}
      </div>

      {/* Фактична кількість */}
      <div className={`text-xs ${quantityClass(factQty)}`} title="Фактична кількість">
        {formatQty(factQty)}

        {factUnit && <span className="ml-1 text-slate-400">{factUnit}</span>}
      </div>

      {/* Ресурс */}
      {row.is_instrument && (
        <div
          className={`inline-flex items-center gap-1
                      text-xs ${quantityClass(uses)}`}
          title="Ресурс інструменту"
        >
          <Wrench className="w-3 h-3 text-amber-500" />

          {formatQty(uses)}

          <span className="text-slate-400">вик.</span>
        </div>
      )}

      {/* Собівартість */}
      <div className={`pt-1 font-semibold ${costClass}`} title="Собівартість">
        {formatMoney(cost, currency)}
      </div>
    </div>
  );
}

export default function TurnoverTable({
  rows,
  storeId,
  period,
  loading = false,
  currency = 'UAH',
}: Props) {
  const [expandedMaterialId, setExpandedMaterialId] = useState<number | null>(null);

  const toggleRow = (materialId: number) => {
    if (loading || storeId === null) {
      return;
    }

    setExpandedMaterialId((current) => (current === materialId ? null : materialId));
  };

  return (
    <div
      className="bg-white rounded-2xl
                 border border-slate-200 overflow-hidden"
    >
      <div className="overflow-x-auto">
        <table className="w-full text-left border-collapse">
          <thead className="bg-slate-50 border-b border-slate-200">
            <tr>
              <th scope="col" className={`${thClass} w-12`}>
                <span className="sr-only">Деталізація</span>
              </th>

              <th scope="col" className={`${thClass} min-w-[250px]`}>
                Матеріал
              </th>

              {columns.map((column) => (
                <th
                  scope="col"
                  key={column.key}
                  className={`${thClass} text-right min-w-[155px] ${
                    column.key === 'closing' ? 'bg-teal-50/60' : ''
                  }`}
                >
                  {column.label}
                </th>
              ))}
            </tr>
          </thead>

          <tbody className="divide-y divide-slate-100">
            {rows.map((row) => {
              const Icon = row.is_instrument ? Wrench : Box;

              const expanded = expandedMaterialId === row.material_id;

              const detailsId = `turnover-details-${row.material_id}`;

              const canExpand = row.has_movements && storeId !== null;

              return (
                <Fragment key={row.material_id}>
                  <tr
                    className={`transition-colors
                      ${expanded ? 'bg-teal-50/40' : 'hover:bg-slate-50/80'}`}
                  >
                    {/* Деталізація */}
                    <td className="px-3 py-3.5 align-top">
                      {canExpand ? (
                        <button
                          type="button"
                          disabled={loading}
                          aria-expanded={expanded}
                          aria-controls={expanded ? detailsId : undefined}
                          aria-label={
                            expanded
                              ? `Згорнути рух: ${row.material_name}`
                              : `Переглянути рух: ${row.material_name}`
                          }
                          onClick={() => toggleRow(row.material_id)}
                          className={`w-8 h-8 rounded-lg
                            inline-flex items-center
                            justify-center transition-colors
                            disabled:opacity-50
                            ${
                              expanded
                                ? 'bg-teal-100 text-teal-700'
                                : 'text-slate-400 hover:bg-slate-100 hover:text-teal-700'
                            }`}
                        >
                          {expanded ? (
                            <ChevronDown className="w-4 h-4" />
                          ) : (
                            <ChevronRight className="w-4 h-4" />
                          )}
                        </button>
                      ) : (
                        <span
                          className="inline-flex w-8 h-8
                                     items-center justify-center
                                     text-slate-300"
                          title="Рух за період відсутній"
                        >
                          —
                        </span>
                      )}
                    </td>

                    {/* Матеріал */}
                    <td className={tdClass}>
                      <div className="flex items-start gap-3">
                        <div
                          className={`flex items-center
                            justify-center w-9 h-9
                            rounded-lg shrink-0
                            ${
                              row.is_instrument
                                ? 'bg-amber-50 text-amber-600'
                                : 'bg-teal-50 text-teal-600'
                            }`}
                        >
                          <Icon className="w-4 h-4" />
                        </div>

                        <div className="min-w-0">
                          {canExpand ? (
                            <button
                              type="button"
                              disabled={loading}
                              onClick={() => toggleRow(row.material_id)}
                              aria-expanded={expanded}
                              className="font-medium text-left
                                         text-slate-900
                                         hover:text-teal-700
                                         transition-colors"
                            >
                              {row.material_name}
                            </button>
                          ) : (
                            <div className="font-medium text-slate-900">{row.material_name}</div>
                          )}

                          <div className="mt-1 text-xs text-slate-500">
                            {row.category_name ?? 'Без категорії'}
                          </div>

                          <div className="mt-1 text-xs text-slate-400">
                            {row.is_instrument ? 'Інструмент' : 'Матеріал'}
                          </div>

                          {!row.has_movements && (
                            <div
                              className="mt-1.5 text-xs
                                         text-slate-400"
                            >
                              Без руху за період
                            </div>
                          )}
                        </div>
                      </div>
                    </td>

                    {/* Показники обороту */}
                    {columns.map((column) => (
                      <td
                        key={column.key}
                        className={`${tdClass} text-right ${
                          column.key === 'closing' ? 'bg-teal-50/30' : ''
                        }`}
                      >
                        <TurnoverCell row={row} phase={column.key} currency={currency} />
                      </td>
                    ))}
                  </tr>

                  {/* Розгорнута деталізація */}
                  {expanded && storeId !== null && (
                    <tr>
                      <td colSpan={6} className="p-0 bg-slate-50">
                        <div
                          id={detailsId}
                          className="p-4 border-y
                                     border-teal-100"
                        >
                          <TurnoverDetails
                            key={[storeId, row.material_id, period.date_from, period.date_to].join(
                              ':'
                            )}
                            storeId={storeId}
                            material={row}
                            period={period}
                            currency={currency}
                          />
                        </div>
                      </td>
                    </tr>
                  )}
                </Fragment>
              );
            })}

            {/* Empty state */}
            {rows.length === 0 && (
              <tr>
                <td colSpan={6}>
                  <div
                    className="flex flex-col items-center
                               justify-center py-16 px-4
                               text-center"
                  >
                    <div
                      className="w-14 h-14 rounded-2xl
                                 bg-slate-100 text-slate-400
                                 flex items-center
                                 justify-center mb-4"
                    >
                      <PackageOpen className="w-7 h-7" />
                    </div>

                    <div className="font-medium text-slate-700">Матеріалів не знайдено</div>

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
        <div
          className="flex flex-wrap items-center
                     gap-x-5 gap-y-2
                     border-t border-slate-100
                     px-4 py-3 text-xs text-slate-400"
        >
          <span>
            <strong className="text-slate-600 font-medium">Верхнє значення</strong>
            {' — фізична кількість'}
          </span>

          <span>Друге значення — фактична кількість</span>

          <span className="inline-flex items-center gap-1">
            <Wrench className="w-3 h-3 text-amber-500" />
            {' — ресурс інструменту'}
          </span>

          <span>
            <strong className="text-slate-600 font-medium">Нижнє значення</strong>
            {' — собівартість'}
          </span>
        </div>
      )}
    </div>
  );
}
