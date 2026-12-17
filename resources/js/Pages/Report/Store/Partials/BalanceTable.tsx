import { PackageOpen, Wrench, Box } from 'lucide-react';
import type { BalanceRow } from '../Types';
import { appLangSelector } from '@/Redux/Layout/selectors';
import Lang from 'lang.js';
import { useSelector } from 'react-redux';
import lngReport from '@/Lang/Report/translation';

interface Props {
  rows: BalanceRow[];
  currency?: string;
}

const formatQty = (value: number) =>
  new Intl.NumberFormat('uk-UA', {
    maximumFractionDigits: 6,
  }).format(value);

const thClass = `
  px-4 py-3 text-xs font-semibold
  text-slate-500 whitespace-nowrap
`;

const tdClass = `
  px-4 py-3.5 text-sm text-slate-700
  tabular-nums
`;

export default function BalanceTable({ rows, currency = 'UAH' }: Props) {
  const appLang = useSelector(appLangSelector);
  const msg = new Lang({
    messages: lngReport,
    locale: appLang,
  });

  const formatMoney = (value: number) =>
    new Intl.NumberFormat('uk-UA', {
      style: 'currency',
      currency,
      minimumFractionDigits: 2,
      maximumFractionDigits: 2,
    }).format(value);

  return (
    <div
      className="bg-white rounded-2xl
                    border border-slate-200 overflow-hidden"
    >
      <div className="overflow-x-auto">
        <table className="w-full text-left border-collapse">
          <thead className="bg-slate-50 border-b border-slate-200">
            <tr>
              <th className={`${thClass} min-w-[280px]`}>{msg.get('report.tbl_head_material')}</th>

              <th className={`${thClass} min-w-[180px]`}>{msg.get('report.tbl_head_category')}</th>

              <th className={`${thClass} text-right`}>{msg.get('report.tbl_head_qty')}</th>

              <th className={`${thClass} text-right`}>{msg.get('report.tbl_head_fact_qty')}</th>

              <th className={`${thClass} text-right`}>
                {msg.get('report.tbl_head_left_resources')}
              </th>

              <th className={`${thClass} text-center`}>{msg.get('report.tbl_head_batches')}</th>

              <th className={`${thClass} text-right`}>{msg.get('report.tbl_head_price')}</th>
            </tr>
          </thead>

          <tbody className="divide-y divide-slate-100">
            {rows.map((row) => {
              const Icon = row.is_instrument ? Wrench : Box;

              return (
                <tr
                  key={`${row.store_id}-${row.material_id}`}
                  className="hover:bg-slate-50/80 transition-colors"
                >
                  <td className={tdClass}>
                    <div className="flex items-center gap-3">
                      <div
                        className={`flex items-center justify-center
                                    w-9 h-9 rounded-lg shrink-0
                          ${
                            row.is_instrument
                              ? 'bg-amber-50 text-amber-600'
                              : 'bg-teal-50 text-teal-600'
                          }`}
                      >
                        <Icon className="w-4 h-4" />
                      </div>

                      <div className="min-w-0">
                        <div className="font-medium text-slate-900">{row.material_name}</div>

                        <div className="text-xs text-slate-400 mt-1">
                          {row.is_instrument
                            ? msg.get('report.type_instrument')
                            : msg.get('report.type_material')}
                        </div>
                      </div>
                    </div>
                  </td>

                  <td className={`${tdClass} text-slate-500`}>
                    {row.category_name ?? msg.get('report.no_category')}
                  </td>

                  <td className={`${tdClass} text-right whitespace-nowrap`}>
                    <span className="font-medium">{formatQty(row.qty)}</span>

                    <span className="ml-1 text-xs text-slate-400">{row.unit_name}</span>
                  </td>

                  <td className={`${tdClass} text-right whitespace-nowrap`}>
                    <span className="font-medium">{formatQty(row.fact_qty)}</span>

                    <span className="ml-1 text-xs text-slate-400">{row.weight_unit_name}</span>
                  </td>

                  <td className={`${tdClass} text-right`}>
                    {row.is_instrument ? (
                      <span
                        className={`font-medium ${
                          row.uses_left <= 0 ? 'text-rose-600' : 'text-slate-700'
                        }`}
                      >
                        {formatQty(row.uses_left)}
                      </span>
                    ) : (
                      <span className="text-slate-300">—</span>
                    )}
                  </td>

                  <td className={`${tdClass} text-center`}>
                    <span
                      className="inline-flex items-center
                                     justify-center min-w-7 px-2 py-1
                                     rounded-md bg-slate-100
                                     text-xs font-medium text-slate-600"
                    >
                      {row.batches_count}
                    </span>
                  </td>

                  <td
                    className={`${tdClass} text-right
                                  whitespace-nowrap font-semibold
                                  text-slate-900`}
                  >
                    {formatMoney(row.cost_left)}
                  </td>
                </tr>
              );
            })}

            {rows.length === 0 && (
              <tr>
                <td colSpan={7}>
                  <div
                    className="flex flex-col items-center
                                  justify-center py-16 px-4
                                  text-center"
                  >
                    <div
                      className="w-14 h-14 rounded-2xl
                                    bg-slate-100 text-slate-400
                                    flex items-center justify-center mb-4"
                    >
                      <PackageOpen className="w-7 h-7" />
                    </div>

                    <div className="font-medium text-slate-700">
                      {msg.get('report.material_not_found')}
                    </div>

                    <div className="text-sm text-slate-400 mt-1">
                      {msg.get('report.change_parameters')}
                    </div>
                  </div>
                </td>
              </tr>
            )}
          </tbody>
        </table>
      </div>
    </div>
  );
}
