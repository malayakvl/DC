import { useEffect, useRef, useState } from 'react';
import { router } from '@inertiajs/react';

import StoreReportLayout from './Partials/StoreReportLayout';
import InstrumentResourceSummary from './Partials/InstrumentResourceSummary';
import InstrumentResourceFilters from './Partials/InstrumentResourceFilters';
import InstrumentResourceTable from './Partials/InstrumentResourceTable';
import ReportPagination from './Partials/ReportPagination';

import type { InstrumentResourcePageProps, InstrumentResourceFilters as Filters } from './Types';

const REPORT_URL = '/reports/store/instrument-resource';

const FILTER_KEYS = [
  'store_id',
  'category_id',
  'search',
  'resource_status',
  'hide_zero',
  'as_of',
] as const;

const getToday = (): string => {
  const parts = new Intl.DateTimeFormat('en-CA', {
    timeZone: 'Europe/Kyiv',
    year: 'numeric',
    month: '2-digit',
    day: '2-digit',
  }).formatToParts(new Date());

  const part = (type: string) => parts.find((item) => item.type === type)?.value;
  return `${part('year')}-${part('month')}-${part('day')}`;
};

const formatDate = (date: string): string => date.split('-').reverse().join('.');

export default function InstrumentResource({ stores, categories, report, filters }: InstrumentResourcePageProps) {
  const [values, setValues] = useState<Filters>(filters);
  const [loading, setLoading] = useState(false);

  const [reportVersion, setReportVersion] = useState(0);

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
    setReportVersion((version) => version + 1);
  }, [report]);

  useEffect(() => {
    return () => {
      cancelPending();
    };
  }, []);

  const dirty = FILTER_KEYS.some((key) => values[key] !== filters[key]);

  const validDate = values.as_of === null || (
    /^\d{4}-\d{2}-\d{2}$/.test(values.as_of) &&
    values.as_of <= getToday()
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

        resource_status: next.resource_status ?? undefined,
        hide_zero: Number(next.hide_zero),
        as_of: next.as_of ?? undefined,

        page: next.page,
        per_page: next.per_page,
      },
      {
        preserveState: true,
        preserveScroll: true,
        replace: true,

        onCancelToken: (token) => {
          if (requestId === requestIdRef.current) {
            cancelRef.current = () => token.cancel();
          } else {
            token.cancel();
          }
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

  // --------------------------------------------------
  // Filters
  // --------------------------------------------------

  const handleFilterChange = (changes: Partial<Filters>) => {
    if (loading) {
      return;
    }

    const next: Filters = {
      ...valuesRef.current,
      ...changes,
      page: 1,
    };

    valuesRef.current = next;
    setValues(next);
  };

  const handleApply = () => {
    if (loading || !validDate || valuesRef.current.store_id === null) {
      return;
    }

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
      resource_status: null,
      hide_zero: true,
      as_of: null,
    });
  };

  // --------------------------------------------------
  // Main report pagination
  // --------------------------------------------------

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
    if (loading || dirty || perPage === filters.per_page || perPage < 1 || perPage > 100) {
      return;
    }

    cancelPending();

    fetchReport({
      ...filters,
      page: 1,
      per_page: perPage,
    });
  };

  // --------------------------------------------------
  // Applied report context
  // --------------------------------------------------

  const storeName = stores.find((store) => store.id === filters.store_id)?.name ?? '—';

  const formattedDate = formatDate(report.report_date);

  return (
    <StoreReportLayout
      title="Ресурс інструментів"
      description="Стан ресурсу інструментів, використання, списання та залишкова собівартість"
      activeTab="resources"
    >
      <InstrumentResourceFilters
        stores={stores}
        categories={categories}
        filters={values}
        onChange={handleFilterChange}
        onReset={handleReset}
        onApply={handleApply}
        dirty={dirty}
        loading={loading}
        validDate={validDate}
      />

      <div
        aria-busy={loading}
        className={`space-y-5 transition-opacity ${loading ? 'opacity-60' : 'opacity-100'}`}
      >
        <div className="flex flex-wrap items-center gap-2 text-sm text-slate-600" role="status">
          <span>
            Станом на: {formattedDate}
          </span>

          <span>·</span>

          <span>{storeName}</span>

          {dirty && <span className="text-amber-600">· Фільтри змінено</span>}
        </div>

        <InstrumentResourceSummary summary={report.summary} />

        <InstrumentResourceTable
          key={reportVersion}
          rows={report.data}
          storeId={filters.store_id}
          asOf={filters.as_of}
          reportDate={report.report_date}
          loading={loading}
        />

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
