import React from 'react';
import {
  Wallet,
  Clock3,
  Percent,
  Timer,
  Settings2,
  ChevronRight,
  CalendarDays,
  Info,
} from 'lucide-react';

import type { SalaryBranchSettings, SalaryContractForm } from '../types';

interface Props {
  data: SalaryContractForm;
  branchSettings: SalaryBranchSettings;
  onChange: (data: SalaryContractForm) => void;
  onOpenRates: () => void;
}

const inputClass = `
    w-full rounded-lg border border-gray-300
    bg-white px-3 py-2 text-sm
    dark:border-gray-600 dark:bg-gray-800
    focus:border-indigo-500 focus:ring-indigo-500
`;

const labelClass = `
    block mb-1.5 text-sm font-medium
    text-gray-700 dark:text-gray-300
`;

const cardClass = `
    rounded-xl border border-gray-200
    bg-white dark:bg-gray-800
    dark:border-gray-700
`;

interface ToggleProps {
  checked: boolean;
  onChange: (checked: boolean) => void;
  label: string;
}

function Toggle({ checked, onChange, label }: ToggleProps) {
  return (
    <button
      type="button"
      role="switch"
      aria-checked={checked}
      aria-label={label}
      onClick={() => onChange(!checked)}
      className={`
                relative inline-flex h-6 w-11 shrink-0
                cursor-pointer items-center rounded-full
                transition-colors duration-200
                focus-visible:outline-none
                focus-visible:ring-2
                focus-visible:ring-indigo-500
                ${checked ? 'bg-indigo-600' : 'bg-gray-300 dark:bg-gray-600'}
            `}
    >
      <span
        className={`
                    inline-block h-4 w-4 rounded-full
                    bg-white shadow transition-transform
                    ${checked ? 'translate-x-6' : 'translate-x-1'}
                `}
      />
    </button>
  );
}

interface PaymentOptionProps {
  icon: React.ReactNode;
  title: string;
  description: string;
  enabled: boolean;
  onToggle: (enabled: boolean) => void;
  children?: React.ReactNode;
}

function PaymentOption({
  icon,
  title,
  description,
  enabled,
  onToggle,
  children,
}: PaymentOptionProps) {
  return (
    <div className="p-4 sm:p-5">
      <div className="flex items-center gap-3">
        <div
          className="
                    flex h-11 w-11 shrink-0
                    items-center justify-center
                    rounded-xl bg-gray-100
                    text-gray-600
                    dark:bg-gray-700
                    dark:text-gray-300
                "
        >
          {icon}
        </div>

        <div className="min-w-0 flex-1">
          <div
            className="
                        text-sm font-semibold
                        text-gray-900 dark:text-gray-100
                    "
          >
            {title}
          </div>

          <div
            className="
                        mt-0.5 text-xs
                        text-gray-500 dark:text-gray-400
                    "
          >
            {description}
          </div>
        </div>

        <Toggle checked={enabled} onChange={onToggle} label={title} />
      </div>

      {enabled && children && <div className="mt-4 sm:pl-14">{children}</div>}
    </div>
  );
}

function formatMinutes(minutes: number): string {
  const hours = Math.floor(minutes / 60);
  const rest = minutes % 60;

  return [hours > 0 ? `${hours} год` : '', rest > 0 ? `${rest} хв` : ''].filter(Boolean).join(' ');
}

