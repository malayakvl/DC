import { Wallet, Boxes, Layers, Wrench } from 'lucide-react';
import { appLangSelector } from '@/Redux/Layout/selectors';
import Lang from 'lang.js';
import { useSelector } from 'react-redux';
import lngReport from '@/Lang/Report/translation';
import type { BalanceSummary as Summary } from '../Types';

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

export default function BalanceSummary({ summary, currency = 'UAH', asOf = null }: Props) {
  const appLang = useSelector(appLangSelector);
  const msg = new Lang({
    messages: lngReport,
    locale: appLang,
  });

  const cards = [
    {
      key: 'cost',
      label: msg.get('report.tab_cost'),
      value: formatMoney(summary.cost_total, currency),
      description: asOf
        ? `Собівартість на ${asOf.split('-').reverse().join('.')}`
        : msg.get('report.tab_cost_description'),
      icon: Wallet,
      iconClass: 'bg-teal-50 text-teal-600',
    },
    {
      key: 'materials',
      label: msg.get('report.tab_materials'),
      value: formatNumber(summary.materials_count),
      description: msg.get('report.tab_materials_description'),
      icon: Boxes,
      iconClass: 'bg-blue-50 text-blue-600',
    },
    {
      key: 'batches',
      label: msg.get('report.tab_batch'),
      value: formatNumber(summary.batches_count),
      description: msg.get('report.tab_batch_description'),
      icon: Layers,
      iconClass: 'bg-violet-50 text-violet-600',
    },
    {
      key: 'instruments',
      label: msg.get('report.tab_instruments'),
      value: formatNumber(summary.instruments_count),
      description: msg.get('report.tab_description'),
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
