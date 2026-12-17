import { ChevronLeft, ChevronRight, ChevronsLeft, ChevronsRight } from 'lucide-react';
import { appLangSelector } from '@/Redux/Layout/selectors';
import Lang from 'lang.js';
import { useSelector } from 'react-redux';
import lngReport from '@/Lang/Report/translation';
import type { ReportPagination as Pagination } from '../Types';

interface Props {
  pagination: Pagination;
  onPageChange: (page: number) => void;
  onPerPageChange: (perPage: number) => void;
  loading?: boolean;
}

const buttonClass = `
  inline-flex items-center justify-center
  w-9 h-9 rounded-lg border border-slate-200
  bg-white text-slate-600
  hover:bg-slate-50 hover:text-teal-700
  disabled:opacity-30 disabled:cursor-not-allowed
  transition-colors
`;

export default function ReportPagination({
  pagination,
  onPageChange,
  onPerPageChange,
  loading = false,
}: Props) {
  const appLang = useSelector(appLangSelector);
  const msg = new Lang({
    messages: lngReport,
    locale: appLang,
  });
  const { current_page, per_page, total, last_page } = pagination;

  const from = total === 0 || current_page > last_page ? 0 : (current_page - 1) * per_page + 1;

  const to = from === 0 ? 0 : Math.min(current_page * per_page, total);

  const startPage = Math.max(1, Math.min(current_page - 2, last_page - 4));

  const endPage = Math.min(last_page, startPage + 4);

  const pages = Array.from({ length: endPage - startPage + 1 }, (_, index) => startPage + index);

  return (
    <div
      className="flex flex-wrap items-center
                    justify-between gap-4
                    bg-white rounded-xl
                    border border-slate-200
                    px-4 py-3"
    >
      <div className="flex flex-wrap items-center gap-4">
        <div className="text-sm text-slate-500">
          {msg.get('report.pagination_show')}{' '}
          <span className="font-medium text-slate-700">
            {from}–{to}
          </span>{' '}
          {msg.get('report.pagination_show_from')}{' '}
          <span className="font-medium text-slate-700">{total}</span>
        </div>

        <div className="flex items-center gap-2">
          <label htmlFor="report-per-page" className="text-xs text-slate-400">
            {msg.get('report.pagination_on_page')}
          </label>

          <select
            id="report-per-page"
            value={per_page}
            disabled={loading}
            onChange={(e) => onPerPageChange(Number(e.target.value))}
            className="h-9 rounded-lg border
                       border-slate-200 bg-white
                       text-sm text-slate-700
                       pl-3 pr-8"
          >
            {[...new Set([10, 25, 50, 100, per_page])]
              .sort((a, b) => a - b)
              .map((size) => (
                <option key={size} value={size}>
                  {size}
                </option>
              ))}
          </select>
        </div>
      </div>

      <nav aria-label="Пагінація звіту" className="flex items-center gap-1.5">
        <button
          type="button"
          className={buttonClass}
          disabled={loading || current_page <= 1}
          onClick={() => onPageChange(1)}
          aria-label={msg.get('report.pagination_first_page')}
        >
          <ChevronsLeft className="w-4 h-4" />
        </button>

        <button
          type="button"
          className={buttonClass}
          disabled={loading || current_page <= 1}
          onClick={() => onPageChange(Math.min(last_page, current_page - 1))}
          aria-label={msg.get('report.pagination_prev_page')}
        >
          <ChevronLeft className="w-4 h-4" />
        </button>

        {pages.map((page) => {
          const active = page === current_page;

          return (
            <button
              key={page}
              type="button"
              disabled={loading || active}
              aria-current={active ? 'page' : undefined}
              onClick={() => onPageChange(page)}
              className={`
                w-9 h-9 rounded-lg text-sm
                font-medium transition-colors
                ${
                  active
                    ? 'bg-teal-600 text-white'
                    : 'border border-slate-200 text-slate-600 hover:bg-slate-50'
                }
              `}
            >
              {page}
            </button>
          );
        })}

        <button
          type="button"
          className={buttonClass}
          disabled={loading || current_page >= last_page}
          onClick={() => onPageChange(current_page + 1)}
          aria-label={msg.get('report.pagination_next_page')}
        >
          <ChevronRight className="w-4 h-4" />
        </button>

        <button
          type="button"
          className={buttonClass}
          disabled={loading || current_page >= last_page}
          onClick={() => onPageChange(last_page)}
          aria-label={msg.get('report.pagination_last_page')}
        >
          <ChevronsRight className="w-4 h-4" />
        </button>
      </nav>
    </div>
  );
}
