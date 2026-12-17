import { Search, RotateCcw } from 'lucide-react';

import type { BalanceFilters as Filters, StoreOption, CategoryOption } from '../Types';

interface Props {
  stores: StoreOption[];
  categories: CategoryOption[];
  filters: Filters;
  onChange: (filters: Partial<Filters>) => void;
  onReset: () => void;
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

const materialTypes = [
  { label: 'Усі матеріали', value: null },
  { label: 'Витратні', value: false },
  { label: 'Інструменти', value: true },
] as const;

export default function BalanceFilters({
  stores,
  categories,
  filters,
  onChange,
  onReset,
  loading = false,
}: Props) {
  return (
    <div
      className="bg-white rounded-2xl
                 border border-slate-200 p-4 space-y-4"
      aria-busy={loading}
    >
      <div
        className="grid grid-cols-1 md:grid-cols-2
                      xl:grid-cols-3 gap-4"
      >
        <div>
          <label htmlFor="balance-store" className={labelClass}>
            Склад
          </label>

          <select
            id="balance-store"
            className={controlClass}
            value={filters.store_id ?? ''}
            disabled={stores.length === 0}
            onChange={(e) =>
              onChange({
                store_id: e.target.value ? Number(e.target.value) : null,
              })
            }
          >
            {stores.length === 0 && <option value="">Немає доступних складів</option>}

            {stores.map((store) => (
              <option key={store.id} value={store.id}>
                {store.name}
              </option>
            ))}
          </select>
        </div>

        <div>
          <label htmlFor="balance-category" className={labelClass}>
            Категорія
          </label>

          <select
            id="balance-category"
            className={controlClass}
            value={filters.category_id ?? ''}
            onChange={(e) =>
              onChange({
                category_id: e.target.value ? Number(e.target.value) : null,
              })
            }
          >
            <option value="">Усі категорії</option>

            {categories.map((category) => (
              <option key={category.id} value={category.id}>
                {category.name}
              </option>
            ))}
          </select>
        </div>

        <div>
          <label htmlFor="balance-search" className={labelClass}>
            Пошук матеріалу
          </label>

          <div className="relative">
            <Search
              className="absolute left-3 top-1/2
                         -translate-y-1/2 w-4 h-4
                         text-slate-400 pointer-events-none"
            />

            <input
              id="balance-search"
              type="search"
              maxLength={255}
              className={`${controlClass} pl-9`}
              placeholder="Назва матеріалу..."
              value={filters.search}
              onChange={(e) => onChange({ search: e.target.value })}
            />
          </div>
        </div>
      </div>

      <div
        className="flex flex-wrap items-center
                      justify-between gap-4
                      pt-4 border-t border-slate-100"
      >
        <div
          className="inline-flex flex-wrap gap-1
                        p-1 rounded-lg bg-slate-100"
        >
          {materialTypes.map((type) => {
            const active = filters.is_instrument === type.value;

            return (
              <button
                key={type.label}
                type="button"
                aria-pressed={active}
                onClick={() => onChange({ is_instrument: type.value })}
                className={`
                  px-3 py-2 rounded-md text-sm
                  font-medium transition-colors
                  ${
                    active
                      ? 'bg-white text-teal-700 shadow-sm'
                      : 'text-slate-500 hover:text-slate-700'
                  }
                `}
              >
                {type.label}
              </button>
            );
          })}
        </div>

        <div className="flex flex-wrap items-center gap-4">
          <label
            className="inline-flex items-center
                            gap-2 cursor-pointer"
          >
            <input
              type="checkbox"
              checked={filters.hide_zero}
              onChange={(e) => onChange({ hide_zero: e.target.checked })}
              className="w-4 h-4 rounded
                         border-slate-300 text-teal-600
                         focus:ring-teal-500"
            />

            <span className="text-sm text-slate-600">Приховати нульові залишки</span>
          </label>

          <button
            type="button"
            onClick={onReset}
            className="inline-flex items-center gap-2
                       text-sm text-slate-500
                       hover:text-teal-700 transition-colors"
          >
            <RotateCcw className="w-4 h-4" />
            Скинути
          </button>
        </div>
      </div>
    </div>
  );
}
