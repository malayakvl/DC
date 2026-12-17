import { Link } from '@inertiajs/react';
import { Boxes, Layers, ArrowLeftRight, Wrench, TrendingDown, TriangleAlert } from 'lucide-react';

export type StoreReportTab =
  'balances' | 'batches' | 'turnover' | 'resources' | 'losses' | 'alerts';

interface Props {
  activeTab: StoreReportTab;
}

const tabs = [
  {
    key: 'balances',
    label: 'Залишки',
    icon: Boxes,
    href: '/reports/store/balances',
    enabled: true,
  },
  {
    key: 'batches',
    label: 'Партії',
    icon: Layers,
    href: '/reports/store/batches',
    enabled: false,
  },
  {
    key: 'turnover',
    label: 'Оборотна відомість',
    icon: ArrowLeftRight,
    href: '/reports/store/turnover',
    enabled: false,
  },
  {
    key: 'resources',
    label: 'Ресурс інструментів',
    icon: Wrench,
    href: '/reports/store/resources',
    enabled: false,
  },
  {
    key: 'losses',
    label: 'Втрати та списання',
    icon: TrendingDown,
    href: '/reports/store/losses',
    enabled: false,
  },
  {
    key: 'alerts',
    label: 'Критичні залишки',
    icon: TriangleAlert,
    href: '/reports/store/alerts',
    enabled: false,
  },
] as const;

export default function StoreReportTabs({ activeTab }: Props) {
  return (
    <nav
      aria-label="Складська аналітика"
      className="flex items-center gap-1 overflow-x-auto
                 border-b border-slate-200"
    >
      {tabs.map((tab) => {
        const Icon = tab.icon;
        const isActive = activeTab === tab.key;

        const className = `
          inline-flex items-center gap-2
          px-4 py-3 text-sm font-medium
          whitespace-nowrap border-b-2
          transition-colors
          ${isActive ? 'border-teal-600 text-teal-700' : 'border-transparent text-slate-500'}
          ${tab.enabled ? 'hover:text-teal-700' : 'opacity-40 cursor-not-allowed'}
        `;

        const content = (
          <>
            <Icon className="w-4 h-4 shrink-0" />
            <span>{tab.label}</span>
          </>
        );

        return tab.enabled ? (
          <Link
            key={tab.key}
            href={tab.href}
            className={className}
            aria-current={isActive ? 'page' : undefined}
          >
            {content}
          </Link>
        ) : (
          <span key={tab.key} className={className} aria-disabled="true" title="Незабаром">
            {content}
          </span>
        );
      })}
    </nav>
  );
}
