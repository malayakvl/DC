import React, { useEffect, useRef, useState } from 'react';
import axios from 'axios';
import { Search, X } from 'lucide-react';
import { endpoints, jsonHeaders, qty, type Id, type Material } from './model';

type Props = {
  transferId: Id;
  excluded: string[];
  onClose: () => void;
  onSelect: (items: Material[]) => void;
};

export default function MaterialPicker({ transferId, excluded, onClose, onSelect }: Props) {
  const dialog = useRef<HTMLDialogElement>(null);
  const [query, setQuery] = useState('');
  const [items, setItems] = useState<Material[]>([]);
  const [selected, setSelected] = useState<Record<string, Material>>({});
  const [loading, setLoading] = useState(false);
  const [error, setError] = useState('');

  useEffect(() => {
    const el = dialog.current;
    if (el && !el.open) el.showModal();
    return () => {
      if (el?.open) el.close();
    };
  }, []);

  useEffect(() => {
    const controller = new AbortController();
    let active = true;
    const term = query.trim();

    setItems([]);
    setError('');
    setLoading(term.length >= 2);

    const timer = setTimeout(async () => {
      if (term.length < 2) return;

      try {
        const { data } = await axios.post<{ items: Material[] }>(
          endpoints.search(transferId),
          { searchName: term },
          { signal: controller.signal, headers: jsonHeaders }
        );
        if (active) setItems(data.items ?? []);
      } catch (e) {
        if (active)
          setError(
            axios.isAxiosError(e)
              ? e.response?.data?.message || 'Не вдалося виконати пошук.'
              : 'Не вдалося виконати пошук.'
          );
      } finally {
        if (active) setLoading(false);
      }
    }, 300);

    return () => {
      active = false;
      clearTimeout(timer);
      controller.abort();
    };
  }, [query, transferId]);

  const chosen = Object.values(selected).filter((item) => !excluded.includes(String(item.id)));

  function toggle(item: Material, checked: boolean) {
    const key = String(item.id);
    setSelected((old) => {
      const next = { ...old };
      if (checked) next[key] = item;
      else delete next[key];
      return next;
    });
  }

  return (
    <dialog
      ref={dialog}
      aria-label="Підбір матеріалів"
      onCancel={(e) => {
        e.preventDefault();
        onClose();
      }}
      className="fixed inset-0 m-auto w-[94vw] max-w-3xl max-h-[90vh] overflow-y-auto rounded-xl border-0 bg-white p-5 shadow-xl backdrop:bg-slate-900/40"
    >
      <div className="flex justify-between items-center mb-4">
        <h2 className="font-semibold text-lg">Додати матеріали та інструменти</h2>
        <button type="button" onClick={onClose} aria-label="Закрити" className="actn-btns">
          <X size={18} />
        </button>
      </div>
      <div className="relative">
        <Search size={17} className="absolute left-3 top-3 text-slate-400" />
        <input
          autoFocus
          value={query}
          maxLength={255}
          onChange={(e) => setQuery(e.target.value)}
          placeholder="Назва або артикул матеріалу"
          className="w-full rounded-lg border-slate-200 pl-10 text-sm focus:border-teal-500 focus:ring-teal-500"
        />
      </div>
      <div className="max-h-[48vh] overflow-y-auto divide-y divide-slate-100 mt-3">
        {loading ? (
          <p className="p-3 text-sm text-slate-500">Пошук...</p>
        ) : error ? (
          <p role="alert" className="p-3 text-sm text-red-600">
            {error}
          </p>
        ) : !items.length ? (
          <p className="p-3 text-sm text-slate-500">
            {query.trim().length < 2
              ? 'Введіть щонайменше 2 символи'
              : 'Нічого не знайдено на складі відправлення'}
          </p>
        ) : (
          items.map((item) => {
            const key = String(item.id);
            const alreadyAdded = excluded.includes(key);

            const details = [
              item.articul,
              item.producer_name,
              item.is_instrument
                ? 'Інструмент'
                : item.weight
                  ? `${item.weight} ${item.fact_unit_name ?? ''} / ${item.unit_name ?? ''}`
                  : null,
            ]
              .filter(Boolean)
              .join(' · ');

            return (
              <label key={key} className="flex items-center gap-3 p-3 hover:bg-slate-50">
                <input
                  type="checkbox"
                  disabled={alreadyAdded}
                  checked={alreadyAdded || !!selected[key]}
                  onChange={(e) => toggle(item, e.target.checked)}
                  className="rounded border-slate-300 text-teal-600 focus:ring-teal-500"
                />

                <span className="flex-1 min-w-0">
                  <span className="block font-medium text-sm">{item.name}</span>

                  {details && <span className="block text-xs text-slate-500 mt-1">{details}</span>}
                </span>

                <span className="shrink-0 text-right text-sm">
                  <span className="block font-medium">
                    {qty((item as any).fact_qty_free ?? item.fact_qty_left)} {item.fact_unit_name ?? ''}
                  </span>

                  <span className="block text-xs text-slate-500">
                    {alreadyAdded ? 'Вже додано' : `Партій: ${item.batches_count ?? '—'}`}
                  </span>
                </span>
              </label>
            );
          })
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
