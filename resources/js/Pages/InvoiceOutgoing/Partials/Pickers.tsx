import React, { useEffect, useRef, useState } from 'react';
import { Search, X } from 'lucide-react';
import axios from 'axios';
import { useDispatch, useSelector } from 'react-redux';
import { emptyProducersAutocompleteAction } from '@/Redux/Clinic/index';
import { findMaterialAction } from '@/Redux/Clinic/actions';
import { userSearchResultsSelector } from '@/Redux/Clinic/selectors';
import type { Id, Material, Patient } from './model';
import { jsonOptions, urls, wholeQuantity } from './model';
import { useCopy } from './text';
const inputClass =
  'mt-1 block w-full rounded-lg border-slate-200 text-sm focus:border-teal-500 focus:ring-teal-500 disabled:bg-slate-50';
const secondary = 'actn-btns';

function useSearch<T>(
  endpoint: string | null,
  context: Record<string, string | Id | null>,
  enabled: boolean
) {
  const [query, setQuery] = useState('');
  const [result, setResult] = useState<{
    key: string;
    items: T[];
    loading: boolean;
    error: boolean;
  }>({
    key: '',
    items: [],
    loading: false,
    error: false,
  });
  const contextKey = JSON.stringify(context);
  const search = query.trim();
  const key = `${contextKey}|${search}`;
  const valid = Boolean(endpoint && enabled && search.length >= 2);

  useEffect(() => {
    if (!valid || !endpoint) return;
    let live = true;
    const controller = new AbortController();
    setResult({ key, items: [], loading: true, error: false });
    const timer = setTimeout(() => {
      axios
        .post<{ items: T[] }>(
          endpoint,
          {
            ...JSON.parse(contextKey),
            searchName: search,
          },
          { ...jsonOptions, signal: controller.signal }
        )
        .then((response) => {
          if (live)
            setResult({ key, items: response.data.items ?? [], loading: false, error: false });
        })
        .catch(() => {
          if (live && !controller.signal.aborted)
            setResult({ key, items: [], loading: false, error: true });
        });
    }, 250);

    return () => {
      live = false;
      clearTimeout(timer);
      controller.abort();
    };
  }, [endpoint, contextKey, search, key, valid]);

  // Не відображаємо результати попереднього складу, дати або запиту.
  const current = valid && result.key === key;
  return {
    query,
    setQuery,
    items: current ? result.items : [],
    loading: valid && (!current || result.loading),
    error: current && result.error,
    valid,
  };
}

type CatalogMaterial = {
  id: Id;
  name: string;
  articul?: string | null;
  is_retail?: unknown;
  is_kit?: unknown;
  is_instrument?: unknown;
  unit_id?: Id | null;
  weightunit_id?: Id | null;
  unit_name?: string | null;
  weightunit_name?: string | null;
  fact_unit_name?: string | null;
  retail_price?: string | number | null;
};

const flag = (value: unknown) =>
  value === true || value === 1 || value === '1' || value === 't' || value === 'true';
export function catalogRetail(items: CatalogMaterial[], search: string): Material[] {
  const term = search.trim().toLocaleLowerCase();
  if (term.length < 2) return [];
  return items
    .filter(
      (item) =>
        flag(item.is_retail) &&
        !flag(item.is_kit) &&
        !flag(item.is_instrument) &&
        item.weightunit_id != null &&
        Number(item.weightunit_id) > 0 &&
        [item.name, item.articul].some((value) =>
          String(value ?? '')
            .toLocaleLowerCase()
            .includes(term)
        )
    )
    .map((item) => ({
      id: item.id,
      name: item.name,
      articul: item.articul,
      unit_id: item.weightunit_id!,
      unit_name:
        item.fact_unit_name ??
        item.weightunit_name ??
        (String(item.unit_id) === String(item.weightunit_id) ? item.unit_name : null),
      retail_price: item.retail_price ?? null,
    }));
}

