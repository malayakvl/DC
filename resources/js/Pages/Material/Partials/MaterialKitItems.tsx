import React from 'react';
import Lang from 'lang.js';
import lngMaterial from '../../../Lang/Material/translation';
import { useSelector } from 'react-redux';
import { appLangSelector } from '@/Redux/Layout/selectors';
import { TrashOffIcon } from 'lucide-react';

export interface KitItem {
  client_id: string;
  material_id?: number;
  name: string;
  articul: string;
  is_instrument: boolean;
  unit_id: number | string;
  quantity: number | string;
  expected_uses: number | string;
}
interface Props {
  items: KitItem[];
  onChange: (items: KitItem[]) => void;
  units: { id: number | string; name: string }[];
  errors: Record<string, string | undefined>;
}
const field =
  'w-full rounded-lg border-slate-300 text-sm focus:border-brand-500 focus:ring-brand-500 text-[13px]';

export default function MaterialKitItems({ items, onChange, units, errors }: Props) {
  const appLang = useSelector(appLangSelector);
  const msg = new Lang({
    messages: lngMaterial,
    locale: appLang,
  });
  const update = (index: number, patch: Partial<KitItem>) =>
    onChange(items.map((item, i) => (i === index ? { ...item, ...patch } : item)));
  const error = (index: number, key: string) => {
    const message = errors[`kit_items.${index}.${key}`];
    return message ? <p className="mt-1 text-xs text-red-600">{message}</p> : null;
  };
  const add = () =>
    onChange([
      ...items,
      {
        client_id: globalThis.crypto?.randomUUID?.() ?? `${Date.now()}-${Math.random()}`,
        name: '',
        articul: '',
        is_instrument: false,
        unit_id: '',
        quantity: 1,
        expected_uses: '',
      },
    ]);
  return (
    <div className="space-y-3">
      <div className="overflow-x-auto bg-[#f2fcfb] p-4">
        <table className="w-full min-w-[940px] text-sm text-left">
          <thead className="bg-slate-200 text-slate-500">
            <tr>
              <th className="p-2 w-[28%]">{msg.get('material.kit_name')}</th>
              <th className="p-2 w-[16%]">{msg.get('material.kit_articul')}</th>
              <th className="p-2">{msg.get('material.kit_acc_type')}</th>
              <th className="p-2">{msg.get('material.kit_unit')}</th>
              <th className="p-2 w-24">{msg.get('material.kit_qty')}</th>
              <th className="p-2 w-28">{msg.get('material.kit_uses')}</th>
              <th className="p-2" />
            </tr>
          </thead>
          <tbody>
            {items.map((item, index) => (
              <tr key={item.client_id} className="border-b border-slate-100 align-top">
                <td className="p-2">
                  <input
                    className={field}
                    aria-label={`Назва ${index + 1}`}
                    required
                    maxLength={255}
                    value={item.name}
                    onChange={(e) => update(index, { name: e.target.value })}
                    placeholder={msg.get('material.kit_name_placeholder')}
                  />
                  {error(index, 'name')}
                </td>
                <td className="p-2">
                  <input
                    className={field}
                    aria-label={`${msg.get('material.kit_articul')} ${index + 1}`}
                    maxLength={255}
                    value={item.articul}
                    onChange={(e) => update(index, { articul: e.target.value })}
                    placeholder={msg.get('material.kit_articul')}
                  />
                  {error(index, 'articul')}
                </td>
                <td className="p-2">
                  <select
                    className={field}
                    aria-label={`Тип ${index + 1}`}
                    value={item.is_instrument ? 'instrument' : 'material'}
                    onChange={(e) =>
                      update(index, {
                        is_instrument: e.target.value === 'instrument',
                        expected_uses: e.target.value === 'instrument' ? item.expected_uses : '',
                      })
                    }
                  >
                    <option value="material">{msg.get('material.kit_option_1')}</option>
                    <option value="instrument">{msg.get('material.kit_option_2')}</option>
                  </select>
                  {error(index, 'is_instrument')}
                </td>
                <td className="p-2">
                  <select
                    className={field}
                    aria-label={`${msg.get('material.kit_unit')} ${index + 1}`}
                    required
                    value={item.unit_id}
                    onChange={(e) => update(index, { unit_id: e.target.value })}
                  >
                    <option value="">{msg.get('material.kit_select')}</option>
                    {units
                      .filter((u) => Number(u.id) > 0)
                      .map((u) => (
                        <option key={u.id} value={u.id}>
                          {u.name}
                        </option>
                      ))}
                  </select>
                  {error(index, 'unit_id')}
                </td>
                <td className="p-2">
                  <input
                    className={field}
                    aria-label={`${msg.get('material.kit_qty')} ${index + 1}`}
                    type="number"
                    required
                    min={item.is_instrument ? 1 : 0.0001}
                    step={item.is_instrument ? 1 : 0.0001}
                    max={99999999.9999}
                    value={item.quantity}
                    onChange={(e) => update(index, { quantity: e.target.value })}
                  />
                  {error(index, 'quantity')}
                </td>
                <td className="p-2">
                  {item.is_instrument ? (
                    <input
                      className={field}
                      aria-label={`${msg.get('material.kit_uses')} ${index + 1}`}
                      type="number"
                      required
                      min={1}
                      step={1}
                      max={2147483647}
                      value={item.expected_uses}
                      onChange={(e) => update(index, { expected_uses: e.target.value })}
                    />
                  ) : (
                    <span className="block py-2 text-center text-slate-400">—</span>
                  )}
                  {error(index, 'expected_uses')}
                </td>
                <td className="p-2">
                  <button
                    type="button"
                    className="actn-btns"
                    aria-label={`${msg.get('material.kit_remove_row')} ${index + 1}`}
                    title="Видалити"
                    onClick={() => onChange(items.filter((_, i) => i !== index))}
                  >
                    <TrashOffIcon className="w-4 h-4" />
                  </button>
                </td>
              </tr>
            ))}
          </tbody>
        </table>
        {!items.length && (
          <p className="py-5 text-center text-sm text-slate-500">
            {msg.get('material.kit_add_title')}
          </p>
        )}
      </div>
      <div className="flex flex-wrap items-center justify-between gap-3">
        <button
          type="button"
          onClick={add}
          className="rounded-lg border border-brand-500 px-3 py-2 text-sm font-medium text-brand-600 hover:bg-brand-50"
        >
          + {msg.get('material.kit_add_title_small')}
        </button>
        <span className="text-xs text-slate-500">Кількість позицій: {items.length}</span>
      </div>
      {errors.kit_items && <p className="text-xs text-red-600">{errors.kit_items}</p>}
    </div>
  );
}
