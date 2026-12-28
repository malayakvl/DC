import AuthenticatedLayout from '../../Layouts/AuthenticatedLayout';
import ListHeader from '../../Components/Common/ListHeader';
import { Head, Link, router } from '@inertiajs/react';
import React, { useEffect, useState } from 'react';
import axios from 'axios';
import ConfirmDialog, { useConfirmation } from '../Inventory/Partials/ConfirmDialog';
import { Eye, Pencil, Trash2, ChevronLeft, ChevronRight } from 'lucide-react';

type Id = number | string;
type Status = 'draft' | 'posted';

type Filters = {
  store_from_id?: Id | null;
  store_to_id?: Id | null;
  status?: Status | null;
  date_from?: string | null;
  date_to?: string | null;
  limit?: number | string;
  offset?: number | string;
};

type Permissions = {
  view: boolean;
  create: boolean;
  edit: boolean;
  delete: boolean;
  post: boolean;
};

type Store = {
  id: Id;
  name: string;
  filial_id: Id;
};

type StockTransfer = {
  id: Id;
  transfer_number: string;
  transfer_date: string;
  store_from_id: Id;
  store_from_name: string;
  store_to_id: Id;
  store_to_name: string;
  items_count: number | string;
  cost_amount: number | string;
  status: Status;
  comment: string | null;
  permissions: Omit<Permissions, 'create'>;
};

type Props = {
  listData: StockTransfer[];
  storeFromData: Store[];
  storeToData: Store[];
  total: number | string;
  filters: Filters;
  permissions: Permissions;
};

const baseUrl = '/stock-transfer';
const selectClass = 'rounded-lg border-slate-200 bg-white text-sm text-slate-700 focus:border-teal-500 focus:ring-teal-500';
const pageButton = 'inline-flex items-center gap-1 rounded-lg border border-slate-200 px-3 py-2 text-sm hover:bg-slate-50 disabled:opacity-40 disabled:cursor-not-allowed';

const amountFormatter = new Intl.NumberFormat('uk-UA', {
  minimumFractionDigits: 2,
  maximumFractionDigits: 2,
});

function formatDate(value: string) {
  const match = value?.match(/^(\d{4})-(\d{2})-(\d{2})(?:[ T](\d{2}:\d{2}))?/);
  return match
    ? `${match[3]}.${match[2]}.${match[1]}${match[4] ? ` ${match[4]}` : ''}`
    : value || '—';
}

function formatAmount(value: number | string) {
  const amount = Number(value);
  return Number.isFinite(amount) ? amountFormatter.format(amount) : '—';
}

