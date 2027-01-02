import React, { useEffect, useRef, useState } from 'react';
import { Link, router } from '@inertiajs/react';
import axios from 'axios';
import { CheckCircle2, Plus, RefreshCw, Trash2, Printer } from 'lucide-react';
import FormHeader from '../../../Components/Common/FormHeader';
import StickyFormFooter from '../../../Components/Common/StickyFormFooter';
import ConfirmDialog, { useConfirmation } from '../../Inventory/Partials/ConfirmDialog';
import Row from './Row';
import { MaterialPicker, PatientPicker } from './Pickers';
import { appLangSelector } from '@/Redux/Layout/selectors';
import Lang from 'lang.js';
import lngInvoiceOutgoing from '../../../Lang/InvoiceOutgoing/translation';

import {
  calculateTotals,
  getError,
  headerFrom,
  jsonOptions,
  matchesPreview,
  moneyDifference,
  moneyInput,
  payload,
  rowFrom,
  urls,
  type FormProps,
  type EditableRow,
  type Errors,
  type Header,
  type Id,
  type Material,
  type Patient,
  type Preview,
} from './model';
import { useSelector } from 'react-redux';

type Mode = 'create' | 'edit' | 'view';
const fieldClass =
  'mt-1 block w-full rounded-lg border-slate-200 text-sm focus:border-teal-500 focus:ring-teal-500 disabled:bg-slate-50 disabled:text-slate-500';
const buttonClass =
  'inline-flex items-center gap-2 rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm text-slate-700 hover:bg-slate-50 disabled:opacity-40 disabled:cursor-not-allowed';
const primaryClass =
  'inline-flex items-center gap-2 rounded-lg bg-teal-600 px-4 py-2 text-sm font-medium text-white hover:bg-teal-700 disabled:opacity-50 disabled:cursor-not-allowed';

function uncertain(error: unknown) {
  return (
    !axios.isAxiosError(error) ||
    !error.response ||
    error.response.status >= 500 ||
    error.response.status === 409
  );
}

