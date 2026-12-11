import React, { useState } from 'react';
import { Head, Link, router } from '@inertiajs/react';
import { toast } from 'react-toastify';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { appLangSelector } from '@/Redux/Layout/selectors';
import Lang from 'lang.js';
import lngSalary from '../../Lang/Salary/translation';
import ListHeader from '../../Components/Common/ListHeader';

import {
  ArrowLeft,
  Building2,
  Settings2,
  Clock3,
  Calculator,
  CalendarClock,
  Save,
  Info,
  Check,
} from 'lucide-react';

import { SalaryFilial, SalaryBranchSettings, AdminTimeSource } from './types';
import { useSelector } from 'react-redux';
import lngCustomer from '@/Lang/Customer/translation';

interface Props {
  filial: SalaryFilial;
  branchSettings: SalaryBranchSettings;
}

interface SettingsForm {
  shift_minutes: string;
  deduct_material_cost: boolean;
  admin_time_source: AdminTimeSource;
}
interface ToggleProps {
  checked: boolean;
  onChange: (checked: boolean) => void;
  label: string;
}

const cardClass = `
    rounded-xl border border-gray-200
    p-4 sm:p-5
    dark:border-gray-700
`;

const inputClass = `
    w-full rounded-lg border border-gray-300
    bg-white px-3 py-2 text-sm
    dark:border-gray-600 dark:bg-gray-800
    focus:border-indigo-500 focus:ring-indigo-500
`;

const shiftOptions = [
  {
    value: '240',
    label: '4 години',
  },
  {
    value: '360',
    label: '6 годин',
  },
  {
    value: '480',
    label: '8 годин',
  },
];

const adminTimeOptions: {
  value: AdminTimeSource;
  label: string;
  description: string;
}[] = [
  {
    value: 'clinic_hours',
    label: 'За графіком роботи філії',
    description: 'Від часу відкриття до часу закриття клініки.',
  },
  {
    value: 'appointments',
    label: 'За фактичними прийомами',
    description: 'Від початку першого до завершення останнього прийому.',
  },
];

const formatMinutes = (value: string): string => {
  const number = Number(value);

  if (!Number.isInteger(number) || number <= 0 || number > 1440) {
    return 'Не визначено';
  }

  const hours = Math.floor(number / 60);
  const minutes = number % 60;

  return [hours > 0 ? `${hours} год` : '', minutes > 0 ? `${minutes} хв` : '']
    .filter(Boolean)
    .join(' ');
};

const formatMoney = (value: number): string =>
  new Intl.NumberFormat('uk-UA', {
    style: 'currency',
    currency: 'UAH',
    minimumFractionDigits: 2,
    maximumFractionDigits: 2,
  }).format(value);

interface SectionHeaderProps {
  icon: React.ReactNode;
  title: string;
  description: string;
}

const SectionHeader = ({ icon, title, description }: SectionHeaderProps) => (
  <div className="mb-5 flex items-start gap-3">
    <div
      className="
            shrink-0 rounded-lg
            bg-gray-100 p-3
            dark:bg-gray-800
        "
    >
      {icon}
    </div>
    <div className="flex-1">
      <div className="font-semibold">{title}</div>
      <p className="mt-1 text-sm text-gray-500">{description}</p>
    </div>
  </div>
);

const Toggle = ({ checked, onChange, label }: ToggleProps) => (
  <button
    type="button"
    role="switch"
    aria-checked={checked}
    aria-label={label}
    onClick={() => onChange(!checked)}
    className={`
            relative inline-flex h-6 w-11
            shrink-0 items-center rounded-full
            transition-colors
            ${checked ? 'bg-indigo-600' : 'bg-gray-300 dark:bg-gray-600'}
        `}
  >
    <span
      className={`
          inline-block h-4 w-4
          rounded-full bg-white shadow
          transition-transform
          ${checked ? 'translate-x-6' : 'translate-x-1'}
        `}
    />
  </button>
);