export default function List({
  listData,
  storeFromData,
  storeToData,
  total,
  filters,
  permissions,
}: Props) {
  const { ask, options: confirmation, answer } = useConfirmation();
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState('');
  const [dateFrom, setDateFrom] = useState(filters.date_from ?? '');
  const [dateTo, setDateTo] = useState(filters.date_to ?? '');

  const limit = Number(filters.limit ?? 20);
  const offset = Number(filters.offset ?? 0);
  const count = Number(total);

  const invalidPeriod = Boolean(dateFrom && dateTo && dateFrom > dateTo);
  const periodChanged =
    dateFrom !== (filters.date_from ?? '') ||
    dateTo !== (filters.date_to ?? '');

  const hasFilters = Boolean(
    filters.store_from_id ||
    filters.store_to_id ||
    filters.status ||
    filters.date_from ||
    filters.date_to ||
    dateFrom ||
    dateTo
  );

  useEffect(() => {
    setDateFrom(filters.date_from ?? '');
    setDateTo(filters.date_to ?? '');
  }, [filters.date_from, filters.date_to]);

  function navigate(changes: Filters = {}) {
    const next = { ...filters, limit, offset, ...changes };

    router.get(baseUrl, {
      limit: next.limit,
      offset: next.offset,
      ...(next.store_from_id ? { store_from_id: next.store_from_id } : {}),
      ...(next.store_to_id ? { store_to_id: next.store_to_id } : {}),
      ...(next.status ? { status: next.status } : {}),
      ...(next.date_from ? { date_from: next.date_from } : {}),
      ...(next.date_to ? { date_to: next.date_to } : {}),
    }, {
      preserveScroll: true,
      preserveState: true,
      onStart: () => { setBusy(true); setError(''); },
      onError: errors => {
        setError(Object.values(errors).join(' ') || 'Не вдалося завантажити документи.');
      },
      onFinish: () => setBusy(false),
    });
  }

  function applyPeriod() {
    if (busy || invalidPeriod || !periodChanged) return;

    navigate({
      date_from: dateFrom || null,
      date_to: dateTo || null,
      offset: 0,
    });
  }

  function resetFilters() {
    setDateFrom('');
    setDateTo('');

    navigate({
      store_from_id: null,
      store_to_id: null,
      status: null,
      date_from: null,
      date_to: null,
      offset: 0,
    });
  }

  async function remove(item: StockTransfer) {
    if (busy || !item.permissions.delete || item.status !== 'draft') return;

    const confirmed = await ask({
      title: 'Видалити чернетку?',
      message: `Переміщення № ${item.transfer_number} та всі його рядки буде видалено. Складські залишки не зміняться.`,
      confirmLabel: 'Видалити',
      tone: 'danger',
    });

    if (!confirmed) return;

    setBusy(true);
    setError('');

    try {
      await axios.delete(`${baseUrl}/${item.id}`, {
        headers: { Accept: 'application/json' },
      });

      navigate({ offset: listData.length === 1 ? Math.max(0, offset - limit) : offset });
    } catch (e) {
      setBusy(false);
      setError(axios.isAxiosError(e) && e.response?.data?.message
        ? String(e.response.data.message)
        : 'Не вдалося видалити документ.');
    }
  }

  return (
    <AuthenticatedLayout header={<Head />}>
      <Head title="Переміщення" />

      <div className="p-4 sm:p-4 mb-0 content-data bg-content">
        <ListHeader
          title="Переміщення"
          count={count}
          totalLabel="документів"
          description="Переміщення матеріалів та інструментів між складами"
          createHref={permissions.create ? `${baseUrl}/create` : null}
          createLabel="Створити"
          onCreateClick={null}
          isCreateDisabled={false}
        />

        <div className="flex flex-wrap items-end gap-3 mb-4">
          <label className="flex flex-col gap-1 text-xs text-slate-500">
            Склад відправлення
            <select
              className={selectClass}
              disabled={busy}
              value={filters.store_from_id ?? ''}
              onChange={e => navigate({ store_from_id: e.target.value || null, offset: 0 })}
            >
              <option value="">Усі склади відправлення</option>
              {storeFromData.map(store => (
                <option key={store.id} value={store.id}>{store.name}</option>
              ))}
            </select>
          </label>

          <label className="flex flex-col gap-1 text-xs text-slate-500">
            Склад отримання
            <select
              className={selectClass}
              disabled={busy}
              value={filters.store_to_id ?? ''}
              onChange={e => navigate({ store_to_id: e.target.value || null, offset: 0 })}
            >
              <option value="">Усі склади отримання</option>
              {storeToData.map(store => (
                <option key={store.id} value={store.id}>{store.name}</option>
              ))}
            </select>
          </label>

          <label className="flex flex-col gap-1 text-xs text-slate-500">
            Статус
            <select
              className={selectClass}
              disabled={busy}
              value={filters.status ?? ''}
              onChange={e => navigate({ status: (e.target.value || null) as Status | null, offset: 0 })}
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
              onChange={e => setDateFrom(e.target.value)}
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
              onChange={e => setDateTo(e.target.value)}
            />
          </label>

          <button
            type="button"
            className={pageButton}
            disabled={busy || invalidPeriod || !periodChanged}
            onClick={applyPeriod}
          >
            Застосувати період
          </button>

          <button
            type="button"
            className={pageButton}
            disabled={busy || !hasFilters}
            onClick={resetFilters}
          >
            Скинути фільтри
          </button>
        </div>

        {invalidPeriod && (
          <p role="alert" className="mb-4 text-sm text-rose-600">
            Дата завершення періоду не може бути раніше дати початку.
          </p>
        )}

        {error && (
          <div role="alert" className="mb-4 rounded-lg border border-rose-200 bg-rose-50 p-3 text-sm text-rose-700">
            {error}
          </div>
        )}

        <section className="table-card" aria-busy={busy}>
          <div className="bg-white rounded-xl border border-slate-200 shadow-sm overflow-x-auto">
            <table className="data-table">
              <thead>
                <tr>
                  <th>Номер / дата</th>
                  <th>Склад відправлення</th>
                  <th>Склад отримання</th>
                  <th>Позицій</th>
                  <th>Собівартість</th>
                  <th>Статус</th>
                  <th>Коментар</th>
                  <th>Дії</th>
                </tr>
              </thead>

              <tbody className="divide-y divide-slate-100 text-slate-800 text-sm">
                {listData.length === 0 && (
                  <tr>
                    <td colSpan={8} className="text-center py-8 text-slate-500">
                      Документи відсутні
                    </td>
                  </tr>
                )}

                {listData.map(item => (
                  <tr key={item.id}>
                    <td style={{ paddingLeft: '15px' }}>
                      {item.permissions.view ? (
                        <Link href={`${baseUrl}/view/${item.id}`} className="font-medium hover:text-teal-700">
                          {item.transfer_number}
                        </Link>
                      ) : (
                        <span className="font-medium">{item.transfer_number}</span>
                      )}
                      <div className="text-xs text-slate-500 mt-1">
                        {formatDate(item.transfer_date)}
                      </div>
                    </td>

                    <td>{item.store_from_name}</td>
                    <td>{item.store_to_name}</td>

                    <td>
                      <span className="tabular-nums">{item.items_count}</span>
                    </td>

                    <td>
                      <span className="whitespace-nowrap tabular-nums">
                        {item.status === 'posted' ? formatAmount(item.cost_amount) : '—'}
                      </span>
                    </td>

                    <td>
                      <span className={`inline-flex whitespace-nowrap rounded-full px-2 py-1 text-xs font-medium ${
                        item.status === 'posted'
                          ? 'bg-teal-50 text-teal-700'
                          : 'bg-slate-100 text-slate-600'
                      }`}>
                        {item.status === 'posted' ? 'Проведено' : 'Чернетка'}
                      </span>
                    </td>

                    <td>
                      <div className="max-w-xs truncate" title={item.comment ?? ''}>
                        {item.comment || '—'}
                      </div>
                    </td>

                    <td>
                      <div className="flex items-center justify-end gap-1">
                        {item.permissions.view && (
                          <Link
                            className="actn-btns"
                            href={`${baseUrl}/view/${item.id}`}
                            title="Переглянути"
                            aria-label="Переглянути"
                          >
                            <Eye className="w-4 h-4" />
                          </Link>
                        )}

                        {item.status === 'draft' && item.permissions.edit && (
                          <Link
                            className="actn-btns"
                            href={`${baseUrl}/edit/${item.id}`}
                            title="Редагувати"
                            aria-label="Редагувати"
                          >
                            <Pencil className="w-4 h-4" />
                          </Link>
                        )}

                        {item.status === 'draft' && item.permissions.delete && (
                          <button
                            type="button"
                            disabled={busy}
                            className="actn-btns hover:bg-rose-50 hover:text-rose-600 disabled:opacity-40"
                            title="Видалити"
                            aria-label="Видалити"
                            onClick={() => void remove(item)}
                          >
                            <Trash2 className="w-4 h-4" />
                          </button>
                        )}
                      </div>
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        </section>

        <div className="flex flex-wrap items-center justify-between gap-3 mt-4 text-sm text-slate-600">
          <span>
            {listData.length ? offset + 1 : 0}–{listData.length ? offset + listData.length : 0} з {count}
          </span>
          <div className="flex items-center gap-2">
            <select
              aria-label="Документів на сторінці"
              className={selectClass}
              value={limit}
              disabled={busy}
              onChange={e => navigate({ limit: Number(e.target.value), offset: 0 })}
            >
              {[10, 20, 50, 100].map(n => <option key={n} value={n}>{n}</option>)}
            </select>

            <button
              type="button"
              className={pageButton}
              disabled={busy || offset === 0}
              onClick={() => navigate({ offset: Math.max(0, offset - limit) })}
            >
              <ChevronLeft className="w-4 h-4" />Назад
            </button>

            <button
              type="button"
              className={pageButton}
              disabled={busy || offset + limit >= count}
              onClick={() => navigate({ offset: offset + limit })}
            >
              Далі<ChevronRight className="w-4 h-4" />
            </button>
          </div>
        </div>
      </div>

      <ConfirmDialog options={confirmation} answer={answer} />
    </AuthenticatedLayout>
  );
}
