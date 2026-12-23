import { useEffect, useState } from 'react';
import { AlertCircle, LoaderCircle, PackageOpen, RotateCcw, Wrench } from 'lucide-react';
import ReportPagination from './ReportPagination';
import type {
  InstrumentResourceRow,
  InstrumentResourceDetailsReport,
  InstrumentResourceStatus,
} from '../Types';

interface Props {
  storeId: number;
  material: InstrumentResourceRow;
  asOf: string | null;
  reportDate: string;
  currency?: string;
}

const statuses: Record<InstrumentResourceStatus, { label: string; color: string }> = {
  new: { label: 'Нова', color: 'bg-emerald-50 text-emerald-700' },
  working: { label: 'Частковий ресурс', color: 'bg-teal-50 text-teal-700' },
  low_resource: { label: 'Низький ресурс', color: 'bg-amber-50 text-amber-700' },
  fully_depreciated: { label: 'Повністю амортизована', color: 'bg-blue-50 text-blue-700' },
  depleted: { label: 'Фізично списана', color: 'bg-slate-100 text-slate-600' },
  unknown: { label: 'Невизначений стан', color: 'bg-rose-50 text-rose-700' },
};
const qty = (value: number) =>
  new Intl.NumberFormat('uk-UA', { maximumFractionDigits: 6 }).format(value);
const dateLabel = (value: string) => value.split(/[T ]/)[0].split('-').reverse().join('.');
const th = 'px-3 py-2.5 text-xs font-semibold text-slate-500 whitespace-nowrap text-left';
const td = 'px-3 py-3 text-xs text-slate-700 tabular-nums align-top whitespace-nowrap';

