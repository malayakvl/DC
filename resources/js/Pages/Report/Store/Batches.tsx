import { useEffect, useRef, useState } from 'react';
import { router } from '@inertiajs/react';

import StoreReportLayout from './Partials/StoreReportLayout';
import BatchesSummary from './Partials/BatchesSummary';
import BatchesFilters from './Partials/BatchesFilters';
import BatchesTable from './Partials/BatchesTable';
import ReportPagination from './Partials/ReportPagination';

import type {
  BatchesPageProps,
  BatchesFilters as Filters,
} from './Types';

const REPORT_URL = '/reports/store/batches';

const FILTER_KEYS = [
  'store_id',
  'category_id',
  'search',
  'is_instrument',
  'supplier_id',
  'expiry_status',
  'hide_zero',
  'as_of',
] as const;

export default function Batches({
                                  stores,
                                  categories,
                                  suppliers,
                                  report,
                                  filters,
                                }: BatchesPageProps) {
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

  const dirty = FILTER_KEYS.some(
    (key) => values[key] !== filters[key]
  );

  const fetchReport = (next: Filters) => {
    const requestId = ++requestIdRef.current;

    setLoading(true);

    router.get(
      REPORT_URL,
      {
        store_id: next.store_id ?? undefined,
        category_id: next.category_id ?? undefined,
        search: next.search || undefined,

        is_instrument:
          next.is_instrument === null
            ? undefined
            : Number(next.is_instrument),

        supplier_id: next.supplier_id ?? undefined,
        expiry_status: next.expiry_status ?? undefined,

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

  const handleFilterChange = (
    changes: Partial<Filters>
  ) => {
    const next: Filters = {
      ...valuesRef.current,
      ...changes,
      page: 1,
    };

    valuesRef.current = next;
    setValues(next);
  };

  const handleApply = () => {
    cancelPending();

    fetchReport({
      ...valuesRef.current,
      page: 1,
    });
  };

  const handleReset = () => {
    handleFilterChange({
      category_id: null,
      search: '',
      is_instrument: null,
      supplier_id: null,
      expiry_status: null,
      hide_zero: true,
      as_of: null,
    });
  };

  const handlePageChange = (page: number) => {
    if (
      loading ||
      dirty ||
      page < 1 ||
      page > report.pagination.last_page ||
      page === filters.page
    ) {
      return;
    }

    cancelPending();

    fetchReport({
      ...filters,
      page,
    });
  };

  const handlePerPageChange = (perPage: number) => {
    if (
      loading ||
      dirty ||
      perPage === filters.per_page
    ) {
      return;
    }

    cancelPending();

    fetchReport({
      ...filters,
      page: 1,
      per_page: perPage,
    });
  };

  const storeName =
    stores.find(
      (store) => store.id === filters.store_id
    )?.name ?? '—';

  const formattedDate = report.report_date
    .split('-')
    .reverse()
    .join('.');

  return (
    <StoreReportLayout
      title="Партії матеріалів"
      description="Облік партій, собівартості, ресурсу та термінів придатності"
      activeTab="batches"
    >
      <BatchesFilters
        stores={stores}
        categories={categories}
        suppliers={suppliers}
        filters={values}
        onChange={handleFilterChange}
        onReset={handleReset}
        onApply={handleApply}
        dirty={dirty}
        loading={loading}
      />

      <div
        aria-busy={loading}
        className={`space-y-5 transition-opacity ${
          loading ? 'opacity-60' : 'opacity-100'
        }`}
      >
        <div
          className="text-sm text-slate-600"
          role="status"
        >
          {filters.as_of
            ? `Станом на ${formattedDate}`
            : `Поточні партії · ${formattedDate}`}

          {' · '}
          {storeName}
        </div>

        <BatchesSummary
          summary={report.summary}
          asOf={filters.as_of}
        />

        <BatchesTable rows={report.data} />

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