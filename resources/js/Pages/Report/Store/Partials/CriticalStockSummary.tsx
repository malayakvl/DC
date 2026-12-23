import {
  Boxes,
  PackageX,
  TriangleAlert,
  ShoppingCart,
  ChartNoAxesColumn,
  CircleCheck,
} from 'lucide-react';

import type { CriticalStockSummary as Summary, CriticalStockStatus } from '../Types';

interface Props {
  summary: Summary;
  activeStatus: CriticalStockStatus | null;
  onStatusChange: (status: CriticalStockStatus | null) => void;
  loading?: boolean;
}

const cards = [
  {
    key: 'total',
    status: null,
    label: 'Усього позицій',
    icon: Boxes,
    iconClass: 'bg-slate-100 text-slate-600',
    valueClass: 'text-slate-700',
  },
  {
    key: 'out_of_stock',
    status: 'out_of_stock',
    label: 'Відсутні в наявності',
    icon: PackageX,
    iconClass: 'bg-red-50 text-red-600',
    valueClass: 'text-red-600',
  },
  {
    key: 'critical',
    status: 'critical',
    label: 'Критичні залишки',
    icon: TriangleAlert,
    iconClass: 'bg-orange-50 text-orange-600',
    valueClass: 'text-orange-600',
  },
  {
    key: 'reorder',
    status: 'reorder',
    label: 'Потребують замовлення',
    icon: ShoppingCart,
    iconClass: 'bg-amber-50 text-amber-600',
    valueClass: 'text-amber-600',
  },
  {
    key: 'insufficient_data',
    status: 'insufficient_data',
    label: 'Недостатньо даних',
    icon: ChartNoAxesColumn,
    iconClass: 'bg-slate-100 text-slate-500',
    valueClass: 'text-slate-600',
  },
  {
    key: 'sufficient',
    status: 'sufficient',
    label: 'Достатній запас',
    icon: CircleCheck,
    iconClass: 'bg-emerald-50 text-emerald-600',
    valueClass: 'text-emerald-600',
  },
] as const;

const numberFormatter = new Intl.NumberFormat('uk-UA');

export default function CriticalStockSummary({
  summary,
  activeStatus,
  onStatusChange,
  loading = false,
}: Props) {
  return (
    <section className="space-y-3" aria-label="Зведення стану запасів" aria-busy={loading}>
      <div className="flex flex-wrap items-center justify-between gap-2">
        <h3 className="text-sm font-semibold text-slate-700">Стан запасів</h3>

        <span className="text-xs text-slate-500">За всіма контрольованими позиціями складу</span>
      </div>

      <div
        className="grid grid-cols-2 md:grid-cols-3
                   2xl:grid-cols-6 gap-3"
      >
        {cards.map((card) => {
          const Icon = card.icon;
          const isActive = activeStatus === card.status;

          return (
            <button
              key={card.key}
              type="button"
              disabled={loading}
              aria-pressed={isActive}
              onClick={() => {
                onStatusChange(isActive ? null : card.status);
              }}
              className={`
                min-w-0 rounded-xl border bg-white p-4
                text-left transition-all
                focus-visible:outline-none
                focus-visible:ring-2
                focus-visible:ring-teal-500
                disabled:cursor-not-allowed
                disabled:opacity-60

                ${
                  isActive
                    ? 'border-teal-500 ring-1 ring-teal-500/20'
                    : 'border-slate-200 hover:border-teal-300'
                }
              `}
            >
              <div className="flex items-center justify-between gap-2">
                <div
                  className={`
                    flex items-center justify-center
                    w-10 h-10 rounded-lg shrink-0
                    ${card.iconClass}
                  `}
                >
                  <Icon className="w-5 h-5" aria-hidden="true" />
                </div>

                <span
                  className={`
                    text-2xl font-semibold tabular-nums
                    ${card.valueClass}
                  `}
                >
                  {numberFormatter.format(summary[card.key])}
                </span>
              </div>

              <div
                className="mt-3 text-xs font-medium
                           leading-5 text-slate-600"
              >
                {card.label}
              </div>
            </button>
          );
        })}
      </div>
    </section>
  );
}
