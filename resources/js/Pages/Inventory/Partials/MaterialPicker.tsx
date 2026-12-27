import React, { useEffect, useState } from 'react';
import axios from 'axios';
export type CatalogMaterial = { id: number | string; name: string; articul: string | null; producer_name: string | null; weight: string | number | null; unit_name: string | null; fact_unit_name: string | null; is_instrument: boolean; expected_uses: number | string | null };
export default function MaterialPicker({ inventoryId, excluded, busy, onClose, onSelect }: { inventoryId: number | string; excluded: string[]; busy: boolean; onClose: () => void; onSelect: (items: CatalogMaterial[]) => void }) {
  const [query, setQuery] = useState('');
  const [items, setItems] = useState<CatalogMaterial[]>([]);
  const [selected, setSelected] = useState<Record<string, CatalogMaterial>>({});
  const [loading, setLoading] = useState(false);
  const [error, setError] = useState('');
  useEffect(() => {
    const controller = new AbortController();
    let active = true;
    setItems([]); setError(''); setLoading(query.trim().length >= 2);
    const timer = setTimeout(async () => {
      if (query.trim().length < 2) return;
      try {
        const response = await axios.post(`/inventory/${inventoryId}/materials/search`, { searchName: query.trim() }, { signal: controller.signal, headers: { Accept: 'application/json' } });
        if (active) setItems(response.data.items ?? []);
      } catch (e) { if (active) setError(axios.isAxiosError(e) ? e.response?.data?.message || 'Не вдалося виконати пошук.' : 'Не вдалося виконати пошук.'); }
      finally { if (active) setLoading(false); }
    }, 300);
    return () => { active = false; clearTimeout(timer); controller.abort(); };
  }, [query, inventoryId]);
  return <div className="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/40 p-4" onKeyDown={e => { if (e.key === 'Escape' && !busy) onClose(); }}>
    <section role="dialog" aria-modal="true" aria-label="Підбір матеріалів" className="bg-white rounded-xl shadow-xl w-full max-w-2xl p-5 space-y-4">
      <div className="flex justify-between items-center"><h2 className="font-semibold text-lg">Додати матеріали</h2><button type="button" disabled={busy} onClick={onClose} aria-label="Закрити">✕</button></div>
      <input autoFocus value={query} onChange={e => setQuery(e.target.value)} placeholder="Назва або артикул матеріалу" className="w-full rounded-lg border-slate-200 text-sm" />
      <div className="max-h-[45vh] overflow-y-auto divide-y divide-slate-100">
        {loading ? <p className="p-3 text-slate-500">Пошук...</p> : error ? <p role="alert" className="p-3 text-red-600">{error}</p> : !items.length ? <p className="p-3 text-slate-500">{query.trim().length < 2 ? 'Введіть щонайменше 2 символи' : 'Нічого не знайдено'}</p> : items.map(m => { const key = String(m.id); const disabled = excluded.includes(key); return <label key={key} className="flex gap-3 items-center p-3 hover:bg-slate-50"><input type="checkbox" disabled={busy || disabled} checked={disabled || !!selected[key]} onChange={e => setSelected(old => { const next = {...old}; if(e.target.checked) next[key] = m; else delete next[key]; return next; })}/><span className="flex-1"><span className="block font-medium text-sm">{m.name}</span><span className="block text-xs text-slate-500">{[m.articul,m.producer_name,m.weight ? `${m.weight} ${m.fact_unit_name ?? ''} / ${m.unit_name ?? ''}` : null,m.is_instrument ? `Ресурс: ${m.expected_uses ?? '—'}` : null].filter(Boolean).join(' · ')}</span></span>{disabled && <span className="text-xs text-slate-500">Вже додано</span>}</label>; })}
      </div>
      <div className="flex flex-wrap gap-2">{Object.values(selected).map(m => <button key={m.id} type="button" disabled={busy} className="rounded bg-teal-50 text-teal-800 text-xs px-2 py-1" onClick={() => setSelected(old => {const next={...old};delete next[String(m.id)];return next;})}>{m.name} ×</button>)}</div>
      <div className="flex justify-between items-center"><span className="text-sm text-slate-500">Обрано: {Object.keys(selected).length}</span><button type="button" disabled={busy || !Object.keys(selected).length} onClick={() => onSelect(Object.values(selected))} className="rounded-lg bg-teal-600 text-white px-4 py-2 text-sm disabled:opacity-50">Додати обрані</button></div>
    </section>
  </div>;
}
