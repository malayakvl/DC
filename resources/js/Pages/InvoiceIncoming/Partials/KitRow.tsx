import React, { useState } from 'react';
import { appLangSelector } from '@/Redux/Layout/selectors';
import Lang from 'lang.js';
import lngInvoiceOutgoing from '../../../Lang/InvoiceOutgoing/translation';
import { useSelector } from 'react-redux';


export interface KitItem {
  material_id: number;
  name: string;
  articul: string;
  quantity: string;
  unit_id: number;
  weightunit_id: number;
  is_instrument: boolean;
  expected_uses: number | null;
  expiry_date: string;
}
export interface KitData {
  product_id: number;
  product: string;
  price: string;
  is_kit: boolean;
  kit_items: KitItem[];
}
interface KitRowProps {
  item: KitData;
  unitsData: { id: number; name: string }[];
  onChange: (item: KitData) => void;
  onDelete: () => void;
  readOnly?: boolean;
}
export const allocateKitCost = (price: string, items: KitItem[]) => {
  const cents = Math.round(Number(price) * 100);
  const quantities = items.map((item) => Math.round(Number(item.quantity) * 10000));
  const totalQuantity = quantities.reduce((sum, q) => sum + q, 0);
  if (
    !Number.isSafeInteger(cents) ||
    cents < 0 ||
    !Number.isSafeInteger(totalQuantity) ||
    totalQuantity <= 0 ||
    !quantities.every((q) => Number.isSafeInteger(q) && q > 0)
  ) {
    return items.map((item) => ({ ...item, price: '0.00', total: '0.00' }));
  }
  const allocations = quantities.map((q, index) => {
    const numerator = BigInt(cents) * BigInt(q);
    const denominator = BigInt(totalQuantity);
    return { index, cents: Number(numerator / denominator), remainder: numerator % denominator };
  });
  const remaining = cents - allocations.reduce((sum, item) => sum + item.cents, 0);
  const sorted = [...allocations].sort((a, b) =>
    a.remainder === b.remainder ? a.index - b.index : a.remainder > b.remainder ? -1 : 1
  );
  for (let i = 0; i < remaining; i++) sorted[i].cents += 1;
  return items.map((item, index) => ({
    ...item,
    price: (allocations[index].cents / 100).toFixed(2),
    total: (allocations[index].cents / 100).toFixed(2),
  }));
};

