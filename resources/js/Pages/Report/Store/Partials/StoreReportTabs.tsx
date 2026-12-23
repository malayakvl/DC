import { Link } from '@inertiajs/react';
import { Boxes, Layers, ArrowLeftRight, Wrench, TrendingDown, TriangleAlert } from 'lucide-react';
import { appLangSelector } from '@/Redux/Layout/selectors';
import Lang from 'lang.js';
import { useSelector } from 'react-redux';
import lngReport from '@/Lang/Report/translation';

export type StoreReportTab =
  'balances' | 'batches' | 'turnover' | 'resources' | 'losses' | 'alerts';

interface Props {
  activeTab: StoreReportTab;
}

export default function StoreReportTabs({ activeTab }: Props) {
  const appLang = useSelector(appLangSelector);
  const msg = new Lang({
    messages: lngReport,
    locale: appLang,
  });

  const tabs = [
    {
      key: 'balances',
      label: msg.get('report.tab_balances'),
      icon: Boxes,
      href: '/reports/store/balances',
      enabled: true,
    },
    {
      key: 'batches',
      label: msg.get('report.tab_batches'),
      icon: Layers,
      href: '/reports/store/batches',
      enabled: true,
    },
    {
      key: 'turnover',
      label: msg.get('report.tab_turnover'),
      icon: ArrowLeftRight,
      href: '/reports/store/turnover',
      enabled: true,
    },
    {
      key: 'resources',
      label: msg.get('report.tab_resources'),
      icon: Wrench,
      href: '/reports/store/instrument-resource',
      enabled: true,
    },
    {
      key: 'losses',
      label: msg.get('report.tab_losses'),
      icon: TrendingDown,
      href: '/reports/store/losses',
      enabled: true,
    },
    {
      key: 'alerts',
      label: msg.get('report.tab_alerts'),
      icon: TriangleAlert,
      href: '/reports/store/critical-stock',
      enabled: true,
    },
  ] as const;

  return (
    <nav
      aria-label={msg.get('report.title.balanse.report')}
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
