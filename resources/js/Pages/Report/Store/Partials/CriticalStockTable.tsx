import { Package, Wrench, Settings2, PackageSearch, TriangleAlert } from 'lucide-react';

import type { CriticalStockRow, CriticalStockStatus } from '../Types';

interface Props {
  rows: CriticalStockRow[];
  total: number;
  loading?: boolean;
  disabled?: boolean;
  onSettings?: (row: CriticalStockRow) => void;
}

const STATUS_CONFIG: Record<
  CriticalStockStatus,
  {
    label: string;
    className: string;
  }
> = {
  out_of_stock: {
    label: 'Відсутній',
    className: 'bg-red-50 text-red-700 ring-red-200',
  },
  critical: {
    label: 'Критичний',
    className: 'bg-orange-50 text-orange-700 ring-orange-200',
  },
  reorder: {
    label: 'До замовлення',
    className: 'bg-amber-50 text-amber-700 ring-amber-200',
  },
  insufficient_data: {
    label: 'Недостатньо даних',
    className: 'bg-slate-100 text-slate-600 ring-slate-200',
  },
  sufficient: {
    label: 'Достатній',
    className: 'bg-emerald-50 text-emerald-700 ring-emerald-200',
  },
};

const quantityFormatter = new Intl.NumberFormat('uk-UA', {
  maximumFractionDigits: 4,
});

const averageFormatter = new Intl.NumberFormat('uk-UA', {
  maximumFractionDigits: 6,
});

const daysFormatter = new Intl.NumberFormat('uk-UA', {
  maximumFractionDigits: 2,
});

const formatQty = (value: number | null): string =>
  value === null ? '—' : quantityFormatter.format(value);

const formatAverage = (value: number | null): string =>
  value === null ? '—' : averageFormatter.format(value);

const formatDate = (value: string | null): string =>
  value ? value.split('-').reverse().join('.') : '—';

const formatAmount = (value: number | null, unit: string | null): string => {
  if (value === null) {
    return '—';
  }

  return [formatQty(value), unit].filter(Boolean).join(' ');
};

const headClass = `
  px-4 py-3 text-left text-xs font-medium
  text-slate-500 whitespace-nowrap
`;

const cellClass = `
  px-4 py-3 align-top text-sm text-slate-700
`;

function StockCell({ row }: { row: CriticalStockRow }) {
  const hasUnavailable =
    row.qty > row.available_qty ||
    row.fact_qty > row.available_fact_qty ||
    row.uses_left > row.available_uses_left;

  return (
    <div className="space-y-1">
      <div className="font-semibold tabular-nums text-slate-800">
        {row.is_instrument
          ? formatAmount(row.available_uses_left, 'використань')
          : formatAmount(row.available_fact_qty, row.weight_unit_name)}
      </div>

      <div className="text-xs text-slate-500 tabular-nums">
        {formatAmount(row.available_qty, row.unit_name)}
      </div>

      {row.is_instrument && (
        <div className="text-xs text-slate-500 tabular-nums">
          Факт: {formatAmount(row.available_fact_qty, row.weight_unit_name)}
        </div>
      )}

      {hasUnavailable && (
        <div className="space-y-1 text-xs text-amber-700">
          <div className="flex items-center gap-1">
            <TriangleAlert className="w-3.5 h-3.5 shrink-0" />Є недоступний залишок
          </div>

          <div>Усього: {formatAmount(row.qty, row.unit_name)}</div>

          <div>Факт: {formatAmount(row.fact_qty, row.weight_unit_name)}</div>

          {row.is_instrument && <div>Ресурс: {formatAmount(row.uses_left, 'використань')}</div>}
        </div>
      )}
    </div>
  );
}

function MinimumCell({ row }: { row: CriticalStockRow }) {
  const hasMinimum =
    row.min_qty !== null ||
    row.min_fact_qty !== null ||
    (row.is_instrument && row.min_uses_left !== null);

  if (!hasMinimum) {
    return <span className="text-xs text-slate-400">Не встановлено</span>;
  }

  return (
    <div className="space-y-1 tabular-nums">
      {row.min_qty !== null && <div>{formatAmount(row.min_qty, row.unit_name)}</div>}

      {row.min_fact_qty !== null && (
        <div>{formatAmount(row.min_fact_qty, row.weight_unit_name)}</div>
      )}

      {row.is_instrument && row.min_uses_left !== null && (
        <div>{formatAmount(row.min_uses_left, 'використань')}</div>
      )}
    </div>
  );
}

function ConsumptionCell({ row }: { row: CriticalStockRow }) {
  const unit = row.is_instrument ? 'використань' : row.weight_unit_name;

  return (
    <div className="space-y-1 tabular-nums">
      <div className="font-medium text-slate-800">
        {formatAverage(row.avg_daily_consumption)}
        {unit ? ` ${unit}` : ''} / день
      </div>

      <div className="text-xs text-slate-500">
        За {row.analysis_days} дн.: {formatAmount(row.period_consumption, unit)}
      </div>

      {row.period_losses > 0 && (
        <div className="text-xs text-rose-600">Втрати: {formatAmount(row.period_losses, unit)}</div>
      )}
    </div>
  );
}