export default function Settings({ filial, branchSettings }: Props) {
  const appLang = useSelector(appLangSelector);
  const msg = new Lang({
    messages: lngSalary,
    locale: appLang,
  });
  const [data, setData] = useState<SettingsForm>({
    shift_minutes: String(branchSettings.shift_minutes),
    deduct_material_cost: branchSettings.deduct_material_cost,
    admin_time_source: branchSettings.admin_time_source,
  });

  const [customShift, setCustomShift] = useState(
    !shiftOptions.some((option) => option.value === String(branchSettings.shift_minutes))
  );
  const [processing, setProcessing] = useState(false);

  const [errors, setErrors] = useState<Record<string, string>>({});

  const update = <K extends keyof SettingsForm>(field: K, value: SettingsForm[K]) => {
    setData((previous) => ({
      ...previous,
      [field]: value,
    }));
  };

  const shiftValue = Number(data.shift_minutes);

  const validShift =
    data.shift_minutes !== '' &&
    Number.isInteger(shiftValue) &&
    shiftValue > 0 &&
    shiftValue <= 1440;

  const isDirty =
    Number(data.shift_minutes) !== Number(branchSettings.shift_minutes) ||
    data.deduct_material_cost !== branchSettings.deduct_material_cost ||
    data.admin_time_source !== branchSettings.admin_time_source;

  // Демонстраційний приклад.
  // Не використовується для фактичних нарахувань.

  const serviceAmount = 1000;
  const materialCost = 300;
  const employeePercent = 15;

  const calculationBase = data.deduct_material_cost ? serviceAmount - materialCost : serviceAmount;

  const exampleSalary = (calculationBase * employeePercent) / 100;

  const resetSettings = () => {
    setData({
      shift_minutes: String(branchSettings.shift_minutes),
      deduct_material_cost: branchSettings.deduct_material_cost,
      admin_time_source: branchSettings.admin_time_source,
    });

    setCustomShift(
      !shiftOptions.some((option) => option.value === String(branchSettings.shift_minutes))
    );
  };

  const saveSettings = () => {
    if (!validShift || !isDirty || processing) {
      return;
    }

    router.post(
      '/salary/settings',
      {
        shift_minutes: Number(data.shift_minutes),
        deduct_material_cost: data.deduct_material_cost,
        admin_time_source: data.admin_time_source,
      },
      {
        preserveScroll: true,
        preserveState: true,
        onStart: () => {
          setProcessing(true);
          setErrors({});
        },
        onSuccess: () => {
          toast.success('Налаштування оплати праці збережено');
        },
        onError: (validationErrors) => {
          setErrors(validationErrors);

          toast.error('Перевірте правильність налаштувань');
        },

        onFinish: () => {
          setProcessing(false);
        },
      }
    );
  };

  return (
    <AuthenticatedLayout header={<Head title="Налаштування оплати праці" />}>
      <Head title={msg.get('salary.title')} />
      <div className="mx-auto px-2 sm:px-4 mt-[30px]">
        <div className="flex items-start gap-2">
          <a
            className="mt-1 flex items-center justify-center w-9 h-9 rounded-xl bg-white text-slate-700 shadow-sm hover:bg-slate-50 hover:text-teal-700 transition-all border border-slate-200"
            href="/customers"
          >
            <svg
              xmlns="http://www.w3.org/2000/svg"
              width="24"
              height="24"
              viewBox="0 0 24 24"
              fill="none"
              stroke="currentColor"
              strokeWidth="2"
              strokeLinecap="round"
              strokeLinejoin="round"
              className="lucide lucide-arrow-left w-5 h-5"
              aria-hidden="true"
            >
              <path d="m12 19-7-7 7-7"></path>
              <path d="M19 12H5"></path>
            </svg>
          </a>
          <div>
            <div className="flex flex-col xl:flex-row xl:items-center justify-between gap-2 mt-1">
              <div>
                <h1 className="text-xl font-bold text-slate-900 tracking-tight">
                  {msg.get('salary.information')}
                </h1>
                <p className="text-sm text-slate-500 mt-0.5">
                  {msg.get('salary.information.descr')}
                </p>
              </div>
            </div>
          </div>
        </div>
        <div className="flex-1 max-w-[1780px] w-full mx-auto sm:px-6 lg:px-0 py-6 sm:py-8">
          <div className="bg-white rounded-2xl p-8 shadow-sm border border-slate-100 mb-6">
            {/* Загальна інформація */}
            <div
              className="
                    mb-5 flex items-start gap-3
                    rounded-xl bg-gray-50 p-4
                    text-sm text-gray-500
                    dark:bg-gray-800
                "
            >
              <Info size={19} className="shrink-0" />

              <div>
                Загальні налаштування діють у межах поточної філії. Індивідуальні умови
                співробітника мають пріоритет, якщо їх визначено.
              </div>
            </div>

            <div className="space-y-5">
              {/* Тривалість зміни */}
              <section className={cardClass}>
                <SectionHeader
                  icon={<Clock3 size={22} />}
                  title="Нормативна тривалість зміни"
                  description="
                                Використовується за замовчуванням
                                для співробітників, яким не встановлено
                                індивідуальну тривалість зміни.
                            "
                />

                <div
                  className="
                            grid grid-cols-2 gap-3
                            sm:grid-cols-4
                        "
                >
                  {shiftOptions.map((option) => {
                    const selected = !customShift && data.shift_minutes === option.value;

                    return (
                      <button
                        key={option.value}
                        type="button"
                        aria-pressed={selected}
                        onClick={() => {
                          setCustomShift(false);

                          update('shift_minutes', option.value);
                        }}
                        className={`
                                            flex items-center
                                            justify-between gap-2
                                            rounded-lg border
                                            px-4 py-3 text-sm
                                            ${
                                              selected
                                                ? `
                                                        border-indigo-500
                                                        bg-indigo-50
                                                        text-indigo-700
                                                        dark:bg-indigo-950/30
                                                        dark:text-indigo-300
                                                    `
                                                : `
                                                        border-gray-200
                                                        dark:border-gray-700
                                                    `
                                            }
                                        `}
                      >
                        {option.label}

                        {selected && <Check size={16} />}
                      </button>
                    );
                  })}

                  <button
                    type="button"
                    aria-pressed={customShift}
                    onClick={() => setCustomShift(true)}
                    className={`
                                    flex items-center
                                    justify-between gap-2
                                    rounded-lg border
                                    px-4 py-3 text-sm
                                    ${
                                      customShift
                                        ? `
                                                border-indigo-500
                                                bg-indigo-50
                                                text-indigo-700
                                                dark:bg-indigo-950/30
                                                dark:text-indigo-300
                                            `
                                        : `
                                                border-gray-200
                                                dark:border-gray-700
                                            `
                                    }
                                `}
                  >
                    Інша тривалість
                    {customShift && <Check size={16} />}
                  </button>
                </div>

                {customShift && (
                  <div
                    className="
                                mt-4 max-w-xs
                            "
                  >
                    <label
                      htmlFor="shift_minutes"
                      className="
                                        mb-2 block text-sm
                                        text-gray-500
                                    "
                    >
                      Тривалість у хвилинах
                    </label>

                    <input
                      id="shift_minutes"
                      type="number"
                      min="1"
                      max="1440"
                      step="1"
                      value={data.shift_minutes}
                      aria-invalid={!validShift}
                      className={inputClass}
                      onChange={(e) => update('shift_minutes', e.target.value)}
                    />

                    {!validShift && (
                      <p
                        className="
                                        mt-2 text-xs text-red-500
                                    "
                      >
                        Вкажіть ціле число від 1 до 1440.
                      </p>
                    )}
                  </div>
                )}

                <div
                  className="
                            mt-4 text-sm text-gray-500
                        "
                >
                  Нормативна зміна:{' '}
                  <span
                    className="
                                font-medium text-gray-700
                                dark:text-gray-200
                            "
                  >
                    {formatMinutes(data.shift_minutes)}
                  </span>
                </div>
              </section>

              {/* Собівартість */}
              <section className={cardClass}>
                <SectionHeader
                  icon={<Calculator size={22} />}
                  title="Собівартість матеріалів"
                  description="
                                Визначає, чи потрібно вираховувати
                                фактичну собівартість матеріалів
                                із бази для розрахунку
                                відсоткової винагороди.
                            "
                />

                <div
                  className="
                            flex items-center
                            justify-between gap-4
                        "
                >
                  <div>
                    <div
                      className="
                                    text-sm font-medium
                                "
                    >
                      Вираховувати собівартість
                    </div>

                    <div
                      className="
                                    mt-1 text-xs text-gray-500
                                "
                    >
                      Загальне правило для філії
                    </div>
                  </div>

                  <Toggle
                    label="Вираховувати собівартість"
                    checked={data.deduct_material_cost}
                    onChange={(value) => update('deduct_material_cost', value)}
                  />
                </div>

                {/* Приклад */}
                <div
                  className="
                            mt-5 rounded-xl
                            bg-gray-50 p-4
                            dark:bg-gray-800/50
                        "
                >
                  <div
                    className="
                                mb-4 flex items-center
                                gap-2 text-xs font-medium
                                text-gray-500
                            "
                  >
                    <Info size={15} />
                    Демонстраційний приклад
                  </div>

                  <div
                    className="
                                space-y-3 text-sm
                            "
                  >
                    <div
                      className="
                                    flex justify-between gap-3
                                "
                    >
                      <span className="text-gray-500">Вартість послуги після знижки</span>

                      <span
                        className="
                                        shrink-0 font-medium
                                        tabular-nums
                                    "
                      >
                        {formatMoney(serviceAmount)}
                      </span>
                    </div>

                    <div
                      className="
                                    flex justify-between gap-3
                                "
                    >
                      <span className="text-gray-500">Собівартість матеріалів</span>

                      <span
                        className="
                                        shrink-0 tabular-nums
                                    "
                      >
                        {formatMoney(materialCost)}
                      </span>
                    </div>

                    <div
                      className="
                                    flex justify-between gap-3
                                "
                    >
                      <span className="text-gray-500">База для нарахування</span>

                      <span
                        className="
                                        shrink-0 font-medium
                                        tabular-nums
                                    "
                      >
                        {formatMoney(calculationBase)}
                      </span>
                    </div>

                    <div
                      className="
                                    flex justify-between gap-3
                                "
                    >
                      <span className="text-gray-500">Відсоток співробітника</span>

                      <span>{employeePercent}%</span>
                    </div>

                    <div
                      className="
                                    flex items-center
                                    justify-between gap-3
                                    border-t border-gray-200
                                    pt-4 dark:border-gray-700
                                "
                    >
                      <span className="font-medium">Винагорода</span>

                      <span
                        className="
                                        text-xl font-semibold
                                        tabular-nums
                                    "
                      >
                        {formatMoney(exampleSalary)}
                      </span>
                    </div>
                  </div>
                </div>
              </section>

              {/* Робочий час адміністратора */}
              <section className={cardClass}>
                <SectionHeader
                  icon={<CalendarClock size={22} />}
                  title="Облік робочого часу адміністратора"
                  description="
                                Визначає джерело даних
                                для розрахунку робочого часу
                                адміністратора.
                            "
                />

                <div className="space-y-3">
                  {adminTimeOptions.map((option) => {
                    const selected = data.admin_time_source === option.value;

                    return (
                      <label
                        key={option.value}
                        className={`
                                            flex cursor-pointer
                                            items-start gap-3
                                            rounded-lg border p-4
                                            ${
                                              selected
                                                ? `
                                                        border-indigo-500
                                                        bg-indigo-50/50
                                                        dark:bg-indigo-950/20
                                                    `
                                                : `
                                                        border-gray-200
                                                        dark:border-gray-700
                                                    `
                                            }
                                        `}
                      >
                        <input
                          type="radio"
                          name="admin_time_source"
                          value={option.value}
                          checked={selected}
                          onChange={() => update('admin_time_source', option.value)}
                          className="
                                                mt-1 text-indigo-600
                                                focus:ring-indigo-500
                                            "
                        />

                        <div className="flex-1">
                          <div
                            className="
                                                text-sm font-medium
                                            "
                          >
                            {option.label}
                          </div>

                          <div
                            className="
                                                mt-1 text-xs
                                                text-gray-500
                                            "
                          >
                            {option.description}
                          </div>

                          {option.value === 'clinic_hours' && filial.start_at && filial.end_at && (
                            <div
                              className="
                                                        mt-3 text-sm
                                                        font-medium
                                                    "
                            >
                              {filial.start_at.slice(0, 5)}

                              {' — '}

                              {filial.end_at.slice(0, 5)}
                            </div>
                          )}
                        </div>
                      </label>
                    );
                  })}
                </div>
              </section>
            </div>

            {/* Керування */}
            <div
              className="
                    mt-6 flex flex-col gap-3
                    border-t border-gray-200 pt-5
                    dark:border-gray-700
                    sm:flex-row sm:items-center
                    sm:justify-between
                "
            >
              <div
                className="
                        text-xs text-gray-500
                    "
              >
                {isDirty ? 'Є незбережені зміни' : 'Налаштування не змінено'}
              </div>

              <div
                className="
                        flex flex-wrap
                        justify-end gap-3
                    "
              >
                <button
                  type="button"
                  disabled={!isDirty || processing}
                  onClick={resetSettings}
                  className="
                                rounded-lg border
                                border-gray-300
                                px-4 py-2 text-sm
                                disabled:opacity-40
                                dark:border-gray-600
                            "
                >
                  Скасувати зміни
                </button>

                <button
                  type="button"
                  onClick={saveSettings}
                  disabled={processing || !isDirty || !validShift}
                  className="
                                inline-flex items-center
                                justify-center gap-2
                                rounded-lg bg-indigo-600
                                px-5 py-2 text-sm text-white
                                disabled:opacity-40
                            "
                >
                  <Save size={17} />

                  {processing ? 'Збереження...' : 'Зберегти налаштування'}
                </button>
              </div>
            </div>

            <p
              className="
                    mt-3 text-right text-xs text-gray-400
                "
            >
              Попередній перегляд. Збереження поки недоступне.
            </p>
          </div>
        </div>
      </div>
    </AuthenticatedLayout>
  );
}
