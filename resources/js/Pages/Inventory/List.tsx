import AuthenticatedLayout from '../../Layouts/AuthenticatedLayout';
import ListHeader from '../../Components/Common/ListHeader';
import { Head, Link, router } from '@inertiajs/react';
import React, { useState } from 'react';
import axios from 'axios';
import ConfirmDialog, { useConfirmation } from './Partials/ConfirmDialog';
import { Pencil, Trash2, ChevronLeft, ChevronRight, ViewIcon } from 'lucide-react';
import { useSelector } from 'react-redux';
import { appLangSelector } from '@/Redux/Layout/selectors';
import Lang from 'lang.js';
import lngInventory from '@/Lang/Inventory/translation';

type Id = number | string;
type Status = 'draft' | 'posted';
type Filters = { store_id?: Id | null; status?: Status | null; limit?: number; offset?: number };
type Inventory = {
  id: Id;
  document_number: string;
  document_date: string;
  store_name: string;
  inventory_type: 'full' | 'partial';
  status: Status;
  comment: string | null;
};
type Props = {
  listData: Inventory[];
  storeData: { id: Id; name: string }[];
  total: number;
  filters: Filters;
  permissions: { create: boolean; edit: boolean; view: boolean; post: boolean };
};

const baseUrl = '/inventory';
const selectClass =
  'rounded-lg border-slate-200 bg-white text-sm text-slate-700 focus:border-teal-500 focus:ring-teal-500';
const pageButton =
  'inline-flex items-center gap-1 rounded-lg border border-slate-200 px-3 py-2 text-sm hover:bg-slate-50 disabled:opacity-40 disabled:cursor-not-allowed';

function formatDate(value: string) {
  const match = value?.match(/^(\d{4})-(\d{2})-(\d{2})(?:[ T](\d{2}:\d{2}))?/);
  return match
    ? `${match[3]}.${match[2]}.${match[1]}${match[4] ? ` ${match[4]}` : ''}`
    : value || '—';
}

export default function List({ listData, storeData, total, filters, permissions }: Props) {
  const appLang = useSelector(appLangSelector);
  const { ask, options: confirmation, answer } = useConfirmation();
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState('');
  const limit = Number(filters.limit ?? 20);
  const offset = Number(filters.offset ?? 0);
  const count = Number(total);

  const msg = new Lang({
    messages: lngInventory,
    locale: appLang,
  });

  function navigate(changes: Filters = {}) {
    const next = { ...filters, limit, offset, ...changes };
    router.get(
      baseUrl,
      {
        limit: next.limit,
        offset: next.offset,
        ...(next.store_id ? { store_id: next.store_id } : {}),
        ...(next.status ? { status: next.status } : {}),
      },
      {
        preserveScroll: true,
        preserveState: true,
        onStart: () => {
          setBusy(true);
          setError('');
        },
        onFinish: () => setBusy(false),
      }
    );
  }

  async function remove(item: Inventory) {
    if (busy || !permissions.edit || item.status !== 'draft') return;
    if (
      !(await ask({
        title: 'Видалити чернетку?',
        message: `Інвентаризацію № ${item.document_number} та всі її рядки буде видалено. Складські залишки не зміняться.`,
        confirmLabel: 'Видалити',
        tone: 'danger',
      }))
    )
      return;
    setBusy(true);
    setError('');
    try {
      await axios.delete(`${baseUrl}/${item.id}`, { headers: { Accept: 'application/json' } });
      navigate({ offset: listData.length === 1 ? Math.max(0, offset - limit) : offset });
    } catch (e) {
      setBusy(false);
      setError(
        axios.isAxiosError(e) && e.response?.data?.message
          ? String(e.response.data.message)
          : 'Не вдалося видалити документ.'
      );
    }
  }

  return (
    <AuthenticatedLayout header={<Head />}>
      <Head title="Інвентаризація" />
      <div className="p-4 sm:p-4 mb-0 content-data bg-content">
        <ListHeader
          title={msg.get('inventory.title.list')}
          count={count}
          totalLabel="документів"
          description="Облік та контроль складських залишків"
          createHref={permissions.create ? `${baseUrl}/create` : null}
          createLabel="Створити"
          onCreateClick={null}
          isCreateDisabled={false}
        />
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
                navigate({ status: (e.target.value || null) as Status | null, offset: 0 })
              }
            >
              <option value="">Усі статуси</option>
              <option value="draft">Чернетка</option>
              <option value="posted">Проведено</option>
            </select>
          </label>
          <button
            type="button"
            className={pageButton}
            disabled={busy || (!filters.store_id && !filters.status)}
            onClick={() => navigate({ store_id: null, status: null, offset: 0 })}
          >
            Скинути фільтри
          </button>
        </div>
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
                  <th>Тип</th>
                  <th>Статус</th>
                  <th>Коментар</th>
                  <th>Дії</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-slate-100 text-slate-800 text-sm">
                {listData.length === 0 && (
                  <tr>
                    <td colSpan={6} className="text-center py-8 text-slate-500">
                      Документи відсутні
                    </td>
                  </tr>
                )}
                {listData.map((item) => (
                  <tr key={item.id}>
                    <td style={{ paddingLeft: '15px' }}>
                      <Link
                        href={`${baseUrl}/view/${item.id}`}
                        className="font-medium hover:text-teal-700"
                      >
                        {item.document_number}
                      </Link>
                      <div className="block items-center gap-1.5 mt-1 text-[11px] text-teal-700 font-mono bg-teal-50/80 px-1.5 py-0.5 rounded border border-teal-200/40 w-fit">
                        {formatDate(item.document_date)}
                      </div>
                    </td>
                    <td>{item.store_name}</td>
                    <td>{item.inventory_type === 'full' ? 'Повна' : 'Часткова'}</td>
                    <td className="">
                      <span
                        className={`doc-status ${
                          item.status === 'posted' ? 'status-posted' : 'status-new'
                        }`}
                      >
                        <span className="w-2 h-2 rounded-full bg-[#137870] group-hover/btn:scale-110 transition-transform"></span>
                        {item.status === 'posted'
                          ? 'Проведений'
                          : item.status === 'draft'
                            ? 'Новий'
                            : 'Невідомий статус'}
                      </span>
                    </td>
                    <td>
                      <div className="max-w-xs truncate" title={item.comment ?? ''}>
                        {item.comment || '—'}
                      </div>
                    </td>
                    <td>
                      <div className="flex items-center justify-end gap-1">
                        {permissions.view && (
                          <Link
                            className="actn-btns"
                            href={`${baseUrl}/view/${item.id}`}
                            title="Переглянути"
                            aria-label="Переглянути"
                          >
                            <ViewIcon className="w-[14px] h-[14px]" />
                          </Link>
                        )}
                        {item.status === 'draft' && permissions.edit && (
                          <>
                            <Link
                              className="actn-btns"
                              href={`${baseUrl}/edit/${item.id}`}
                              title="Редагувати"
                              aria-label="Редагувати"
                            >
                              <Pencil className="w-4 h-4" />
                            </Link>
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
                          </>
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
              {[10, 20, 50, 100].map((n) => (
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
