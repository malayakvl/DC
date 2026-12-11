import React, { useMemo, useState } from 'react';
import { Search, ChevronDown, ChevronRight, Percent, Check, ListFilter, Info } from 'lucide-react';

import {
  SalaryCategory,
  SalaryPricing,
  SalaryServiceRatesForm,
  SalaryServiceRateForm,
} from '../types';

interface Props {
  categories: SalaryCategory[];
  pricings: SalaryPricing[];
  rates: SalaryServiceRatesForm;
  enabled: boolean;
  onChange: (rates: SalaryServiceRatesForm) => void;
}

type RateField = keyof SalaryServiceRateForm;

interface CategoryGroup {
  id: number;
  name: string;
  items: SalaryPricing[];
}

const emptyRate: SalaryServiceRateForm = {
  doctor_percent: '',
  assistant_percent: '',
};

const inputClass = `
    w-full rounded-lg border border-gray-300
    bg-white px-3 py-2 text-sm
    dark:border-gray-600 dark:bg-gray-800
    focus:border-indigo-500 focus:ring-indigo-500
`;

const isValidPercent = (value: string): boolean => {
  if (value === '') return true;

  const number = Number(value);

  return Number.isFinite(number) && number >= 0 && number <= 100;
};

interface PercentInputProps {
  value: string;
  onChange: (value: string) => void;
  label: string;
}

const PercentInput = ({ value, onChange, label }: PercentInputProps) => (
  <div className="relative">
    <input
      type="number"
      min="0"
      max="100"
      step="0.01"
      value={value}
      aria-label={label}
      placeholder="—"
      className={`${inputClass} pr-8`}
      onChange={(e) => {
        const nextValue = e.target.value;

        if (isValidPercent(nextValue)) {
          onChange(nextValue);
        }
      }}
    />

    <Percent
      size={14}
      className="
                pointer-events-none absolute
                right-3 top-1/2 -translate-y-1/2
                text-gray-400
            "
    />
  </div>
);

