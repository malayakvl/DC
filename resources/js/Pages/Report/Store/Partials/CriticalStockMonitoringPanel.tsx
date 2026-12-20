import { useEffect, useRef, useState } from 'react';
import { Settings2, Search, Loader2 } from 'lucide-react';
import {
  getSettings,
  bulkUpdateSettings,
  getSettingsErrors,
  isSettingsRequestCancelled,
} from './criticalStockSettingsApi';
import type {
  CategoryOption,
  MonitoringMode,
  StoreMaterialSettingFilters,
  StoreMaterialSettingReport,
} from '../Types';

type Props = {
  storeId: number;
  categories: CategoryOption[];
  onChanged: () => void;
  disabled?: boolean;
  refreshVersion: number;
  onSavingChange: (saving: boolean) => void;
};

const initialFilters: StoreMaterialSettingFilters = {
  search: '',
  category_id: null,
  is_instrument: null,
  monitoring_mode: null,
  page: 1,
  per_page: 25,
};
const modes: Record<MonitoringMode, string> = {
  automatic: 'За замовчуванням',
  custom: 'Власні налаштування',
  excluded: 'Не контролюється',
};

const modeDescriptions: Record<MonitoringMode, string> = {
  automatic: 'Стандартні параметри прогнозування, без власних мінімальних залишків.',
  custom: 'Збережені власні параметри контролю запасів.',
  excluded: 'Не відображається у звіті критичних залишків.',
};

