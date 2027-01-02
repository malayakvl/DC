import React, { useRef, useState } from 'react';
import AuthenticatedLayout from '../../Layouts/AuthenticatedLayout';
import ListHeader from '../../Components/Common/ListHeader';
import { Head, Link, router } from '@inertiajs/react';
import axios from 'axios';
import { Eye, Pencil, Trash2, ChevronLeft, ChevronRight, CheckCircle2 } from 'lucide-react';
import ConfirmDialog, { useConfirmation } from '../Inventory/Partials/ConfirmDialog';
import type { Id, Invoice, Option, Permissions } from './Partials/model';
import { formatDate, getError, jsonOptions, urls } from './Partials/model';
import Filters, { pageButton, selectClass, type InvoiceFilters } from './Partials/Filters';

type ListRow = Invoice & {
  id: Id;
  items_count: number | string;
  currency_symbol?: string | null;
  permissions: Permissions;
};
type Props = {
  listData: ListRow[];
  storeData: Option[];
  total: number | string;
  filters: InvoiceFilters;
  permissions: Permissions;
};

export default function List({ listData, storeData, total, filters, permissions }: Props) {
  const { ask, options: confirmation, answer } = useConfirmation();
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState('');
  const lock = useRef(false);
  const limit = Number(filters.limit ?? 20);
  const offset = Number(filters.offset ?? 0);
  const count = Number(total);

  function navigate(changes: InvoiceFilters = {}) {
    const next = { ...filters, limit, offset, ...changes };
    router.get(
      urls.list,
      {
        limit: next.limit,
        offset: next.offset,
        ...(next.store_id ? { store_id: next.store_id } : {}),
        ...(next.status ? { status: next.status } : {}),
        ...(next.date_from ? { date_from: next.date_from } : {}),
        ...(next.date_to ? { date_to: next.date_to } : {}),
      },
      {
        preserveScroll: true,
        preserveState: true,
        onStart: () => {
          lock.current = true;
          setBusy(true);
          setError('');
        },
        onError: (errors) => setError(Object.values(errors).join(' ')),
        onFinish: () => {
          lock.current = false;
          setBusy(false);
        },
      }
    );
  }

  async function remove(item: ListRow) {
    const url = urls.destroy(item.id);
    if (!url || busy || lock.current || item.status !== 'draft' || !item.permissions.delete) return;
    if (
      !(await ask({
        title: 'Видалити чернетку?',
        message: `Накладну № ${item.invoice_number} буде видалено. Складські залишки не зміняться.`,
        confirmLabel: 'Видалити',
        tone: 'danger',
      }))
    )
      return;
    lock.current = true;
    setBusy(true);
    setError('');
    try {
      await axios.delete(url, jsonOptions);
      navigate({ offset: listData.length === 1 ? Math.max(0, offset - limit) : offset });
    } catch (e) {
      const result = getError(e, 'Не вдалося видалити документ.');
      setError([result.message, ...Object.values(result.errors).flat()].join(' '));
      lock.current = false;
      setBusy(false);
    }
  }

  async function postOnly(item: ListRow) {
    const url = urls.post(item.id);
    if (
      !url ||
      busy ||
      lock.current ||
      item.status !== 'draft' ||
      !item.permissions.post ||
      item.permissions.edit
    )
      return;
    if (
      !(await ask({
        title: 'Провести видаткову накладну?',
        message: `Товари за накладною № ${item.invoice_number} буде списано зі складу. Документ стане незмінним.`,
        confirmLabel: 'Провести',
        tone: 'primary',
      }))
    )
      return;
    lock.current = true;
    setBusy(true);
    setError('');
    try {
      await axios.post(url, {}, jsonOptions);
      navigate();
    } catch (e) {
      const result = getError(e, 'Не вдалося провести документ.');
      setError([result.message, ...Object.values(result.errors).flat()].join(' '));
      lock.current = false;
      setBusy(false);
    }
  }

  return (
    <AuthenticatedLayout header={<Head />}>
      <Head title="Видаткові накладні" />
      <div className="p-4 sm:p-4 mb-0 content-data bg-content">
        <ListHeader
          title="Видаткові накладні"
          count={count}
          totalLabel="документів"
          description="Продаж роздрібних товарів"
          createHref={permissions.create ? urls.create : null}
          createLabel="Створити"
          onCreateClick={null}
          isCreateDisabled={false}
        />
        <Filters filters={filters} storeData={storeData} busy={busy} navigate={navigate} />

        {error && (
          <div
            role="alert"
            className="mb-4 rounded-lg border border-rose-200 bg-rose-50 p-3 text-sm text-rose-700"
          >
            {error}
          </div>
        )}
        <section className="table-card" aria-busy={busy}>
          <div className="bg-white rounded-xl border border-slate-200 shadow-sm overflow-x-auto">
            <table className="data-table">
              <thead>
                <tr>
                  <th>Номер / дата</th>
                  <th>Склад</th>
                  <th>Пацієнт</th>
                  <th>Позицій</th>
                  <th>Сума з ПДВ</th>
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
                {listData.map((item) => {
                  const viewUrl = item.permissions.view ? urls.view(item.id) : null;
                  const numberUrl =
                    viewUrl ??
                    (item.status === 'draft' && item.permissions.edit ? urls.edit(item.id) : null);
                  return (
                    <tr key={item.id}>
                      <td style={{ paddingLeft: '15px' }}>
                        {numberUrl ? (
                          <Link href={numberUrl} className="font-medium hover:text-teal-700">
                            {item.invoice_number}
                          </Link>
                        ) : (
                          <span className="font-medium">{item.invoice_number}</span>
                        )}
                        <div className="text-xs text-slate-500 mt-1">
                          {formatDate(item.invoice_date)}
                        </div>
                      </td>
                      <td>{item.store_name ?? '—'}</td>
                      <td>{item.patient_name ?? '—'}</td>
                      <td>
                        <span className="tabular-nums">{item.items_count}</span>
                      </td>
                      <td>
                        <span className="whitespace-nowrap tabular-nums">
                          {item.total_amount} {item.currency_symbol ?? '₴'}
                        </span>
                      </td>
                      <td>
                        <span
                          className={`inline-flex whitespace-nowrap rounded-full px-2 py-1 text-xs font-medium ${item.status === 'posted' ? 'bg-teal-50 text-teal-700' : 'bg-slate-100 text-slate-600'}`}
                        >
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
                          {viewUrl && (
                            <Link
                              href={viewUrl}
                              className="actn-btns"
                              title="Переглянути"
                              aria-label="Переглянути"
                            >
                              <Eye className="w-4 h-4" />
                            </Link>
                          )}
                          {item.status === 'draft' && item.permissions.edit && (
                            <Link
                              href={urls.edit(item.id)}
                              className="actn-btns"
                              title="Редагувати"
                              aria-label="Редагувати"
                            >
                              <Pencil className="w-4 h-4" />
                            </Link>
                          )}
                          {item.status === 'draft' &&
                            item.permissions.post &&
                            !item.permissions.edit &&
                            urls.post(item.id) && (
                              <button
                                type="button"
                                disabled={busy}
                                className="actn-btns hover:text-teal-700 disabled:opacity-40"
                                title="Провести"
                                aria-label="Провести"
                                onClick={() => void postOnly(item)}
                              >
                                <CheckCircle2 size={16} />
                              </button>
                            )}
                          {item.status === 'draft' &&
                            item.permissions.delete &&
                            urls.destroy(item.id) && (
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
                  );
                })}
              </tbody>
            </table>
          </div>
        </section>
        <div className="flex flex-wrap items-center justify-between gap-3 mt-4 text-sm text-slate-600">
          <span>
            {listData.length ? offset + 1 : 0}–{listData.length ? offset + listData.length : 0} з{' '}
            {count}
          </span>
          <div className="flex items-center gap-2">
            <select
              aria-label="Документів на сторінці"
              className={selectClass}
              value={limit}
              disabled={busy}
              onChange={(e) => navigate({ limit: Number(e.target.value), offset: 0 })}
            >
              {[...new Set([10, 20, 50, 100, limit])]
                .sort((a, b) => a - b)
                .map((n) => (
                  <option key={n} value={n}>
                    {n}
                  </option>
                ))}
            </select>
            <button
              type="button"
              className={pageButton}
              disabled={busy || offset === 0}
              onClick={() => navigate({ offset: Math.max(0, offset - limit) })}
            >
              <ChevronLeft className="w-4 h-4" />
              Назад
            </button>
            <button
              type="button"
              className={pageButton}
              disabled={busy || offset + limit >= count}
              onClick={() => navigate({ offset: offset + limit })}
            >
              Далі
              <ChevronRight className="w-4 h-4" />
            </button>
          </div>
        </div>
      </div>
      <ConfirmDialog options={confirmation} answer={answer} />
    </AuthenticatedLayout>
  );
}
