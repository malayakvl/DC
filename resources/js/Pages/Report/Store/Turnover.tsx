import { useEffect, useRef, useState } from 'react';
import { router } from '@inertiajs/react';

import StoreReportLayout from './Partials/StoreReportLayout';
import TurnoverSummary from './Partials/TurnoverSummary';
import TurnoverFilters from './Partials/TurnoverFilters';
import TurnoverTable from './Partials/TurnoverTable';
import ReportPagination from './Partials/ReportPagination';

import type { TurnoverPageProps, TurnoverFilters as Filters, ReportPeriod } from './Types';

const REPORT_URL = '/reports/store/turnover';

const FILTER_KEYS = [
  'store_id',
  'category_id',
  'search',
  'is_instrument',
  'hide_inactive',
  'date_from',
  'date_to',
] as const;

const getDefaultPeriod = (): ReportPeriod => {
  const parts = new Intl.DateTimeFormat('en-CA', {
    timeZone: 'Europe/Kyiv',
    year: 'numeric',
    month: '2-digit',
    day: '2-digit',
  }).formatToParts(new Date());

  const year = parts.find((part) => part.type === 'year')?.value;

  const month = parts.find((part) => part.type === 'month')?.value;

  const day = parts.find((part) => part.type === 'day')?.value;

  return {
    date_from: `${year}-${month}-01`,
    date_to: `${year}-${month}-${day}`,
  };
};

const formatDate = (date: string): string => date.split('-').reverse().join('.');

export default function Turnover({ stores, categories, report, filters }: TurnoverPageProps) {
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

  const today = getDefaultPeriod().date_to;

  const validPeriod =
    Boolean(values.date_from) &&
    Boolean(values.date_to) &&
    values.date_from <= values.date_to &&
    values.date_from <= today &&
    values.date_to <= today;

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

        hide_inactive: Number(next.hide_inactive),

        date_from: next.date_from,
        date_to: next.date_to,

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
    if (loading || !validPeriod || valuesRef.current.store_id === null) {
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
      is_instrument: null,
      hide_inactive: true,

      ...getDefaultPeriod(),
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

  const formattedDateFrom = formatDate(report.period.date_from);

  const formattedDateTo = formatDate(report.period.date_to);

  return (
    <StoreReportLayout
      title="Оборотна відомість"
      description="Рух матеріалів, ресурс інструментів та собівартість за обраний період"
      activeTab="turnover"
    >
      <TurnoverFilters
        stores={stores}
        categories={categories}
        filters={values}
        onChange={handleFilterChange}
        onReset={handleReset}
        onApply={handleApply}
        dirty={dirty}
        loading={loading}
        validPeriod={validPeriod}
      />

      <div
        aria-busy={loading}
        className={`space-y-5 transition-opacity ${loading ? 'opacity-60' : 'opacity-100'}`}
      >
        <div className="flex flex-wrap items-center gap-2 text-sm text-slate-600" role="status">
          <span>
            Період: {formattedDateFrom}
            {' — '}
            {formattedDateTo}
          </span>

          <span>·</span>

          <span>{storeName}</span>

          {dirty && <span className="text-amber-600">· Фільтри змінено</span>}
        </div>

        <TurnoverSummary summary={report.summary} />

        <TurnoverTable
          key={reportVersion}
          rows={report.data}
          storeId={filters.store_id}
          period={report.period}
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
