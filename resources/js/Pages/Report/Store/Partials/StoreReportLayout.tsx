import AuthenticatedLayout from '../../../../Layouts/AuthenticatedLayout';
import { Head } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { Warehouse } from 'lucide-react';
import { appLangSelector } from '@/Redux/Layout/selectors';
import Lang from 'lang.js';
import { useSelector } from 'react-redux';
import lngReport from '@/Lang/Report/translation';

import StoreReportTabs from './StoreReportTabs';
import type { StoreReportTab } from './StoreReportTabs';

interface Props {
  title: string;
  description?: string;
  activeTab: StoreReportTab;
  actions?: ReactNode;
  children: ReactNode;
}

export default function StoreReportLayout({
  title,
  description,
  activeTab,
  actions,
  children,
}: Props) {
  const appLang = useSelector(appLangSelector);
  const msg = new Lang({
    messages: lngReport,
    locale: appLang,
  });

  return (
    <AuthenticatedLayout header={<Head />}>
      <Head title={`${title} — ${msg.get('report.title.balanse.report')}`} />

      <div className="p-4 sm:p-6 mb-8 content-data bg-content">
        <header className="mb-5">
          <div className="flex flex-wrap items-center justify-between gap-4">
            <div className="flex items-center gap-3">
              <div
                className="flex items-center justify-center
                              w-11 h-11 rounded-xl
                              bg-teal-50 text-teal-700"
              >
                <Warehouse className="w-5 h-5" />
              </div>

              <div>
                <h1 className="text-xl font-bold text-slate-900">
                  {msg.get('report.wherehouse_title')}
                </h1>

                <p className="text-sm text-slate-500 mt-0.5">
                  {msg.get('report.wherehouse_subtitle')}
                </p>
              </div>
            </div>

            {actions && <div className="flex items-center gap-2">{actions}</div>}
          </div>
        </header>

        <StoreReportTabs activeTab={activeTab} />

        <section className="mt-6 space-y-5">
          <div>
            <h2 className="text-lg font-semibold text-slate-900">{title}</h2>

            {description && <p className="text-sm text-slate-500 mt-1">{description}</p>}
          </div>

          {children}
        </section>
      </div>
    </AuthenticatedLayout>
  );
}
