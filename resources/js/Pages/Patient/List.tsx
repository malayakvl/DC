import AuthenticatedLayout from '../../Layouts/AuthenticatedLayout';
import { Head, Link } from '@inertiajs/react';
import React from 'react';
import { useSelector } from 'react-redux';
import { appLangSelector } from '@/Redux/Layout/selectors';
import Lang from 'lang.js';
import lngPatient from '../../Lang/Patient/translation';
import Filters from './Partials/Filters';
import Pagination from './Partials/Pagination';
import ListHeader from '../../Components/Common/ListHeader';
import { CheckCircle, Edit3Icon } from 'lucide-react';
import RowActionMenu, { RowActionItem } from './Partials/RowActionMenu';
import {
  CalendarCheck,
  ClipboardList,
  CreditCard,
  FileText,
  Stethoscope,
  ListSortAscendingIcon,
  LucideDock,
} from 'lucide-react';
import { format } from 'date-fns';

export default function List({
  listData,
  currency,
  customerData,
}: {
  listData: any;
  currency: any;
  customerData: any;
}) {
  const appLang = useSelector(appLangSelector);
  const msg = new Lang({
    messages: lngPatient,
    locale: appLang,
  });

  // const handleDeletePatient = (item: any) => {
  //   // Підключіть тут вашу логіку підтвердження та видалення пацієнта
  //   console.log('Delete patient:', item.id);
  // };

  const getRowActions = (item: any): RowActionItem[] => [
    {
      key: 'actn_medic',
      label: msg.get('patient.actn_medic'),
      href: `/patient/view/${item.id}?type=medic_data`,
      icon: <Stethoscope className="w-4 h-4" />,
    },
    {
      key: 'docs',
      label: msg.get('patient.actn_docs'),
      href: `/patient/view/${item.id}?type=documents`,
      icon: <FileText className="w-4 h-4" />,
    },
    {
      key: 'plans',
      label: msg.get('patient.actn_plans'),
      href: `/patient/view/${item.id}?type=plans`,
      icon: <ListSortAscendingIcon className="w-4 h-4" />,
    },
    {
      key: 'stages',
      label: msg.get('patient.actn_stages'),
      href: `/patient/view/${item.id}?type=stages`,
      icon: <ClipboardList className="w-4 h-4" />,
    },
    {
      key: 'visit',
      label: msg.get('patient.actn_visit'),
      href: `/patient/view/${item.id}?type=visits`,
      icon: <CalendarCheck className="w-4 h-4" />,
    },
    {
      key: 'finances',
      label: msg.get('patient.actn_finances'),
      href: `/patient/view/${item.id}?type=finances`,
      icon: <CreditCard className="w-4 h-4" />,
    },
  ];

  return (
    <AuthenticatedLayout header={<Head />}>
      <Head title={msg.get('patient.title.list')} />
      <div className="py-0">
        <div>
          <div className="p-4 sm:p-4 mb-8 content-data bg-content">
            <ListHeader
              title={msg.get('patient.title.list')}
              count={listData.total || 0}
              totalLabel={msg.get('patient.title.total')}
              description={msg.get('patient.title.description')}
              createHref="patient/create"
              createLabel={msg.get('patient.title.create')}
              isCreateDisabled={false}
              onCreateClick={null}
            />

            <Filters listData={listData} customerData={customerData} />

            {/*<Pagination listData={listData} />*/}

            <div className="table-responsive">
              <table className="w-full text-left border-collapse">
                <thead>
                  <tr className="bg-slate-50 border-b border-slate-200 text-slate-500 text-[11px] font-bold uppercase tracking-wider">
                    <th className="py-3 px-4">{msg.get('patient.patient')}</th>
                    <th className="py-3 px-4">{msg.get('patient.contacts')}</th>
                    <th className="py-3 px-4">{msg.get('patient.finance.balance')}</th>
                    <th className="py-3 px-4">{msg.get('patient.visit.lastNext')}</th>
                    <th className="py-3 px-4">{msg.get('patient.doctor')}</th>
                    <th className="py-3 px-4 text-center min-w-[200px]">
                      {msg.get('patient.action')}
                    </th>
                  </tr>
                </thead>
                <tbody className="divide-y divide-slate-100 text-slate-800 text-sm">
                  {listData.data?.map((item: any) => {
                    const debt = item.sum_acts - item.sum_payments;
                    const hasDebt = debt > 0;

                    return (
                      <tr key={item.id} className={`tbl-row ${hasDebt ? 'bg-rose-300/20' : ''}`}>
                        {/* Пацієнт */}
                        <td className="py-3.5 px-4 align-middle">
                          <div className="flex items-center gap-3">
                            {item.avatar ? (
                              <img
                                className="w-10 h-10 rounded-xl object-cover flex-shrink-0"
                                src={`/uploads/patients/${item.avatar}`}
                                alt=""
                              />
                            ) : (
                              <div className="tbl-ini">
                                {item.patient_name
                                  ?.split(' ')
                                  .slice(0, 2)
                                  .map((n: any) => n[0])
                                  .join('')}
                              </div>
                            )}
                            <div className="min-w-0 flex-1">
                              <div className="flex items-center flex-wrap gap-2">
                                <Link
                                  href={`/patient/view/${item.id}`}
                                  className="text-sm font-bold text-slate-900 hover:text-teal-600 transition truncate h-[24px]"
                                >
                                  {item.patient_name}
                                </Link>
                                <span className="px-1.5 py-0.5 rounded text-[11px] font-semibold bg-slate-100 text-slate-600 border border-slate-200">
                                  #D-{item.id}
                                </span>
                                {item.discount > 0 && (
                                  <span className="px-1.5 py-0.5 rounded text-[10px] font-bold bg-amber-50 text-amber-700 border border-amber-200">
                                    -{item.discount}%
                                  </span>
                                )}
                              </div>

                              <div className="flex items-center gap-3 text-slate-505 text-xs mt-0.5">
                                {item.medical_card_no && (
                                  <>
                                    <LucideDock
                                      className={'w-4 h-4'}
                                      style={{ color: 'rgb(100, 116, 139)' }}
                                    />
                                    <span className="text-slate-500">
                                      {msg.get('patient.card')}: {item.medical_card_no}
                                    </span>
                                  </>
                                )}
                              </div>
                            </div>
                          </div>
                        </td>

                        {/* Контакти */}
                        <td className="py-3.5 px-4 align-middle">
                          <div className="space-y-1">
                            <a
                              href={`tel:${item.primary_phone}`}
                              className="text-sm font-medium text-[#263042] tabular-nums"
                            >
                              {item.primary_phone}
                            </a>
                            {/*<div className="flex items-center gap-1 text-slate-400 text-[11px]">*/}
                            {/*  <span className="px-1.5 py-0.5 rounded bg-slate-100 text-slate-600 font-medium">*/}
                            {/*    Viber*/}
                            {/*  </span>*/}
                            {/*</div>*/}
                          </div>
                        </td>

                        {/* Фінанси (Баланс) */}
                        <td className="py-3.5 px-4 align-middle">
                          <div className="space-y-1">
                            <div className="flex items-center gap-1.5">
                              {hasDebt ? (
                                <span className="inline-flex items-center gap-1 px-2 py-0.5 rounded-full bg-rose-100 text-rose-700 border border-rose-200 text-[11px] font-bold">
                                  ⚠️ {msg.get('patient.dept.at')}: {debt} {currency}
                                </span>
                              ) : (
                                <span className="inline-flex items-center gap-1 px-2 py-0.5 rounded-full bg-emerald-50 text-emerald-700 border border-emerald-200 text-[11px] font-bold">
                                  <CheckCircle className="w-[11px] h-[11px]" />
                                  {msg.get('patient.payed.all')}
                                </span>
                              )}
                            </div>
                            <div className="text-slate-500 text-[11px] flex items-center gap-2 no-wrap">
                              <span>
                                {msg.get('patient.worked.at')}:{' '}
                                <strong className="text-slate-800">
                                  {item.sum_acts} {currency}
                                </strong>
                              </span>
                              <span>•</span>
                              <span>
                                {msg.get('patient.payed.at')}:{' '}
                                <strong className="text-emerald-700 font-semibold">
                                  {item.sum_payments} {currency}
                                </strong>
                              </span>
                            </div>
                          </div>
                        </td>

                        {/* Останній / Наступний візит */}
                        <td className="py-3.5 px-4 align-middle">
                          <div className="space-y-0.5">
                            <div className="flex items-center gap-1.5 text-xs font-semibold text-slate-800 tabular-nums">
                              <CalendarCheck className="w-[14px] h-[14px]" />
                              {item.visits_count || 'Немає даних'}{' '}
                              {item.visits_count > 1
                                ? msg.get('patient.visits_plural')
                                : msg.get('patient.visits_singl')}
                            </div>
                            <div className="visit-count">
                              {msg.get('patient.last_visit')}:{' '}
                              {format(new Date(item.last_visit), 'dd.MM.yyyy') || ' --  '}
                            </div>
                          </div>
                        </td>

                        {/* Лікуючий лікар */}
                        <td className="py-3.5 px-4 align-middle">
                          <div className="font-medium text-slate-800">{item.doctor_name || ''}</div>
                          <div className="text-slate-400 text-[11px]">
                            {item.doctor_specialty || ''}
                          </div>
                        </td>

                        {/* Дії */}
                        <td className="py-3.5 px-4 align-middle text-right">
                          <div className="flex items-center justify-end gap-1.5">
                            <Link
                              href={`/patient/edit/${item.id}`}
                              onClick={() => {
                                sessionStorage.setItem('patient_return_url', window.location.href);
                              }}
                              className="actn-btns"
                              title={msg.get('patient.list.edit')}
                            >
                              <Edit3Icon className="w-[14px] h-[14px]" />
                            </Link>
                            <RowActionMenu items={getRowActions(item)} />
                          </div>
                        </td>
                      </tr>
                    );
                  })}
                </tbody>
              </table>
            </div>

            <Pagination listData={listData} sticky="bottom" />
          </div>
        </div>
      </div>
    </AuthenticatedLayout>
  );
}
