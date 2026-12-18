import { Wallet, Layers, CalendarX, CalendarClock } from 'lucide-react';

import type { BatchesSummary as Summary } from '../Types';

interface Props {
  summary: Summary;
  currency?: string;
  asOf?: string | null;
}

const formatNumber = (value: number) => new Intl.NumberFormat('uk-UA').format(value);

const formatMoney = (value: number, currency: string) =>
  new Intl.NumberFormat('uk-UA', {
    style: 'currency',
    currency,
    minimumFractionDigits: 2,
    maximumFractionDigits: 2,
  }).format(value);

export default function BatchesSummary({ summary, currency = 'UAH', asOf = null }: Props) {
  const money = (value: number) => formatMoney(value, currency);

  const cards = [
    {
      key: 'cost',
      label: 'Вартість залишків',
      value: money(summary.cost_total),
      description: asOf
        ? `Собівартість на ${asOf.split('-').reverse().join('.')}`
        : 'Поточна собівартість залишків',
      details: [`Початкова вартість: ${money(summary.initial_cost_total)}`],
      icon: Wallet,
      iconClass: 'bg-teal-50 text-teal-600',
      valueClass: 'text-slate-900',
    },
    {
      key: 'batches',
      label: 'Активні партії',
      value: formatNumber(summary.active_batches_count),
      description: `Найменувань: ${formatNumber(summary.materials_count)}`,
      details: [
        `Партій інструментів: ${formatNumber(summary.instrument_batches_count)}`,
        `Вичерпаних у звіті: ${formatNumber(summary.zero_batches_count)}`,
      ],
      icon: Layers,
      iconClass: 'bg-violet-50 text-violet-600',
      valueClass: 'text-slate-900',
    },
    {
      key: 'expired',
      label: 'Прострочені партії',
      value: formatNumber(summary.expired_batches_count),
      description: 'Активні партії з вичерпаним терміном',
      details: [`Вартість: ${money(summary.expired_cost_total)}`],
      icon: CalendarX,
      iconClass: 'bg-rose-50 text-rose-600',
      valueClass: summary.expired_batches_count > 0 ? 'text-rose-600' : 'text-slate-900',
    },
    {
      key: 'expiring',
      label: 'Термін спливає',
      value: formatNumber(summary.expiring_batches_count),
      description: 'Протягом найближчих 30 днів',
      details: [
        `Вартість: ${money(summary.expiring_cost_total)}`,
        `Без терміну: ${formatNumber(summary.no_expiry_batches_count)}`,
      ],
      icon: CalendarClock,
      iconClass: 'bg-amber-50 text-amber-600',
      valueClass: summary.expiring_batches_count > 0 ? 'text-amber-600' : 'text-slate-900',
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
              <span className="text-sm font-medium text-slate-500">{card.label}</span>

              <div
                className={`flex items-center justify-center
                            w-10 h-10 rounded-xl shrink-0
                            ${card.iconClass}`}
              >
                <Icon className="w-5 h-5" />
              </div>
            </div>

            <div
              className={`text-2xl font-bold
                          tabular-nums tracking-tight
                          ${card.valueClass}`}
            >
              {card.value}
            </div>

            <div className="mt-1.5 text-xs text-slate-400">{card.description}</div>

            <div className="mt-3 pt-3 border-t border-slate-100 space-y-1">
              {card.details.map((detail) => (
                <div key={detail} className="text-xs text-slate-500 tabular-nums">
                  {detail}
                </div>
              ))}
            </div>
          </div>
        );
      })}
    </div>
  );
}
