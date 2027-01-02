import React, { useState } from 'react';
import { ChevronDown, ChevronRight, Minus, Plus, Trash2 } from 'lucide-react';
import { calculateLine, quantityStep, wholeQuantity, formatDate, type EditableRow, type SavedRow, type PreviewRow, type Errors } from './model';

const field = 'h-10 w-full min-w-0 rounded-lg border border-slate-200 bg-white px-3 text-sm font-normal text-slate-700 focus:border-teal-500 focus:ring-1 focus:ring-teal-500';

export default function Row({ row, saved, index, rate, preview, errors, editable, disabled, posted, showCost, onChange, onRemove }: {
  row: EditableRow;
  saved?: SavedRow;
  index: number;
  rate: string | number | null;
  preview?: PreviewRow;
  errors: Errors;
  editable: boolean;
  disabled: boolean;
  posted: boolean;
  showCost: boolean;
  onChange: (field: 'fact_qty' | 'price' | 'discount_amount', value: string) => void;
  onRemove: () => void;
}) {
  const [expanded, setExpanded] = useState(false);
  const sums = editable || !saved ? calculateLine(row, rate) : null;
  const line = editable || !saved ? sums : { net: saved.net_amount, tax: saved.tax_amount, total: saved.total };
  const batches = posted ? saved?.batches ?? [] : preview?.batches ?? [];
  const cost = posted ? saved?.cost_amount : preview?.cost_amount;
  const error = (key: string) => errors[`items.${index}.${key}`]?.[0];
  return <>
    <tr>
      <td className="min-w-[220px]" style={{ paddingLeft: '15px' }}>
        <div className="flex items-start gap-2">
          {batches.length > 0 && <button type="button" className="actn-btns shrink-0" aria-expanded={expanded}
            aria-label="Партії" onClick={() => setExpanded(v => !v)}>
            {expanded ? <ChevronDown size={16} /> : <ChevronRight size={16} />}
          </button>}
          <div className="min-w-0">
            <div className="font-medium break-words">{row.material_name}</div>
            {row.articul && <div className="text-xs text-slate-500 mt-1">{row.articul}</div>}
            {preview?.has_shortage && <p className="text-xs text-rose-600 mt-1">Недостатньо: {wholeQuantity(preview.shortage_qty)}</p>}
            {error('material_id') && <p className="text-xs text-rose-600">{error('material_id')}</p>}
          </div>
        </div>
      </td>
      <td className="w-[160px] min-w-[160px]">
        {editable ? <div className="inline-flex h-10 w-[136px] items-center gap-1 rounded-lg bg-slate-100 border border-slate-200 p-1">
          <button type="button" className="actn-btns h-8 w-8 shrink-0 bg-white disabled:opacity-40" aria-label="Зменшити кількість" disabled={disabled || row.fact_qty === '1'}
            onClick={() => onChange('fact_qty', quantityStep(row.fact_qty, -1))}><Minus size={16} /></button>
          <input type="text" inputMode="numeric" className="w-full min-w-0 border-0 bg-transparent text-center text-sm tabular-nums p-1 focus:ring-0" value={row.fact_qty}
            disabled={disabled} aria-label="Кількість" onChange={e => onChange('fact_qty',e.target.value)} />
          <button type="button" className="actn-btns h-8 w-8 shrink-0 bg-white disabled:opacity-40" aria-label="Збільшити кількість" disabled={disabled}
            onClick={() => onChange('fact_qty', quantityStep(row.fact_qty, 1))}><Plus size={16} /></button>
        </div> : <span className="tabular-nums">{wholeQuantity(row.fact_qty)}</span>}
        {error('fact_qty') && <p className="text-xs text-rose-600">{error('fact_qty')}</p>}
      </td>
      <td>{row.unit_name || '—'}</td>
      <td className="w-[140px] min-w-[140px]">
        {editable ? <input className={field + ' text-right tabular-nums'} inputMode="decimal" value={row.price} disabled={disabled}
          aria-label="Ціна без ПДВ" onChange={e => onChange('price',e.target.value.replace(',','.'))} /> : row.price}
        {error('price') && <p className="text-xs text-rose-600">{error('price')}</p>}
      </td>
      <td className="w-[130px] min-w-[130px]">
        {editable ? <input className={field + ' text-right tabular-nums'} inputMode="decimal" value={row.discount_amount} disabled={disabled}
          aria-label="Знижка" onChange={e => onChange('discount_amount',e.target.value.replace(',','.'))} /> : row.discount_amount}
        {error('discount_amount') && <p className="text-xs text-rose-600">{error('discount_amount')}</p>}
      </td>
      <td className="w-[120px] min-w-[120px] whitespace-nowrap text-right tabular-nums">{line?.net ?? '—'}</td>
      <td className="w-[120px] min-w-[120px] whitespace-nowrap text-right tabular-nums">{line?.tax ?? '—'}</td>
      <td className="w-[120px] min-w-[120px] whitespace-nowrap text-right tabular-nums font-medium">{line?.total ?? '—'}</td>
      {showCost && <td className="w-[120px] min-w-[120px] whitespace-nowrap text-right tabular-nums">{cost ?? '—'}</td>}
      {editable && <td><button type="button" title="Видалити" aria-label="Видалити" disabled={disabled}
        className="actn-btns hover:bg-rose-50 hover:text-rose-600 disabled:opacity-40" onClick={onRemove}><Trash2 size={16} /></button></td>}
    </tr>
    {expanded && batches.length > 0 && <tr className="bg-slate-50">
      <td className="p-3" colSpan={8 + Number(showCost) + Number(editable)}>
        <div className="ml-4 rounded-lg bg-white border border-slate-200 overflow-x-auto">
          <table className="data-table">
            <thead><tr><th>Партія</th><th>Кількість</th><th>Кількість упаковок</th><th>Придатний до</th><th>Собівартість</th></tr></thead>
            <tbody>{batches.map(b => <tr key={b.movement_id ?? b.batch_id}>
              <td>#{b.batch_id}</td><td>{wholeQuantity(b.fact_qty)}</td><td>{b.qty}</td><td>{formatDate(b.expiry_date) || '—'}</td><td>{b.cost_amount} ₴</td>
            </tr>)}</tbody>
          </table>
        </div>
      </td>
    </tr>}
  </>;
}
