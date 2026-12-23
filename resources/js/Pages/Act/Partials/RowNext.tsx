import React, { useEffect, useRef, useState } from 'react';
import axios from 'axios';
import type { ActRow, ActCalculatedRow, ActPreviewResult, ActComponent } from '../types';
import { useActRows } from '../hooks/useActRows';

type RowsController = ReturnType<typeof useActRows>;
type SearchItem = { id: number; name: string; price?: string | number };
type TemplateItem = {
  id?: number;
  material_id?: number;
  product?: string;
  name?: string;
  material_name?: string;
  quantity?: string | number;
  base_quantity?: string | number;
  mark_up?: string | number | null;
};
interface Props {
  controller: RowsController;
  result: ActPreviewResult | null;
  pending?: boolean;
  disabled?: boolean;
  onLoadingChange?: (loading: boolean) => void;
}
const money = (value?: string | number | null) => (value == null ? '—' : `${value} ₴`);
const inputClass =
  'w-full px-3 py-2 rounded-xl bg-white text-[14px] border border-slate-200 text-slate-900 focus:outline-none focus:ring-2 focus:ring-teal-500 transition';
const deleteClass =
  'w-8 h-8 rounded-xl bg-red-50 text-red-500 hover:bg-red-100 flex items-center justify-center transition cursor-pointer mx-auto';
const addClass =
  'w-8 h-8 rounded-xl bg-teal-50 text-teal-600 hover:bg-teal-100 flex items-center justify-center transition cursor-pointer mx-auto';

