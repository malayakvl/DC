import React, { useEffect, useState } from 'react';
import type { Id, Option } from './model';

export type InvoiceFilters = {
  store_id?: Id | null;
  status?: 'draft' | 'posted' | null;
  date_from?: string | null;
  date_to?: string | null;
  limit?: number | string;
  offset?: number | string;
};

export const selectClass =
  'rounded-lg border-slate-200 bg-white text-sm text-slate-700 focus:border-teal-500 focus:ring-teal-500';
export const pageButton =
  'inline-flex items-center gap-1 rounded-lg border border-slate-200 px-3 py-2 text-sm hover:bg-slate-50 disabled:opacity-40 disabled:cursor-not-allowed';

export default function Filters({
  filters,
  storeData,
  busy,
  navigate,
}: {
  filters: InvoiceFilters;
  storeData: Option[];
  busy: boolean;
  navigate: (changes: InvoiceFilters) => void;
}) {
  const [dateFrom, setDateFrom] = useState(filters.date_from ?? '');
  const [dateTo, setDateTo] = useState(filters.date_to ?? '');
  useEffect(() => {
    setDateFrom(filters.date_from ?? '');
    setDateTo(filters.date_to ?? '');
  }, [filters.date_from, filters.date_to]);

  const invalidPeriod = Boolean(dateFrom && dateTo && dateFrom > dateTo);
  const periodChanged =
    dateFrom !== (filters.date_from ?? '') || dateTo !== (filters.date_to ?? '');
  const hasFilters = Boolean(
    filters.store_id || filters.status || filters.date_from || filters.date_to || dateFrom || dateTo
  );
  return (
    <>
      <div className="flex flex-wrap items-end gap-3 mb-4">
        <label className="flex flex-col gap-1 text-xs text-slate-500">
          Склад
          <select
            className={selectClass}
            disabled={busy}
            value={filters.store_id ?? ''}
            onChange={(e) => navigate({ store_id: e.target.value || null, offset: 0 })}
          >
            <option value="">Усі склади</option>
            {storeData.map((store) => (
              <option key={store.id} value={store.id}>
                {store.name}
              </option>
            ))}
          </select>
        </label>
        <label className="flex flex-col gap-1 text-xs text-slate-500">
          Статус
          <select
            className={selectClass}
            disabled={busy}
            value={filters.status ?? ''}
            onChange={(e) =>
              navigate({ status: (e.target.value || null) as InvoiceFilters['status'], offset: 0 })
            }
          >
            <option value="">Усі статуси</option>
            <option value="draft">Чернетка</option>
            <option value="posted">Проведено</option>
          </select>
        </label>
        <label className="flex flex-col gap-1 text-xs text-slate-500">
          Дата з
          <input
            type="date"
            className={selectClass}
            disabled={busy}
            aria-invalid={invalidPeriod}
            value={dateFrom}
            onChange={(e) => setDateFrom(e.target.value)}
          />
        </label>
        <label className="flex flex-col gap-1 text-xs text-slate-500">
          Дата до
          <input
            type="date"
            className={selectClass}
            disabled={busy}
            aria-invalid={invalidPeriod}
            value={dateTo}
            onChange={(e) => setDateTo(e.target.value)}
          />
        </label>
        <button
          type="button"
          className={pageButton}
          disabled={busy || invalidPeriod || !periodChanged}
          onClick={() =>
            navigate({ date_from: dateFrom || null, date_to: dateTo || null, offset: 0 })
          }
        >
          Застосувати період
        </button>
        <button
          type="button"
          className={pageButton}
          disabled={busy || !hasFilters}
          onClick={() => {
            setDateFrom('');
            setDateTo('');
            navigate({ store_id: null, status: null, date_from: null, date_to: null, offset: 0 });
          }}
        >
          Скинути фільтри
        </button>
      </div>
      {invalidPeriod && (
        <p role="alert" className="mb-4 text-sm text-rose-600">
          Дата завершення періоду не може бути раніше дати початку.
        </p>
      )}
    </>
  );
}
