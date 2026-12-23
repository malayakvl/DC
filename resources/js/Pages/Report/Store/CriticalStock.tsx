import { useEffect, useRef, useState } from 'react';
import { router } from '@inertiajs/react';

import StoreReportLayout from './Partials/StoreReportLayout';
import CriticalStockFilters from './Partials/CriticalStockFilters';
import CriticalStockSummary from './Partials/CriticalStockSummary';
import CriticalStockTable from './Partials/CriticalStockTable';
import CriticalStockMonitoringPanel from './Partials/CriticalStockMonitoringPanel';
import CriticalStockSettingsModal from './Partials/CriticalStockSettingsModal';
import {
  getSettings,
  saveSettings,
  resetSettings,
  getSettingsErrors,
  isSettingsRequestCancelled,
} from './Partials/criticalStockSettingsApi';
import type { MonitoringErrors } from './Partials/criticalStockSettingsApi';
import ReportPagination from './Partials/ReportPagination';

import type {
  CriticalStockPageProps,
  CriticalStockFilters as Filters,
  CriticalStockStatus,
  CriticalStockRow,
  StoreMaterialSettingRow,
  StoreMaterialSettingPayload,
} from './Types';

const REPORT_URL = '/reports/store/critical-stock';

const FILTER_KEYS = ['store_id', 'category_id', 'search', 'status', 'is_instrument'] as const;

