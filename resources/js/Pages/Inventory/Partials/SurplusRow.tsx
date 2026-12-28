import React, { useState } from 'react';
import type { CatalogMaterial } from './MaterialPicker';

type Id = string | number;
export type SurplusPayload = {
  id?: Id;
  material_id: Id;
  actual_qty: string;
  actual_fact_qty: string;
  cost_amount: string;
  expiry_date: string | null;
  instrument_state: string | null;
  uses_left: string | null;
  comment?: string | null;
};

export default function SurplusRow({ material, initial, busy, onSave, onCancel }: {
  material: CatalogMaterial;
  initial?: SurplusPayload;
  busy: boolean;
  onSave: (item: SurplusPayload) => void;
  onCancel: () => void;
}) {
  const [state, setState] = useState(initial?.instrument_state ?? 'new');
  const [qty, setQty] = useState(initial?.actual_qty ?? '1');
  const [fact, setFact] = useState(initial?.actual_fact_qty ?? String(material.is_instrument ? 1 : material.weight || 1));
  const [cost, setCost] = useState(initial?.cost_amount ?? '');
  const [uses, setUses] = useState(initial?.uses_left?.replace(/\.0+$/, '') ?? '');
  const [expiry, setExpiry] = useState(initial?.expiry_date?.slice(0, 10) ?? '');
  const [comment, setComment] = useState(initial?.comment ?? '');
  const [error, setError] = useState('');
  const instrument = material.is_instrument;
  const single = instrument && state !== 'new';
  const zero = instrument && (state === 'unknown' || (state === 'known' && uses !== '' && Number(uses) === 0));
  const cls = 'w-full rounded-lg border-slate-200 text-sm';
  const normalize = (v: string) => v.trim().replace(',', '.');

  function submit(e: React.FormEvent) {
    e.preventDefault();
    if (busy) return;
    const q = normalize(qty);
    const f = single ? '1' : normalize(fact);
    const c = zero ? '0' : normalize(cost);
    const u = normalize(uses).replace(/\.0+$/, '');
    if (!/^\d{1,8}(\.\d{1,4})?$/.test(q) || Number(q) <= 0 ||
        !/^\d{1,8}(\.\d{1,4})?$/.test(f) || Number(f) <= 0 ||
        !/^\d{1,14}(\.\d{1,2})?$/.test(c)) {
      setError('Вкажіть додатну кількість (до 4 знаків) та невід’ємну вартість (до 2 знаків після коми).');
      return;
    }
    if (instrument && (!Number.isInteger(Number(f)) || Number(f) > 10000)) {
      setError('Фактична кількість інструментів має бути цілим числом від 1 до 10000.');
      return;
    }
    if (instrument && state === 'known' && (!/^\d+$/.test(u) || (material.expected_uses != null && Number(u) > Number(material.expected_uses)))) {
      setError('Вкажіть цілий залишок використань у межах нормативного ресурсу.');
      return;
    }
    setError('');
    onSave({
      ...(initial?.id != null ? { id: initial.id } : {}),
      material_id: material.id, actual_qty: q, actual_fact_qty: f, cost_amount: c,
      expiry_date: expiry || null, instrument_state: instrument ? state : null,
      uses_left: instrument && state === 'known' ? u : null,
      comment: comment || null,
    });
  }

  return <form className="bg-white border border-teal-200 rounded-xl p-4 space-y-3" onSubmit={submit}>
    <div className="font-semibold">{initial ? 'Редагування партії' : 'Нова партія'} · {material.name}</div>
    <fieldset disabled={busy} className="grid grid-cols-2 lg:grid-cols-4 gap-3 text-sm">
      {instrument && <label>Стан<select className={cls} value={state} onChange={e => setState(e.target.value)}><option value="new">Новий</option><option value="known">Вживаний, ресурс відомий</option><option value="unknown">Ресурс невідомий</option></select></label>}
      <label>Кількість ({material.unit_name ?? 'уп.'})<input required inputMode="decimal" className={cls} value={qty} onChange={e => setQty(e.target.value)} /></label>
      <label>{instrument ? 'Фактична кількість інструментів' : `Фактична кількість (${material.fact_unit_name ?? 'од.'})`}<input required inputMode={instrument ? 'numeric' : 'decimal'} className={cls} value={single ? '1' : fact} readOnly={single} onChange={e => setFact(e.target.value)} /></label>
      {instrument && state === 'known' && <label>Залишилось використань<input required type="number" min="0" max={material.expected_uses == null ? undefined : Number(material.expected_uses)} step="1" className={cls} value={uses} onChange={e => setUses(e.target.value)} /></label>}
      {instrument && state === 'new' && <p>Нормативний ресурс: {material.expected_uses ?? '—'} на інструмент</p>}
      <label>Вартість усієї партії, ₴<input required inputMode="decimal" className={cls} value={zero ? '0' : cost} readOnly={zero} onChange={e => setCost(e.target.value)} /></label>
      <label>Термін придатності<input type="date" className={cls} value={expiry} onChange={e => setExpiry(e.target.value)} /></label>
      <label className="col-span-2">Коментар<input className={cls} value={comment} onChange={e => setComment(e.target.value)} /></label>
    </fieldset>
    {zero && <p className="text-xs text-slate-500">Фізичний залишок буде враховано без залишкової вартості та ресурсу.</p>}
    {error && <p role="alert" className="text-sm text-red-700">{error}</p>}
    <div className="flex justify-end gap-3"><button type="button" disabled={busy} onClick={onCancel}>Скасувати</button><button disabled={busy} className="rounded-lg bg-teal-600 text-white px-4 py-2 text-sm disabled:opacity-50">Зберегти партію</button></div>
  </form>;
}
