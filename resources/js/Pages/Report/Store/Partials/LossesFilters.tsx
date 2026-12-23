import { Search, RotateCcw, FileBarChart } from 'lucide-react';
import { appLangSelector } from '@/Redux/Layout/selectors';
import Lang from 'lang.js';
import { useSelector } from 'react-redux';
import lngReport from '@/Lang/Report/translation';

import type { LossesFilters as Filters, StoreOption, CategoryOption, LossType } from '../Types';

interface Props {
  stores: StoreOption[];
  categories: CategoryOption[];
  filters: Filters;
  onChange: (filters: Partial<Filters>) => void;
  onReset: () => void;
  onApply: () => void;
  dirty: boolean;
  loading?: boolean;
  validPeriod: boolean;
}

const controlClass = `
  w-full h-10 px-3 rounded-lg
  border border-slate-200 bg-white
  text-sm text-slate-700
  focus:outline-none focus:ring-2
  focus:ring-teal-500/20 focus:border-teal-500
`;

const labelClass = `
  block mb-1.5 text-xs font-medium text-slate-500
`;

export default function LossesFilters({
  stores,
  categories,
  filters,
  onChange,
  onReset,
  onApply,
  dirty,
  loading = false,
  validPeriod,
}: Props) {
  const appLang = useSelector(appLangSelector);

  const msg = new Lang({
    messages: lngReport,
    locale: appLang,
  });

  const materialTypes = [
    {
      label: msg.get('report.all_materials'),
      value: null,
    },
    {
      label: msg.get('report.title_materials'),
      value: false,
    },
    {
      label: msg.get('report.title_instruments'),
      value: true,
    },
  ] as const;

  const lossTypes: { value: LossType; label: string }[] = [
    { value: 'instrument_breakage', label: 'Поломка інструменту' },
    { value: 'expired', label: 'Закінчення терміну придатності' },
    { value: 'damaged', label: 'Пошкодження' },
    { value: 'lost', label: 'Втрата' },
    { value: 'inventory_shortage', label: 'Нестача за інвентаризацією' },
    { value: 'other', label: 'Інше' },
  ];

  const today = new Intl.DateTimeFormat('sv-SE', {
    timeZone: 'Europe/Kyiv',
    year: 'numeric',
    month: '2-digit',
    day: '2-digit',
  }).format(new Date());

  const canApply = !loading && validPeriod && filters.store_id !== null && stores.length > 0;

  const dateError = (() => {
    if (!filters.date_from || !filters.date_to) {
      return 'Вкажіть початок та кінець періоду.';
    }

    if (filters.date_from > today || filters.date_to > today) {
      return 'Дата не може бути пізнішою за сьогоднішню.';
    }

    if (filters.date_from > filters.date_to) {
      return 'Дата початку не може бути пізнішою за дату закінчення.';
    }

    return null;
  })();

  return (
    <form
      onSubmit={(e) => {
        e.preventDefault();

        if (canApply) {
          onApply();
        }
      }}
      className="bg-white rounded-2xl
                 border border-slate-200 p-4 space-y-4"
      aria-busy={loading}
    >
      <fieldset disabled={loading} className="space-y-4 min-w-0">
        <div
          className="grid grid-cols-1 md:grid-cols-2
                     xl:grid-cols-3 gap-4"
        >
          {/* Склад */}
          <div>
            <label htmlFor="losses-store" className={labelClass}>
              {msg.get('report.title_store')}
            </label>

            <select
              id="losses-store"
              className={controlClass}
              value={filters.store_id ?? ''}
              disabled={stores.length === 0}
              onChange={(e) =>
                onChange({
                  store_id: e.target.value ? Number(e.target.value) : null,
                })
              }
            >
              {stores.length === 0 && <option value="">{msg.get('report.no_store_access')}</option>}

              {stores.map((store) => (
                <option key={store.id} value={store.id}>
                  {store.name}
                </option>
              ))}
            </select>
          </div>

          {/* Початок періоду */}
          <div>
            <label htmlFor="losses-date-from" className={labelClass}>
              Початок періоду
            </label>

            <input
              id="losses-date-from"
              type="date"
              required
              className={`${controlClass} ${!validPeriod ? 'border-red-300' : ''}`}
              max={today}
              value={filters.date_from}
              aria-invalid={!validPeriod}
              aria-describedby={dateError ? 'losses-period-error' : undefined}
              onChange={(e) =>
                onChange({
                  date_from: e.target.value,
                })
              }
            />
          </div>

          {/* Кінець періоду */}
          <div>
            <label htmlFor="losses-date-to" className={labelClass}>
              Кінець періоду
            </label>

            <input
              id="losses-date-to"
              type="date"
              required
              className={`${controlClass} ${!validPeriod ? 'border-red-300' : ''}`}
              max={today}
              value={filters.date_to}
              aria-invalid={!validPeriod}
              aria-describedby={dateError ? 'losses-period-error' : undefined}
              onChange={(e) =>
                onChange({
                  date_to: e.target.value,
                })
              }
            />
          </div>

          {/* Категорія */}
          <div>
            <label htmlFor="losses-category" className={labelClass}>
              {msg.get('report.title_categories')}
            </label>

            <select
              id="losses-category"
              className={controlClass}
              value={filters.category_id ?? ''}
              onChange={(e) =>
                onChange({
                  category_id: e.target.value ? Number(e.target.value) : null,
                })
              }
            >
              <option value="">{msg.get('report.title_all_categories')}</option>

              {categories.map((category) => (
                <option key={category.id} value={category.id}>
                  {category.name}
                </option>
              ))}
            </select>
          </div>

          {/* Тип втрат */}
          <div>
            <label htmlFor="losses-type" className={labelClass}>
              Тип втрат
            </label>
            <select
              id="losses-type"
              className={controlClass}
              value={filters.loss_type ?? ''}
              onChange={(e) =>
                onChange({
                  loss_type: lossTypes.find((type) => type.value === e.target.value)?.value ?? null,
                })
              }
            >
              <option value="">Усі типи втрат</option>
              {lossTypes.map((type) => (
                <option key={type.value} value={type.value}>
                  {type.label}
                </option>
              ))}
            </select>
          </div>

          {/* Пошук матеріалу */}
          <div>
            <label htmlFor="losses-search" className={labelClass}>
              {msg.get('report.title_search_material')}
            </label>

            <div className="relative">
              <Search
                className="absolute left-3 top-1/2
                           -translate-y-1/2 w-4 h-4
                           text-slate-400 pointer-events-none"
              />

              <input
                id="losses-search"
                type="search"
                maxLength={255}
                className={`${controlClass} pl-9`}
                placeholder="Назва матеріалу..."
                value={filters.search}
                onChange={(e) =>
                  onChange({
                    search: e.target.value,
                  })
                }
              />
            </div>
          </div>
        </div>

        {/* Помилка періоду */}
        {dateError && (
          <p id="losses-period-error" role="alert" className="text-xs text-red-600">
            {dateError}
          </p>
        )}

        {/* Тип матеріалу та керування звітом */}
        <div
          className="flex flex-wrap items-center
                     justify-between gap-4
                     pt-4 border-t border-slate-100"
        >
          <div className="tab-view-green">
            {materialTypes.map((type) => {
              const active = filters.is_instrument === type.value;

              return (
                <button
                  key={String(type.value)}
                  type="button"
                  aria-pressed={active}
                  onClick={() =>
                    onChange({
                      is_instrument: type.value,
                    })
                  }
                  className={`tab ${active ? 'active' : ''}`}
                >
                  {type.label}
                </button>
              );
            })}
          </div>

          <div className="flex flex-wrap items-center gap-4">
            {/* Скидання фільтрів */}
            <button
              type="button"
              onClick={onReset}
              className="inline-flex items-center gap-2
                         text-sm text-slate-500
                         hover:text-teal-700 transition-colors"
            >
              <RotateCcw className="w-4 h-4" />

              {msg.get('report.title_clear')}
            </button>

            {/* Формування звіту */}
            <button
              type="submit"
              disabled={!canApply}
              className="inline-flex items-center gap-2
                         rounded-lg bg-teal-700 px-4 h-10
                         text-sm font-medium text-white
                         hover:bg-teal-800
                         disabled:opacity-50
                         disabled:cursor-not-allowed"
            >
              <FileBarChart className="w-4 h-4" />

              {loading ? 'Формування…' : 'Сформувати звіт'}
            </button>
          </div>
        </div>
      </fieldset>

      {dirty && (
        <p className="text-xs text-slate-500" role="status">
          Параметри змінено. Сформуйте звіт для оновлення даних.
        </p>
      )}
    </form>
  );
}
