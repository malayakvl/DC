import { Menu, MenuButton, MenuItem, MenuItems } from '@headlessui/react';
import { useSelector } from 'react-redux';
import { appLangSelector } from '@/Redux/Layout/selectors';
import Lang from 'lang.js';
import lngHeader from '../../../Lang/Header/translation';
import { Link, usePage } from '@inertiajs/react';
import React from 'react';
import { Users, Truck, Boxes, BarChart3, Stethoscope } from 'lucide-react';

interface AuthProps {
  auth: {
    can: Record<string, boolean>;
  };
  [key: string]: any;
}

const reports = [
  {
    href: '/report-balance',
    permission: 'customer-all',
    title: 'menu.balance',
    description: 'menu.tipStore.balance',
    icon: Users,
    enabled: false,
  },
  {
    href: '/report-invoices',
    permission: 'producer-all',
    title: 'menu.invoices.balance',
    description: 'menu.tipStore.invoice_balance',
    icon: Truck,
    enabled: false,
  },
  {
    href: '/reports/store/balances',
    permission: 'store-create',
    title: 'menu.material.report',
    description: 'menu.tipStore.material_report',
    icon: Boxes,
    enabled: true,
  },
  {
    href: '/finances-report',
    permission: 'store-create',
    title: 'menu.finanses.report',
    description: 'menu.tipStore.finanses_report',
    icon: BarChart3,
    enabled: false,
  },
  {
    href: '/report/salary-report',
    permission: 'scheduler-create',
    title: 'menu.salary.report',
    description: 'menu.tipSalary.finanses_report',
    icon: Stethoscope,
    enabled: false,
  },
];

export default function NavReports() {
  const appLang = useSelector(appLangSelector);
  const lng = new Lang({ messages: lngHeader, locale: appLang });
  const {
    url,
    props: { auth },
  } = usePage<AuthProps>();
  const visibleReports = reports.filter(({ permission }) => auth.can?.[permission]);
  const path = url.split(/[?#]/)[0];
  const matches = (href: string) => path === href || path.startsWith(`${href}/`);
  const isActive = visibleReports.some(({ enabled, href }) => enabled && matches(href));

  if (!visibleReports.length) return null;

  return (
    <Menu as="div" className="relative inline-block text-left">
      <MenuButton
        className={`header-menu ${isActive ? 'text-teal-700 bg-teal-50/90 ring-1 ring-teal-500/20' : 'text-black hover:text-slate-900 hover:bg-slate-100/70'}`}
      >
        <span>{lng.get('menu.reports')}</span>
      </MenuButton>
      <MenuItems
        transition
        className="top-submenu absolute left-0 mt-2 w-[380px] max-w-[calc(100vw-2rem)] rounded-2xl ring-1 ring-black/5 divide-y divide-slate-100 z-50 focus:outline-none origin-top-left transition-all duration-200 data-[closed]:scale-95 data-[closed]:opacity-0"
      >
        <div className="p-2 space-y-1">
          <div className="px-3 py-1.5 text-[10px] font-bold tracking-wider uppercase text-slate-400">
            {lng.get('menu.tipStore.reports')}
          </div>
          {visibleReports.map(({ href, title, description, icon: Icon, enabled }) => {
            const active = enabled && matches(href);
            const content = (
              <>
                <div
                  className={`mt-0.5 w-9 h-9 rounded-lg flex items-center justify-center shrink-0 transition-all shadow-xs ${active ? 'bg-gradient-to-br from-teal-800 to-teal-950 text-white' : 'bg-slate-100 text-black'} ${enabled ? 'group-hover:scale-105 group-hover:bg-gradient-to-br group-hover:from-teal-800 group-hover:to-teal-950 group-hover:text-white' : ''}`}
                >
                  <Icon className="w-5 h-5" />
                </div>
                <div className="flex-1 min-w-0">
                  <p className="text-sm font-semibold text-slate-800">{lng.get(title)}</p>
                  <p className="text-xs text-slate-500 mt-0.5">{lng.get(description)}</p>
                </div>
                {!enabled && (
                  <span className="shrink-0 text-[10px] text-slate-500">
                    {lng.get('menu.reports.coming_soon')}
                  </span>
                )}
              </>
            );
            return (
              <MenuItem key={href} disabled={!enabled}>
                {enabled ? (
                  <Link
                    href={href}
                    aria-current={active ? 'page' : undefined}
                    className="group flex items-start gap-3 p-2.5 rounded-xl hover:bg-teal-50/70 data-[focus]:bg-teal-50/70 transition-colors"
                  >
                    {content}
                  </Link>
                ) : (
                  <div
                    aria-disabled="true"
                    className="flex items-start gap-3 p-2.5 rounded-xl opacity-60 cursor-not-allowed"
                  >
                    {content}
                  </div>
                )}
              </MenuItem>
            );
          })}
        </div>
      </MenuItems>
    </Menu>
  );
}