export default function SalaryConditions({ data, branchSettings, onChange, onOpenRates }: Props) {
  const update = (values: Partial<SalaryContractForm>) => {
    onChange({
      ...data,
      ...values,
    });
  };

  const fixedEnabled = data.fixed_salary_period !== null;

  const hourlyEnabled = data.hourly_rate !== '';

  const overtimeEnabled = data.overtime_rate !== '';

  const customShiftEnabled = data.shift_minutes !== '';

  const inheritedCostLabel = branchSettings.deduct_material_cost ? 'Так' : 'Ні';

  return (
    <div className="space-y-6">
      {/* Система оплати праці */}

      <section>
        <h2
          className="
                    mb-3 text-base font-semibold
                    text-gray-900 dark:text-gray-100
                "
        >
          Система оплати праці
        </h2>

        <div
          className={`
                    ${cardClass}
                    divide-y divide-gray-200
                    dark:divide-gray-700
                `}
        >
          {/* Фіксована ставка */}

          <PaymentOption
            icon={<Wallet size={21} />}
            title="Фіксована ставка"
            description="Оплата за місяць або зміну"
            enabled={fixedEnabled}
            onToggle={(enabled) => {
              update({
                fixed_salary: enabled ? '0' : '',
                fixed_salary_period: enabled ? 'month' : null,
              });
            }}
          >
            <div
              className="
                            grid grid-cols-1
                            gap-4 sm:grid-cols-2
                        "
            >
              <div>
                <label className={labelClass}>Розмір ставки, грн</label>

                <input
                  type="number"
                  min="0"
                  step="0.01"
                  value={data.fixed_salary}
                  className={inputClass}
                  onChange={(e) =>
                    update({
                      fixed_salary: e.target.value,
                    })
                  }
                />
              </div>

              <div>
                <label className={labelClass}>Період</label>

                <select
                  className={inputClass}
                  value={data.fixed_salary_period ?? 'month'}
                  onChange={(e) =>
                    update({
                      fixed_salary_period: e.target.value as 'month' | 'shift',
                    })
                  }
                >
                  <option value="month">Місяць</option>

                  <option value="shift">Зміна</option>
                </select>
              </div>
            </div>
          </PaymentOption>

          {/* Погодинна оплата */}

          <PaymentOption
            icon={<Clock3 size={21} />}
            title="Погодинна оплата"
            description="За фактично відпрацьований час"
            enabled={hourlyEnabled}
            onToggle={(enabled) =>
              update({
                hourly_rate: enabled ? '0' : '',
              })
            }
          >
            <div className="max-w-sm">
              <label className={labelClass}>Вартість години, грн</label>

              <input
                type="number"
                min="0"
                step="0.01"
                value={data.hourly_rate}
                className={inputClass}
                onChange={(e) =>
                  update({
                    hourly_rate: e.target.value,
                  })
                }
              />
            </div>
          </PaymentOption>

          {/* Відсоток від послуг */}

          <PaymentOption
            icon={<Percent size={21} />}
            title="Відсоток від послуг"
            description="Індивідуальні тарифи лікаря та асистента"
            enabled={data.service_percent_enabled}
            onToggle={(enabled) =>
              update({
                service_percent_enabled: enabled,
              })
            }
          >
            <button
              type="button"
              onClick={onOpenRates}
              className="
                                flex w-full items-center
                                justify-between gap-3
                                rounded-lg border
                                border-indigo-200
                                bg-indigo-50 px-4 py-3
                                text-sm font-medium
                                text-indigo-700
                                transition-colors
                                hover:bg-indigo-100
                                dark:border-indigo-800
                                dark:bg-indigo-950/30
                                dark:text-indigo-300
                            "
            >
              Налаштувати тарифи послуг
              <ChevronRight size={17} />
            </button>
          </PaymentOption>

          {/* Понаднормові години */}

          <PaymentOption
            icon={<Timer size={21} />}
            title="Оплата понаднормових годин"
            description="За час понад встановлену норму зміни"
            enabled={overtimeEnabled}
            onToggle={(enabled) =>
              update({
                overtime_rate: enabled ? '0' : '',
              })
            }
          >
            <div className="max-w-sm">
              <label className={labelClass}>Вартість понаднормової години, грн</label>

              <input
                type="number"
                min="0"
                step="0.01"
                value={data.overtime_rate}
                className={inputClass}
                onChange={(e) =>
                  update({
                    overtime_rate: e.target.value,
                  })
                }
              />
            </div>
          </PaymentOption>
        </div>
      </section>

      {/* Додаткові налаштування */}

      <section>
        <div className="mb-3 flex items-center gap-2">
          <Settings2 size={18} />

          <h2
            className="
                        text-base font-semibold
                        text-gray-900 dark:text-gray-100
                    "
          >
            Додаткові налаштування
          </h2>
        </div>

        <div
          className={`
                    ${cardClass}
                    divide-y divide-gray-200
                    dark:divide-gray-700
                `}
        >
          {/* Тривалість зміни */}

          <div className="p-4 sm:p-5">
            <div className="flex items-center gap-3">
              <div className="flex-1">
                <div className="text-sm font-medium">Тривалість зміни</div>

                <div
                  className="
                                    mt-1 text-xs
                                    text-gray-500
                                    dark:text-gray-400
                                "
                >
                  За налаштуваннями філіалу: {formatMinutes(branchSettings.shift_minutes)}
                </div>
              </div>

              <span className="text-xs text-gray-500">Індивідуальна</span>

              <Toggle
                checked={customShiftEnabled}
                label="Індивідуальна тривалість зміни"
                onChange={(enabled) =>
                  update({
                    shift_minutes: enabled ? String(branchSettings.shift_minutes) : '',
                  })
                }
              />
            </div>

            {customShiftEnabled && (
              <div className="mt-4 max-w-sm">
                <label className={labelClass}>Тривалість зміни, хв</label>

                <input
                  type="number"
                  min="1"
                  max="1440"
                  step="1"
                  className={inputClass}
                  value={data.shift_minutes}
                  onChange={(e) =>
                    update({
                      shift_minutes: e.target.value,
                    })
                  }
                />
              </div>
            )}
          </div>

          {/* Собівартість */}

          <div className="p-4 sm:p-5">
            <label className={labelClass}>Вирахування собівартості матеріалів</label>

            <select
              className={inputClass}
              value={
                data.deduct_material_cost === null
                  ? 'inherit'
                  : data.deduct_material_cost
                    ? 'yes'
                    : 'no'
              }
              onChange={(e) =>
                update({
                  deduct_material_cost:
                    e.target.value === 'inherit' ? null : e.target.value === 'yes',
                })
              }
            >
              <option value="inherit">За налаштуваннями філіалу ({inheritedCostLabel})</option>

              <option value="yes">Так, вираховувати</option>

              <option value="no">Ні, не вираховувати</option>
            </select>

            <div
              className="
                            mt-2 flex items-start gap-2
                            text-xs text-gray-500
                            dark:text-gray-400
                        "
            >
              <Info size={14} className="mt-0.5 shrink-0" />

              <span>
                Визначає, чи потрібно віднімати собівартість матеріалів від бази нарахування
                відсотків за послуги.
              </span>
            </div>
          </div>

          {/* Дата початку дії */}

          <div className="p-4 sm:p-5">
            <label
              className={`
                            ${labelClass}
                            flex items-center gap-2
                        `}
            >
              <CalendarDays size={16} />
              Дата початку дії умов оплати
            </label>

            <input
              type="date"
              className={`${inputClass} max-w-sm`}
              value={data.valid_from}
              onChange={(e) =>
                update({
                  valid_from: e.target.value,
                })
              }
            />

            <p
              className="
                            mt-2 text-xs text-gray-500
                            dark:text-gray-400
                        "
            >
              З цієї дати застосовуватимуться нові умови оплати праці.
            </p>
          </div>
        </div>
      </section>
    </div>
  );
}