export default function InstrumentResourceDetails({
  storeId,
  material,
  asOf,
  reportDate,
  currency = 'UAH',
}: Props) {
  const [report, setReport] = useState<InstrumentResourceDetailsReport | null>(null);
  const [page, setPage] = useState(1);
  const [perPage, setPerPage] = useState(25);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState<string | null>(null);
  const [retry, setRetry] = useState(0);
  const materialId = material.material_id;
  const money = (value: number) =>
    new Intl.NumberFormat('uk-UA', { style: 'currency', currency }).format(value);

  useEffect(() => {
    const controller = new AbortController();
    let active = true;
    setLoading(true);
    setError(null);
    const params = new URLSearchParams({
      store_id: String(storeId),
      material_id: String(materialId),
      page: String(page),
      per_page: String(perPage),
    });
    if (asOf !== null) params.set('as_of', asOf);
    async function load() {
      try {
        const response = await fetch(`/reports/store/instrument-resource/details?${params}`, {
          credentials: 'same-origin',
          cache: 'no-store',
          signal: controller.signal,
          headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
        });
        if (!response.ok) {
          const messages: Record<number, string> = {
            401: 'Сесія завершилася. Увійдіть повторно.',
            419: 'Сесія завершилася. Оновіть сторінку.',
            403: 'Недостатньо прав для перегляду партій.',
            404: 'Деталізацію не знайдено.',
            422: 'Некоректні параметри звіту.',
          };
          throw new Error(messages[response.status] ?? 'Не вдалося завантажити партії.');
        }
        const data: InstrumentResourceDetailsReport = await response.json();
        if (
          !data ||
          data.store_id !== storeId ||
          data.material_id !== materialId ||
          data.report_date !== reportDate ||
          !Array.isArray(data.data) ||
          !data.summary ||
          !data.pagination ||
          data.pagination.current_page !== page ||
          data.pagination.per_page !== perPage ||
          data.data.some((row) => row.store_id !== storeId || row.material_id !== materialId)
        ) {
          throw new Error(
            'Дані деталізації не відповідають параметрам звіту. Оновіть основний звіт.'
          );
        }
        if (active) setReport(data);
      } catch (e) {
        if (active && !controller.signal.aborted)
          setError(e instanceof Error ? e.message : 'Помилка завантаження.');
      } finally {
        if (active) setLoading(false);
      }
    }
    void load();
    return () => {
      active = false;
      controller.abort();
    };
  }, [storeId, materialId, asOf, reportDate, page, perPage, retry]);

  const pending =
    loading ||
    (!!report &&
      (report.pagination.current_page !== page || report.pagination.per_page !== perPage));

  return (
    <section className="space-y-3" aria-busy={loading}>
      <div className="flex flex-wrap items-center justify-between gap-2">
        <div className="flex items-center gap-2 font-medium text-sm text-slate-700">
          <Wrench className="w-4 h-4 text-teal-700" />
          Партії: {material.material_name}
        </div>
        <span className="text-xs text-slate-500">Станом на {dateLabel(reportDate)}</span>
      </div>
      {error && (
        <div
          role="alert"
          className="flex flex-wrap items-center gap-2 rounded-lg border border-rose-200 bg-rose-50 p-3 text-sm text-rose-700"
        >
          <AlertCircle className="w-4 h-4" />
          {error}
          <button
            type="button"
            disabled={loading}
            onClick={() => {
              setLoading(true);
              setRetry((v) => v + 1);
            }}
            className="ml-auto inline-flex items-center gap-1 rounded border border-rose-200 px-2 py-1"
          >
            <RotateCcw className="w-3 h-3" />
            Повторити
          </button>
        </div>
      )}
      {loading && (
        <div role="status" className="flex items-center gap-2 text-xs text-teal-700">
          <LoaderCircle className="w-4 h-4 animate-spin" />
          Завантаження партій...
        </div>
      )}
      {report && (
        <div className={`space-y-3 ${pending || error ? 'opacity-60' : ''}`}>
          <div className="grid grid-cols-2 lg:grid-cols-4 gap-2">
            {[
              [
                'Фізичний залишок',
                `${qty(report.summary.fact_qty_left)} / ${qty(report.summary.fact_qty)} шт.`,
              ],
              [
                'Залишок нормативного ресурсу',
                `${qty(report.summary.uses_left)} / ${qty(report.summary.uses_total)}`,
              ],
              ['Втрати від списання', money(report.summary.written_off_cost)],
              ['Залишкова собівартість', money(report.summary.cost_left)],
            ].map(([label, value]) => (
              <div key={label} className="rounded-lg border border-slate-200 bg-white p-3">
                <div className="text-xs text-slate-500">{label}</div>
                <div className="mt-1 font-semibold text-slate-800 tabular-nums">{value}</div>
                {label === 'Фізичний залишок' && (
                  <div className="mt-2 space-y-1 text-xs text-slate-500 tabular-nums">
                    <div>Партій: {qty(report.summary.batches_count)}</div>
                    <div>Із залишком ресурсу: {qty(report.summary.active_batches_count)}</div>
                    <div>Повністю амортизовані: {qty(report.summary.fully_depreciated_batches_count)}</div>
                  </div>
                )}
              </div>
            ))}
          </div>
          <div className="overflow-x-auto rounded-xl border border-slate-200 bg-white">
            <table className="w-full text-left">
              <thead className="bg-slate-50 border-b border-slate-100">
                <tr>
                  {[
                    'Партія / надходження',
                    'Стан',
                    'Ресурс, вик.',
                    'Залишок, %',
                    'Собівартість',
                  ].map((label) => (
                    <th key={label} scope="col" className={th}>
                      {label}
                    </th>
                  ))}
                </tr>
              </thead>
              <tbody className="divide-y divide-slate-100">
                {report.data.map((row) => {
                  const status = statuses[row.resource_status] ?? statuses.unknown;
                  const percent = row.resource_left_percent;
                  const valid =
                    percent !== null && Number.isFinite(percent) && percent >= 0 && percent <= 100;
                  return (
                    <tr key={row.batch_id} className="hover:bg-slate-50">
                      <td className={td}>
                        <div className="font-semibold">#{row.batch_id}</div>
                        <div className="text-slate-500 mt-1">{dateLabel(row.arrived_at)}</div>
                        <div className="mt-1 font-medium">
                          Фізичний залишок: {qty(row.fact_qty_left)} / {qty(row.fact_qty)} шт.
                        </div>
                      </td>
                      <td className={td}>
                        <span className={`rounded-md px-2 py-1 font-medium ${status.color}`}>
                          {status.label}
                        </span>
                      </td>
                      <td className={td}>
                        <div className="font-semibold text-teal-700">
                          {qty(row.uses_left)} / {qty(row.uses_total)}
                        </div>
                        <div className="mt-1">Використано: {qty(row.uses_consumed)}</div>
                        <div
                          className={row.uses_written_off > 0 ? 'text-rose-600' : 'text-slate-400'}
                        >
                          Списано: {qty(row.uses_written_off)}
                        </div>
                      </td>
                      <td className={td}>
                        <div className="font-semibold">
                          {percent === null ? '—' : `${qty(percent)}%`}
                        </div>
                        {valid && (
                          <div
                            className="mt-2 h-1.5 min-w-[80px] rounded-full bg-slate-100 overflow-hidden"
                            role="progressbar"
                            aria-label="Залишок нормативного ресурсу партії"
                            aria-valuemin={0}
                            aria-valuemax={100}
                            aria-valuenow={percent}
                          >
                            <div
                              className={`h-full rounded-full ${row.resource_status === 'unknown' ? 'bg-slate-400' : percent <= 20 ? 'bg-amber-500' : 'bg-teal-500'}`}
                              style={{ width: `${percent}%` }}
                            />
                          </div>
                        )}
                      </td>
                      <td className={td}>
                        <div className="font-semibold">{money(row.cost_left)}</div>
                        <div className="mt-1 text-slate-500">
                          Початкова: {money(row.cost_total)}
                        </div>
                        <div>Використано: {money(row.consumed_cost)}</div>
                        <div
                          className={row.written_off_cost > 0 ? 'text-rose-600' : 'text-slate-400'}
                        >
                          Списано: {money(row.written_off_cost)}
                        </div>
                      </td>
                    </tr>
                  );
                })}
                {report.data.length === 0 && (
                  <tr>
                    <td colSpan={5} className="py-8 text-center text-sm text-slate-500">
                      <PackageOpen className="mx-auto mb-2 w-6 h-6 text-slate-400" />
                      Партій не знайдено
                    </td>
                  </tr>
                )}
              </tbody>
            </table>
          </div>
          <ReportPagination
            pagination={report.pagination}
            loading={pending || !!error}
            onPageChange={(value) => {
              if (!pending && !error && value !== page) {
                setLoading(true);
                setPage(value);
              }
            }}
            onPerPageChange={(value) => {
              if (!pending && !error && value !== perPage) {
                setLoading(true);
                setPage(1);
                setPerPage(value);
              }
            }}
          />
        </div>
      )}
    </section>
  );
}
