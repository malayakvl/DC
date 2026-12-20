import { Search, RotateCcw, FileBarChart } from 'lucide-react';
import { appLangSelector } from '@/Redux/Layout/selectors';
import Lang from 'lang.js';
import { useSelector } from 'react-redux';
import lngReport from '@/Lang/Report/translation';

import type {
  CriticalStockFilters as Filters,
  CriticalStockStatus,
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

const statusOptions: {
  label: string;
  value: CriticalStockStatus | '';
}[] = [
  { label: 'Усі статуси', value: '' },
  { label: 'Відсутні в наявності', value: 'out_of_stock' },
  { label: 'Критичні залишки', value: 'critical' },
  { label: 'Потребують замовлення', value: 'reorder' },
  { label: 'Недостатньо даних', value: 'insufficient_data' },
  { label: 'Достатній запас', value: 'sufficient' },
];

export default function CriticalStockFilters({
  stores,
  categories,
  filters,
  onChange,
  onReset,
  onApply,
  dirty,
  loading = false,
}: Props) {
  const appLang = useSelector(appLangSelector);

  const msg = new Lang({
    messages: lngReport,
    locale: appLang,
  });

  const hasStore = filters.store_id !== null;

  return (
    <form
      onSubmit={(e) => {
        e.preventDefault();

        if (!loading && hasStore) {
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
            <label htmlFor="critical-stock-store" className={labelClass}>
              {msg.get('report.title_store')}
            </label>

            <select
              id="critical-stock-store"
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

          {/* Категорія */}
          <div>
            <label htmlFor="critical-stock-category" className={labelClass}>
              {msg.get('report.title_categories')}
            </label>

            <select
              id="critical-stock-category"
              className={controlClass}
              value={filters.category_id ?? ''}
              disabled={!hasStore}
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

          {/* Пошук */}
          <div>
            <label htmlFor="critical-stock-search" className={labelClass}>
              {msg.get('report.title_search_material')}
            </label>

            <div className="relative">
              <Search
                className="absolute left-3 top-1/2
                           -translate-y-1/2 w-4 h-4
                           text-slate-400 pointer-events-none"
              />

              <input
                id="critical-stock-search"
                type="search"
                maxLength={255}
                className={`${controlClass} pl-9`}
                placeholder="Назва матеріалу..."
                value={filters.search}
                disabled={!hasStore}
                onChange={(e) =>
                  onChange({
                    search: e.target.value,
                  })
                }
              />
            </div>
          </div>

          {/* Тип матеріалу */}
          <div>
            <label htmlFor="critical-stock-type" className={labelClass}>
              Тип матеріалу
            </label>

            <select
              id="critical-stock-type"
              className={controlClass}
              disabled={!hasStore}
              value={filters.is_instrument === null ? '' : filters.is_instrument ? '1' : '0'}
              onChange={(e) =>
                onChange({
                  is_instrument: e.target.value === '' ? null : e.target.value === '1',
                })
              }
            >
              <option value="">Усі матеріали</option>
              <option value="0">Витратні матеріали</option>
              <option value="1">Інструменти</option>
            </select>
          </div>

          {/* Статус залишку */}
          <div>
            <label htmlFor="critical-stock-status" className={labelClass}>
              Статус залишку
            </label>

            <select
              id="critical-stock-status"
              className={controlClass}
              value={filters.status ?? ''}
              disabled={!hasStore}
              onChange={(e) =>
                onChange({
                  status: e.target.value ? (e.target.value as CriticalStockStatus) : null,
                })
              }
            >
              {statusOptions.map((option) => (
                <option key={option.value} value={option.value}>
                  {option.label}
                </option>
              ))}
            </select>
          </div>
        </div>

        {/* Actions */}
        <div
          className="flex flex-wrap items-center
                     justify-between gap-3
                     pt-3 border-t border-slate-100"
        >
          <div className="text-xs text-slate-500" aria-live="polite">
            {!hasStore
              ? 'Оберіть доступний склад'
              : dirty
                ? 'Фільтри змінено. Застосуйте зміни.'
                : 'Відображено актуальний звіт'}
          </div>

          <div className="flex flex-wrap items-center gap-2">
            <button
              type="button"
              disabled={loading || !hasStore}
              onClick={onReset}
              className="inline-flex items-center gap-2
                         h-10 px-4 rounded-lg
                         border border-slate-200
                         text-sm font-medium text-slate-600
                         hover:bg-slate-50 transition-colors
                         disabled:opacity-50
                         disabled:cursor-not-allowed"
            >
              <RotateCcw className="w-4 h-4" />
              Скинути
            </button>

            <button
              type="submit"
              disabled={loading || !hasStore}
              className="inline-flex items-center gap-2
                         h-10 px-4 rounded-lg
                         bg-teal-600 text-white
                         text-sm font-medium
                         hover:bg-teal-700 transition-colors
                         disabled:opacity-50
                         disabled:cursor-not-allowed"
            >
              <FileBarChart className="w-4 h-4" />

              {loading ? 'Завантаження...' : 'Застосувати'}
            </button>
          </div>
        </div>
      </fieldset>
    </form>
  );
}