function useMaterialLookup(id: Id | null, storeId: string, invoiceDate: string, ready: boolean) {
  const selectionUrl = urls.materials();
  const catalogUrl = urls.catalog();
  const endpoint = selectionUrl ?? catalogUrl;
  const s = useSearch<Material | CatalogMaterial>(
    endpoint,
    selectionUrl ? { id, store_id: storeId, invoice_date: invoiceDate } : {},
    ready
  );
  // If Ziggy does not expose the catalog, use the same established Redux
  // action as incoming invoices. No invented URL / no incoming-invoice rows.
  const dispatch = useDispatch();
  const shared = useSelector(userSearchResultsSelector);
  const term = s.query.trim();
  const fallback = !endpoint && ready;

  useEffect(() => {
    if (!fallback) return;

    // eslint-disable-next-line @typescript-eslint/ban-ts-comment
    // @ts-expect-error
    dispatch(emptyProducersAutocompleteAction());

    if (term.length < 2) return;
    const timer = setTimeout(() => {
      dispatch(findMaterialAction(term));
    }, 300);
    return () => clearTimeout(timer);
  }, [dispatch, fallback, term]);
  const items = selectionUrl
    ? (s.items as Material[])
    : catalogRetail(
        (fallback ? (Array.isArray(shared) ? shared : []) : s.items) as CatalogMaterial[],
        term
      );
  return { ...s, items, stockAware: Boolean(selectionUrl), fallback };
}

export function MaterialPicker({
  id,
  storeId,
  invoiceDate,
  onClose,
  onSelect,
}: {
  id: Id | null;
  storeId: string;
  invoiceDate: string;
  onClose: () => void;
  onSelect: (items: Material[]) => void;
}) {
  const dialog = useRef<HTMLDialogElement>(null);
  const ready = Boolean(storeId && /^\d{4}-\d{2}-\d{2}$/.test(invoiceDate));
  const s = useMaterialLookup(id, storeId, invoiceDate, ready);
  const [selected, setSelected] = useState<Record<string, Material>>({});
  useEffect(() => {
    const el = dialog.current;
    if (el && !el.open) el.showModal();
    return () => {
      if (el?.open) el.close();
    };
  }, []);
  const chosen = Object.values(selected);
  function toggle(item: Material, checked: boolean) {
    setSelected((old) => {
      const next = { ...old };
      if (checked) next[String(item.id)] = item;
      else delete next[String(item.id)];
      return next;
    });
  }
  return (
    <dialog
      ref={dialog}
      aria-label="Підбір товарів"
      onCancel={(e) => {
        e.preventDefault();
        onClose();
      }}
      className="fixed inset-0 m-auto w-[94vw] max-w-3xl max-h-[90vh] overflow-y-auto rounded-xl border-0 bg-white p-5 shadow-xl backdrop:bg-slate-900/40"
    >
      <div className="flex justify-between items-center mb-4">
        <h2 className="font-semibold text-lg">Додати товари</h2>
        <button type="button" onClick={onClose} aria-label="Закрити" className="actn-btns">
          <X size={18} />
        </button>
      </div>
      <div className="relative">
        <Search size={17} className="absolute left-3 top-3 text-slate-400" />
        <input
          autoFocus
          value={s.query}
          maxLength={255}
          onChange={(e) => s.setQuery(e.target.value)}
          placeholder="Назва або артикул товару"
          className="w-full rounded-lg border-slate-200 pl-10 text-sm focus:border-teal-500 focus:ring-teal-500"
        />
      </div>
      {!s.stockAware && (
        <p className="mt-2 text-xs text-slate-500">
          Пошук у довіднику роздрібних товарів. Наявність на складі перевіряється перед проведенням.
        </p>
      )}
      <div className="max-h-[48vh] overflow-y-auto divide-y divide-slate-100 mt-3">
        {s.loading ? (
          <p className="p-3 text-sm text-slate-500">Пошук...</p>
        ) : s.error ? (
          <p role="alert" className="p-3 text-sm text-rose-600">
            Не вдалося виконати пошук.
          </p>
        ) : s.items.length === 0 ? (
          <p className="p-3 text-sm text-slate-500">
            {s.query.trim().length < 2 ? 'Введіть щонайменше 2 символи' : 'Товарів не знайдено'}
          </p>
        ) : (
          s.items.map((item) => (
            <label key={item.id} className="flex items-center gap-3 p-3 hover:bg-slate-50">
              <input
                type="checkbox"
                checked={!!selected[String(item.id)]}
                onChange={(e) => toggle(item, e.target.checked)}
                className="rounded border-slate-300 text-teal-600 focus:ring-teal-500"
              />
              <span className="flex-1 min-w-0">
                <span className="block font-medium text-sm">{item.name}</span>
                {item.articul && (
                  <span className="block text-xs text-slate-500 mt-1">{item.articul}</span>
                )}
              </span>
              <span className="shrink-0 text-right text-sm">
                <span className="block font-medium">{item.retail_price ?? '—'} ₴</span>
                {item.available_qty != null && (
                  <span className="block text-xs text-slate-500">
                    Доступно: {wholeQuantity(item.available_qty)} {item.unit_name ?? ''}
                  </span>
                )}
              </span>
            </label>
          ))
        )}
      </div>
      {chosen.length > 0 && (
        <div className="flex flex-wrap gap-2 mt-4">
          {chosen.map((item) => (
            <button
              key={item.id}
              type="button"
              onClick={() => toggle(item, false)}
              className="inline-flex items-center gap-1 rounded bg-teal-50 text-teal-800 text-xs px-2 py-1"
            >
              {item.name}
              <X size={12} />
            </button>
          ))}
        </div>
      )}
      <div className="flex justify-between items-center border-t border-slate-100 pt-4 mt-4">
        <span className="text-sm text-slate-500">Обрано: {chosen.length}</span>
        <button
          type="button"
          disabled={!chosen.length}
          onClick={() => onSelect(chosen)}
          className="rounded-lg bg-teal-600 hover:bg-teal-700 text-white px-4 py-2 text-sm font-medium disabled:opacity-50"
        >
          Додати обрані
        </button>
      </div>
    </dialog>
  );
}