export default function SalaryServiceRates({
  categories,
  pricings,
  rates,
  enabled,
  onChange,
}: Props) {
  const [search, setSearch] = useState('');
  const [onlyConfigured, setOnlyConfigured] = useState(false);

  const [collapsed, setCollapsed] = useState<number[]>([]);

  const [bulkRates, setBulkRates] = useState<Record<number, SalaryServiceRateForm>>({});

  const getRate = (pricingId: number) => rates[pricingId] ?? emptyRate;

  const isConfigured = (pricingId: number) => {
    const rate = getRate(pricingId);

    return rate.doctor_percent !== '' || rate.assistant_percent !== '';
  };

  // Групуємо послуги за категоріями.
  const groups = useMemo<CategoryGroup[]>(() => {
    const categoryIds = new Set(categories.map((category) => category.id));

    const result = categories.map((category) => ({
      id: category.id,
      name: category.name,
      items: pricings.filter((pricing) => pricing.category_id === category.id),
    }));

    const uncategorized = pricings.filter(
      (pricing) => pricing.category_id === null || !categoryIds.has(pricing.category_id)
    );

    if (uncategorized.length > 0) {
      result.push({
        id: -1,
        name: 'Без категорії',
        items: uncategorized,
      });
    }

    return result.filter((group) => group.items.length > 0);
  }, [categories, pricings]);

  const configuredCount = pricings.filter((pricing) => isConfigured(pricing.id)).length;

  const searchValue = search.trim().toLowerCase();

  // Пошук не змінює самі тарифи.
  const visibleGroups = groups
    .map((group) => ({
      ...group,
      items: group.items.filter((pricing) => {
        const matchesSearch =
          pricing.name.toLowerCase().includes(searchValue) ||
          group.name.toLowerCase().includes(searchValue);

        return matchesSearch && (!onlyConfigured || isConfigured(pricing.id));
      }),
    }))
    .filter((group) => group.items.length > 0);

  const visibleCount = visibleGroups.reduce((sum, group) => sum + group.items.length, 0);

  const toggleCategory = (categoryId: number) => {
    setCollapsed((previous) =>
      previous.includes(categoryId)
        ? previous.filter((id) => id !== categoryId)
        : [...previous, categoryId]
    );
  };

  // Індивідуальний тариф послуги.
  const updateRate = (pricingId: number, field: RateField, value: string) => {
    if (!isValidPercent(value)) return;

    const nextRates = { ...rates };

    const nextRate = {
      ...getRate(pricingId),
      [field]: value,
    };

    if (nextRate.doctor_percent === '' && nextRate.assistant_percent === '') {
      delete nextRates[pricingId];
    } else {
      nextRates[pricingId] = nextRate;
    }

    onChange(nextRates);
  };

  // Значення для масового заповнення категорії.
  const updateBulkRate = (categoryId: number, field: RateField, value: string) => {
    if (!isValidPercent(value)) return;

    setBulkRates((previous) => ({
      ...previous,
      [categoryId]: {
        ...(previous[categoryId] ?? emptyRate),
        [field]: value,
      },
    }));
  };

  // Масове заповнення всієї категорії.
  const applyCategoryRates = (categoryId: number) => {
    const group = groups.find((item) => item.id === categoryId);

    const bulk = bulkRates[categoryId];

    if (!group || !bulk) return;

    if (bulk.doctor_percent === '' && bulk.assistant_percent === '') {
      return;
    }

    const hasOverwrite = group.items.some((pricing) => {
      const current = getRate(pricing.id);

      return (
        (bulk.doctor_percent !== '' &&
          current.doctor_percent !== '' &&
          current.doctor_percent !== bulk.doctor_percent) ||
        (bulk.assistant_percent !== '' &&
          current.assistant_percent !== '' &&
          current.assistant_percent !== bulk.assistant_percent)
      );
    });

    if (hasOverwrite && !window.confirm(`Замінити наявні тарифи в категорії «${group.name}»?`)) {
      return;
    }

    const nextRates = { ...rates };

    group.items.forEach((pricing) => {
      const current = getRate(pricing.id);

      nextRates[pricing.id] = {
        doctor_percent: bulk.doctor_percent !== '' ? bulk.doctor_percent : current.doctor_percent,

        assistant_percent:
          bulk.assistant_percent !== '' ? bulk.assistant_percent : current.assistant_percent,
      };
    });

    onChange(nextRates);
  };

  return (
    <div className="space-y-5">
      {/* Заголовок */}
      <div>
        <h3 className="text-lg font-semibold">Індивідуальні тарифи за послугами</h3>

        <p className="mt-1 text-sm text-gray-500">
          Встановіть відсоток винагороди співробітника за кожну виконану послугу.
        </p>
      </div>

      {!enabled && (
        <div
          className="
                    flex items-start gap-3 rounded-xl
                    border border-amber-200 bg-amber-50 p-4
                    text-sm text-amber-800
                    dark:border-amber-800
                    dark:bg-amber-950/30
                    dark:text-amber-300
                "
        >
          <Info size={18} className="shrink-0" />

          <div>
            Відсоткова оплата не активована. Тарифи можна налаштувати заздалегідь, але вони не
            застосовуватимуться до нарахувань.
          </div>
        </div>
      )}

      {/* Статистика */}
      <div className="grid grid-cols-3 gap-3">
        {[
          {
            label: 'Всього послуг',
            value: pricings.length,
          },
          {
            label: 'Налаштовано',
            value: configuredCount,
          },
          {
            label: 'Не налаштовано',
            value: pricings.length - configuredCount,
          },
        ].map((item) => (
          <div
            key={item.label}
            className="
                            rounded-xl border border-gray-200 p-4
                            dark:border-gray-700
                        "
          >
            <div className="text-2xl font-semibold">{item.value}</div>

            <div className="mt-1 text-xs text-gray-500">{item.label}</div>
          </div>
        ))}
      </div>

      {/* Пошук */}
      <div className="flex flex-col gap-3 sm:flex-row">
        <div className="relative flex-1">
          <Search
            size={18}
            className="
                            absolute left-3 top-1/2
                            -translate-y-1/2 text-gray-400
                        "
          />

          <input
            type="text"
            value={search}
            placeholder="Пошук послуги..."
            onChange={(e) => setSearch(e.target.value)}
            className={`${inputClass} pl-10`}
          />
        </div>

        <button
          type="button"
          aria-pressed={onlyConfigured}
          onClick={() => setOnlyConfigured(!onlyConfigured)}
          className={`
                        flex items-center justify-center
                        gap-2 rounded-lg border px-4 py-2 text-sm
                        ${
                          onlyConfigured
                            ? 'border-indigo-500 text-indigo-600'
                            : 'border-gray-300 dark:border-gray-600'
                        }
                    `}
        >
          <ListFilter size={16} />
          Лише налаштовані
        </button>
      </div>

      {/* Керування категоріями */}
      <div
        className="
                flex flex-wrap items-center
                justify-between gap-2 text-sm
            "
      >
        <span className="text-gray-500">Показано послуг: {visibleCount}</span>

        <div className="flex gap-4">
          <button type="button" className="text-indigo-600" onClick={() => setCollapsed([])}>
            Розгорнути всі
          </button>

          <button
            type="button"
            className="text-indigo-600"
            onClick={() => setCollapsed(groups.map((group) => group.id))}
          >
            Згорнути всі
          </button>
        </div>
      </div>

      {/* Категорії послуг */}
      <div className="space-y-3">
        {visibleGroups.map((group) => {
          const isOpen = searchValue !== '' || !collapsed.includes(group.id);

          const bulk = bulkRates[group.id] ?? emptyRate;

          const originalGroup = groups.find((item) => item.id === group.id)!;

          const categoryConfigured = originalGroup.items.filter((pricing) =>
            isConfigured(pricing.id)
          ).length;

          return (
            <div
              key={group.id}
              className="
                                overflow-hidden rounded-xl border
                                border-gray-200 dark:border-gray-700
                            "
            >
              {/* Заголовок категорії */}
              <button
                type="button"
                aria-expanded={isOpen}
                onClick={() => toggleCategory(group.id)}
                className="
                                    flex w-full items-center
                                    gap-3 bg-gray-50 p-4 text-left
                                    dark:bg-gray-800
                                "
              >
                {isOpen ? <ChevronDown size={18} /> : <ChevronRight size={18} />}

                <span className="flex-1 font-medium">{group.name}</span>

                <span className="text-xs text-gray-500">
                  {categoryConfigured}/{originalGroup.items.length}
                </span>
              </button>

              {isOpen && (
                <div className="p-4">
                  {/* Масове заповнення */}
                  <div
                    className="
                                        mb-4 rounded-lg
                                        bg-gray-50 p-3
                                        dark:bg-gray-800/50
                                    "
                  >
                    <div
                      className="
                                            mb-3 text-xs
                                            font-medium text-gray-500
                                        "
                    >
                      Встановити для всієї категорії ({originalGroup.items.length})
                    </div>

                    <div
                      className="
                                            grid grid-cols-2 gap-3
                                            sm:grid-cols-[1fr_1fr_auto]
                                            sm:items-end
                                        "
                    >
                      <div>
                        <label
                          className="
                                                    mb-1 block text-xs
                                                    text-gray-500
                                                "
                        >
                          Як лікар
                        </label>

                        <PercentInput
                          label="Тариф лікаря для категорії"
                          value={bulk.doctor_percent}
                          onChange={(value) => updateBulkRate(group.id, 'doctor_percent', value)}
                        />
                      </div>

                      <div>
                        <label
                          className="
                                                    mb-1 block text-xs
                                                    text-gray-500
                                                "
                        >
                          Як асистент
                        </label>

                        <PercentInput
                          label="Тариф асистента для категорії"
                          value={bulk.assistant_percent}
                          onChange={(value) => updateBulkRate(group.id, 'assistant_percent', value)}
                        />
                      </div>

                      <button
                        type="button"
                        disabled={bulk.doctor_percent === '' && bulk.assistant_percent === ''}
                        onClick={() => applyCategoryRates(group.id)}
                        className="
                                                    col-span-2 flex
                                                    items-center
                                                    justify-center gap-2
                                                    rounded-lg
                                                    bg-indigo-600
                                                    px-4 py-2
                                                    text-sm text-white
                                                    disabled:opacity-40
                                                    sm:col-span-1
                                                "
                      >
                        <Check size={16} />
                        Застосувати
                      </button>
                    </div>
                  </div>

                  {/* Заголовок таблиці */}
                  <div
                    className="
                                        hidden gap-4 border-b
                                        border-gray-200 pb-3
                                        text-xs font-medium
                                        text-gray-500
                                        dark:border-gray-700
                                        sm:grid
                                        sm:grid-cols-[minmax(0,1fr)_120px_120px]
                                    "
                  >
                    <span>Послуга</span>
                    <span>Як лікар, %</span>
                    <span>Як асистент, %</span>
                  </div>

                  {/* Послуги */}
                  <div
                    className="
                                        divide-y divide-gray-100
                                        dark:divide-gray-700
                                    "
                  >
                    {group.items.map((pricing) => {
                      const rate = getRate(pricing.id);

                      return (
                        <div
                          key={pricing.id}
                          className="
                                                        grid grid-cols-2
                                                        items-center
                                                        gap-3 py-3
                                                        sm:grid-cols-[minmax(0,1fr)_120px_120px]
                                                    "
                        >
                          <div
                            className="
                                                        col-span-2
                                                        flex items-center
                                                        gap-2 text-sm
                                                        sm:col-span-1
                                                    "
                          >
                            <span
                              className={`
                                                            h-2 w-2 shrink-0
                                                            rounded-full
                                                            ${
                                                              isConfigured(pricing.id)
                                                                ? 'bg-emerald-500'
                                                                : 'bg-gray-300'
                                                            }
                                                        `}
                            />

                            {pricing.name}
                          </div>

                          <div>
                            <label
                              className="
                                                            mb-1 block
                                                            text-xs
                                                            text-gray-500
                                                            sm:hidden
                                                        "
                            >
                              Як лікар
                            </label>

                            <PercentInput
                              label={`${pricing.name}: лікар`}
                              value={rate.doctor_percent}
                              onChange={(value) => updateRate(pricing.id, 'doctor_percent', value)}
                            />
                          </div>

                          <div>
                            <label
                              className="
                                                            mb-1 block
                                                            text-xs
                                                            text-gray-500
                                                            sm:hidden
                                                        "
                            >
                              Як асистент
                            </label>

                            <PercentInput
                              label={`${pricing.name}: асистент`}
                              value={rate.assistant_percent}
                              onChange={(value) =>
                                updateRate(pricing.id, 'assistant_percent', value)
                              }
                            />
                          </div>
                        </div>
                      );
                    })}
                  </div>
                </div>
              )}
            </div>
          );
        })}
      </div>

      {visibleGroups.length === 0 && (
        <div
          className="
                    rounded-xl border border-dashed
                    border-gray-300 py-12 text-center
                    dark:border-gray-600
                "
        >
          <Search size={28} className="mx-auto mb-3 text-gray-400" />

          <p className="text-sm text-gray-500">Послуг не знайдено</p>
        </div>
      )}

      {/* Пояснення */}
      <div
        className="
                flex items-start gap-3 rounded-lg
                bg-gray-50 p-4 text-xs text-gray-500
                dark:bg-gray-800
            "
      >
        <Info size={18} className="shrink-0" />

        <div className="space-y-1">
          <p>Порожнє поле — тариф не налаштовано.</p>

          <p>0% — тариф налаштовано, винагорода не нараховується.</p>

          <p>
            Відсоток розраховуватиметься від фактичної вартості виконаної послуги з урахуванням умов
            оплати співробітника.
          </p>
        </div>
      </div>
    </div>
  );
}