function ForecastCell({ row }: { row: CriticalStockRow }) {
  const unit = row.is_instrument ? 'використань' : row.weight_unit_name;

  return (
    <div className="space-y-1 tabular-nums">
      <div className="font-semibold text-slate-800">
        {row.days_remaining === null ? '—' : `${daysFormatter.format(row.days_remaining)} дн.`}
      </div>

      {row.estimated_stockout_date && (
        <div className="text-xs text-slate-500">
          Вичерпання: {formatDate(row.estimated_stockout_date)}
        </div>
      )}

      <div className="text-xs text-slate-500">
        Точка замовлення: {formatAmount(row.reorder_point, unit)}
      </div>

      {row.recommended_order_date && (
        <div className="text-xs font-medium text-teal-700">
          Замовити: {formatDate(row.recommended_order_date)}
        </div>
      )}
    </div>
  );
}

export default function CriticalStockTable({
  rows,
  total,
  loading = false,
  disabled = false,
  onSettings,
}: Props) {
  return (
    <section
      className="bg-white rounded-xl border
                 border-slate-200 overflow-hidden"
      aria-label="Таблиця критичних залишків"
      aria-busy={loading}
    >
      <div
        className="flex flex-wrap items-center
                   justify-between gap-2 px-4 py-3
                   border-b border-slate-200"
      >
        <h3 className="text-sm font-semibold text-slate-700">Контроль запасів</h3>

        <span className="text-xs text-slate-500">Знайдено: {quantityFormatter.format(total)}</span>
      </div>

      {rows.length === 0 ? (
        <div
          className="flex flex-col items-center
                     justify-center gap-3 py-16 px-4
                     text-center"
        >
          <div
            className="flex items-center justify-center
                       w-12 h-12 rounded-xl bg-slate-100"
          >
            <PackageSearch className="w-6 h-6 text-slate-400" />
          </div>

          <div className="text-sm font-medium text-slate-600">
            {loading ? 'Завантаження...' : 'Матеріали не знайдено'}
          </div>

          {!loading && (
            <div className="text-xs text-slate-400">
              Перевірте вибраний склад та параметри фільтрації
            </div>
          )}
        </div>
      ) : (
        <div className="overflow-x-auto">
          <table className="w-full min-w-[1100px]">
            <thead className="bg-slate-50 border-b border-slate-200">
              <tr>
                <th scope="col" className={headClass}>
                  Матеріал
                </th>

                <th scope="col" className={headClass}>
                  Доступний залишок
                </th>

                <th scope="col" className={headClass}>
                  Мінімум
                </th>

                <th scope="col" className={headClass}>
                  Середня витрата
                </th>

                <th scope="col" className={headClass}>
                  Прогноз
                </th>

                <th scope="col" className={headClass}>
                  Статус
                </th>

                {onSettings && (
                  <th scope="col" className={headClass}>
                    <span className="sr-only">Налаштування</span>
                  </th>
                )}
              </tr>
            </thead>

            <tbody className="divide-y divide-slate-100">
              {rows.map((row) => {
                const Icon = row.is_instrument ? Wrench : Package;

                const status = STATUS_CONFIG[row.status];

                return (
                  <tr key={row.material_id} className="hover:bg-slate-50/70 transition-colors">
                    <td className={`${cellClass} min-w-[220px]`}>
                      <div className="flex items-start gap-3">
                        <div
                          className="flex items-center justify-center
                                     w-9 h-9 rounded-lg bg-slate-100
                                     text-slate-500 shrink-0"
                        >
                          <Icon className="w-4 h-4" />
                        </div>

                        <div className="min-w-0">
                          <div className="font-medium text-slate-800 break-words">
                            {row.material_name}
                          </div>

                          <div className="mt-1 text-xs text-slate-400">
                            {row.is_instrument ? 'Інструмент' : 'Витратний матеріал'}
                          </div>
                        </div>
                      </div>
                    </td>

                    <td className={cellClass}>
                      <StockCell row={row} />
                    </td>

                    <td className={cellClass}>
                      <MinimumCell row={row} />
                    </td>

                    <td className={cellClass}>
                      <ConsumptionCell row={row} />
                    </td>

                    <td className={cellClass}>
                      <ForecastCell row={row} />
                    </td>

                    <td className={cellClass}>
                      <span
                        className={`
                          inline-flex items-center
                          rounded-md px-2 py-1
                          text-xs font-medium
                          ring-1 ring-inset
                          whitespace-nowrap
                          ${status.className}
                        `}
                      >
                        {status.label}
                      </span>
                    </td>

                    {onSettings && (
                      <td className={`${cellClass} text-right`}>
                        <button
                          type="button"
                          disabled={loading || disabled}
                          onClick={() => onSettings(row)}
                          title="Налаштування моніторингу"
                          aria-label={`Налаштування моніторингу: ${row.material_name}`}
                          className="inline-flex items-center
                                     justify-center w-9 h-9
                                     rounded-lg border border-slate-200
                                     text-slate-500
                                     hover:text-teal-700
                                     hover:border-teal-300
                                     hover:bg-teal-50
                                     transition-colors
                                     disabled:opacity-50
                                     disabled:cursor-not-allowed"
                        >
                          <Settings2 className="w-4 h-4" />
                        </button>
                      </td>
                    )}
                  </tr>
                );
              })}
            </tbody>
          </table>
        </div>
      )}
    </section>
  );
}
