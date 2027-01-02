import React, { useEffect, useState, forwardRef, useImperativeHandle } from 'react';
import { useAppDispatch, useAppSelector } from '@/hooks';
import { emptyMaterialsAutocompleteAction, findMaterialAction } from '@/Redux/Material';
import { setInvoiceItems, setShowTableError } from '@/Redux/Incominginvoice';
import { invoiceTaxSelector } from '@/Redux/Incominginvoice/selectors';
import { searchResultMaterialsSelector } from '@/Redux/Material/selectors';

import { Minus, Plus, Trash2 } from 'lucide-react';

import KitRow, { allocateKitCost } from './KitRow';

export interface AddDynamicInputFieldsRef {
  addRow: () => void;
}

const field = 'h-10 w-full min-w-0 rounded-lg border border-slate-200 bg-white px-3 text-sm font-normal text-slate-700 focus:border-teal-500 focus:ring-1 focus:ring-teal-500';

let nextRowKey = 0;

const emptyRow = () => ({
  rowKey: ++nextRowKey,
  is_kit: false,
  kit_items: [],
  product_id: '',
  product: '',
  unit_id: '',
  fact_unit_id: '',
  quantity: '',
  pack_qty: '',
  fact_qty: '',
  price: '',
  total: 0,
  tax_amount: 0,
  expiry_date: '',
});

const calculateUnitPrice = (row: any): string => {
  const price = Number(row.price);
  const quantity = Number(row.quantity);

  if (
    row.price == null ||
    String(row.price).trim() === '' ||
    !Number.isFinite(price) ||
    !Number.isFinite(quantity) ||
    quantity <= 0
  ) {
    return '';
  }

  return (price / quantity).toFixed(2);
};

const calculateRowValues = (row: any, taxRate: number) => {
  const price = Number(row.price);
  const cents = Number.isFinite(price) ? Math.round((price + Number.EPSILON) * 100) : 0;
  return {
    ...row,
    total: cents / 100,
    tax_amount: Math.round((cents * taxRate) / 100) / 100,
    ...(row.is_kit ? { kit_items: allocateKitCost(String(row.price), row.kit_items ?? []) } : {}),
  };
};

