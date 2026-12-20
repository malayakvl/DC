import { Wallet, ArrowDownLeft, ArrowUpRight, Layers } from 'lucide-react';

import type { TurnoverSummary as Summary } from '../Types';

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

export default function TurnoverSummary({ summary, currency = 'UAH' }: Props) {
  const money = (value: number) => formatMoney(value, currency);

  const cards = [
    {
      key: 'opening',
      label: 'Початковий залишок',
      value: money(summary.opening_cost),
      description: 'Собівартість на початок періоду',
      details: [
        `Найменувань із залишком: ${formatNumber(summary.opening_balance_count)}`,
        `Усього у звіті: ${formatNumber(summary.materials_count)}`,
      ],
      icon: Wallet,
      iconClass: 'bg-violet-50 text-violet-600',
      valueClass: summary.opening_cost < 0 ? 'text-rose-600' : 'text-slate-900',
    },
    {
      key: 'income',
      label: 'Надходження',
      value: money(summary.income_cost),
      description: 'Вартість надходжень за період',
      details: [`Найменувань із рухом: ${formatNumber(summary.materials_with_movements_count)}`],
      icon: ArrowDownLeft,
      iconClass: 'bg-emerald-50 text-emerald-600',
      valueClass: 'text-emerald-700',
    },
    {
      key: 'outcome',
      label: 'Вибуття',
      value: money(summary.outcome_cost),
      description: 'Собівартість вибуття за період',
      details: [`Найменувань без руху: ${formatNumber(summary.materials_without_movements_count)}`],
      icon: ArrowUpRight,
      iconClass: 'bg-rose-50 text-rose-600',
      valueClass: 'text-rose-600',
    },
    {
      key: 'closing',
      label: 'Кінцевий залишок',
      value: money(summary.closing_cost),
      description: 'Собівартість на кінець періоду',
      details: [
        `Найменувань із залишком: ${formatNumber(summary.closing_balance_count)}`,
        `Матеріалів: ${formatNumber(summary.consumables_count)} · Інструментів: ${formatNumber(
          summary.instruments_count
        )}`,
      ],
      icon: Layers,
      iconClass: 'bg-teal-50 text-teal-600',
      valueClass: summary.closing_cost < 0 ? 'text-rose-600' : 'text-slate-900',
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