export default function Form({
  formData,
  formRowData = [],
  storeData = [],
  currencyData = [],
  taxData = [],
  patientData = [],
  permissions,
  mode,
}: FormProps & { mode: Mode }) {
  const appLang = useSelector(appLangSelector);
  const msg = new Lang({
    messages: lngInvoiceOutgoing,
    locale: appLang,
  });
  const { ask, options: confirmation, answer } = useConfirmation();
  const id = formData.id;
  const creating = mode === 'create' && id === null;
  const posted = formData.status === 'posted';
  const [header, setHeader] = useState<Header>(() => headerFrom(formData));
  const [rows, setRows] = useState<EditableRow[]>(() => formRowData.map(rowFrom));
  const [patient, setPatient] = useState<Patient | null>(
    () =>
      patientData.find((p) => String(p.id) === String(formData.patient_id)) ??
      (formData.patient_id == null
        ? null
        : { id: formData.patient_id, name: formData.patient_name ?? `#${formData.patient_id}` })
  );
  const [baseline, setBaseline] = useState(() =>
    JSON.stringify(payload(id, headerFrom(formData), formRowData.map(rowFrom)))
  );
  const [busy, setBusy] = useState(false);
  const [errors, setErrors] = useState<Errors>({});
  const [message, setMessage] = useState('');
  const [notice, setNotice] = useState('');
  const [preview, setPreview] = useState<Preview | null>(null);
  const [refreshRequired, setRefreshRequired] = useState(false);
  const [finished, setFinished] = useState(false);
  const [postedLocally, setPostedLocally] = useState(false);
  const [createdId, setCreatedId] = useState<Id | null>(null);
  const [picker, setPicker] = useState(false);
  const lock = useRef(false);
  const allowedNavigation = useRef(false);
  const nextKey = useRef(0);
  const editable =
    mode !== 'view' && !posted && !finished && (creating ? !!permissions.create : permissions.edit);
  const data = payload(id, header, rows);
  const dirty = JSON.stringify(data) !== baseline;
  const selectedTax = taxData.find((tax) => String(tax.id) === header.tax_id);
  const rate = !creating && !dirty && !finished ? formData.tax_rate : (selectedTax?.rate ?? null);
  const totals =
    editable || finished
      ? calculateTotals(rows, rate)
      : { net: formData.total_net, tax: formData.total_tax, total: formData.total_amount };
  const displayTotals = preview
    ? { net: preview.total_net, tax: preview.total_tax, total: preview.total_amount }
    : totals;
  const disabled = busy || refreshRequired || finished || confirmation !== null || picker;
  const previewUrl = id == null ? null : urls.preview(id);
  const postUrl = id == null ? null : urls.post(id);
  const deleteUrl = id == null ? null : urls.destroy(id);
  const canCheck =
    Boolean(previewUrl) && editable && !creating && !dirty && !!id && rows.length > 0 && !disabled;
  const canStartPost = Boolean(postUrl) && canCheck && permissions.post === true;
  const backUrl = permissions.view ? urls.list : '/';
  const showCost = posted || preview !== null;
  const currency = currencyData.find((x) => String(x.id) === header.currency_id);
  const symbol = currency?.symbol ?? '₴';
  const cost = posted ? formData.cost_amount : preview?.cost_amount;
  const profit = posted
    ? moneyDifference(String(formData.total_net), String(formData.cost_amount))
    : preview?.gross_profit;
  const title = creating
    ? 'Створення видаткової накладної'
    : `Видаткова накладна № ${formData.invoice_number ?? ''}`;

  useEffect(() => {
    if (!editable || !dirty) return;
    const beforeUnload = (event: BeforeUnloadEvent) => {
      event.preventDefault();
      event.returnValue = '';
    };
    window.addEventListener('beforeunload', beforeUnload);
    const unsubscribe = router.on('before', (event) => {
      if (lock.current || allowedNavigation.current) return;
      const visit = event.detail.visit;
      if (visit.method !== 'get') return window.confirm('Є незбережені зміни. Залишити документ?');
      event.preventDefault();
      void ask({
        title: 'Залишити документ?',
        message: 'Незбережені зміни будуть втрачені.',
        confirmLabel: 'Вийти без збереження',
        tone: 'warning',
      }).then((confirmed) => {
        if (!confirmed) return;
        allowedNavigation.current = true;
        try {
          router.visit(visit.url, { ...visit });
        } finally {
          allowedNavigation.current = false;
        }
      });
      return false;
    });
    return () => {
      window.removeEventListener('beforeunload', beforeUnload);
      unsubscribe();
    };
  }, [editable, dirty, ask]);

  function invalidate() {
    setPreview(null);
    setErrors({});
    setMessage('');
    setNotice('');
  }
  function changeHeader<K extends keyof Header>(field: K, value: Header[K]) {
    invalidate();
    setHeader((old) => ({ ...old, [field]: value }));
    if (field === 'store_id' || field === 'invoice_date')
      setRows((old) => old.map((row) => ({ ...row, available_qty: undefined })));
  }
  function choosePatient(value: Patient | null) {
    setPatient(value);
    changeHeader('patient_id', String(value?.id ?? ''));
  }
  function addMaterials(items: Material[]) {
    invalidate();
    const added = items.map((material) => ({
      key: `new-${++nextKey.current}`,
      material_id: material.id,
      material_name: material.name,
      articul: material.articul,
      unit_name: material.unit_name,
      fact_qty: '1',
      price: moneyInput(material.retail_price),
      discount_amount: '0.00',
      available_qty: material.available_qty,
    }));
    setRows((old) => [...old, ...added]);
    setPicker(false);
  }
  function changeRow(key: string, field: 'fact_qty' | 'price' | 'discount_amount', value: string) {
    invalidate();
    setRows((old) => old.map((row) => (row.key === key ? { ...row, [field]: value } : row)));
  }
  function removeRow(key: string) {
    invalidate();
    setRows((old) => old.filter((row) => row.key !== key));
  }
  function startAction() {
    if (lock.current) return false;
    lock.current = true;
    setBusy(true);
    setErrors({});
    setMessage('');
    setNotice('');
    return true;
  }
  function finishAction() {
    lock.current = false;
    setBusy(false);
  }
  function showError(error: unknown, fallback: string, mutation = false) {
    const result = getError(error, fallback);
    setErrors(result.errors);
    setMessage(result.message);
    if (mutation && uncertain(error)) {
      setRefreshRequired(true);
      setMessage(result.message + ' Перевірте фактичний стан документа перед повторною спробою.');
    }
  }
  function visitSaved(url: string) {
    router.visit(url, { replace: true, preserveState: false, onFinish: finishAction });
  }
  async function save() {
    if (!editable || disabled || lock.current) return;
    if (!creating && !dirty) {
      setNotice('Усі зміни збережено.');
      return;
    }
    if (!header.store_id || !header.invoice_date || !header.tax_id) {
      setMessage('Оберіть склад, дату та ставку ПДВ.');
      return;
    }
    if (!totals) {
      setMessage('Перевірте кількість, ціну та знижку кожної позиції.');
      return;
    }
    if (!startAction()) return;
    setPreview(null);
    try {
      const response = await axios.post<{ id: Id }>(urls.update, data, jsonOptions);
      const savedId = response.data.id;
      if (!savedId) throw new Error('Missing invoice ID');
      setBaseline(JSON.stringify(data));
      setNotice('Чернетку збережено.');
      setFinished(true);
      if (creating) setCreatedId(savedId);
      if (permissions.edit) visitSaved(urls.edit(savedId));
      else if (permissions.view) visitSaved(urls.view(savedId) ?? backUrl);
      else finishAction();
    } catch (error) {
      showError(error, 'Не вдалося зберегти чернетку.', true);
      finishAction();
    }
  }

  async function checkStock(): Promise<Preview | null> {
    if (!canCheck || !id || !previewUrl || !startAction()) return null;
    setPreview(null);
    try {
      const { data: result } = await axios.post<Preview>(previewUrl, {}, jsonOptions);
      if (!matchesPreview(rows, rate, result)) {
        setRefreshRequired(true);
        setMessage('Чернетка змінилася. Оновіть документ.');
        return null;
      }
      setPreview(result);
      if (result.can_post) setNotice('Залишків достатньо.');
      else setMessage('Недостатньо залишків для проведення.');
      return result;
    } catch (error) {
      showError(error, 'Не вдалося перевірити залишки.');
      return null;
    } finally {
      finishAction();
    }
  }
  async function postDocument() {
    if (!canStartPost || !id || !postUrl || lock.current) return;
    const plan = preview?.can_post ? preview : await checkStock();
    if (!plan?.can_post) return;
    if (
      !(await ask({
        title: 'Провести видаткову накладну?',
        message:
          'Товари буде списано зі складу. Проведений документ не можна редагувати або видаляти.',
        confirmLabel: 'Провести',
        tone: 'primary',
      }))
    )
      return;
    if (!startAction()) return;
    setPreview(null);
    try {
      await axios.post(postUrl, {}, jsonOptions);
      setPostedLocally(true);
      setFinished(true);
      setNotice('Накладну проведено.');
      visitSaved(permissions.view ? (urls.view(id) ?? backUrl) : backUrl);
    } catch (error) {
      showError(error, 'Не вдалося провести накладну.', true);
      finishAction();
    }
  }
  async function deleteInvoice() {
    if (!editable || disabled || !permissions.delete || !id || !deleteUrl || lock.current) return;
    if (
      !(await ask({
        title: 'Видалити чернетку?',
        message: 'Документ та його позиції буде видалено. Складські залишки не зміняться.',
        confirmLabel: 'Видалити',
        tone: 'danger',
      }))
    )
      return;
    if (!startAction()) return;
    try {
      await axios.delete(deleteUrl, jsonOptions);
      setFinished(true);
      visitSaved(backUrl);
    } catch (error) {
      showError(error, 'Не вдалося видалити чернетку.', true);
      finishAction();
    }
  }

  return (
    <div className="p-4 sm:p-4 mb-0 content-data bg-content space-y-5">
      <FormHeader
        title={title}
        description={
          creating
            ? msg.get('invoice_outgoing.title.newdoc')
            : msg.get('invoice_outgoing.title.sell')
        }
        backUrl={backUrl}
      />
      <div className="bg-white rounded-xl border border-slate-200 shadow-sm p-5 space-y-4">
        <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
          <label className="block text-sm font-medium text-slate-700">
            {msg.get('invoice_outgoing.date')}
            <input
              type="date"
              className={fieldClass}
              value={header.invoice_date}
              disabled={!editable || disabled}
              onChange={(e) => changeHeader('invoice_date', e.target.value)}
            />
          </label>
          <label className="block text-sm font-medium text-slate-700">
            {msg.get('invoice_outgoing.number')}
            <input
              className={fieldClass + ' bg-slate-50'}
              value={formData.invoice_number ?? ''}
              placeholder={msg.get('invoice_outgoing.add_while_saving')}
              readOnly
            />
          </label>
          <label className="block text-sm font-medium text-slate-700">
            {msg.get('invoice_outgoing.status')}
            <select
              className={fieldClass}
              value={posted || postedLocally ? 'posted' : 'draft'}
              disabled={!canStartPost}
              title={
                !creating && !posted && !postUrl
                  ? msg.get('invoice_outgoing.road_not_include')
                  : undefined
              }
              onChange={(e) => {
                if (e.target.value === 'posted') void postDocument();
              }}
            >
              <option value="draft">{msg.get('invoice_outgoing.draft')}</option>
              {(posted || postedLocally || (!creating && permissions.post && mode !== 'view')) && (
                <option value="posted">{msg.get('invoice_outgoing.posted')}</option>
              )}
            </select>
          </label>
          <label className="block text-sm font-medium text-slate-700">
            Валюта
            <select className={fieldClass} value={header.currency_id} disabled>
              {currencyData.map((x) => (
                <option key={x.id} value={x.id}>
                  {x.name}
                </option>
              ))}
              {!currency && <option value={header.currency_id}>UAH</option>}
            </select>
          </label>
          <label className="block text-sm font-medium text-slate-700">
            {msg.get('invoice_outgoing.tax')}
            <select
              className={fieldClass}
              value={header.tax_id}
              disabled={!editable || disabled}
              onChange={(e) => changeHeader('tax_id', e.target.value)}
            >
              <option value="">{msg.get('invoice_outgoing.caption_select')}</option>
              {taxData.map((x) => (
                <option key={x.id} value={x.id}>
                  {x.name}
                </option>
              ))}
              {!selectedTax && header.tax_id && (
                <option value={header.tax_id}>{formData.tax_rate} %</option>
              )}
            </select>
          </label>
          <label className="block text-sm font-medium text-slate-700">
            Склад
            <select
              className={fieldClass}
              value={header.store_id}
              disabled={!editable || disabled}
              onChange={(e) => changeHeader('store_id', e.target.value)}
            >
              <option value="">{msg.get('invoice_outgoing.caption_select')}</option>
              {storeData.map((x) => (
                <option key={x.id} value={x.id}>
                  {x.name}
                </option>
              ))}
              {header.store_id && !storeData.some((x) => String(x.id) === header.store_id) && (
                <option value={header.store_id}>
                  {formData.store_name ?? '#' + header.store_id}
                </option>
              )}
            </select>
          </label>
          <div className="sm:col-span-2">
            <PatientPicker
              id={id}
              patient={patient}
              onSelect={choosePatient}
              disabled={!editable || disabled}
            />
          </div>
        </div>
        <label className="block text-sm font-medium text-slate-700">
          Коментар
          <textarea
            rows={2}
            className={fieldClass}
            value={header.comment}
            maxLength={10000}
            disabled={!editable || disabled}
            onChange={(e) => changeHeader('comment', e.target.value)}
          />
        </label>
        {!creating && editable && permissions.post && (!previewUrl || !postUrl) && (
          <p className="text-xs text-slate-500">
            {msg.get('invoice_outgoing.cannot_post_by_road')}
          </p>
        )}
        {posted && formData.posted_at && (
          <p className="text-xs text-slate-500">
            {msg.get('invoice_outgoing.posted')}: {formData.posted_at}
          </p>
        )}
        {editable && !creating && (
          <p role="status" className={dirty ? 'text-sm text-amber-700' : 'text-sm text-slate-500'}>
            {refreshRequired
              ? msg.get('invoice_ougoing.need_update_document')
              : busy
                ? msg.get('invoice_outgoing.waiting')
                : dirty
                  ? msg.get('invoice_outgoing.have_not_save_changes')
                  : notice || msg.get('invoice_outgoing.all_changes_saved')}
          </p>
        )}
      </div>

      {(message || Object.keys(errors).length > 0) && (
        <div
          role="alert"
          className="rounded-lg border border-rose-200 bg-rose-50 text-rose-700 p-3 text-sm space-y-1"
        >
          {message && <p>{message}</p>}
          {Object.values(errors)
            .flat()
            .map((error, i) => (
              <p key={i}>{error}</p>
            ))}
        </div>
      )}
      {finished && (
        <div
          role="status"
          className="rounded-lg border border-teal-200 bg-teal-50 text-teal-800 p-4 text-sm"
        >
          {notice || msg.get('invoice_outgoing.doc_saved')}
          {createdId && permissions.view && (
            <Link className="ml-2 underline" href={urls.view(createdId) ?? backUrl}>
              {msg.get('invoice_outgoing.go_to_reestr')}
            </Link>
          )}
        </div>
      )}
      {refreshRequired && (
        <button type="button" className={buttonClass} onClick={() => window.location.reload()}>
          <RefreshCw size={16} />
          {msg.get('invoice_outgoing.reload_page')}
        </button>
      )}

      <section className="table-card">
        <div className="bg-white rounded-xl border border-slate-200 shadow-sm overflow-x-auto">
          <table className="data-table">
            <thead>
              <tr>
                <th>{msg.get('invoice_outgoing.tbl_product')}</th>
                <th>{msg.get('invoice_outgoing.tbl_qty')}</th>
                <th>{msg.get('invoice_outgoing.tbl_unit')}</th>
                <th>{msg.get('invoice_outgoing.tbl_price_without_tax')}</th>
                <th>{msg.get('invoice_outgoing.tbl_discount')}</th>
                <th>{msg.get('invoice_outgoing.tbl_without_tax')}</th>
                <th>{msg.get('invoice_outgoing.tbl_tax')}</th>
                <th>{msg.get('invoice_outgoing.tbl_total')}</th>
                {showCost && <th>{msg.get('invoice_outgoing.tbl_price')}</th>}
                {editable && <th>{msg.get('invoice_outgoing.tbl_actions')}</th>}
              </tr>
            </thead>
            <tbody className="divide-y divide-slate-100 text-slate-800 text-sm">
              {!rows.length && (
                <tr>
                  <td
                    colSpan={8 + Number(showCost) + Number(editable)}
                    className="text-center py-8 text-slate-500"
                  >
                    {msg.get('invoice_outgoing.empty_products')}
                  </td>
                </tr>
              )}
              {rows.map((row, index) => (
                <Row
                  key={row.key}
                  row={row}
                  index={index}
                  saved={finished ? undefined : formRowData[index]}
                  rate={rate}
                  preview={preview?.items[index]}
                  errors={errors}
                  editable={editable}
                  disabled={disabled}
                  posted={posted}
                  showCost={showCost}
                  onChange={(f, v) => changeRow(row.key, f, v)}
                  onRemove={() => removeRow(row.key)}
                />
              ))}
            </tbody>
          </table>
          {editable && (
            <div className="flex flex-wrap items-center gap-2 px-4 py-3 border-t border-slate-100">
              <button
                type="button"
                className="inline-flex items-center gap-1 rounded-lg bg-teal-50 text-teal-800 px-3 py-2 text-sm font-medium hover:bg-teal-100 disabled:opacity-40"
                disabled={disabled || !header.store_id || !header.invoice_date}
                onClick={() => setPicker(true)}
              >
                <Plus size={16} />
                {msg.get('invoice_outgoing.add_row')}
              </button>
              {!creating && (
                <button
                  type="button"
                  className={buttonClass}
                  title={!previewUrl ? msg.get('invoice_outgoing.store_not_selected') : undefined}
                  disabled={!canCheck}
                  onClick={() => void checkStock()}
                >
                  <RefreshCw size={16} />
                  {msg.get('invoice_outgoing.change_count_product')}
                </button>
              )}
            </div>
          )}
          <div className="flex flex-wrap justify-end items-center gap-x-7 gap-y-2 p-4 border-t border-slate-200 text-sm text-slate-700 tabular-nums">
            <span>
              {msg.get('invoice_outgoing.tbl_total_without_tax')}:{' '}
              <strong>
                {displayTotals?.net ?? '—'} {symbol}
              </strong>
            </span>
            <span>
              {msg.get('invoice_outgoing.tbl_total_tax')}:{' '}
              <strong>
                {displayTotals?.tax ?? '—'} {symbol}
              </strong>
            </span>
            <span>
              {msg.get('invoice_outgoing.tbl_total')}:{' '}
              <strong className="text-lg text-teal-700">
                {displayTotals?.total ?? '—'} {symbol}
              </strong>
            </span>
            {showCost && (
              <>
                <span>
                  {msg.get('invoice_outgoing.tbl_price')}:{' '}
                  <strong>
                    {cost ?? '—'} {cost == null ? '' : symbol}
                  </strong>
                </span>
                <span>
                  {msg.get('invoice_outgoing.tbl_value_amount')}:{' '}
                  <strong>
                    {profit ?? '—'} {profit == null ? '' : symbol}
                  </strong>
                </span>
              </>
            )}
          </div>
        </div>
      </section>
      {editable && preview?.can_post && !dirty && (
        <div className="flex items-center justify-between gap-3 rounded-xl border border-teal-200 bg-teal-50 p-4 text-sm text-teal-800">
          <span className="flex items-center gap-2">
            <CheckCircle2 size={18} />
            {msg.get('invoice_outgoing.not_enopght_product')}
          </span>
          {permissions.post && (
            <button
              type="button"
              className={primaryClass}
              disabled={!canStartPost}
              onClick={() => void postDocument()}
            >
              {msg.get('invoice_outgoing.action_post')}
            </button>
          )}
        </div>
      )}
      {editable && !creating && permissions.delete && deleteUrl && (
        <button
          type="button"
          className={buttonClass + ' text-rose-600'}
          disabled={disabled}
          onClick={() => void deleteInvoice()}
        >
          <Trash2 size={16} />
          {msg.get('invoice_outgoing.remove_draft')}
        </button>
      )}
      {editable && (
        <StickyFormFooter
          backUrl={backUrl}
          backLabel={msg.get('invoice_outgoing.back')}
          saveLabel={
            creating ? msg.get('invoice_outgoing.save_draft') : msg.get('invoice_outgoing.save')
          }
          processingLabel={msg.get('invoice_outgoing.waiting')}
          successMessage={msg.get('invoice.draft_saved')}
          processing={disabled}
          recentlySuccessful={!creating && !dirty && notice === msg.get('invoice.draft_saved')}
          onSave={(event: React.MouseEvent<HTMLButtonElement>) => {
            event.preventDefault();
            void save();
          }}
        />
      )}
      {mode === 'view' && (
        <div className="flex justify-end gap-2 print:hidden">
          {!posted && id && permissions.edit && (
            <Link href={urls.edit(id)} className={buttonClass}>
              {msg.get('invoice_outgoing.edit')}
            </Link>
          )}
          {posted && (
            <button className={buttonClass} type="button" onClick={() => window.print()}>
              <Printer size={16} />
              {msg.get('invoice_outgoing.print')}
            </button>
          )}
        </div>
      )}
      {picker && editable && (
        <MaterialPicker
          id={id}
          storeId={header.store_id}
          invoiceDate={header.invoice_date}
          onClose={() => setPicker(false)}
          onSelect={addMaterials}
        />
      )}
      <ConfirmDialog options={confirmation} answer={answer} />
    </div>
  );
}
