import { Wallet, ArrowDownLeft, ArrowUpRight, Layers } from 'lucide-react';

import type { InstrumentResourceSummary as Summary } from '../Types';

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

export default function InstrumentResourceSummary({ summary, currency = 'UAH' }: Props) {
  const money = (value: number) => formatMoney(value, currency);

  const cards = [
    {
      key: 'batches',
      label: 'Фізична наявність',
      value: `${formatNumber(summary.fact_qty_left)} шт.`,
      description: 'Фізичний залишок інструментів',
      details: [
        `Найменувань: ${formatNumber(summary.materials_count)} · Партій: ${formatNumber(summary.batches_count)}`,
        `Партій із залишком ресурсу: ${formatNumber(summary.active_batches_count)}`,
        `Нові: ${formatNumber(summary.new_batches_count)} · Частковий ресурс: ${formatNumber(summary.working_batches_count)}`,
        `Низький ресурс: ${formatNumber(summary.low_resource_batches_count)}`,
        `Повністю амортизовані: ${formatNumber(summary.fully_depreciated_batches_count)}`,
        `Фізично списані: ${formatNumber(summary.depleted_batches_count)}`,
        `Невизначений стан: ${formatNumber(summary.unknown_batches_count)}`,
      ],
      icon: Layers,
      iconClass: 'bg-violet-50 text-violet-600',
      valueClass: 'text-slate-900',
    },
    {
      key: 'resource',
      label: 'Залишок ресурсу',
      value: formatNumber(summary.uses_left),
      description: 'Залишок нормативних використань',
      details: [
        `Початковий ресурс: ${formatNumber(summary.uses_total)}`,
        `Використано ресурсу: ${formatNumber(summary.uses_consumed)}`,
        `Списано ресурсу: ${formatNumber(summary.uses_written_off)}`,
      ],
      icon: ArrowDownLeft,
      iconClass: 'bg-emerald-50 text-emerald-600',
      valueClass: 'text-emerald-700',
    },
    {
      key: 'expense',
      label: 'Використаний ресурс',
      value: money(summary.consumed_cost),
      description: 'Собівартість використаного ресурсу',
      details: [`Втрати від списання: ${money(summary.written_off_cost)}`],
      icon: ArrowUpRight,
      iconClass: 'bg-rose-50 text-rose-600',
      valueClass: 'text-slate-900',
    },
    {
      key: 'cost',
      label: 'Залишкова собівартість',
      value: money(summary.cost_left),
      description: 'Вартість залишку ресурсу',
      details: [`Початкова собівартість: ${money(summary.cost_total)}`],
      icon: Wallet,
      iconClass: 'bg-teal-50 text-teal-600',
      valueClass: summary.cost_left < 0 ? 'text-rose-600' : 'text-slate-900',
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
                       p-5 min-w-0 flex flex-col"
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

            <div className="flex-1" />

            <div
              className="mt-3 pt-3 border-t
                         border-slate-100 space-y-1"
            >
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