export function PatientPicker({
  id,
  patient,
  onSelect,
  disabled,
}: {
  id: Id | null;
  patient: Patient | null;
  onSelect: (patient: Patient | null) => void;
  disabled: boolean;
}) {
  const t = useCopy();
  const patientUrl = urls.patients();
  const s = useSearch<Patient>(patientUrl, { id }, !disabled && !patient);
  return (
    <div className="relative">
      <label className="block text-sm font-medium text-slate-700" htmlFor="outgoing-patient-search">
        {t.patient}
      </label>
      {patient ? (
        <div className="flex gap-2 items-center">
          <input
            id="outgoing-patient-search"
            className={inputClass}
            readOnly
            value={patient.name}
          />
          <button
            className={secondary}
            type="button"
            disabled={disabled}
            onClick={() => {
              onSelect(null);
              s.setQuery('');
            }}
          >
            {t.clear}
          </button>
        </div>
      ) : (
        <>
          <input
            id="outgoing-patient-search"
            className={inputClass}
            type="search"
            value={s.query}
            disabled={disabled || !patientUrl}
            placeholder={patientUrl ? t.patientSearch : 'Не обрано'}
            title={!patientUrl ? 'Маршрут пошуку пацієнтів не підключено' : undefined}
            autoComplete="off"
            onChange={(e) => s.setQuery(e.target.value)}
          />
          {s.valid && (
            <div
              className="absolute z-20 left-0 right-0 mt-1 border border-slate-200 rounded-lg bg-white shadow-lg max-h-56 overflow-y-auto"
              aria-live="polite"
            >
              {s.loading ? (
                <p className="p-2 text-sm">{t.searching}</p>
              ) : s.error ? (
                <p className="p-2 text-sm text-red-600">{t.searchError}</p>
              ) : s.items.length === 0 ? (
                <p className="p-2 text-sm">{t.noResults}</p>
              ) : (
                s.items.map((item) => (
                  <button
                    key={item.id}
                    type="button"
                    disabled={disabled}
                    className="w-full text-left flex justify-between gap-2 px-3 py-2 border-b border-slate-100 last:border-0 hover:bg-slate-50"
                    onClick={() => {
                      onSelect(item);
                      s.setQuery('');
                    }}
                  >
                    <span>{item.name}</span>
                    {item.medical_card_no && (
                      <span className="text-xs opacity-70">{item.medical_card_no}</span>
                    )}
                  </button>
                ))
              )}
            </div>
          )}
        </>
      )}
    </div>
  );
}
