import { Search, RotateCcw, FileBarChart } from 'lucide-react';
import { appLangSelector } from '@/Redux/Layout/selectors';
import Lang from 'lang.js';
import { useSelector } from 'react-redux';
import lngReport from '@/Lang/Report/translation';

import type {
  InstrumentResourceFilters as Filters,
  InstrumentResourceStatus,
  StoreOption,
  CategoryOption,
} from '../Types';

interface Props {
  stores: StoreOption[];
  categories: CategoryOption[];
  filters: Filters;
  onChange: (filters: Partial<Filters>) => void;
  onReset: () => void;
  onApply: () => void;
  dirty: boolean;
  loading?: boolean;
  validDate: boolean;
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

const resourceOptions: { label: string; value: InstrumentResourceStatus | '' }[] = [
  { label: 'Усі статуси', value: '' },
  { label: 'Нові', value: 'new' },
  { label: 'У використанні', value: 'working' },
  { label: 'Низький ресурс', value: 'low_resource' },
  { label: 'Вичерпані', value: 'depleted' },
  { label: 'Невизначений стан', value: 'unknown' },
];

export default function InstrumentResourceFilters({
                                         stores,
                                         categories,
                                         filters,
                                         onChange,
                                         onReset,
                                         onApply,
                                         dirty,
                                         loading = false,
                                         validDate,
                                       }: Props) {
  const appLang = useSelector(appLangSelector);

  const msg = new Lang({
    messages: lngReport,
    locale: appLang,
  });

  const today = new Intl.DateTimeFormat('sv-SE', {
    timeZone: 'Europe/Kyiv',
    year: 'numeric',
    month: '2-digit',
    day: '2-digit',
  }).format(new Date());

  return (
    <form
      onSubmit={(e) => {
        e.preventDefault();

        if (!loading && validDate && filters.store_id !== null) {
          onApply();
        }
      }}
      className="bg-white rounded-2xl
                 border border-slate-200 p-4 space-y-4"
      aria-busy={loading}
    >
      <fieldset
        disabled={loading}
        className="space-y-4 min-w-0"
      >
        <div
          className="grid grid-cols-1 md:grid-cols-2
                     xl:grid-cols-3 gap-4"
        >
          {/* Склад */}
          <div>
            <label
              htmlFor="instrument-resource-store"
              className={labelClass}
            >
              {msg.get('report.title_store')}
            </label>

            <select
              id="instrument-resource-store"
              className={controlClass}
              value={filters.store_id ?? ''}
              disabled={stores.length === 0}
              onChange={(e) =>
                onChange({
                  store_id: e.target.value
                    ? Number(e.target.value)
                    : null,
                })
              }
            >
              {stores.length === 0 && (
                <option value="">
                  {msg.get('report.no_store_access')}
                </option>
              )}

              {stores.map((store) => (
                <option key={store.id} value={store.id}>
                  {store.name}
                </option>
              ))}
            </select>
          </div>

          {/* Дата звіту */}
          <div>
            <label
              htmlFor="instrument-resource-as-of"
              className={labelClass}
            >
              Станом на дату
            </label>

            <input
              id="instrument-resource-as-of"
              type="date"
              className={controlClass}
              max={today}
              aria-invalid={!validDate}
              value={filters.as_of ?? ''}
              onChange={(e) =>
                onChange({
                  as_of: e.target.value || null,
                })
              }
            />
          </div>

          {/* Категорія */}
          <div>
            <label
              htmlFor="instrument-resource-category"
              className={labelClass}
            >
              {msg.get('report.title_categories')}
            </label>

            <select
              id="instrument-resource-category"
              className={controlClass}
              value={filters.category_id ?? ''}
              onChange={(e) =>
                onChange({
                  category_id: e.target.value
                    ? Number(e.target.value)
                    : null,
                })
              }
            >
              <option value="">
                {msg.get('report.title_all_categories')}
              </option>

              {categories.map((category) => (
                <option
                  key={category.id}
                  value={category.id}
                >
                  {category.name}
                </option>
              ))}
            </select>
          </div>

          {/* Пошук матеріалу */}
          <div>
            <label
              htmlFor="instrument-resource-search"
              className={labelClass}
            >
              {msg.get('report.title_search_material')}
            </label>

            <div className="relative">
              <Search
                className="absolute left-3 top-1/2
                           -translate-y-1/2 w-4 h-4
                           text-slate-400 pointer-events-none"
              />

              <input
                id="instrument-resource-search"
                type="search"
                maxLength={255}
                className={`${controlClass} pl-9`}
                placeholder="Назва інструмента..."
                value={filters.search}
                onChange={(e) =>
                  onChange({
                    search: e.target.value,
                  })
                }
              />
            </div>
          </div>

          {/* Стан ресурсу */}
          <div>
            <label
              htmlFor="instrument-resource-status"
              className={labelClass}
            >
              Стан ресурсу
            </label>

            <select
              id="instrument-resource-status"
              className={controlClass}
              value={filters.resource_status ?? ''}
              onChange={(e) =>
                onChange({
                  resource_status: e.target.value
                    ? (e.target.value as InstrumentResourceStatus)
                    : null,
                })
              }
            >
              {resourceOptions.map((option) => (
                <option
                  key={option.value}
                  value={option.value}
                >
                  {option.label}
                </option>
              ))}
            </select>
          </div>
        </div>

        <div
          className="flex flex-wrap items-center
                     justify-end gap-4
                     pt-4 border-t border-slate-100"
        >
          <div className="flex flex-wrap items-center gap-4">
            <label
              className="inline-flex items-center
                         gap-2 cursor-pointer"
            >
              <input
                type="checkbox"
                checked={filters.hide_zero}
                onChange={(e) =>
                  onChange({
                    hide_zero: e.target.checked,
                  })
                }
                className="w-4 h-4 rounded
                           border-slate-300 text-teal-600
                           focus:ring-teal-500"
              />

              <span className="text-sm text-slate-600">
                Приховати нульові залишки
              </span>
            </label>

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

            <button
              type="submit"
              disabled={loading || !validDate || filters.store_id === null}
              className="inline-flex items-center gap-2
                         rounded-lg bg-teal-700 px-4 h-10
                         text-sm font-medium text-white
                         hover:bg-teal-800 disabled:opacity-50"
            >
              <FileBarChart className="w-4 h-4" />

              {loading
                ? 'Формування…'
                : 'Сформувати звіт'}
            </button>
          </div>
        </div>
      </fieldset>

      {!validDate && (
        <p className="text-xs text-red-600" role="alert">
          Вкажіть коректну дату, не пізніше сьогоднішньої.
        </p>
      )}

      {filters.resource_status === 'depleted' && filters.hide_zero && (
        <p className="text-xs text-amber-600">
          Щоб побачити також повністю вичерпані позиції, вимкніть приховування нульових залишків.
        </p>
      )}

      {dirty && (
        <p
          className="text-xs text-slate-500"
          role="status"
        >
          Параметри змінено. Сформуйте звіт для
          оновлення даних.
        </p>
      )}
    </form>
  );
}
