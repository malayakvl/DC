import { useEffect, useState } from 'react';
import { useSelector } from 'react-redux';
import { appLangSelector } from '@/Redux/Layout/selectors';
import Lang from 'lang.js';
import lngReport from '@/Lang/Report/translation';

import {
  ArrowDownLeft,
  ArrowUpRight,
  LoaderCircle,
  AlertCircle,
  RotateCcw,
  ExternalLink,
  PackageOpen,
  Wrench,
} from 'lucide-react';

import ReportPagination from './ReportPagination';

import type {
  TurnoverRow,
  ReportPeriod,
  TurnoverMovementRow,
  TurnoverDetailsReport,
} from '../Types';

interface Props {
  storeId: number;
  material: TurnoverRow;
  period: ReportPeriod;
  currency?: string;
}

const DETAILS_URL = '/reports/store/turnover/details';

const documentTypes = new Map<string, { label: string; routeName?: string }>([
  ['income', { label: 'turnover_document_income', routeName: 'invoice.incoming.view' }],
  ['outgoing_invoice', { label: 'turnover_document_outgoing_invoice', routeName: 'invoice.view' }],
  ['inventory', { label: 'turnover_document_inventory', routeName: 'inventory.view' }],
  ['stock_transfer', { label: 'turnover_document_stock_transfer', routeName: 'stock-transfer.view' }],
  ['act', { label: 'turnover_document_act' }],
]);

const thClass = `
  px-3 py-2.5 text-xs font-semibold
  text-slate-500 whitespace-nowrap
`;

const tdClass = `
  px-3 py-3 text-xs text-slate-700
  tabular-nums align-top
`;

const formatQty = (value: number) =>
  new Intl.NumberFormat('uk-UA', {
    maximumFractionDigits: 6,
  }).format(value);

const formatMoney = (value: number, currency: string) =>
  new Intl.NumberFormat('uk-UA', {
    style: 'currency',
    currency,
    minimumFractionDigits: 2,
    maximumFractionDigits: 2,
  }).format(value);

// PostgreSQL timestamp without time zone.
// Не конвертуємо час через new Date().
const formatMovementDate = (value: string) => {
  const [date, time = ''] = value.split(/[T ]/);

  return {
    date: date.split('-').reverse().join('.'),
    time: time.slice(0, 8),
  };
};

const balanceClass = (value: number) =>
  value < 0 ? 'text-rose-600' : value === 0 ? 'text-slate-400' : 'text-slate-900';

// --------------------------------------------------
// Document
// --------------------------------------------------

function DocumentCell({ row, msg }: { row: TurnoverMovementRow; msg: Lang }) {
  const document = row.document_type ? documentTypes.get(row.document_type) : undefined;
  const label = document
    ? msg.get(`report.${document.label}`)
    : row.document_type || msg.get('report.turnover_document_default');

  const title = row.document_id !== null ? `${label} #${row.document_id}` : label;
  const routeName = document?.routeName;

  if (routeName && row.document_id !== null && route().has(routeName)) {
    return (
      <a
        href={route(routeName, { id: row.document_id })}
        target="_blank"
        rel="noopener noreferrer"
        className="inline-flex items-center gap-1
                   font-medium text-teal-700
                   hover:text-teal-900 hover:underline"
      >
        {title}
        <ExternalLink className="w-3 h-3 shrink-0" />
      </a>
    );
  }

  return <span className="font-medium text-slate-700">{title}</span>;
}

// --------------------------------------------------
// Movement / running balance
// --------------------------------------------------

interface MovementValueProps {
  value: number;
  direction: 1 | -1;
  unit?: string | null;
  formatter?: (value: number) => string;
}

function MovementValue({ value, direction, unit, formatter = formatQty }: MovementValueProps) {
  if (value === 0) {
    return <span className="text-slate-300">—</span>;
  }

  const income = direction === 1;

  return (
    <span
      className={`font-medium whitespace-nowrap ${income ? 'text-emerald-700' : 'text-rose-600'}`}
    >
      {income ? '+' : '−'}
      {formatter(value)}

      {unit && <span className="ml-1 font-normal text-slate-400">{unit}</span>}
    </span>
  );
}

interface RunningValueProps {
  value: number;
  unit?: string | null;
  formatter?: (value: number) => string;
}

