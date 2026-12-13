import React from 'react';

export type MaterialType = 'material' | 'instrument' | 'kit';

interface Props {
  type: MaterialType;
  onTypeChange: (type: MaterialType) => void;
  errors?: {
    is_instrument?: string;
    is_kit?: string;
    expected_uses?: string;
  };
}

const options: {
  value: MaterialType;
  label: string;
  description: string;
}[] = [
  {
    value: 'material',
    label: 'Витратний матеріал',
    description: 'Облік за кількістю або об’ємом',
  },
  {
    value: 'instrument',
    label: 'Інструмент',
    description: 'Облік ресурсу використання',
  },
  {
    value: 'kit',
    label: 'Комплект',
    description: 'Набір окремих матеріалів та інструментів',
  },
];

export default function MaterialAccounting({
  type,
  onTypeChange,
  errors,
}: Props) {
  return (
    <div className="bg-white rounded-2xl border border-slate-200/80 p-4 shadow-xs space-y-3">
      <h2 className="text-sm font-bold uppercase tracking-wider text-slate-500">Тип обліку</h2>

      <div className="grid grid-cols-1 md:grid-cols-3 gap-3">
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

      {(errors?.is_instrument || errors?.is_kit) && (
        <p className="text-xs text-red-600">{errors.is_instrument || errors.is_kit}</p>
      )}


    </div>
  );
}
