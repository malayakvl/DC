import { useEffect, useState } from 'react';
import { AlertCircle, LoaderCircle, PackageOpen, RotateCcw } from 'lucide-react';
import ReportPagination from './ReportPagination';
import type { LossesRow, LossesDetailsReport, LossType, ReportPeriod } from '../Types';

interface Props {
  storeId: number;
  material: LossesRow;
  period: ReportPeriod;
  lossType: LossType | null;
  isInstrument: boolean | null;
  currency?: string;
}
const labels: Record<LossType, string> = {
  instrument_breakage: 'Поломка інструменту',
  expired: 'Закінчення терміну придатності',
  damaged: 'Пошкодження',
  lost: 'Втрата',
  inventory_shortage: 'Нестача за інвентаризацією',
  other: 'Інше',
};
const qty = (value: number) =>
  new Intl.NumberFormat('uk-UA', { maximumFractionDigits: 6 }).format(value);
const date = (value: string) => {
  const [day, time] = value.split(/[T ]/);
  return `${day.split('-').reverse().join('.')} ${time?.slice(0, 5) ?? ''}`.trim();
};
const td = 'px-3 py-3 text-xs text-slate-700 tabular-nums align-top whitespace-nowrap';
export default function LossesDetails({
  storeId,
  material,
  period,
  lossType,
  isInstrument,
  currency = 'UAH',
}: Props) {
  const [report, setReport] = useState<LossesDetailsReport | null>(null);
  const [page, setPage] = useState(1);
  const [perPage, setPerPage] = useState(25);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState<string | null>(null);
  const [retry, setRetry] = useState(0);
  const materialId = material.material_id;
  const { date_from, date_to } = period;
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
      date_from,
      date_to,
      page: String(page),
      per_page: String(perPage),
    });
    if (lossType !== null) params.set('loss_type', lossType);
    if (isInstrument !== null) params.set('is_instrument', isInstrument ? '1' : '0');
    async function load() {
      try {
        const response = await fetch(`/reports/store/losses/details?${params}`, {
          credentials: 'same-origin',
          cache: 'no-store',
          signal: controller.signal,
          headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
        });
        if (!response.ok) {
          const messages: Record<number, string> = {
            401: 'Сесія завершилася. Увійдіть повторно.',
            419: 'Сесія завершилася. Оновіть сторінку.',
            403: 'Недостатньо прав для перегляду списань.',
            404: 'Деталізацію не знайдено.',
            422: 'Некоректні параметри звіту.',
          };
          throw new Error(messages[response.status] ?? 'Не вдалося завантажити списання.');
        }
        const data: LossesDetailsReport = await response.json();
        if (
          !data ||
          data.store_id !== storeId ||
          data.material_id !== materialId ||
          data.date_from !== date_from ||
          data.date_to !== date_to ||
          !Array.isArray(data.data) ||
          !data.summary ||
          !data.pagination ||
          data.pagination.current_page !== page ||
          data.pagination.per_page !== perPage ||
          data.data.some(
            (row) =>
              row.store_id !== storeId ||
              row.material_id !== materialId ||
              (isInstrument !== null && row.is_instrument !== isInstrument) ||
              (lossType !== null && row.loss_type !== lossType)
          )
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
  }, [storeId, materialId, date_from, date_to, lossType, isInstrument, page, perPage, retry]);
  const pending =
    loading ||
    (!!report &&
      (report.pagination.current_page !== page || report.pagination.per_page !== perPage));
  return (
    <section className="space-y-3" aria-busy={loading}>
      <div className="flex flex-wrap items-center justify-between gap-2">
        <div className="font-medium text-sm text-slate-700">
          Операції списання: {material.material_name}
        </div>
        <span className="text-xs text-slate-500">
          {date(date_from)} — {date(date_to)}
        </span>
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
          Завантаження списань...
        </div>
      )}
      {report && (
        <div className={`space-y-3 ${pending || error ? 'opacity-60' : ''}`}>
          <div className="grid grid-cols-2 lg:grid-cols-4 gap-2">
            {[
              [
                'Операцій / документів',
                `${qty(report.summary.operations_count)} / ${qty(report.summary.documents_count)}`,
              ],
              ['Партій', qty(report.summary.batches_count)],
              [
                material.is_instrument ? 'Втрачений ресурс' : 'Списана кількість',
                material.is_instrument
                  ? `${qty(report.summary.uses_qty)} вик.`
                  : `${qty(report.summary.fact_qty)} ${material.weight_unit_short_name ?? material.weight_unit_name ?? ''}`,
              ],
              ['Загальні втрати', money(report.summary.loss_amount)],
            ].map(([label, value]) => (
              <div key={label} className="rounded-xl border border-slate-200 bg-white p-3">
                <div className="text-xs text-slate-500">{label}</div>
                <div className="mt-1 font-semibold text-slate-900 tabular-nums">{value}</div>
              </div>
            ))}
          </div>
          <div className="overflow-x-auto rounded-xl border border-slate-200 bg-white">
            <table className="w-full text-left">
              <thead className="bg-slate-50">
                <tr>
                  {[
                    'Дата операції',
                    'Причина',
                    'Документ',
                    'Партія',
                    'Кількість',
                    'Втрачений ресурс',
                    'Втрати',
                  ].map((label) => (
                    <th
                      key={label}
                      scope="col"
                      className="px-3 py-2.5 text-xs font-semibold text-slate-500 whitespace-nowrap"
                    >
                      {label}
                    </th>
                  ))}
                </tr>
              </thead>
              <tbody className="divide-y divide-slate-100">
                {report.data.map((row) => (
                  <tr key={row.movement_id}>
                    <td className={td}>{date(row.created_at)}</td>
                    <td className={td}>{labels[row.loss_type] ?? row.loss_type}</td>
                    <td className={td}>
                      {row.document_type === 'act' ? 'Акт' : (row.document_type ?? '—')}
                      {row.document_id !== null && ` #${row.document_id}`}
                    </td>
                    <td className={td}>#{row.batch_id}</td>
                    <td className={td}>
                      {qty(row.fact_qty)} {row.weight_unit_short_name ?? row.weight_unit_name ?? ''}
                      <div className="text-slate-400">
                        Облікова: {qty(row.qty)} {row.unit_short_name ?? row.unit_name ?? ''}
                      </div>
                    </td>
                    <td className={td}>{row.is_instrument ? `${qty(row.uses_qty)} вик.` : '—'}</td>
                    <td className={`${td} font-semibold text-rose-700`}>
                      {money(row.cost_amount)}
                    </td>
                  </tr>
                ))}
                {!report.data.length && (
                  <tr>
                    <td colSpan={7} className="p-6 text-center text-sm text-slate-500">
                      <PackageOpen className="mx-auto mb-2 w-6 h-6" />
                      Операцій на цій сторінці немає
                    </td>
                  </tr>
                )}
              </tbody>
            </table>
          </div>
          <ReportPagination
            pagination={report.pagination}
            loading={pending || !!error}
            onPageChange={(next) => {
              if (
                !pending &&
                !error &&
                next >= 1 &&
                next <= report.pagination.last_page &&
                next !== page
              ) {
                setLoading(true);
                setPage(next);
              }
            }}
            onPerPageChange={(next) => {
              if (!pending && !error && next >= 1 && next <= 100 && next !== perPage) {
                setLoading(true);
                setPage(1);
                setPerPage(next);
              }
            }}
          />
        </div>
      )}
    </section>
  );
}