const KitRow = ({ item, unitsData, onChange, onDelete, readOnly = false }: KitRowProps) => {
  const appLang = useSelector(appLangSelector);
  const msg = new Lang({
    messages: lngInvoiceOutgoing,
    locale: appLang,
  });

  const [expanded, setExpanded] = useState(true);
  const children = item.kit_items ?? [];
  const firstExpiry = children[0]?.expiry_date || '';
  const commonExpiry =
    firstExpiry && children.every((child) => child.expiry_date === firstExpiry) ? firstExpiry : '';
  const [bulkDraft, setBulkDraft] = useState<string | null>(null);
  const bulkExpiry = bulkDraft ?? commonExpiry;
  const allocated = allocateKitCost(item.price, children);
  const unitName = (id: number) =>
    unitsData?.find((unit) => Number(unit.id) === Number(id))?.name ?? '';
  const updateChild = (index: number, changes: Partial<KitItem>) => {
    if (!readOnly)
      onChange({
        ...item,
        kit_items: children.map((child, i) => (i === index ? { ...child, ...changes } : child)),
      });
  };
  const removeChild = (index: number) => {
    if (!readOnly) onChange({ ...item, kit_items: children.filter((_, i) => i !== index) });
  };
  const changeQuantity = (index: number, delta: number) => {
    const child = children[index];
    updateChild(index, {
      quantity: String(
        Math.max(
          child.is_instrument ? 1 : 0.0001,
          Number(((Number(child.quantity) || 0) + delta).toFixed(4))
        )
      ),
    });
  };
  const inputClass =
    'px-3 py-2 rounded-xl bg-white border border-slate-200 text-xs font-semibold text-slate-700 focus:outline-none focus:ring-2 focus:ring-teal-500/20';

  const invalid =
    !children.length ||
    children.some(
      (c) =>
        !Number.isFinite(Number(c.quantity)) ||
        Number(c.quantity) <= 0 ||
        (c.is_instrument && !Number.isInteger(Number(c.quantity)))
    );
  return (
    <tr className="border-b border-slate-100">
      <td colSpan={8} className="p-3">
        <div className="rounded-2xl border border-teal-200 bg-teal-50/30">
          <div className="flex flex-wrap items-center gap-3 p-4">
            <button
              type="button"
              aria-expanded={expanded}
              onClick={() => setExpanded(!expanded)}
              className="w-8 h-8 rounded-lg bg-white border border-slate-200 text-slate-600"
            >
              {expanded ? '⌄' : '›'}
            </button>
            <div className="flex-1 min-w-[200px]">
              <div className="text-[10px] uppercase tracking-wider font-bold text-teal-600">
                {msg.get('invoice_outgoing.kit')}
              </div>
              <div className="text-sm font-bold text-slate-800">{item.product}</div>
              <div className="text-xs text-slate-500">Позицій: {children.length}</div>
            </div>
            {!readOnly && (
              <div className="flex flex-col gap-1">
                <label className="text-[10px] font-semibold text-slate-500">
                  {msg.get('invoice_outgoing.mass_fill_tems_date')}
                  <input
                    type="date"
                    value={bulkExpiry}
                    onChange={(event) => setBulkDraft(event.target.value)}
                    className={`${inputClass} block mt-1`}
                  />
                </label>
                <button
                  type="button"
                  disabled={!bulkExpiry || !children.length}
                  onClick={() => {
                    if (readOnly || !bulkExpiry || !children.length) return;
                    onChange({
                      ...item,
                      kit_items: children.map((child) => ({ ...child, expiry_date: bulkExpiry })),
                    });
                    setBulkDraft(null);
                  }}
                  className="px-3 py-1.5 rounded-lg bg-teal-100 text-teal-800 text-xs font-semibold disabled:opacity-50 disabled:cursor-not-allowed"
                >
                  {msg.get('invoice_outgoing.apply_for_all')}
                </button>
              </div>
            )}
            <label className="flex flex-col gap-1 text-[10px] font-semibold text-slate-500">
              {msg.get('invoice_outgoing.kit_amount')}
              <input
                type="text"
                inputMode="decimal"
                value={item.price}
                readOnly={readOnly}
                className={`${inputClass} w-32 text-right`}
                onChange={(event) => {
                  const value = event.target.value.replace(',', '.');
                  if (!readOnly && /^\d*(\.\d{0,2})?$/.test(value))
                    onChange({ ...item, price: value });
                }}
              />
            </label>
            {!readOnly && (
              <button
                type="button"
                onClick={onDelete}
                className="px-3 py-2 rounded-lg bg-rose-50 text-rose-600 text-xs font-bold"
                title={msg.get('invoice_outgoing.remove_kit')}
              >
                ✕
              </button>
            )}
          </div>
          {expanded && (
            <div className="overflow-x-auto border-t border-teal-100">
              <table className="w-full text-xs">
                <thead className="bg-slate-50 text-slate-500">
                  <tr>
                    <th className="p-3 text-left">
                      {msg.get('invoice_outgoing.tbl_kit_material')}
                    </th>
                    <th className="p-3">{msg.get('invoice_outgoing.tbl_qty')}</th>
                    <th className="p-3">{msg.get('invoice_outgoing.tbl_kit_terms')}</th>
                    <th className="p-3 text-right">Сума</th>
                    <th className="p-3" />
                  </tr>
                </thead>
                <tbody className="bg-white">
                  {allocated.map((child, index) => (
                    <tr key={child.material_id} className="border-b border-slate-100">
                      <td className="p-3">
                        <div className="font-semibold text-slate-800">{child.name}</div>
                        <div className="text-[10px] text-slate-400">{child.articul}</div>
                        {child.is_instrument && (
                          <div className="text-[10px] text-teal-600">
                            Ресурс: {child.expected_uses} використань
                          </div>
                        )}
                      </td>
                      <td className="p-3">
                        <div className="flex items-center justify-center gap-2">
                          {!readOnly && (
                            <button
                              type="button"
                              onClick={() => changeQuantity(index, -1)}
                              className="w-7 h-7 rounded-lg bg-slate-100 font-bold"
                            >
                              −
                            </button>
                          )}
                          <input
                            type="text"
                            inputMode={child.is_instrument ? 'numeric' : 'decimal'}
                            value={
                              child.is_instrument && /^\d+\.0+$/.test(String(child.quantity))
                                ? String(child.quantity).split('.')[0]
                                : child.quantity
                            }
                            readOnly={readOnly}
                            className={`${inputClass} w-16 text-center`}
                            onChange={(event) => {
                              const value = event.target.value.replace(',', '.');
                              if ((child.is_instrument ? /^\d*$/ : /^\d*(\.\d{0,4})?$/).test(value))
                                updateChild(index, { quantity: value });
                            }}
                          />
                          {!readOnly && (
                            <button
                              type="button"
                              onClick={() => changeQuantity(index, 1)}
                              className="w-7 h-7 rounded-lg bg-slate-100 font-bold"
                            >
                              +
                            </button>
                          )}
                          <span className="text-slate-400">{unitName(child.weightunit_id)}</span>
                        </div>
                      </td>
                      <td className="p-3 text-center">
                        <input
                          type="date"
                          value={child.expiry_date || ''}
                          readOnly={readOnly}
                          className={inputClass}
                          onChange={(event) =>
                            updateChild(index, { expiry_date: event.target.value })
                          }
                        />
                      </td>
                      <td className="p-3 text-right font-bold text-teal-800">{child.total}</td>
                      <td className="p-3 text-center">
                        {!readOnly && (
                          <button
                            type="button"
                            onClick={() => removeChild(index)}
                            className="px-2 py-1 rounded-lg bg-rose-50 text-rose-600"
                            title="Видалити позицію"
                          >
                            ✕
                          </button>
                        )}
                      </td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
          )}
          {invalid && (
            <div className="p-4 text-center text-xs font-semibold text-rose-600">
              Перевірте склад та кількість. Проведення неможливе.
            </div>
          )}
          <div className="flex justify-between items-center p-4 border-t border-teal-100">
            <span className="text-xs font-semibold text-slate-500">Разом без ПДВ</span>
            <span className="text-lg font-bold text-teal-800">
              {(Number(item.price) || 0).toFixed(2)}
            </span>
          </div>
        </div>
      </td>
    </tr>
  );
};
export default KitRow;
