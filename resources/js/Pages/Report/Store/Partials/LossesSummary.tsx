import { Wallet, ArrowDownLeft, ArrowUpRight, Layers } from 'lucide-react';

import type { LossesSummary as Summary } from '../Types';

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

export default function LossesSummary({ summary, currency = 'UAH' }: Props) {
  const money = (value: number) => formatMoney(value, currency);

  const cards = [
    {
      key: 'loss',
      label: 'Загальні втрати',
      value: money(summary.loss_amount),
      description: 'Собівартість списань за період',
      details: [
        `Інструменти: ${money(summary.instrument_loss_amount)}`,
        `Матеріали: ${money(summary.material_loss_amount)}`,
      ],
      icon: Wallet,
      iconClass: 'bg-rose-50 text-rose-600',
      valueClass: 'text-rose-700',
    },
    {
      key: 'tools',
      label: 'Списано інструментів',
      value: formatNumber(summary.instruments_qty),
      description: 'Фізична кількість інструментів',
      details: [`Втрати: ${money(summary.instrument_loss_amount)}`],
      icon: ArrowUpRight,
      iconClass: 'bg-amber-50 text-amber-600',
      valueClass: 'text-slate-900',
    },
    {
      key: 'resource',
      label: 'Втрачений ресурс',
      value: `${formatNumber(summary.uses_qty)} вик.`,
      description: 'Невикористаний ресурс інструментів',
      details: ['Без планового використання'],
      icon: ArrowDownLeft,
      iconClass: 'bg-rose-50 text-rose-600',
      valueClass: 'text-slate-900',
    },
    {
      key: 'operations',
      label: 'Операції списання',
      value: formatNumber(summary.operations_count),
      description: 'Рухи списання за період',
      details: [
        `Найменувань: ${formatNumber(summary.materials_count)}`,
        `Документів: ${formatNumber(summary.documents_count)} · Партій: ${formatNumber(summary.batches_count)}`,
      ],
      icon: Layers,
      iconClass: 'bg-violet-50 text-violet-600',
      valueClass: 'text-slate-900',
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