export default function CriticalStock({
  stores,
  categories,
  report,
  filters,
}: CriticalStockPageProps) {
  const [values, setValues] = useState<Filters>(filters);
  const [loading, setLoading] = useState(false);

  const [selected, setSelected] = useState<{
    material: StoreMaterialSettingRow;
    row: CriticalStockRow;
  } | null>(null);
  const [settingsLoading, setSettingsLoading] = useState(false);
  const [saving, setSaving] = useState(false);
  const [settingsErrors, setSettingsErrors] = useState<MonitoringErrors>({});
  const [pageMessage, setPageMessage] = useState('');
  const settingsRequest = useRef<AbortController | null>(null);
  const mutationPending = useRef(false);
  const mounted = useRef(true);
  const [bulkSaving, setBulkSaving] = useState(false);
  const [refreshVersion, setRefreshVersion] = useState(0);
  const busy = bulkSaving || loading || settingsLoading || saving || selected !== null;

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
    mounted.current = true;
    return () => {
      mounted.current = false;
      settingsRequest.current?.abort();
      cancelPending();
    };
  }, []);

  const dirty = FILTER_KEYS.some((key) => values[key] !== filters[key]);

  const hasStore = filters.store_id !== null;

  // --------------------------------------------------
  // Report request
  // --------------------------------------------------

  const fetchReport = (next: Filters) => {
    const requestId = ++requestIdRef.current;

    setLoading(true);

    router.get(
      REPORT_URL,
      {
        store_id: next.store_id ?? undefined,
        category_id: next.category_id ?? undefined,
        search: next.search || undefined,
        status: next.status ?? undefined,

        is_instrument: next.is_instrument === null ? undefined : Number(next.is_instrument),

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
    if (busy) {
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
    if (busy || valuesRef.current.store_id === null) {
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
      status: null,
      is_instrument: null,
    });
  };

  // --------------------------------------------------
  // Summary status filter
  // --------------------------------------------------

  const handleStatusChange = (status: CriticalStockStatus | null) => {
    if (busy || dirty || !hasStore || status === filters.status) {
      return;
    }

    cancelPending();

    fetchReport({
      ...filters,
      status,
      page: 1,
    });
  };

  // --------------------------------------------------
  // Pagination
  // --------------------------------------------------

  const handlePageChange = (page: number) => {
    if (
      busy ||
      dirty ||
      !hasStore ||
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
      busy ||
      dirty ||
      !hasStore ||
      perPage === filters.per_page ||
      perPage < 1 ||
      perPage > 100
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

  // --------------------------------------------------
  // Individual monitoring settings
  // --------------------------------------------------

  const handleOpenSettings = async (row: CriticalStockRow) => {
    const storeId = filters.store_id;
    if (busy || dirty || storeId === null || settingsRequest.current) return;

    const controller = new AbortController();
    settingsRequest.current = controller;
    setSettingsLoading(true);
    setPageMessage('');
    setSettingsErrors({});

    try {
      const result = await getSettings(
        storeId,
        {
          material_id: row.material_id,
          page: 1,
          per_page: 1,
        },
        controller.signal
      );

      if (controller.signal.aborted || !mounted.current) return;

      const material = result.data[0];
      if (
        !material ||
        result.pagination.total !== 1 ||
        Number(material.material_id) !== Number(row.material_id) ||
        Number(material.store_id) !== Number(storeId)
      ) {
        setPageMessage('Налаштування матеріалу не знайдено. Оновіть звіт.');
        return;
      }

      setSelected({ material, row });
    } catch (error) {
      if (!controller.signal.aborted && !isSettingsRequestCancelled(error) && mounted.current) {
        setPageMessage(Object.values(getSettingsErrors(error)).flat().join(' '));
      }
    } finally {
      if (settingsRequest.current === controller) {
        settingsRequest.current = null;
        if (mounted.current) setSettingsLoading(false);
      }
    }
  };

  const handleCloseSettings = () => {
    if (mutationPending.current) return;
    setSelected(null);
    setSettingsErrors({});
  };

  const mutateSettings = async (operation: () => Promise<{ message: string }>) => {
    if (!selected || mutationPending.current) return;
    mutationPending.current = true;
    setSaving(true);
    setSettingsErrors({});
    setPageMessage('');

    try {
      const result = await operation();
      if (!mounted.current) return;
      setSelected(null);
      setPageMessage(result.message);
      setRefreshVersion((version) => version + 1);
      cancelPending();
      fetchReport({ ...filters, page: 1 });
    } catch (error) {
      if (mounted.current) setSettingsErrors(getSettingsErrors(error));
    } finally {
      mutationPending.current = false;
      if (mounted.current) setSaving(false);
    }
  };

  const handleSaveSettings = (payload: StoreMaterialSettingPayload) => {
    if (
      !selected ||
      payload.store_id !== selected.material.store_id ||
      payload.material_id !== selected.material.material_id
    )
      return;
    void mutateSettings(() => saveSettings(payload));
  };

  const handleResetSettings = () => {
    if (!selected || selected.material.id === null) return;
    const { store_id, material_id } = selected.material;
    void mutateSettings(() => resetSettings(store_id, material_id));
  };

  // --------------------------------------------------
  // Applied report context
  // --------------------------------------------------

  const storeName = stores.find((store) => store.id === filters.store_id)?.name ?? '—';

  return (
    <StoreReportLayout
      title="Критичні залишки"
      description="Контроль запасів, прогноз вичерпання та планування закупівель"
      activeTab="alerts"
    >
      <CriticalStockFilters
        stores={stores}
        categories={categories}
        filters={values}
        onChange={handleFilterChange}
        onReset={handleReset}
        onApply={handleApply}
        dirty={dirty}
        loading={busy}
      />

      <div
        aria-busy={busy}
        className={`space-y-5 transition-opacity ${loading ? 'opacity-60' : 'opacity-100'}`}
      >
        <div className="flex flex-wrap items-center gap-2 text-sm text-slate-600" role="status">
          <span>{storeName}</span>

          {dirty && <span className="text-amber-600">· Фільтри змінено</span>}
        </div>

        {settingsLoading && (
          <p role="status" className="text-sm text-slate-500">
            Завантаження налаштувань...
          </p>
        )}
        {pageMessage && (
          <p
            role="status"
            className="rounded-lg border border-slate-200 p-3 text-sm text-slate-700"
          >
            {pageMessage}
          </p>
        )}

        {filters.store_id !== null && (
          <CriticalStockMonitoringPanel
            key={filters.store_id}
            storeId={filters.store_id}
            categories={categories}
            disabled={busy || dirty}
            refreshVersion={refreshVersion}
            onSavingChange={setBulkSaving}
            onChanged={() => {
              if (!mounted.current) return;
              setPageMessage('');
              cancelPending();
              fetchReport({ ...filters, page: 1 });
            }}
          />
        )}

        <CriticalStockSummary
          summary={report.summary}
          activeStatus={filters.status}
          onStatusChange={handleStatusChange}
          loading={busy || dirty || !hasStore}
        />

        <CriticalStockTable
          rows={report.data}
          total={report.pagination.total}
          loading={busy}
          disabled={busy || dirty || !hasStore}
          onSettings={handleOpenSettings}
        />

        <ReportPagination
          pagination={report.pagination}
          onPageChange={handlePageChange}
          onPerPageChange={handlePerPageChange}
          loading={busy || dirty || !hasStore}
        />
      </div>
      {selected && (
        <CriticalStockSettingsModal
          material={selected.material}
          unitName={selected.row.unit_name}
          weightUnitName={selected.row.weight_unit_name}
          saving={saving}
          errors={settingsErrors}
          onClose={handleCloseSettings}
          onSave={handleSaveSettings}
          onReset={handleResetSettings}
        />
      )}
    </StoreReportLayout>
  );
}
