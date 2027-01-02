import React from 'react';
import { Minus, Plus } from 'lucide-react';

interface QuantityControlProps {
  value: string | number;
  onChange: React.ChangeEventHandler<HTMLInputElement>;
  onMinus: () => void;
  onPlus: () => void;
  name?: string;
  inputMode?: 'numeric' | 'decimal';
  disabled?: boolean;
  minusDisabled?: boolean;
  plusDisabled?: boolean;
}

const buttonClass =
  '!box-border !inline-flex !h-[30px] !w-[30px] !min-w-[30px] shrink-0 items-center justify-center !rounded-md !border-0 !bg-white !p-0 !text-slate-600 hover:!bg-slate-200 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-teal-500 disabled:cursor-not-allowed disabled:opacity-40';

export default function QuantityControl({
  value,
  onChange,
  onMinus,
  onPlus,
  name,
  inputMode = 'decimal',
  disabled = false,
  minusDisabled = false,
  plusDisabled = false,
}: QuantityControlProps) {
  return (
    <div className="!box-border !flex !h-[40px] !w-[136px] !min-w-[136px] mx-auto shrink-0 items-center gap-1 !rounded-lg !border !border-slate-200 !bg-slate-100 !p-1">
      <button
        type="button"
        className={buttonClass}
        aria-label="Зменшити кількість"
        disabled={disabled || minusDisabled}
        onClick={onMinus}
      >
        <Minus size={16} aria-hidden="true" />
      </button>

      <input
        type="text"
        name={name}
        inputMode={inputMode}
        aria-label="Кількість"
        className="!box-border !h-[30px] !w-0 !min-w-0 flex-1 !rounded-md !border-0 !bg-transparent !p-0 !text-center !text-sm !font-normal !leading-5 !text-slate-700 tabular-nums !shadow-none focus:!outline-none focus:!ring-1 focus:!ring-teal-500 disabled:opacity-40"
        value={value}
        disabled={disabled}
        onChange={onChange}
      />

      <button
        type="button"
        className={buttonClass}
        aria-label="Збільшити кількість"
        disabled={disabled || plusDisabled}
        onClick={onPlus}
      >
        <Plus size={16} aria-hidden="true" />
      </button>
    </div>
  );
}