const AddDynamicInputFields = forwardRef<AddDynamicInputFieldsRef, any>(
  ({ formRowData = null, unitsData, msg, readOnly = false }, ref) => {
    const dispatch = useAppDispatch();
    const searchResults = useAppSelector(searchResultMaterialsSelector);
    const documentTax = useAppSelector(invoiceTaxSelector);
    const taxRate = Number(documentTax?.split('_')[1]) || 0;
    const [activeRow, setActiveRow] = useState<number | null>(null);
    const [inputs, setInputs] = useState<any[]>(() =>
      (formRowData?.length ? formRowData : [emptyRow()]).map((row: any) => ({
        ...emptyRow(),
        ...row,
        product_id: row.product_id || row.material_id || '',
        unit_id: row.pack_unit_id ?? row.unit_id ?? '',
        fact_unit_id: row.fact_unit_id ?? (row.pack_unit_id != null ? row.unit_id : '') ?? '',
        quantity: row.quantity ?? row.qty ?? '',
        expiry_date: row.expiry_date ? String(row.expiry_date).slice(0, 10) : '',
      }))
    );

    // Redux отримує актуальні рядки, включно з початковими даними чернетки.
    useEffect(() => {
      dispatch(setInvoiceItems(inputs.map((row) => calculateRowValues(row, taxRate))));
    }, [dispatch, inputs, taxRate]);

    useEffect(() => {
      dispatch(emptyMaterialsAutocompleteAction());
    }, [dispatch]);

    const unitName = (id: any) =>
      unitsData?.find((unit: any) => String(unit.id) === String(id))?.name ?? '';

    const handleAddInput = () => {
      setActiveRow(null);
      dispatch(emptyMaterialsAutocompleteAction());
      dispatch(setShowTableError(false));
      setInputs((previous) => [...previous, emptyRow()]);
    };

    useImperativeHandle(ref, () => ({ addRow: handleAddInput }));

    const handleChange = (
      event: React.ChangeEvent<HTMLInputElement | HTMLSelectElement>,
      index: number
    ) => {
      const { name, value } = event.target;
      const numeric = ['quantity', 'fact_qty', 'price'].includes(name);
      const nextValue = numeric ? value.replace(',', '.') : value;
      if (numeric && !/^\d*(\.\d*)?$/.test(nextValue)) return;
      dispatch(setShowTableError(false));
      if (name === 'product') {
        setActiveRow(index);
        dispatch(emptyMaterialsAutocompleteAction());
        if (value.trim().length > 2) dispatch(findMaterialAction(value.trim()));
      }
      setInputs((previous) =>
        previous.map((row, i) =>
          i !== index
            ? row
            : {
                ...row,
                [name]: nextValue,
                ...(name === 'product'
                  ? {
                      product_id: '',
                      unit_id: '',
                      fact_unit_id: '',
                      pack_qty: '',
                      is_kit: false,
                      kit_items: [],
                    }
                  : {}),
              }
        )
      );
    };

    const handleQuantityChange = (index: number, delta: number) => {
      dispatch(setShowTableError(false));
      setInputs((previous) =>
        previous.map((row, i) =>
          i !== index
            ? row
            : {
                ...row,
                quantity: String(
                  Math.max(0.0001, Number(((Number(row.quantity) || 0) + delta).toFixed(4)))
                ),
              }
        )
      );
    };

    const handleDeleteInput = (index: number) => {
      setActiveRow(null);
      dispatch(emptyMaterialsAutocompleteAction());
      dispatch(setShowTableError(false));
      setInputs((previous) => previous.filter((_, i) => i !== index));
    };

    const renderSearchProducerResult = (index: any) => {
      if (searchResults.length > 0 && activeRow === index) {
        return (
          <div className="absolute left-0 right-0 z-50 mt-1 bg-white border border-slate-200 rounded-xl shadow-lg max-h-60 overflow-y-auto">
            <ul className="py-1">
              {searchResults.map((_res: any) => (
                <li
                  key={_res.id}
                  className="px-4 py-2 text-xs text-slate-700 hover:bg-teal-50 hover:text-teal-900 cursor-pointer transition-colors flex justify-between items-center"
                  onMouseDown={(e) => {
                    e.preventDefault(); // Предотвращаем потерю фокуса до клика

                    dispatch(emptyMaterialsAutocompleteAction());
                    setActiveRow(null);
                    const weight = Number(_res.weight);
                    const factQty = Number.isFinite(weight) && weight > 0 ? weight : 1;
                    const rawPrice = _res.price;
                    const purchasePrice =
                      rawPrice == null || rawPrice === ''
                        ? ''
                        : Number.isFinite(Number(rawPrice)) && Number(rawPrice) >= 0
                          ? Number(rawPrice).toFixed(2)
                          : '';
                    const updated = inputs.map((item: any, i: number) =>
                      i === index
                        ? calculateRowValues(
                            {
                              ...item,
                              product: _res.name,
                              is_kit: _res.is_kit === true,
                              kit_items:
                                _res.is_kit === true
                                  ? (_res.kit_items ?? []).map((child: any) => ({
                                      ...child,
                                      quantity: String(child.quantity),
                                      expiry_date: '',
                                    }))
                                  : [],
                              product_id: _res.id,
                              unit_id: _res.unit_id ?? '',
                              fact_unit_id: _res.weightunit_id ?? '',
                              pack_qty: _res.weight ?? '',
                              quantity: '1',
                              fact_qty: _res.is_kit === true ? '' : String(factQty),
                              price: purchasePrice,
                              expiry_date: '',
                            },
                            taxRate
                          )
                        : item
                    );
                    setInputs(updated);
                    dispatch(setShowTableError(false));
                  }}
                >
                  <span className="font-medium">
                    {_res.name}
                    {_res.is_kit === true && (
                      <span className="ml-2 text-teal-600 text-[10px]">
                        Комплект · {_res.kit_items?.length ?? 0}
                      </span>
                    )}
                  </span>
                  <span className="text-slate-400 text-[10px] ml-2">
                    {msg.get('invoice_incoming.provider')} {_res.producer_name}
                  </span>
                </li>
              ))}
            </ul>
          </div>
        );
      }
      return null;
    };

    return (
      <>
        {inputs.map((item: any, index: any) =>
          item.is_kit ? (
            <KitRow
              key={item.rowKey}
              item={item}
              unitsData={unitsData}
              readOnly={readOnly}
              onChange={(updated) => {
                dispatch(setShowTableError(false));
                setInputs((previous) =>
                  previous.map((row) => (row.rowKey === item.rowKey ? { ...row, ...updated } : row))
                );
              }}
              onDelete={() => {
                if (readOnly) return;
                setActiveRow(null);
                dispatch(emptyMaterialsAutocompleteAction());
                dispatch(setShowTableError(false));
                setInputs((previous) => {
                  const remaining = previous.filter((row) => row.rowKey !== item.rowKey);
                  return remaining.length ? remaining : [emptyRow()];
                });
              }}
            />
          ) : (
            <tr
              key={item.rowKey}
              className="border-b border-slate-100 hover:bg-slate-50/50 transition-colors"
            >
              {/* Назва матеріалу / Пошук */}
              <td className="py-3 px-3 relative min-w-[220px] align-top">
                <div className="flex flex-col gap-1">
                  <input
                    name="product"
                    className={field}
                    type="text"
                    placeholder="Почніть введення матеріалу..."
                    value={item.product || ''}
                    onBlur={() => setActiveRow(null)}
                    onChange={(event) => handleChange(event, index)}
                  />
                  {activeRow === index && renderSearchProducerResult(index)}
                  {Number(item.pack_qty) > 0 && (
                    <span className="text-[10px] text-slate-400">
                      Фасовка за довідником: {item.pack_qty} {unitName(item.fact_unit_id)} /{' '}
                      {unitName(item.unit_id)}
                    </span>
                  )}
                </div>
              </td>

              {/* Кількість */}
              <td className="py-3 px-3 align-top w-[160px] min-w-[160px]">
                <div className="flex items-center justify-center">
                  <div className="inline-flex h-10 w-[136px] items-center gap-1 rounded-lg bg-slate-100 border border-slate-200 p-1">
                    <button
                      type="button"
                      onClick={() => handleQuantityChange(index, -1)}
                      className="actn-btns h-8 w-8 shrink-0 bg-white"
                    >
                      <Minus size={16} />
                    </button>
                    <input
                      name="quantity"
                      inputMode="decimal"
                      className="w-full min-w-0 border-0 bg-transparent text-center text-sm tabular-nums p-1 focus:ring-0"
                      type="text"
                      value={item.quantity ?? ''}
                      onChange={(event) => handleChange(event, index)}
                    />
                    <button
                      type="button"
                      onClick={() => handleQuantityChange(index, 1)}
                      className="actn-btns h-8 w-8 shrink-0 bg-white"
                    >
                      <Plus size={16} />
                    </button>
                  </div>
                </div>
              </td>

              {/* Одиниця виміру */}
              <td className="py-3 px-3 whitespace-nowrap align-top w-[140px] min-w-[140px]">
                <select
                  name="unit_id"
                  value={item.unit_id || ''}
                  onChange={(event) => handleChange(event, index)}
                  className={field + " cursor-pointer"}
                >
                  <option value="">Одиниця...</option>
                  {unitsData?.map((unit: any) => (
                    <option key={unit.id} value={unit.id}>
                      {unit.name}
                    </option>
                  ))}
                </select>
              </td>

              {/* Фактична кількість */}
              <td className="py-3 px-3 text-center align-top pt-3 w-[170px] min-w-[170px]">
                <div className="flex items-center justify-center gap-1">
                  <input
                    className={field + " text-right tabular-nums"}
                    name="fact_qty"
                    inputMode="decimal"
                    title="Загальна фактична кількість отриманого матеріалу"
                    type="text"
                    value={item.fact_qty ?? ''}
                    onChange={(event) => handleChange(event, index)}
                  />
                  <span className="text-xs font-semibold text-slate-500 whitespace-nowrap">
                    {unitName(item.fact_unit_id) || (item.product_id ? 'Не задано' : '')}
                  </span>
                </div>
              </td>

              {/* Термін придатності (Expiry Date) */}
              <td className="py-3 px-3 text-center align-top pt-3 w-[160px] min-w-[160px]">
                <input
                  className={field + " tabular-nums"}
                  name="expiry_date"
                  type="date"
                  value={item.expiry_date || ''}
                  onChange={(event) => handleChange(event, index)}
                />
              </td>
              <td className="py-3 px-3 text-center align-top">
                <div className="flex flex-col items-center gap-1">
                  <input
                    className={field + " text-right tabular-nums"}
                    name="price"
                    inputMode="decimal"
                    type="text"
                    value={item.price ?? ''}
                    onChange={(event) => handleChange(event, index)}
                  />
                  <span className="text-[10px] text-slate-400 leading-tight">
                    {msg.get('invoice_incoming.position_cost_hint')}
                  </span>
                </div>
              </td>

              {/* Розрахункова ціна за одиницю закупівлі */}
              <td className="py-3 px-3 text-center align-top w-[140px] min-w-[140px]">
                <div className="flex h-10 items-center justify-end text-sm font-medium tabular-nums text-slate-700">
                  {calculateUnitPrice(item) || '—'}
                </div>
                <div className="mt-1 text-[10px] text-slate-400">{unitName(item.unit_id)}</div>
              </td>

              {/* Дії */}
              <td className="py-3 px-3 text-center align-top pt-3 w-[64px] min-w-[64px]">
                {inputs.length > 1 && (
                  <button
                    type="button"
                    onClick={() => handleDeleteInput(index)}
                    className="actn-btns hover:bg-rose-50 hover:text-rose-600"
                    title="Видалити"
                  >
                    <Trash2 size={16} />
                  </button>
                )}
              </td>
            </tr>
          )
        )}
      </>
    );
  }
);

AddDynamicInputFields.displayName = 'AddDynamicInputFields';

export default AddDynamicInputFields;
