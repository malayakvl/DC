import { router } from '@inertiajs/react';
import React, { useEffect, useRef, useState } from 'react';
import { useSelector } from 'react-redux';
import { appLangSelector } from '@/Redux/Layout/selectors';
import Lang from 'lang.js';
import lngAct from '../../../Lang/Act/translation';
import InputSelect from '../../../Components/Form/InputSelect';
import InputCalendar from '../../../Components/Form/InputCalendar';
import InputCustomerSelect from '../../../Components/Form/InputCustomerSelect';
import FormHeader from '../../../Components/Common/FormHeader';
import StickyFormFooter from '../../../Components/Common/StickyFormFooter';
import axios from 'axios';
import ActRows from './RowNext';
import { emptyActRow, useActRows } from '../hooks/useActRows';
import { useActFifoValidation } from '../hooks/useActFifoValidation';
import { buildActSavePayload } from '../functions/actPayload';
import type { ActFields, ActRow, ActComponent } from '../types';

function dateTime(value: unknown): string {
  const text = String(value ?? '').replace('T', ' ');
  if (/^\d{4}-\d{2}-\d{2}$/.test(text)) return text + ' 00:00:00';
  if (/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}$/.test(text)) return text + ':00';
  return text;
}
function normalizeRow(row: any): ActRow {
  return {
    ...emptyActRow(),
    pricing_id: Number(row.pricing_id ?? row.service_id ?? row.product_id),
    service_name: row.service_name ?? row.product ?? row.service ?? row.name ?? '',
    quantity: Number(row.quantity ?? row.qty ?? 1),
    components: (row.components ?? []).map((c: any): ActComponent => ({
      material_id: Number(c.material_id ?? c.product_id ?? c.id),
      material_name: c.material_name ?? c.product ?? c.name ?? '',
      quantity: String(c.quantity),
      ...(c.base_quantity === undefined ? {} : { base_quantity: c.base_quantity === null ? null : String(c.base_quantity) }),
      ...(c.mark_up == null ? {} : { mark_up: String(c.mark_up) }),
      ...(Array.isArray(c.broken_batch_ids)
        ? { broken_batch_ids: c.broken_batch_ids.map(Number) }
        : {}),
    })),
  };
}
export default function Form({
  statusData = [],
  patientsData = [],
  customerData = [],
  visitsData = [],
  formData,
  formRowData = [],
}: {
  clinicData?: any;
  statusData?: any[];
  patientsData?: any[];
  customerData?: any[];
  visitsData?: any[];
  formData: any;
  formRowData?: any[];
}) {
  const appLang = useSelector(appLangSelector);
  const msg = new Lang({ messages: lngAct, locale: appLang });
  const [values, setValues] = useState<ActFields>({
    act_date: dateTime(formData.act_date),
    patient_id: formData.patient_id ?? '',
    doctor_id: formData.doctor_id ?? null,
    visit_id: formData.visit_id ?? null,
    status: formData.status ?? 'draft',
  });
  const controller = useActRows(formRowData.map(normalizeRow));
  const [loadingVisit, setLoadingVisit] = useState(false);
  const [processing, setProcessing] = useState(false);
  const [recentlySuccessful, setRecentlySuccessful] = useState(false);
  const [error, setError] = useState('');
  const request = useRef<AbortController | null>(null);
  const submitting = useRef(false);
  const preview = useActFifoValidation(
    values.act_date,
    controller.rows,
    !loadingVisit && formData.status !== 'posted'
  );
  async function loadVisit(visit: any) {
    request.current?.abort();
    const current = new AbortController();
    request.current = current;
    setLoadingVisit(true);
    setError('');
    try {
      const rows = await Promise.all(
        (visit.services ?? []).map(async (service: any) => {
          const id = Number(service.pricing_id ?? service.service_id ?? service.id);
          const quantity = Number(service.quantity ?? service.qty ?? 1);
          const response = await axios.post(
            '/service/findServiceItems',
            { serviceId: id },
            { signal: current.signal }
          );
          return normalizeRow({
            ...service,
            pricing_id: id,
            quantity,
            components: (response.data.items ?? []).map((c: any) => ({
              ...c,
              base_quantity: String(c.base_quantity ?? c.quantity),
              quantity: (Number(c.quantity ?? c.base_quantity) * quantity).toFixed(4),
            })),
          });
        })
      );
      if (!current.signal.aborted) controller.replaceRows(rows);
    } catch {
      if (!current.signal.aborted) {
        controller.replaceRows([]);
        setError('Не вдалося завантажити послуги візиту.');
      }
    } finally {
      if (!current.signal.aborted) setLoadingVisit(false);
    }
  }
  useEffect(() => {
    if (!formRowData.length && formData.visit_id) {
      const visit = visitsData.find((v) => String(v.id) === String(formData.visit_id));
      if (visit) void loadVisit(visit);
    }
    return () => request.current?.abort();
  }, []);
  function handleChangeSelect(e: any) {
    const key = e.target.id || e.target.name;
    const value = e.target.value;
    if (key === 'visit_id') {
      const visit = visitsData.find((v) => String(v.id) === String(value));
      if (
        controller.rows.some((r) => r.pricing_id !== null) &&
        !window.confirm('Замінити послуги акта послугами вибраного візиту?')
      )
        return;
      setValues((v) => ({
        ...v,
        visit_id: value || null,
        ...(visit
          ? {
              patient_id: visit.patient_id ?? '',
              doctor_id: visit.doctor_id ?? null,
              act_date: dateTime(`${visit.event_date} ${visit.event_time_from}`),
            }
          : {}),
      }));
      if (visit) void loadVisit(visit);
      return;
    }
    setValues((v) => ({ ...v, [key]: value }));
  }
  function handleChangeCalendar(date: any) {
    setValues((v) => ({ ...v, act_date: dateTime(date) }));
  }

  const submit = (event: React.FormEvent) => {
    event.preventDefault();
    if (submitting.current || loadingVisit || formData.status === 'posted') return;
    setError('');

    try {
      if (controller.rows.some((r) => r.pricing_id === null && r.service_name.trim()))
        throw new Error('Завершіть вибір послуги або очистіть рядок.');

      const payload = buildActSavePayload(values, controller.rows);
      if (values.status === 'posted' && !preview.canPost)
        throw new Error('Дочекайтеся розрахунку та усуньте дефіцит перед проведенням.');

      submitting.current = true;
      setProcessing(true);
      setRecentlySuccessful(false);

      router.post(
        '/act/update',
        {
          ...(formData.id ? { id: Number(formData.id) } : {}),
          payload: {
            ...payload,
            rows: payload.rows.map((r) => ({
              ...r,
              components: r.components.map((c) => ({ ...c })),
            })),
          },
        },
        {
          onError: (errors) => setError(Object.values(errors).join('\n')),
          onSuccess: () => setRecentlySuccessful(true),
          onFinish: () => {
            submitting.current = false;
            setProcessing(false);
          },
        }
      );
    } catch (e) {
      submitting.current = false;
      setProcessing(false);
      setError(e instanceof Error ? e.message : 'Помилка збереження.');
    }
  };

  if (formData.status === 'posted') return <p>Проведений акт доступний лише для перегляду.</p>;

  return (
    <section>
      <div className="flex flex-col gap-3 mt-2">
        <FormHeader
          title={formData?.id ? msg.get('act.title.edit') : msg.get('act.title.create')}
          description={msg.get('act.title.description')}
          backUrl="/acts"
        />
      </div>

      <form onSubmit={submit} className="space-y-4 py-6">
        <fieldset disabled={processing || loadingVisit} className="space-y-4">
          {/* Картка реквізитів */}
          <div className="bg-white px-6 py-5 rounded-2xl shadow-sm border border-gray-100 flex flex-col gap-4">
            <div className="flex items-center justify-between">
              <div className="flex items-center gap-2">
                <h2 className="text-sm font-bold uppercase tracking-wider text-slate-500 mt-1 mb-1 p-0">
                  Реквізити акта та пацієнт
                </h2>
              </div>
            </div>

            <div className="grid grid-cols-1 md:grid-cols-3 gap-2">
              <div className="flex flex-col ">
                <InputCalendar
                  name="act_date"
                  values={values}
                  onChange={handleChangeCalendar}
                  label="Дата та час"
                  className="input-text filter-select-bordered w-full"
                />
              </div>

              <div className="flex flex-col ">
                <label className="input-label ">Номер акта</label>
                <input
                  readOnly
                  value={formData.act_number ?? 'Буде присвоєно при збереженні'}
                  className="input-text filter-select-bordered w-full"
                />
              </div>

              <div className="flex flex-col ">
                <InputSelect
                  translatable={false}
                  name={'status'}
                  values={values}
                  value={values.status}
                  options={statusData}
                  onChange={handleChangeSelect}
                  required
                  className="filter-select-bordered w-full"
                  label={msg.get('act.status')}
                />
              </div>

              <div className="flex flex-col ">
                <InputSelect
                  translatable={false}
                  name={'visit_id'}
                  values={values}
                  value={values.visit_id}
                  options={visitsData}
                  onChange={handleChangeSelect}
                  className="filter-select-bordered w-full"
                  label={msg.get('act.visit')}
                />
              </div>

              <div className="flex flex-col ">
                <InputCustomerSelect
                  name={'patient_id'}
                  values={values}
                  value={values.patient_id}
                  options={patientsData}
                  onChange={handleChangeSelect}
                  required
                  className="filter-select-bordered w-full"
                  label={msg.get('act.patient')}
                />
              </div>

              <div className="flex flex-col ">
                <InputCustomerSelect
                  name={'doctor_id'}
                  className="filter-select-bordered w-full"
                  values={values}
                  value={values.doctor_id}
                  required={true}
                  options={customerData}
                  onChange={handleChangeSelect}
                  label={msg.get('act.person')}
                />
              </div>
            </div>
          </div>

          {loadingVisit && (
            <div className="text-sm text-teal-600 font-medium px-2">
              {msg.get('act.load.data.visits')}
            </div>
          )}
          {(preview.error || error) && (
            <div role="alert" className="text-sm text-red-600 px-2">
              {error || preview.error}
            </div>
          )}
          {preview.hasShortage && (
            <div className="text-sm text-red-600">
              Недостатньо матеріалів. Можна зберегти чернетку.
            </div>
          )}

          {/* Таблиця послуг/товарів */}
          <div className="relative rounded-2xl bg-white shadow-sm border border-slate-100 overflow-hidden flex flex-col">
            <div className="p-6 flex items-center justify-between border-b border-slate-100 bg-slate-50/50 w-full overflow-x-auto">
              <table className="w-full text-left border-collapse">
                <thead>
                  <tr>
                    <th className="text-slate-400 text-xs uppercase tracking-wider border-b border-slate-100 pb-3">
                      {msg.get('act.service')}
                    </th>
                    <th className="text-slate-400 text-xs uppercase tracking-wider border-b border-slate-100 pb-3 w-qty text-center">
                      {msg.get('act.qty')}
                    </th>
                    <th className="text-slate-400 text-xs uppercase tracking-wider border-b border-slate-100 pb-3 w-price text-center">
                      {msg.get('act.price')}
                    </th>
                    <th className="text-slate-400 text-xs uppercase tracking-wider border-b border-slate-100 pb-3 w-price text-center">
                      {msg.get('act.total')}
                    </th>
                    <th className="text-slate-400 text-xs uppercase tracking-wider border-b border-slate-100 pb-3 w-btn" />
                    <th className="text-slate-400 text-xs uppercase tracking-wider border-b border-slate-100 pb-3 w-btn" />
                  </tr>
                </thead>
                <tbody>
                  <ActRows
                    controller={controller}
                    result={preview.result}
                    pending={preview.pending}
                    disabled={processing || loadingVisit}
                  />
                </tbody>
              </table>
            </div>
          </div>

          <div className="text-right font-semibold">
            Всього: {preview.result?.totals.total ?? '—'} ₴
          </div>
        </fieldset>
        <StickyFormFooter
          backUrl="/acts"
          backLabel="Повернутись"
          saveLabel="Зберегти"
          processingLabel="Збереження..."
          successMessage="Збережено успішно!"
          processing={processing || loadingVisit}
          recentlySuccessful={recentlySuccessful}
          onSave={undefined}
        />
      </form>
    </section>
  );
}
