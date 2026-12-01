import { Menu, MenuButton, MenuItem, MenuItems } from '@headlessui/react';
import { useSelector } from 'react-redux';
import { appLangSelector } from '@/Redux/Layout/selectors';
import Lang from 'lang.js';
import lngHeader from '../../../Lang/Header/translation';
import { Link, usePage } from '@inertiajs/react';
import React from 'react';
import { FileSpreadsheet, Truck, Boxes, BarChart3, AlarmClockOffIcon } from 'lucide-react';

interface AuthProps {
  auth: {
    user?: {
      roles?: Array<{ name: string }>;
    };
    can: Record<string, boolean>;
  };
  [key: string]: any;
}
export default function NavReports() {
  const appLang = useSelector(appLangSelector);
  const lng = new Lang({
    messages: lngHeader,
    locale: appLang,
  });
  const { url } = usePage();
  const { auth } = usePage<AuthProps>().props;
  const permissions = auth.can;

  const activeRoutes = ['/store-report', '/report-balance', '/report-invoices', '/finances-report'];
  const isActive = activeRoutes.some((route) => url.startsWith(route));

  return (
    <>
      {(auth.user?.roles?.[0]?.name === 'Admin' || permissions['customer-all']) && (
        <Menu as="div" className="relative inline-block text-left">
          <MenuButton
            className={`header-menu ${
              isActive
                ? 'text-teal-700 bg-teal-50/90 ring-1 ring-teal-500/20'
                : 'text-black hover:text-slate-900 hover:bg-slate-100/70'
            }`}
          >
            <span>{lng.get('menu.reports')}</span>
          </MenuButton>
          <MenuItems
            transition
            className="top-submenu absolute left-0 mt-2 w-[380px] rounded-2xl ring-1 ring-black/5 divide-y divide-slate-100 z-50 focus:outline-none origin-top-left transition-all duration-200 data-[closed]:scale-95 data-[closed]:opacity-0"
          >
            <div>
              <div className="p-2 space-y-1">
                <div className="px-3 py-1.5 text-[10px] font-bold tracking-wider uppercase text-slate-400">
                  {lng.get('menu.tipStore.reports') || 'Аналітика та звіти'}
                </div>

                {permissions['customer-all'] && (
                  <MenuItem>
                    <Link
                      href={'/report-balance'}
                      className="group flex items-start gap-3 p-2.5 rounded-xl hover:bg-teal-50/70 transition-colors"
                    >
                      <div
                        className={`mt-0.5 w-9 h-9 rounded-lg flex items-center justify-center shrink-0 group-hover:scale-105 group-hover:bg-gradient-to-br from-teal-800 to-teal-950 group-hover:text-white transition-all shadow-xs ${
                          url.startsWith('/report-balance')
                            ? 'bg-gradient-to-br from-teal-800 to-teal-950 text-white'
                            : 'bg-slate-100 text-black'
                        }`}
                      >
                        <FileSpreadsheet className="w-5 h-5" />
                      </div>
                      <div className="flex-1 min-w-0">
                        <div className="flex items-center justify-between">
                          <p className="text-sm font-bold text-slate-900 group-hover:text-teal-900">
                            {lng.get('menu.balance')}
                          </p>
                        </div>
                        <p className="text-xs text-slate-500 line-clamp-1 mt-0.5">
                          {lng.get('menu.tipStore.balance')}
                        </p>
                      </div>
                    </Link>
                  </MenuItem>
                )}

                {permissions['producer-all'] && (
                  <MenuItem>
                    <Link
                      href={'/report-invoices'}
                      className="group flex items-start gap-3 p-2.5 rounded-xl hover:bg-teal-50/70 transition-colors"
                    >
                      <div
                        className={`mt-0.5 w-9 h-9 rounded-lg flex items-center justify-center shrink-0 group-hover:scale-105 group-hover:bg-gradient-to-br from-teal-800 to-teal-950 group-hover:text-white transition-all shadow-xs ${
                          url.startsWith('/report-invoices')
                            ? 'bg-gradient-to-br from-teal-800 to-teal-950 text-white'
                            : 'bg-slate-100 text-black'
                        }`}
                      >
                        <Truck className="w-5 h-5" />
                      </div>
                      <div className="flex-1 min-w-0">
                        <div className="flex items-center justify-between">
                          <p className="text-sm font-semibold text-slate-800 group-hover:text-teal-900">
                            {lng.get('menu.invoices.balance')}
                          </p>
                        </div>
                        <p className="text-xs text-slate-500 line-clamp-1 mt-0.5">
                          {lng.get('menu.tipStore.invoice_balance')}
                        </p>
                      </div>
                    </Link>
                  </MenuItem>
                )}

                {permissions['store-create'] && (
                  <MenuItem>
                    <Link
                      href={'/store-report'}
                      className="group flex items-start gap-3 p-2.5 rounded-xl hover:bg-teal-50/70 transition-colors"
                    >
                      <div
                        className={`mt-0.5 w-9 h-9 rounded-lg flex items-center justify-center shrink-0 group-hover:scale-105 group-hover:bg-gradient-to-br from-teal-800 to-teal-950 group-hover:text-white transition-all shadow-xs ${
                          url.startsWith('/store-report')
                            ? 'bg-gradient-to-br from-teal-800 to-teal-950 text-white'
                            : 'bg-slate-100 text-black'
                        }`}
                      >
                        <Boxes className="w-5 h-5" />
                      </div>
                      <div className="flex-1 min-w-0">
                        <div className="flex items-center justify-between">
                          <p className="text-sm font-semibold text-slate-800 group-hover:text-teal-900">
                            {lng.get('menu.material.report')}
                          </p>
                        </div>
                        <p className="text-xs text-slate-500 line-clamp-1 mt-0.5">
                          {lng.get('menu.tipStore.material_report')}
                        </p>
                      </div>
                    </Link>
                  </MenuItem>
                )}

                {permissions['store-create'] && (
                  <MenuItem>
                    <Link
                      href={'/finanses-report'}
                      className="group flex items-start gap-3 p-2.5 rounded-xl hover:bg-teal-50/70 transition-colors"
                    >
                      <div
                        className={`mt-0.5 w-9 h-9 rounded-lg flex items-center justify-center shrink-0 group-hover:scale-105 group-hover:bg-gradient-to-br from-teal-800 to-teal-950 group-hover:text-white transition-all shadow-xs ${
                          url.startsWith('/finanses-report')
                            ? 'bg-gradient-to-br from-teal-800 to-teal-950 text-white'
                            : 'bg-slate-100 text-black'
                        }`}
                      >
                        <BarChart3 className="w-5 h-5" />
                      </div>
                      <div className="flex-1 min-w-0">
                        <div className="flex items-center justify-between">
                          <p className="text-sm font-semibold text-slate-800 group-hover:text-teal-900">
                            {lng.get('menu.finanses.report')}
                          </p>
                        </div>
                        <p className="text-xs text-slate-500 line-clamp-1 mt-0.5">
                          {lng.get('menu.tipStore.finanses_report')}
                        </p>
                      </div>
                    </Link>
                  </MenuItem>
                )}
                {permissions['scheduler-create'] && (
                  <MenuItem>
                    <Link
                      href={'/report/salary-report'}
                      className="group flex items-start gap-3 p-2.5 rounded-xl hover:bg-teal-50/70 transition-colors"
                    >
                      <div
                        className={`mt-0.5 w-9 h-9 rounded-lg flex items-center justify-center shrink-0 group-hover:scale-105 group-hover:bg-gradient-to-br from-teal-800 to-teal-950 group-hover:text-white transition-all shadow-xs ${
                          url.startsWith('report/salary-report')
                            ? 'bg-gradient-to-br from-teal-800 to-teal-950 text-white'
                            : 'bg-slate-100 text-black'
                        }`}
                      >
                        <AlarmClockOffIcon className="w-5 h-5" />
                      </div>
                      <div className="flex-1 min-w-0">
                        <div className="flex items-center justify-between">
                          <p className="text-sm font-semibold text-slate-800 group-hover:text-teal-900">
                            {lng.get('menu.salary.report')}
                          </p>
                        </div>
                        <p className="text-xs text-slate-500 line-clamp-1 mt-0.5">
                          {lng.get('menu.tipSalary.finanses_report')}
                        </p>
                      </div>
                    </Link>
                  </MenuItem>
                )}
              </div>
            </div>
          </MenuItems>
        </Menu>
      )}
    </>
  );
}
