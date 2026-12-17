import { Wallet, Boxes, Layers, Wrench } from 'lucide-react';

import type { BalanceSummary as Summary } from '../Types';

interface Props {
  summary: Summary;
  currency?: string;
}

const formatNumber = (value: number) => new Intl.NumberFormat('uk-UA').format(value);

const formatMoney = (value: number, currency: string) =>
  new Intl.NumberFormat('uk-UA', {
    style: 'currency',
    currency,
    minimumFractionDigits: 2,
    maximumFractionDigits: 2,
  }).format(value);

export default function BalanceSummary({ summary, currency = 'UAH' }: Props) {
  const cards = [
    {
      key: 'cost',
      label: 'Вартість залишків',
      value: formatMoney(summary.cost_total, currency),
      description: 'Поточна собівартість',
      icon: Wallet,
      iconClass: 'bg-teal-50 text-teal-600',
    },
    {
      key: 'materials',
      label: 'Номенклатура',
      value: formatNumber(summary.materials_count),
      description: 'Позицій матеріалів',
      icon: Boxes,
      iconClass: 'bg-blue-50 text-blue-600',
    },
    {
      key: 'batches',
      label: 'Активні партії',
      value: formatNumber(summary.batches_count),
      description: 'Партій із залишками',
      icon: Layers,
      iconClass: 'bg-violet-50 text-violet-600',
    },
    {
      key: 'instruments',
      label: 'Інструменти',
      value: formatNumber(summary.instruments_count),
      description: 'Позицій інструментів',
      icon: Wrench,
      iconClass: 'bg-amber-50 text-amber-600',
    },
  ];

  return (
    <div
      className="grid grid-cols-1 sm:grid-cols-2
                    xl:grid-cols-4 gap-4"
    >
      {cards.map((card) => {
        const Icon = card.icon;

        return (
          <div
            key={card.key}
            className="bg-white rounded-2xl
                       border border-slate-200
                       p-5 min-w-0"
          >
            <div
              className="flex items-center
                            justify-between gap-3 mb-4"
            >
              <span
                className="text-sm font-medium
                               text-slate-500"
              >
                {card.label}
              </span>

              <div
                className={`flex items-center justify-center
                            w-10 h-10 rounded-xl shrink-0
                            ${card.iconClass}`}
              >
                <Icon className="w-5 h-5" />
              </div>
            </div>

            <div
              className="text-2xl font-bold
                            text-slate-900 tabular-nums
                            tracking-tight"
            >
              {card.value}
            </div>

            <div className="mt-1.5 text-xs text-slate-400">{card.description}</div>
          </div>
        );
      })}
    </div>
  );
}
