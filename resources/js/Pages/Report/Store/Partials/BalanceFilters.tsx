import { Search, RotateCcw } from 'lucide-react';
import { appLangSelector } from '@/Redux/Layout/selectors';
import Lang from 'lang.js';
import { useSelector } from 'react-redux';
import lngReport from '@/Lang/Report/translation';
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

export default function BalanceFilters({
  stores,
  categories,
  filters,
  onChange,
  onReset,
  loading = false,
}: Props) {
  const appLang = useSelector(appLangSelector);
  const msg = new Lang({
    messages: lngReport,
    locale: appLang,
  });

  const materialTypes = [
    { label: msg.get('report.all_materials'), value: null },
    { label: msg.get('report.title_materials'), value: false },
    { label: msg.get('report.title_instruments'), value: true },
  ] as const;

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
            {msg.get('report.title_store')}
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
            {stores.length === 0 && <option value="">{msg.get('report.no_store_access')}</option>}

            {stores.map((store) => (
              <option key={store.id} value={store.id}>
                {store.name}
              </option>
            ))}
          </select>
        </div>

        <div>
          <label htmlFor="balance-category" className={labelClass}>
            {msg.get('report.title_categories')}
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
            <option value="">{msg.get('report.title_all_categories')}</option>

            {categories.map((category) => (
              <option key={category.id} value={category.id}>
                {category.name}
              </option>
            ))}
          </select>
        </div>

        <div>
          <label htmlFor="balance-search" className={labelClass}>
            {msg.get('report.title_search_material')}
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
        <div className="tab-view-green">
          {materialTypes.map((type) => {
            const active = filters.is_instrument === type.value;

            return (
              <button
                key={type.label}
                type="button"
                aria-pressed={active}
                onClick={() => onChange({ is_instrument: type.value })}
                className={`
                  tab
                  ${active ? 'active' : ''}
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

            <span className="text-sm text-slate-600">{msg.get('report.hide_empty_balance')}</span>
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
        </div>
      </div>
    </div>
  );
}
