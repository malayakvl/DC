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

  const timerRef = useRef<ReturnType<typeof setTimeout> | null>(null);

  const cancelRef = useRef<(() => void) | null>(null);
  const requestIdRef = useRef(0);

  const cancelPending = () => {
    requestIdRef.current += 1;

    if (timerRef.current !== null) {
      clearTimeout(timerRef.current);
      timerRef.current = null;
    }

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
    cancelPending();

    const next: Filters = {
      ...valuesRef.current,
      ...changes,
      page: 1,
    };

    valuesRef.current = next;
    setValues(next);
    setLoading(true);

    if ('search' in changes) {
      timerRef.current = setTimeout(() => {
        timerRef.current = null;
        fetchReport(next);
      }, 400);

      return;
    }

    fetchReport(next);
  };

  const handleReset = () => {
    cancelPending();

    const next: Filters = {
      store_id: valuesRef.current.store_id,
      category_id: null,
      search: '',
      is_instrument: null,
      hide_zero: true,
      page: 1,
      per_page: valuesRef.current.per_page,
    };

    valuesRef.current = next;
    setValues(next);

    fetchReport(next);
  };

  const handlePageChange = (page: number) => {
    if (page < 1 || page > report.pagination.last_page || page === valuesRef.current.page) {
      return;
    }

    cancelPending();

    const next: Filters = {
      ...valuesRef.current,
      page,
    };

    valuesRef.current = next;
    setValues(next);

    fetchReport(next);
  };

  const handlePerPageChange = (perPage: number) => {
    handleFilterChange({
      per_page: perPage,
    });
  };

  return (
    <StoreReportLayout
      title="Залишки матеріалів"
      description="Поточні залишки та собівартість матеріалів на складі"
      activeTab="balances"
    >
      <BalanceFilters
        stores={stores}
        categories={categories}
        filters={values}
        onChange={handleFilterChange}
        onReset={handleReset}
        loading={loading}
      />

      <div
        aria-busy={loading}
        className={`space-y-5 transition-opacity ${loading ? 'opacity-60' : 'opacity-100'}`}
      >
        <BalanceSummary summary={report.summary} />

        <BalanceTable rows={report.data} />

        <ReportPagination
          pagination={report.pagination}
          onPageChange={handlePageChange}
          onPerPageChange={handlePerPageChange}
          loading={loading}
        />
      </div>
    </StoreReportLayout>
  );
}