// The parent should key this component by storeId and prevent store changes during mutations.
export default function CriticalStockMonitoringPanel({
  storeId,
  categories,
  onChanged,
  refreshVersion,
  onSavingChange,
  disabled = false,
}: Props) {
  const [open, setOpen] = useState(false);
  const [filters, setFilters] = useState(initialFilters);
  const [search, setSearch] = useState('');
  const [report, setReport] = useState<StoreMaterialSettingReport | null>(null);
  const [selected, setSelected] = useState<number[]>([]);
  const [loading, setLoading] = useState(false);
  const [saving, setSaving] = useState(false);
  const [error, setError] = useState('');
  const [notice, setNotice] = useState('');
  const [revision, setRevision] = useState(0);
  const [confirm, setConfirm] = useState<boolean | null>(null);
  const mutation = useRef(false);
  const request = useRef(0);
  const busy = disabled || loading || saving;

  useEffect(() => {
    if (!open) return;
    const controller = new AbortController();
    const id = ++request.current;
    setLoading(true);
    setReport(null);
    setSelected([]);
    setConfirm(null);
    setError('');
    getSettings(storeId, filters, controller.signal)
      .then((data) => {
        if (id === request.current) setReport(data);
      })
      .catch((e: unknown) => {
        if (id === request.current && !isSettingsRequestCancelled(e)) {
          setError(Object.values(getSettingsErrors(e)).flat().join(' '));
        }
      })
      .finally(() => {
        if (id === request.current) setLoading(false);
      });
    return () => {
      request.current++;
      controller.abort();
    };
  }, [open, storeId, filters, revision, refreshVersion]);

  const change = (next: Partial<StoreMaterialSettingFilters>) => {
    if (busy || mutation.current) return;
    setSelected([]);
    setConfirm(null);
    setReport(null);
    setNotice('');
    setFilters((prev) => ({ ...prev, page: 1, ...next }));
  };
  const rows = report?.data ?? [];
  const allSelected = rows.length > 0 && rows.every((row) => selected.includes(row.material_id));
  const toggle = (id: number) => {
    setConfirm(null);
    setSelected((prev) => (prev.includes(id) ? prev.filter((item) => item !== id) : [...prev, id]));
  };
  const applyBulk = async (monitored: boolean) => {
    if (busy || mutation.current || !selected.length) return;
    mutation.current = true;
    onSavingChange(true);
    setSaving(true);
    setError('');
    setNotice('');
    setConfirm(null);
    try {
      const result = await bulkUpdateSettings({
        store_id: storeId,
        material_ids: selected,
        is_monitored: monitored,
      });
      setNotice(result.message);
      setSelected([]);
      setReport(null);
      setFilters((prev) => ({ ...prev, page: 1 }));
      setRevision((prev) => prev + 1);
    } catch (e: unknown) {
      setError(Object.values(getSettingsErrors(e)).flat().join(' '));
      return;
    } finally {
      mutation.current = false;
      setSaving(false);
      onSavingChange(false);
    }
    onChanged();
  };

  return (
    <section className="rounded-xl border border-slate-200 bg-white p-4 space-y-4">
      <button
        type="button"
        disabled={disabled || saving}
        onClick={() => {
          setOpen(!open);
          setConfirm(null);
          setLoading(false);
        }}
        aria-expanded={open}
        className="flex items-center gap-2 text-sm font-medium text-teal-700 disabled:opacity-50"
      >
        <Settings2 className="h-4 w-4" /> Управління моніторингом
      </button>
      {open && (
        <>
          <p className="text-sm text-slate-500">
            Керуйте тим, які матеріали відображаються у звіті критичних залишків. Вимкнення контролю
            не впливає на складський облік. Вибір діє лише на поточній сторінці.
          </p>
          <fieldset disabled={busy} className="space-y-4 disabled:opacity-60">
            <form
              className="flex flex-wrap gap-2"
              onSubmit={(e) => {
                e.preventDefault();
                change({ search: search.trim() });
              }}
            >
              <input
                aria-label="Пошук матеріалу"
                value={search}
                onChange={(e) => setSearch(e.target.value)}
                maxLength={255}
                placeholder="Назва матеріалу"
                className="min-w-0 flex-1 rounded-lg border border-slate-200 px-3 py-2 text-sm"
              />
              <button
                type="submit"
                className="flex items-center gap-2 rounded-lg border border-slate-200 px-3 py-2 text-sm"
              >
                <Search className="h-4 w-4" /> Знайти
              </button>
              <select
                aria-label="Категорія"
                value={filters.category_id ?? ''}
                onChange={(e) =>
                  change({ category_id: e.target.value ? Number(e.target.value) : null })
                }
                className="rounded-lg border border-slate-200 px-3 py-2 text-sm"
              >
                <option value="">Усі категорії</option>
                {categories.map((c) => (
                  <option key={c.id} value={c.id}>
                    {c.name}
                  </option>
                ))}
              </select>
              <select
                aria-label="Режим моніторингу"
                value={filters.monitoring_mode ?? ''}
                onChange={(e) =>
                  change({ monitoring_mode: (e.target.value || null) as MonitoringMode | null })
                }
                className="rounded-lg border border-slate-200 px-3 py-2 text-sm"
              >
                <option value="">Усі режими</option>
                {Object.entries(modes).map(([value, label]) => (
                  <option key={value} value={value}>
                    {label}
                  </option>
                ))}
              </select>
            </form>
            {report && (
              <>
                <div className="flex flex-wrap gap-4 text-sm text-slate-600">
                  <span>Усього: {report.summary.total}</span>
                  <span>За замовчуванням: {report.summary.automatic}</span>
                  <span>Власні налаштування: {report.summary.custom}</span>
                  <span>Не контролюються: {report.summary.excluded}</span>
                </div>
                <div className="flex flex-wrap items-center gap-2 text-sm">
                  <span>Вибрано: {selected.length}</span>
                  <button
                    type="button"
                    disabled={!selected.length}
                    onClick={() => setConfirm(false)}
                    className="rounded-lg border border-rose-200 px-3 py-2 text-rose-700 disabled:opacity-40"
                  >
                    Вимкнути контроль
                  </button>
                  <button
                    type="button"
                    disabled={!selected.length}
                    onClick={() => setConfirm(true)}
                    className="rounded-lg border border-teal-200 px-3 py-2 text-teal-700 disabled:opacity-40"
                  >
                    Увімкнути контроль
                  </button>
                </div>
                {confirm !== null && (
                  <div className="flex flex-wrap items-center gap-3 rounded-lg border border-slate-200 p-3 text-sm">
                    <span>
                      {confirm ? 'Увімкнути контроль запасів' : 'Вимкнути контроль запасів'} для{' '}
                      {selected.length} вибраних матеріалів?
                    </span>
                    <button
                      type="button"
                      onClick={() => void applyBulk(confirm)}
                      className="rounded-lg bg-teal-600 px-3 py-2 text-white"
                    >
                      Підтвердити
                    </button>
                    <button type="button" onClick={() => setConfirm(null)}>
                      Скасувати
                    </button>
                  </div>
                )}
                <div className="overflow-x-auto">
                  <table className="w-full text-left text-sm">
                    <thead className="bg-slate-50 text-slate-500">
                      <tr>
                        <th className="p-3">
                          <input
                            type="checkbox"
                            aria-label="Вибрати поточну сторінку"
                            checked={allSelected}
                            disabled={!rows.length}
                            onChange={() => {
                              setConfirm(null);
                              setSelected(allSelected ? [] : rows.map((r) => r.material_id));
                            }}
                          />
                        </th>
                        <th className="p-3">Матеріал</th>
                        <th className="p-3">Контроль запасів</th>
                      </tr>
                    </thead>
                    <tbody>
                      {rows.map((row) => (
                        <tr key={row.material_id} className="border-b border-slate-100">
                          <td className="p-3">
                            <input
                              type="checkbox"
                              aria-label={`Вибрати ${row.material_name}`}
                              checked={selected.includes(row.material_id)}
                              onChange={() => toggle(row.material_id)}
                            />
                          </td>
                          <td className="p-3">{row.material_name}</td>
                          <td
                            className={`p-3 ${row.monitoring_mode === 'excluded' ? 'text-rose-600' : 'text-slate-600'}`}
                          >
                            {modes[row.monitoring_mode]}
                            <div className="mt-1 text-xs text-slate-500">
                              {modeDescriptions[row.monitoring_mode]}
                            </div>
                          </td>
                        </tr>
                      ))}
                    </tbody>
                  </table>
                  {!rows.length && (
                    <p className="p-4 text-center text-sm text-slate-500">Матеріали не знайдено</p>
                  )}
                </div>
                <div className="flex flex-wrap items-center justify-between gap-2 text-sm text-slate-600">
                  <span>Знайдено: {report.pagination.total}</span>
                  <div className="flex items-center gap-3">
                    <button
                      type="button"
                      disabled={report.pagination.current_page <= 1}
                      onClick={() => change({ page: report.pagination.current_page - 1 })}
                      className="rounded border px-3 py-1 disabled:opacity-40"
                    >
                      Назад
                    </button>
                    <span>
                      {report.pagination.current_page} / {report.pagination.last_page}
                    </span>
                    <button
                      type="button"
                      disabled={report.pagination.current_page >= report.pagination.last_page}
                      onClick={() => change({ page: report.pagination.current_page + 1 })}
                      className="rounded border px-3 py-1 disabled:opacity-40"
                    >
                      Далі
                    </button>
                  </div>
                </div>
              </>
            )}
          </fieldset>
          {(loading || saving) && (
            <div role="status" className="flex items-center gap-2 text-sm text-slate-500">
              <Loader2 className="h-4 w-4 animate-spin" />
              {saving ? 'Збереження…' : 'Завантаження…'}
            </div>
          )}
          {error && (
            <div role="alert" className="text-sm text-rose-700">
              {error}{' '}
              {!report && (
                <button
                  type="button"
                  disabled={busy}
                  onClick={() => setRevision((prev) => prev + 1)}
                  className="underline"
                >
                  Повторити
                </button>
              )}
            </div>
          )}
          {notice && (
            <p role="status" className="text-sm text-teal-700">
              {notice}
            </p>
          )}
        </>
      )}
    </section>
  );
}
