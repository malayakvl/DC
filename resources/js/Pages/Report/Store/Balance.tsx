import { useEffect, useRef, useState } from 'react';
import { router } from '@inertiajs/react';

import StoreReportLayout from './Partials/StoreReportLayout';
import BalanceSummary from './Partials/BalanceSummary';
import BalanceFilters from './Partials/BalanceFilters';
import BalanceTable from './Partials/BalanceTable';
import ReportPagination from './Partials/ReportPagination';

import type { BalancePageProps, BalanceFilters as Filters } from './Types';

const REPORT_URL = '/reports/store/balances';

export default function Balance({ stores, categories, report, filters }: BalancePageProps) {
  const [values, setValues] = useState<Filters>(filters);
  const [loading, setLoading] = useState(false);

  const valuesRef = useRef<Filters>(filters);

  const cancelRef = useRef<(() => void) | null>(null);
  const requestIdRef = useRef(0);

  const cancelPending = () => {
    requestIdRef.current += 1;

    cancelRef.current?.();
    cancelRef.current = null;
  };

  useEffect(() => {
    valuesRef.current = filters;
    setValues(filters);
  }, [filters]);

  useEffect(() => {
    return () => {
      cancelPending();
    };
  }, []);

  const fetchReport = (next: Filters) => {
    const requestId = ++requestIdRef.current;

    setLoading(true);

    router.get(
      REPORT_URL,
      {
        store_id: next.store_id ?? undefined,
        category_id: next.category_id ?? undefined,
        search: next.search || undefined,

        is_instrument: next.is_instrument === null ? undefined : Number(next.is_instrument),

        hide_zero: Number(next.hide_zero),
        as_of: next.as_of || undefined,

        page: next.page,
        per_page: next.per_page,
      },
      {
        preserveState: true,
        preserveScroll: true,
        replace: true,

        onCancelToken: (token) => {
          cancelRef.current = () => token.cancel();
        },

        onFinish: () => {
          if (requestId === requestIdRef.current) {
            setLoading(false);
            cancelRef.current = null;
          }
        },
      }
    );
  };

  const handleFilterChange = (changes: Partial<Filters>) => {
    const next: Filters = { ...valuesRef.current, ...changes, page: 1 };
    valuesRef.current = next;
    setValues(next);
  };

  const handleApply = () => {
    cancelPending();
    fetchReport({ ...valuesRef.current, page: 1 });
  };

  const handleReset = () => {
    handleFilterChange({
      category_id: null,
      search: '',
      is_instrument: null,
      hide_zero: true,
      as_of: null,
    });
  };

  const handlePageChange = (page: number) => {
    if (loading || page < 1 || page > report.pagination.last_page || page === filters.page) return;
    cancelPending();
    fetchReport({ ...filters, page });
  };

  const handlePerPageChange = (perPage: number) => {
    if (loading) return;
    cancelPending();
    fetchReport({ ...filters, page: 1, per_page: perPage });
  };

  const dirty = (
    ['store_id', 'category_id', 'search', 'is_instrument', 'hide_zero', 'as_of'] as const
  ).some((key) => values[key] !== filters[key]);

  return (
    <StoreReportLayout
      title="Залишки матеріалів"
      description="Залишки та собівартість матеріалів на складі"
      activeTab="balances"
    >
      <BalanceFilters
        stores={stores}
        categories={categories}
        filters={values}
        onChange={handleFilterChange}
        onReset={handleReset}
        onApply={handleApply}
        dirty={dirty}
        loading={loading}
      />

      <div
        aria-busy={loading}
        className={`space-y-5 transition-opacity ${loading ? 'opacity-60' : 'opacity-100'}`}
      >
        <div className="text-sm text-slate-600" role="status">
          {filters.as_of
            ? `Станом на ${filters.as_of.split('-').reverse().join('.')}`
            : 'Поточні залишки'}
          {' · '}
          {stores.find((store) => store.id === filters.store_id)?.name ?? '—'}
        </div>
        <BalanceSummary summary={report.summary} asOf={filters.as_of} />

        <BalanceTable rows={report.data} />

        <ReportPagination
          pagination={report.pagination}
          onPageChange={handlePageChange}
          onPerPageChange={handlePerPageChange}
          loading={loading || dirty}
        />
      </div>
    </StoreReportLayout>
  );
}
