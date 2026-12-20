import {
  PackageOpen,
  Wrench,
  Box,
} from 'lucide-react';
import { Link } from '@inertiajs/react';
import { ExternalLink } from 'lucide-react';

import type {
  BatchRow,
  BatchExpiryStatus,
} from '../Types';

interface Props {
  rows: BatchRow[];
  currency?: string;
}

interface QuantityCellProps {
  initial: number;
  remaining: number;
  unit?: string | null;
}

const formatQty = (value: number) =>
  new Intl.NumberFormat('uk-UA', {
    maximumFractionDigits: 6,
  }).format(value);

const formatDate = (value: string | null) =>
  value ? value.split('-').reverse().join('.') : '—';

const thClass = `
  px-4 py-3 text-xs font-semibold
  text-slate-500 whitespace-nowrap
`;

const tdClass = `
  px-4 py-3.5 text-sm text-slate-700
  tabular-nums align-top
`;

const expiryStyles: Record<
  BatchExpiryStatus,
  { label: string; className: string }
> = {
  expired: {
    label: 'Прострочено',
    className: 'bg-rose-50 text-rose-700',
  },
  expiring: {
    label: 'Спливає термін',
    className: 'bg-amber-50 text-amber-700',
  },
  valid: {
    label: 'Придатна',
    className: 'bg-emerald-50 text-emerald-700',
  },
  no_expiry: {
    label: 'Без терміну',
    className: 'bg-slate-100 text-slate-500',
  },
};

function QuantityCell({
                        initial,
                        remaining,
                        unit,
                      }: QuantityCellProps) {
  return (
    <div className="whitespace-nowrap">
      <div
        className={`font-medium ${
          remaining < 0
            ? 'text-rose-600'
            : remaining === 0
              ? 'text-slate-400'
              : 'text-slate-900'
        }`}
      >
        {formatQty(remaining)}

        {unit && (
          <span className="ml-1 text-xs font-normal text-slate-400">
            {unit}
          </span>
        )}
      </div>

      <div className="mt-1 text-xs text-slate-400">
        з {formatQty(initial)}

        {unit && <span className="ml-1">{unit}</span>}
      </div>
    </div>
  );
}

function ExpiryCell({ row }: { row: BatchRow }) {
  const status = expiryStyles[row.expiry_status];

  const days = row.days_until_expiry;

  return (
    <div className="space-y-1.5 whitespace-nowrap">
      <div className="font-medium">
        {formatDate(row.expiry_date)}
      </div>

      <span
        className={`inline-flex items-center
                    rounded-md px-2 py-1
                    text-xs font-medium
                    ${status.className}`}
      >
        {status.label}
      </span>

      {days !== null && (
        <div className="text-xs text-slate-400">
          {days < 0
            ? `Прострочено: ${Math.abs(days)} дн.`
            : days === 0
              ? 'Спливає сьогодні'
              : `Залишилось: ${days} дн.`}
        </div>
      )}
    </div>
  );
}

