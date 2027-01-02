import React from 'react';
import { appLangSelector } from '@/Redux/Layout/selectors';
import Lang from 'lang.js';
import lngMaterial from '../../../Lang/Material/translation';
import { useSelector } from 'react-redux';

export type MaterialType = 'material' | 'instrument' | 'kit' | 'retail';

interface Props {
  type: MaterialType;
  onTypeChange: (type: MaterialType) => void;
  errors?: {
    is_instrument?: string;
    is_kit?: string;
    is_retail?: string;
    expected_uses?: string;
  };
}

export default function MaterialAccounting({ type, onTypeChange, errors }: Props) {
  const appLang = useSelector(appLangSelector);
  const msg = new Lang({
    messages: lngMaterial,
    locale: appLang,
  });

  const options: {
    value: MaterialType;
    label: string;
    description: string;
  }[] = [
    {
      value: 'material',
      label: msg.get('material.type1_label'),
      description: msg.get('material.type1_description'),
    },
    {
      value: 'instrument',
      label: msg.get('material.type2_label'),
      description: msg.get('material.type2_description'),
    },
    {
      value: 'kit',
      label: msg.get('material.type3_label'),
      description: msg.get('material.type3_description'),
    },
    {
      value: 'retail',
      label: msg.get('material.type4_label'),
      description: msg.get('material.type4_description'),
    },
  ];

  return (
    <div className="bg-white rounded-2xl border border-slate-200/80 p-4 shadow-xs space-y-3">
      <h2 className="text-sm font-bold uppercase tracking-wider text-slate-500 mt-1 mb-1 p-0">
        {msg.get('material.accounting_head_type')}
      </h2>

      <div className="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-4 gap-3">
        {options.map((option) => (
          <label
            key={option.value}
            className={`
              flex items-start gap-3 p-3 rounded-xl border
              cursor-pointer transition-colors
              ${
                type === option.value
                  ? 'border-brand-500 bg-brand-50'
                  : 'border-slate-200 bg-slate-50 hover:bg-slate-100'
              }
            `}
          >
            <input
              type="radio"
              name="material_type"
              value={option.value}
              checked={type === option.value}
              onChange={() => onTypeChange(option.value)}
              className="mt-1 text-brand-600 focus:ring-brand-500"
            />

            <div>
              <div className="text-sm font-semibold text-slate-800">{option.label}</div>

              <div className="text-xs text-slate-500 mt-0.5">{option.description}</div>
            </div>
          </label>
        ))}
      </div>

      {(errors?.is_instrument || errors?.is_kit || errors?.is_retail) && (
        <p className="text-xs text-red-600">
          {errors.is_instrument || errors.is_kit || errors?.is_retail}
        </p>
      )}
    </div>
  );
}
