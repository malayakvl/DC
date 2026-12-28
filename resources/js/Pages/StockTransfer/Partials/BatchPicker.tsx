import React, { useEffect, useRef, useState } from 'react';
import axios from 'axios';
import { X } from 'lucide-react';
import {
  endpoints,
  jsonHeaders,
  qty,
  money,
  date,
  normalizeQty,
  quantityUnits,
  selectedUnits,
  unitsText,
  validQuantity,
  type Id,
  type Row,
  type AvailableBatch,
  type BatchSelection,
} from './model';

type Props = {
  transferId: Id;
  row: Row;
  onClose: () => void;
  onSelect: (batches: BatchSelection[]) => void;
};

function normalizedUnits(units: number): string {
  const whole = Math.floor(units / 10000);
  const fraction = String(units % 10000).padStart(4, '0');
  return `${whole}.${fraction}`;
}

export default function BatchPicker({ transferId, row, onClose, onSelect }: Props) {
  const dialog = useRef<HTMLDialogElement>(null);
  const [items, setItems] = useState<AvailableBatch[]>([]);
  const [selected, setSelected] = useState<Record<string, BatchSelection>>(() =>
    Object.fromEntries(row.batches.map((b) => [String(b.batch_id), { ...b }]))
  );
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');

  useEffect(() => {
    const el = dialog.current;
    if (el && !el.open) el.showModal();
    return () => {
      if (el?.open) el.close();
    };
  }, []);

  useEffect(() => {
    let active = true;
    const controller = new AbortController();

    axios
      .get<{ items: AvailableBatch[] }>(endpoints.batches(transferId), {
        params: { material_id: row.material.id },
        signal: controller.signal,
        headers: jsonHeaders,
      })
      .then(({ data }) => {
        if (active) setItems(data.items ?? []);
      })
      .catch((e) => {
        if (active)
          setError(
            axios.isAxiosError(e)
              ? e.response?.data?.message || 'Не вдалося завантажити партії.'
              : 'Не вдалося завантажити партії.'
          );
      })
      .finally(() => {
        if (active) setLoading(false);
      });

    return () => {
      active = false;
      controller.abort();
    };
  }, [transferId, row.material.id]);

  const chosen = Object.values(selected);
  const required = quantityUnits(row.fact_qty);
  const current = selectedUnits(chosen);
  const byId = new Map(items.map((item) => [String(item.batch_id), item]));
  const missing = chosen.filter((b) => !byId.has(String(b.batch_id)));

  const isValid =
    !loading &&
    !error &&
    required !== null &&
    required > 0 &&
    chosen.length > 0 &&
    current === required &&
    chosen.every((b) => {
      const available = byId.get(String(b.batch_id));
      const value = quantityUnits(b.fact_qty);
      const left = available ? quantityUnits(available.fact_qty_left) : null;
      return (
        validQuantity(b.fact_qty, row.material.is_instrument) &&
        value !== null &&
        left !== null &&
        value <= left &&
        (!row.material.is_instrument || value === 10000)
      );
    });

  function remove(id: Id) {
    setSelected((old) => {
      const next = { ...old };
      delete next[String(id)];
      return next;
    });
  }

  function toggle(batch: AvailableBatch, checked: boolean) {
    const key = String(batch.batch_id);
    if (!checked) {
      remove(batch.batch_id);
      return;
    }

    setSelected((old) => {
      const used = selectedUnits(Object.values(old)) ?? 0;
      const left = quantityUnits(batch.fact_qty_left) ?? 0;
      const remaining = Math.max(0, (required ?? 0) - used);
      const initial = row.material.is_instrument ? 10000 : Math.min(left, remaining);
      return {
        ...old,
        [key]: {
          batch_id: batch.batch_id,
          fact_qty: initial > 0 ? normalizedUnits(initial) : '',
        },
      };
    });
  }

  return (
    <dialog
      ref={dialog}
      aria-label="Ручний підбір партій"
      onCancel={(e) => {
        e.preventDefault();
        onClose();
      }}
      className="fixed inset-0 m-auto w-[95vw] max-w-5xl max-h-[90vh] overflow-y-auto rounded-xl border-0 p-5 bg-white shadow-xl backdrop:bg-slate-900/40"
    >
      <div className="flex items-start justify-between gap-4 mb-4">
        <div>
          <h2 className="text-lg font-semibold">Підбір партій</h2>
          <p className="text-sm text-slate-600 mt-1">
            {row.material.name} · {qty(row.fact_qty)} {row.material.fact_unit_name ?? ''}
          </p>
        </div>
        <button type="button" aria-label="Закрити" onClick={onClose} className="actn-btns">
          <X size={18} />
        </button>
      </div>

      {loading && <p className="text-sm text-slate-500 py-4">Завантаження партій...</p>}
      {error && (
        <p role="alert" className="text-sm text-rose-700 py-3">
          {error}
        </p>
      )}
      {!loading && !error && !items.length && (
        <p className="text-sm text-slate-500 py-4">Доступні партії відсутні.</p>
      )}

      {!loading && !error && items.length > 0 && (
        <div className="max-h-[48vh] overflow-auto border border-slate-200 rounded-xl">
          <table className="data-table">
            <thead>
              <tr>
                <th>Партія</th>
                <th>Надходження</th>
                <th>Термін придатності</th>
                <th>Залишок</th>
                <th>Залишок ресурсу</th>
                <th>Вартість залишку</th>
                <th>Перемістити</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-slate-100 text-sm text-slate-800">
              {items.map((batch) => {
                const key = String(batch.batch_id);
                const selection = selected[key];
                const amount = selection ? quantityUnits(selection.fact_qty) : null;
                const left = quantityUnits(batch.fact_qty_left);
                const invalid =
                  !!selection && (amount === null || amount <= 0 || left === null || amount > left);
                return (
                  <tr key={key}>
                    <td>
                      <label className="inline-flex items-center gap-2">
                        <input
                          type="checkbox"
                          checked={!!selection}
                          onChange={(e) => toggle(batch, e.target.checked)}
                          className="rounded border-slate-300 text-teal-600 focus:ring-teal-500"
                          aria-label={`Обрати партію ${batch.batch_id}`}
                        />
                        <span>#{batch.batch_id}</span>
                      </label>
                    </td>
                    <td>{date(batch.arrived_at)}</td>
                    <td>{date(batch.expiry_date)}</td>
                    <td className="whitespace-nowrap">{qty(batch.fact_qty_left)}</td>
                    <td>{batch.instrument_history_unknown ? 'Невідомий' : qty(batch.uses_left)}</td>
                    <td>{money(batch.cost_left)}</td>
                    <td>
                      {selection ? (
                        <input
                          aria-label={`Кількість з партії ${batch.batch_id}`}
                          inputMode={row.material.is_instrument ? 'numeric' : 'decimal'}
                          readOnly={row.material.is_instrument}
                          value={selection.fact_qty}
                          aria-invalid={invalid}
                          onChange={(e) =>
                            setSelected((old) => ({
                              ...old,
                              [key]: { ...old[key], fact_qty: e.target.value },
                            }))
                          }
                          className={`w-28 rounded-lg text-sm ${invalid ? 'border-rose-400' : 'border-slate-200'}`}
                        />
                      ) : (
                        '—'
                      )}
                    </td>
                  </tr>
                );
              })}
            </tbody>
          </table>
        </div>
      )}

      {!loading && !error && missing.length > 0 && (
        <div className="rounded-lg border border-amber-200 bg-amber-50 p-3 text-sm text-amber-800 mt-3">
          <p>Раніше вибрані партії більше недоступні:</p>
          {missing.map((batch) => (
            <div className="flex justify-between items-center gap-2 mt-2" key={batch.batch_id}>
              <span>
                #{batch.batch_id} · {qty(batch.fact_qty)}
              </span>
              <button type="button" onClick={() => remove(batch.batch_id)} className="underline">
                Прибрати
              </button>
            </div>
          ))}
        </div>
      )}

      <div className="flex flex-wrap justify-between items-center gap-3 mt-4 pt-4 border-t border-slate-100">
        <div className="text-sm">
          <span className="text-slate-500">Обрано: </span>
          <span
            className={isValid ? 'font-semibold text-teal-700' : 'font-semibold text-slate-700'}
          >
            {current === null ? '—' : unitsText(current)} /{' '}
            {required === null ? '—' : unitsText(required)}
          </span>
          <span className="ml-1 text-slate-500">{row.material.fact_unit_name ?? ''}</span>
          {!loading && !error && chosen.length > 0 && !isValid && (
            <p className="text-xs text-rose-600 mt-1">
              Кількість і доступні залишки партій повинні збігатися з рядком.
            </p>
          )}
        </div>
        <div className="flex flex-wrap gap-2">
          <button
            type="button"
            onClick={() => onSelect([])}
            className="rounded-lg border border-slate-200 px-3 py-2 text-sm text-slate-700 hover:bg-slate-50"
          >
            Автопідбір
          </button>
          <button
            type="button"
            disabled={!isValid}
            onClick={() =>
              onSelect(
                chosen.map((batch) => ({ ...batch, fact_qty: normalizeQty(batch.fact_qty) }))
              )
            }
            className="rounded-lg bg-teal-600 hover:bg-teal-700 px-4 py-2 text-sm text-white font-medium disabled:opacity-50"
          >
            Застосувати вибір
          </button>
        </div>
      </div>
    </dialog>
  );
}