function useSearch(endpoint: string, minimum: number) {
  const [items, setItems] = useState<SearchItem[]>([]);
  const [error, setError] = useState('');
  const request = useRef<AbortController | null>(null);
  function clear() {
    request.current?.abort();
    request.current = null;
    setItems([]);
    setError('');
  }
  useEffect(() => () => request.current?.abort(), []);
  async function search(value: string) {
    clear();
    if (value.trim().length < minimum) return;
    const current = new AbortController();
    request.current = current;
    try {
      const response = await axios.post<{ items: SearchItem[] }>(
        endpoint,
        { searchName: value },
        { signal: current.signal }
      );
      if (!current.signal.aborted) setItems(response.data.items ?? []);
    } catch {
      if (!current.signal.aborted) setError('Не вдалося виконати пошук.');
    }
  }
  return { items, error, search, clear };
}
function Results({ items, select }: { items: SearchItem[]; select: (item: SearchItem) => void }) {
  if (!items.length) return null;
  return (
    <div className="absolute left-0 right-0 z-50 mt-1 bg-white border border-slate-200 rounded-xl shadow-lg max-h-60 overflow-y-auto">
      <ul className="py-1">
        {items.map((item) => (
          <li key={item.id}>
            <button
              type="button"
              className="w-full text-left px-4 py-2 text-xs text-slate-700 hover:bg-teal-50 flex justify-between"
              onClick={() => select(item)}
            >
              <span className="font-medium">{item.name}</span>
              <span className="text-teal-600">{money(item.price)}</span>
            </button>
          </li>
        ))}
      </ul>
    </div>
  );
}
function Materials({
  row,
  calculated,
  controller,
  disabled,
}: {
  row: ActRow;
  calculated?: ActCalculatedRow;
  controller: RowsController;
  disabled: boolean;
}) {
  const [open, setOpen] = useState(false);
  const [query, setQuery] = useState('');
  const search = useSearch('/material/find', 1);
  return (
    <div className="w-full p-3 bg-white text-slate-700">
      <div className="bg-[#f0fdfa] py-2 px-2 font-semibold text-slate-800 mb-2 flex items-center justify-between">
        <span>Матеріали</span>
        <span>{money(calculated?.materials_amount)}</span>
      </div>
      <ul className="space-y-2">
        {row.components.map((component) => {
          const calc = calculated?.components.find((c) => c.material_id === component.material_id);
          return (
            <li key={component.material_id} className="act-comp-block">
              <div className="flex items-center justify-between gap-3">
                <div>
                  <span
                    className={`w-2 h-2 rounded-full inline-block mr-2 ${!calc ? 'bg-slate-300' : calc.has_shortage ? 'bg-red-500' : 'bg-emerald-500'}`}
                  />
                  <span className="font-medium">{component.material_name}</span>
                  {calc?.is_instrument && (
                    <span className="ml-2 text-xs bg-sky-50 text-sky-600">
                      Інструмент ({calc.expected_uses})
                    </span>
                  )}
                  {calc?.has_shortage && (
                    <div className="text-red-500 text-xs">Дефіцит: {calc.shortage_qty}</div>
                  )}
                </div>
                <div className="flex gap-1.5">
                  <input
                    aria-label="Кількість матеріалу"
                    disabled={disabled}
                    className="act-component-qty"
                    inputMode="decimal"
                    value={component.quantity}
                    onChange={(e) =>
                      controller.updateComponent(row.row_id, component.material_id, {
                        quantity: e.target.value.replace(',', '.'),
                      })
                    }
                  />
                  <button
                    disabled={disabled}
                    type="button"
                    className={deleteClass}
                    onClick={() => controller.removeComponent(row.row_id, component.material_id)}
                  >
                    <span className="material-symbols-outlined text-[18px]">delete</span>
                  </button>
                </div>
              </div>
              <div className="mt-2 pb-2 border-b border-slate-200 text-[13px] text-slate-500 flex flex-wrap justify-end items-center gap-2">
                <span>{money(calc?.average_unit_cost)} / од. закупка</span>
                <label className="inline-flex items-center gap-1 bg-slate-50 px-2 py-0.5 rounded-md border border-slate-200">
                  націнка:{' '}
                  <input
                    disabled={disabled}
                    inputMode="decimal"
                    className="w-16 text-center text-xs border rounded"
                    placeholder={calc?.mark_up ?? 'Авто'}
                    value={component.mark_up ?? ''}
                    onChange={(e) =>
                      controller.updateComponent(row.row_id, component.material_id, {
                        mark_up:
                          e.target.value === '' ? undefined : e.target.value.replace(',', '.'),
                      })
                    }
                  />{' '}
                  %
                </label>
                <span className="bg-slate-100 text-black px-1.5 py-0.5 rounded-md font-semibold">
                  {money(calc?.materials_amount)}
                </span>
              </div>
              {calc?.is_instrument && (
                <div className="mt-2 space-y-1">
                  {(calc.write_off_batches ?? []).map((batch, i) => {
                    if (typeof batch !== 'object' || batch === null || !('batch_id' in batch))
                      return null;
                    const batchId = Number(batch.batch_id);
                    if (!Number.isSafeInteger(batchId) || batchId < 1) return null;
                    const selected = component.broken_batch_ids ?? [];
                    return (
                      <label
                        key={`${batchId}-${i}`}
                        className="flex items-center gap-2 text-xs text-slate-600"
                      >
                        <input
                          type="checkbox"
                          disabled={disabled}
                          checked={selected.includes(batchId)}
                          onChange={(e) =>
                            controller.updateComponent(row.row_id, component.material_id, {
                              broken_batch_ids: e.target.checked
                                ? [...new Set([...selected, batchId])]
                                : selected.filter((id) => id !== batchId),
                            })
                          }
                        />
                        Зламано / списати інструмент (партія №{batchId})
                      </label>
                    );
                  })}
                </div>
              )}
              {(component.broken_batch_ids ?? [])
                .filter(
                  (id) =>
                    !(
                      calc?.is_instrument &&
                      calc.write_off_batches?.some(
                        (batch) =>
                          typeof batch === 'object' &&
                          batch !== null &&
                          'batch_id' in batch &&
                          Number(batch.batch_id) === id
                      )
                    )
                )
                .map((id) => (
                  <label key={id} className="mt-2 flex items-center gap-2 text-xs text-slate-600">
                    <input
                      type="checkbox"
                      disabled={disabled}
                      checked
                      onChange={() =>
                        controller.updateComponent(row.row_id, component.material_id, {
                          broken_batch_ids: (component.broken_batch_ids ?? []).filter(
                            (value) => value !== id
                          ),
                        })
                      }
                    />
                    Позначено до списання (партія №{id})
                  </label>
                ))}
              {!!calc?.batches?.length && (
                <details className="mt-2 text-teal-600">
                  <summary className="cursor-pointer">Партії ({calc.batches.length})</summary>
                  {calc.batches.map((batch, i) => (
                    <div key={i} className="pl-3 py-1 bg-slate-50 text-slate-600">
                      {typeof batch === 'object' && batch !== null
                        ? Object.entries(batch)
                            .filter(
                              ([key, value]) =>
                                [
                                  'batch_id',
                                  'arrived_at',
                                  'quantity',
                                  'price_per_unit',
                                  'raw_cost',
                                  'total',
                                ].includes(key) &&
                                (typeof value === 'string' || typeof value === 'number')
                            )
                            .map(([key, value]) => (
                              <span key={key} className="mr-3">
                                {key}: {String(value)}
                              </span>
                            ))
                        : null}
                    </div>
                  ))}
                </details>
              )}
            </li>
          );
        })}
      </ul>
      {!disabled && (
        <div className="relative mt-2">
          {!open ? (
            <button type="button" className="text-teal-600 text-sm" onClick={() => setOpen(true)}>
              + Додати матеріал
            </button>
          ) : (
            <>
              <input
                className={inputClass}
                value={query}
                placeholder="Пошук матеріалу"
                onChange={(e) => {
                  setQuery(e.target.value);
                  void search.search(e.target.value);
                }}
              />
              <Results
                items={search.items.filter(
                  (item) => !row.components.some((c) => c.material_id === Number(item.id))
                )}
                select={(item) => {
                  controller.addComponent(row.row_id, {
                    material_id: Number(item.id),
                    material_name: item.name,
                    quantity: '1',
                  });
                  search.clear();
                  setQuery('');
                  setOpen(false);
                }}
              />
              <button
                type="button"
                className="text-xs text-slate-500"
                onClick={() => {
                  search.clear();
                  setQuery('');
                  setOpen(false);
                }}
              >
                Скасувати
              </button>
              {search.error && <div className="text-red-500">{search.error}</div>}
            </>
          )}
        </div>
      )}
    </div>
  );
}
function ServiceRow({
  row,
  calculated,
  controller,
  disabled,
  last,
  pending,
  onLoadingChange,
}: {
  row: ActRow;
  calculated?: ActCalculatedRow;
  controller: RowsController;
  disabled: boolean;
  last: boolean;
  pending: boolean;
  onLoadingChange?: (loading: boolean) => void;
}) {
  const search = useSearch('/service/findService', 2);
  const request = useRef<AbortController | null>(null);
  const [loading, setLoading] = useState(false);
  const [error, setError] = useState('');
  useEffect(() => () => request.current?.abort(), []);
  useEffect(() => {
    onLoadingChange?.(loading);
    return () => {
      if (loading) onLoadingChange?.(false);
    };
  }, [loading, onLoadingChange]);
  async function select(item: SearchItem) {
    search.clear();
    request.current?.abort();
    const current = new AbortController();
    request.current = current;
    controller.clearService(row.row_id, item.name);
    setLoading(true);
    setError('');
    try {
      const response = await axios.post<{ items: TemplateItem[] }>(
        '/service/findServiceItems',
        { serviceId: item.id },
        { signal: current.signal }
      );
      if (current.signal.aborted) return;
      const components = new Map<number, ActComponent>();
      for (const material of response.data.items ?? []) {
        const id = Number(material.material_id ?? material.id);
        const quantity = String(material.quantity ?? material.base_quantity ?? '');
        if (!Number.isSafeInteger(id) || id < 1 || components.has(id))
          throw new Error('Некоректні або повторні матеріали послуги.');
        components.set(id, {
          material_id: id,
          material_name: material.material_name ?? material.product ?? material.name ?? `#${id}`,
          quantity,
          ...(material.mark_up == null ? {} : { mark_up: String(material.mark_up) }),
        });
      }
      controller.selectService(row.row_id, Number(item.id), item.name, [...components.values()]);
    } catch (e) {
      if (!current.signal.aborted)
        setError(e instanceof Error ? e.message : 'Не вдалося завантажити послугу.');
    } finally {
      if (!current.signal.aborted) setLoading(false);
    }
  }
  const locked = disabled || loading;
  const quantityLocked = locked || row.components.some(c =>
    c.base_quantity === undefined && calculated?.components.find(item => item.material_id === c.material_id)?.base_quantity === undefined
  );
  return (
    <>
    <tr className={row.pricing_id === null ? "border-b border-slate-100" : ""}>
      <td className="py-3 px-3 align-top w-full pl-0">
        <div className="relative">
          <input
            disabled={locked}
            className={inputClass}
            value={row.service_name}
            placeholder="Почніть вводити назву послуги..."
            onChange={(e) => {
              controller.clearService(row.row_id, e.target.value);
              setError('');
              void search.search(e.target.value);
            }}
          />
          <Results items={search.items} select={(item) => void select(item)} />
          {loading && <div className="text-xs">Завантаження послуги…</div>}
          {(error || search.error) && (
            <div className="text-red-500 text-xs">{error || search.error}</div>
          )}

        </div>
      </td>
      <td className="py-3 px-3 align-top w-qty">
        <div className="flex items-center justify-center">
          <div className="flex items-center bg-slate-100 rounded-xl p-1 border border-slate-200">
            {[-1, 0, 1].map((delta) =>
              delta === 0 ? (
                <input
                  key={delta}
                  aria-label="Кількість послуг"
                  disabled={quantityLocked}
                  type="number"
                  min={1}
                  max={99999999}
                  className="w-14 text-center bg-transparent font-bold text-slate-900 text-xs border-0"
                  value={row.quantity}
                  onChange={(e) =>
                    controller.setServiceQuantity(row.row_id, Number(e.target.value), calculated)
                  }
                />
              ) : (
                <button
                  key={delta}
                  disabled={quantityLocked}
                  type="button"
                  className="w-7 h-7 rounded-lg bg-white text-xs font-bold"
                  onClick={() => controller.setServiceQuantity(row.row_id, row.quantity + delta, calculated)}
                >
                  {delta < 0 ? '-' : '+'}
                </button>
              )
            )}
          </div>
        </div>
      </td>
      <td className="py-3 px-3 align-top w-price">
        <div className="px-3 py-2 text-center rounded-xl bg-slate-50/50 border border-slate-200 text-xs font-semibold min-w-[150px]">
          {pending ? '…' : money(calculated?.base_price)}
        </div>
      </td>
      <td className="py-3 px-3 align-top text-center font-semibold text-xs w-price whitespace-nowrap">
        {pending ? '…' : money(calculated?.total)}
      </td>
      <td className="py-3 px-2 align-top w-btn">
        {controller.rows.length > 1 && (
          <button
            disabled={locked}
            type="button"
            className={deleteClass}
            onClick={() => controller.removeRow(row.row_id)}
          >
            <span className="material-symbols-outlined text-[18px]">delete</span>
          </button>
        )}
      </td>
      <td className="py-3 px-2 align-top w-btn">
        {last && (
          <button disabled={locked} type="button" className={addClass} onClick={controller.addRow}>
            <span className="material-symbols-outlined text-[18px]">add</span>
          </button>
        )}
      </td>
    </tr>
    {row.pricing_id !== null && (
      <tr className="border-b border-slate-100">
        <td colSpan={6} className="w-full pb-3 align-top">
          <Materials
            row={row}
            calculated={calculated}
            controller={controller}
            disabled={locked}
          />
        </td>
      </tr>
    )}
    </>
  );
}
export default function ActRows({
  controller,
  result,
  pending = false,
  disabled = false,
  onLoadingChange,
}: Props) {
  return (
    <>
      {controller.rows.map((row, index) => (
        <ServiceRow
          key={row.row_id}
          row={row}
          calculated={result?.rows.find((r) => r.row_id === row.row_id)}
          controller={controller}
          disabled={disabled}
          pending={pending}
          last={index === controller.rows.length - 1}
          onLoadingChange={onLoadingChange}
        />
      ))}
    </>
  );
}