function RunningValue({ value, unit, formatter = formatQty }: RunningValueProps) {
  return (
    <span
      className={`font-medium whitespace-nowrap
                  ${balanceClass(value)}`}
    >
      {formatter(value)}

      {unit && <span className="ml-1 font-normal text-slate-400">{unit}</span>}
    </span>
  );
}

// --------------------------------------------------
// Main component
// --------------------------------------------------

export default function TurnoverDetails({ storeId, material, period, currency = 'UAH' }: Props) {
  const appLang = useSelector(appLangSelector);
  const msg = new Lang({ messages: lngReport, locale: appLang });

  const [report, setReport] = useState<TurnoverDetailsReport | null>(null);

  const [page, setPage] = useState(1);
  const [perPage, setPerPage] = useState(25);

  const [loading, setLoading] = useState(true);

  const [error, setError] = useState<string | null>(null);

  const [retryVersion, setRetryVersion] = useState(0);

  const materialId = material.material_id;
  const dateFrom = period.date_from;
  const dateTo = period.date_to;

  const unit = material.unit_short_name ?? material.unit_name;

  const factUnit = material.weight_unit_short_name ?? material.weight_unit_name;

  const money = (value: number) => formatMoney(value, currency);

  // --------------------------------------------------
  // Load details
  // --------------------------------------------------

  useEffect(() => {
    const controller = new AbortController();

    let active = true;

    const loadDetails = async () => {
      setLoading(true);
      setError(null);

      const params = new URLSearchParams({
        store_id: String(storeId),
        material_id: String(materialId),
        date_from: dateFrom,
        date_to: dateTo,
        page: String(page),
        per_page: String(perPage),
      });

      try {
        const response = await fetch(`${DETAILS_URL}?${params.toString()}`, {
          method: 'GET',
          credentials: 'same-origin',

          headers: {
            Accept: 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
          },

          signal: controller.signal,
          cache: 'no-store',
        });

        if (!response.ok) {
          switch (response.status) {
            case 401:
            case 419:
              throw new Error('Сесію завершено. Оновіть сторінку.');

            case 403:
              throw new Error('Недостатньо прав для перегляду руху матеріалу.');

            case 404:
              throw new Error('Дані не знайдено.');

            case 422:
              throw new Error('Некоректні параметри звіту.');

            default:
              throw new Error('Не вдалося завантажити рух матеріалу.');
          }
        }

        const contentType = response.headers.get('content-type');

        if (!contentType?.includes('application/json')) {
          throw new Error('Отримано некоректну відповідь сервера. Оновіть сторінку.');
        }

        const result: TurnoverDetailsReport = await response.json();

        // Захист від відповіді з іншим контекстом.
        if (
          result.store_id !== storeId ||
          result.material_id !== materialId ||
          result.period?.date_from !== dateFrom ||
          result.period?.date_to !== dateTo ||
          result.pagination?.current_page !== page ||
          result.pagination?.per_page !== perPage ||
          !Array.isArray(result.data) ||
          !result.summary
        ) {
          throw new Error('Отримано некоректні дані звіту.');
        }

        if (active && !controller.signal.aborted) {
          setReport(result);
        }
      } catch (exception: unknown) {
        if (!active || controller.signal.aborted) {
          return;
        }

        setReport(null);

        setError(exception instanceof Error ? exception.message : 'Помилка завантаження даних.');
      } finally {
        if (active && !controller.signal.aborted) {
          setLoading(false);
        }
      }
    };

    void loadDetails();

    return () => {
      active = false;
      controller.abort();
    };
  }, [storeId, materialId, dateFrom, dateTo, page, perPage, retryVersion]);

  // --------------------------------------------------
  // Pagination
  // --------------------------------------------------

  const handlePageChange = (nextPage: number) => {
    if (
      loading ||
      !report ||
      nextPage < 1 ||
      nextPage > report.pagination.last_page ||
      nextPage === page
    ) {
      return;
    }

    setLoading(true);
    setPage(nextPage);
  };

  const handlePerPageChange = (nextPerPage: number) => {
    if (loading || nextPerPage === perPage || nextPerPage < 1 || nextPerPage > 100) {
      return;
    }

    setLoading(true);
    setPage(1);
    setPerPage(nextPerPage);
  };

  const handleRetry = () => {
    if (loading) {
      return;
    }

    setLoading(true);
    setRetryVersion((version) => version + 1);
  };

  // --------------------------------------------------
  // Render
  // --------------------------------------------------

  return (
    <section
      className="bg-white rounded-xl
                 border border-slate-200 overflow-hidden"
      aria-busy={loading}
    >
      {/* Header */}
      <div
        className="px-4 py-3 border-b border-slate-100
                   flex flex-wrap items-center
                   justify-between gap-3"
      >
        <div>
          <div className="text-sm font-semibold text-slate-800">Рух матеріалу за період</div>

          <div className="mt-1 text-xs text-slate-500">
            {material.material_name}
            {' · '}
            {dateFrom.split('-').reverse().join('.')}
            {' — '}
            {dateTo.split('-').reverse().join('.')}
          </div>
        </div>

        {loading && (
          <LoaderCircle className="w-5 h-5 animate-spin text-teal-600" aria-label="Завантаження" />
        )}
      </div>

      {/* Initial loading */}
      {loading && !report && (
        <div
          className="flex items-center justify-center
                     gap-3 py-12 text-sm text-slate-500"
          role="status"
        >
          <LoaderCircle className="w-5 h-5 animate-spin text-teal-600" />
          Завантаження руху матеріалу…
        </div>
      )}

      {/* Error */}
      {!loading && error && (
        <div
          className="flex flex-col items-center
                     justify-center gap-3 py-10 px-4"
          role="alert"
        >
          <AlertCircle className="w-7 h-7 text-rose-500" />

          <div className="text-sm text-rose-600 text-center">{error}</div>

          <button
            type="button"
            onClick={handleRetry}
            className="inline-flex items-center gap-2
                       px-3 py-2 rounded-lg
                       bg-slate-100 text-sm text-slate-700
                       hover:bg-slate-200"
          >
            <RotateCcw className="w-4 h-4" />
            Повторити
          </button>
        </div>
      )}

      {report && !error && (
        <div className={`transition-opacity ${loading ? 'opacity-50' : 'opacity-100'}`}>
          {/* Details summary */}
          <div
            className="grid grid-cols-1 sm:grid-cols-3
                       gap-3 p-4 border-b border-slate-100"
          >
            <div className="rounded-lg bg-slate-50 p-3">
              <div className="text-xs text-slate-500">Операцій за період</div>

              <div className="mt-1 text-lg font-semibold text-slate-900">
                {formatQty(report.summary.movements_count)}
              </div>
            </div>

            <div className="rounded-lg bg-emerald-50 p-3">
              <div className="text-xs text-emerald-700">Надходження</div>

              <div className="mt-1 text-lg font-semibold text-emerald-700">
                {money(report.summary.income_cost)}
              </div>

              <div className="mt-1 text-xs text-emerald-600">
                Операцій: {formatQty(report.summary.income_movements_count)}
              </div>
            </div>

            <div className="rounded-lg bg-rose-50 p-3">
              <div className="text-xs text-rose-700">Вибуття</div>

              <div className="mt-1 text-lg font-semibold text-rose-700">
                {money(report.summary.outcome_cost)}
              </div>

              <div className="mt-1 text-xs text-rose-600">
                Операцій: {formatQty(report.summary.outcome_movements_count)}
              </div>
            </div>
          </div>

          {/* Movements table */}
          <div className="overflow-x-auto">
            <table className="w-full text-left border-collapse">
              <thead className="bg-slate-50 border-b border-slate-200">
                <tr>
                  <th scope="col" className={thClass}>
                    Дата та час
                  </th>

                  <th scope="col" className={`${thClass} min-w-[180px]`}>
                    Документ
                  </th>

                  <th scope="col" className={thClass}>
                    Партія
                  </th>

                  <th scope="col" className={`${thClass} text-right`}>
                    Кількість
                  </th>

                  <th scope="col" className={`${thClass} text-right`}>
                    Фактична к-сть
                  </th>

                  {material.is_instrument && (
                    <th scope="col" className={`${thClass} text-right`}>
                      Ресурс
                    </th>
                  )}

                  <th scope="col" className={`${thClass} text-right`}>
                    Собівартість руху
                  </th>

                  <th scope="col" className={`${thClass} text-right bg-teal-50/60`}>
                    Залишок після руху
                  </th>
                </tr>
              </thead>

              <tbody className="divide-y divide-slate-100">
                {report.data.map((row) => {
                  const movementDate = formatMovementDate(row.movement_date);

                  const income = row.direction === 1;

                  const DirectionIcon = income ? ArrowDownLeft : ArrowUpRight;

                  return (
                    <tr key={row.movement_id} className="hover:bg-slate-50/80 transition-colors">
                      {/* Date */}
                      <td className={`${tdClass} whitespace-nowrap`}>
                        <div className="font-medium text-slate-800">{movementDate.date}</div>

                        <div className="mt-1 text-slate-400">{movementDate.time}</div>
                      </td>

                      {/* Document */}
                      <td className={tdClass}>
                        <div className="flex items-start gap-2">
                          <div
                            className={`w-7 h-7 rounded-md
                              flex items-center
                              justify-center shrink-0 ${
                                income
                                  ? 'bg-emerald-50 text-emerald-600'
                                  : 'bg-rose-50 text-rose-600'
                              }`}
                          >
                            <DirectionIcon className="w-4 h-4" />
                          </div>

                          <div>
                            <DocumentCell row={row} msg={msg} />

                            <div className="mt-1 text-slate-400">
                              {income ? 'Надходження' : 'Вибуття'}
                            </div>
                          </div>
                        </div>
                      </td>

                      {/* Batch */}
                      <td className={tdClass}>
                        <span className="font-medium">#{row.batch_id}</span>
                      </td>

                      {/* Package quantity */}
                      <td className={`${tdClass} text-right`}>
                        <MovementValue value={row.qty} direction={row.direction} unit={unit} />
                      </td>

                      {/* Actual quantity */}
                      <td className={`${tdClass} text-right`}>
                        <MovementValue
                          value={row.fact_qty}
                          direction={row.direction}
                          unit={factUnit}
                        />
                      </td>

                      {/* Resource */}
                      {material.is_instrument && (
                        <td className={`${tdClass} text-right`}>
                          <MovementValue
                            value={row.uses_qty}
                            direction={row.direction}
                            unit="вик."
                          />
                        </td>
                      )}

                      {/* Movement cost */}
                      <td className={`${tdClass} text-right`}>
                        <MovementValue
                          value={row.cost_amount}
                          direction={row.direction}
                          formatter={money}
                        />
                      </td>

                      {/* Running balances */}
                      <td
                        className={`${tdClass} text-right
                                    bg-teal-50/30`}
                      >
                        <div className="space-y-1 whitespace-nowrap">
                          <div title="Фізична кількість">
                            <RunningValue value={row.running_qty} unit={unit} />
                          </div>

                          <div title="Фактична кількість">
                            <RunningValue value={row.running_fact_qty} unit={factUnit} />
                          </div>

                          {material.is_instrument && (
                            <div
                              className="flex items-center
                                         justify-end gap-1"
                              title="Залишок ресурсу"
                            >
                              <Wrench className="w-3 h-3 text-amber-500" />

                              <RunningValue value={row.running_uses} unit="вик." />
                            </div>
                          )}

                          <div className="pt-1 text-sm" title="Собівартість залишку">
                            <RunningValue value={row.running_cost} formatter={money} />
                          </div>
                        </div>
                      </td>
                    </tr>
                  );
                })}

                {report.data.length === 0 && (
                  <tr>
                    <td colSpan={material.is_instrument ? 8 : 7}>
                      <div
                        className="flex flex-col items-center
                                   justify-center py-10 px-4
                                   text-center"
                      >
                        <PackageOpen className="w-8 h-8 text-slate-300 mb-3" />

                        <div className="text-sm font-medium text-slate-600">
                          Рух матеріалу відсутній
                        </div>

                        <div className="mt-1 text-xs text-slate-400">
                          На цій сторінці немає операцій
                        </div>
                      </div>
                    </td>
                  </tr>
                )}
              </tbody>
            </table>
          </div>

          {/* Legend */}
          <div
            className="px-4 py-3 border-t border-slate-100
                       flex flex-wrap items-center
                       gap-x-4 gap-y-2 text-xs text-slate-400"
          >
            <span className="inline-flex items-center gap-1">
              <ArrowDownLeft className="w-3.5 h-3.5 text-emerald-600" />
              Надходження
            </span>

            <span className="inline-flex items-center gap-1">
              <ArrowUpRight className="w-3.5 h-3.5 text-rose-600" />
              Вибуття
            </span>

            <span>Залишок враховує всі попередні операції</span>
          </div>

          {/* Independent pagination */}
          <div className="border-t border-slate-100 p-3">
            <ReportPagination
              pagination={report.pagination}
              onPageChange={handlePageChange}
              onPerPageChange={handlePerPageChange}
              loading={loading}
            />
          </div>
        </div>
      )}
    </section>
  );
}