export default function BatchesTable({
                                       rows,
                                       currency = 'UAH',
                                     }: Props) {
  const formatMoney = (value: number) =>
    new Intl.NumberFormat('uk-UA', {
      style: 'currency',
      currency,
      minimumFractionDigits: 2,
      maximumFractionDigits: 2,
    }).format(value);

  return (
    <div
      className="bg-white rounded-2xl
                 border border-slate-200 overflow-hidden"
    >
      <div className="overflow-x-auto">
        <table className="w-full text-left border-collapse">
          <thead className="bg-slate-50 border-b border-slate-200">
          <tr>
            <th className={`${thClass} min-w-[250px]`}>
              Матеріал
            </th>

            <th className={thClass}>
              Партія
            </th>

            <th className={`${thClass} min-w-[160px]`}>
              Постачальник
            </th>

            <th className={thClass}>
              Надходження
            </th>

            <th className={thClass}>
              Термін придатності
            </th>

            <th className={`${thClass} text-right`}>
              Кількість
            </th>

            <th className={`${thClass} text-right`}>
              Фактична к-сть
            </th>

            <th className={`${thClass} text-right`}>
              Ресурс
            </th>

            <th className={`${thClass} text-right`}>
              Собівартість
            </th>
          </tr>
          </thead>

          <tbody className="divide-y divide-slate-100">
          {rows.map((row) => {
            const Icon = row.is_instrument
              ? Wrench
              : Box;

            return (
              <tr
                key={row.batch_id}
                className={`transition-colors hover:bg-slate-50/80 ${
                  !row.is_active ? 'bg-slate-50/50' : ''
                }`}
              >
                {/* Матеріал */}
                <td className={tdClass}>
                  <div className="flex items-start gap-3">
                    <div
                      className={`flex items-center justify-center
                                    w-9 h-9 rounded-lg shrink-0
                                    ${
                                      row.is_instrument
                                        ? 'bg-amber-50 text-amber-600'
                                        : 'bg-teal-50 text-teal-600'
                                    }`}
                    >
                      <Icon className="w-4 h-4" />
                    </div>

                    <div className="min-w-0">
                      <div className="font-medium text-slate-900">{row.material_name}</div>

                      <div className="mt-1 text-xs text-slate-500">
                        {row.category_name ?? 'Без категорії'}
                      </div>

                      <div className="mt-1 text-xs text-slate-400">
                        {row.is_instrument ? 'Інструмент' : 'Матеріал'}
                      </div>
                    </div>
                  </div>
                </td>

                {/* Партія */}
                <td className={tdClass}>
                  <div className="font-semibold text-slate-900">#{row.batch_id}</div>

                  <span
                    className={`inline-flex mt-1.5
                                  px-2 py-1 rounded-md
                                  text-xs font-medium
                                  whitespace-nowrap
                                  ${
                                    row.is_active
                                      ? 'bg-teal-50 text-teal-700'
                                      : 'bg-slate-100 text-slate-500'
                                  }`}
                  >
                    {row.is_active ? 'Активна' : 'Вичерпана'}
                  </span>

                  {row.parent_batch_id !== null && (
                    <div className="mt-1 text-xs text-slate-400">
                      З партії #{row.parent_batch_id}
                    </div>
                  )}
                </td>

                {/* Постачальник */}
                <td className={tdClass}>
                  <div className="font-medium">{row.supplier_name ?? '—'}</div>

                  {row.invoice_id !== null && (
                    <Link
                      href={route('invoice.incoming.view', {
                        id: row.invoice_id,
                      })}
                      className="mt-1 inline-flex items-center gap-1
               text-xs text-teal-700
               hover:text-teal-900 hover:underline"
                      target="_blank"
                      rel="noopener noreferrer"
                    >
                      Накладна ID: {row.invoice_id}
                      <ExternalLink className="w-3 h-3" />
                    </Link>
                  )}
                </td>

                {/* Дата надходження */}
                <td className={`${tdClass} whitespace-nowrap`}>{formatDate(row.arrived_at)}</td>

                {/* Термін придатності */}
                <td className={tdClass}>
                  <ExpiryCell row={row} />
                </td>

                {/* Фізична кількість */}
                <td className={`${tdClass} text-right`}>
                  <QuantityCell
                    initial={row.qty}
                    remaining={row.qty_left}
                    unit={row.unit_short_name ?? row.unit_name}
                  />
                </td>

                {/* Фактична кількість */}
                <td className={`${tdClass} text-right`}>
                  <QuantityCell
                    initial={row.fact_qty}
                    remaining={row.fact_qty_left}
                    unit={row.weight_unit_short_name ?? row.weight_unit_name}
                  />
                </td>

                {/* Ресурс інструменту */}
                <td className={`${tdClass} text-right`}>
                  {row.is_instrument ? (
                    <QuantityCell initial={row.uses_total} remaining={row.uses_left} />
                  ) : (
                    <span className="text-slate-300">—</span>
                  )}
                </td>

                {/* Собівартість */}
                <td className={`${tdClass} text-right whitespace-nowrap`}>
                  <div
                    className={`font-semibold ${
                      row.cost_left < 0
                        ? 'text-rose-600'
                        : row.cost_left === 0
                          ? 'text-slate-400'
                          : 'text-slate-900'
                    }`}
                  >
                    {formatMoney(row.cost_left)}
                  </div>

                  <div className="mt-1 text-xs text-slate-400">з {formatMoney(row.cost_total)}</div>
                </td>
              </tr>
            );
          })}

          {rows.length === 0 && (
            <tr>
              <td colSpan={9}>
                <div
                  className="flex flex-col items-center
                               justify-center py-16 px-4
                               text-center"
                >
                  <div
                    className="w-14 h-14 rounded-2xl
                                 bg-slate-100 text-slate-400
                                 flex items-center justify-center mb-4"
                  >
                    <PackageOpen className="w-7 h-7" />
                  </div>

                  <div className="font-medium text-slate-700">
                    Партій не знайдено
                  </div>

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
          className="flex flex-wrap items-center gap-x-4 gap-y-1
                     border-t border-slate-100
                     px-4 py-3 text-xs text-slate-400"
        >
          <span>
            <strong className="text-slate-600 font-medium">
              Верхнє значення
            </strong>
            {' — залишок'}
          </span>

          <span>
            Нижнє значення — початковий показник партії
          </span>
        </div>
      )}
    </div>
  );
}