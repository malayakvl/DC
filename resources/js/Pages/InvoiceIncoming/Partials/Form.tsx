import { router } from '@inertiajs/react';
import React, { useRef, useState, useEffect } from 'react';
import { useSelector } from 'react-redux';
import { useAppDispatch } from '@/hooks';
import { appLangSelector } from '@/Redux/Layout/selectors';
import Lang from 'lang.js';
import lngInvoiceIncoming from '../../../Lang/InvoiceIncoming/translation';
import InputText from '../../../Components/Form/InputText';
import InputSelect from '../../../Components/Form/InputSelect';
import AddDynamicInputFields, { AddDynamicInputFieldsRef } from './Row';
import InputCalendar from '../../../Components/Form/InputCalendar';
import InputCustomerSelect from '../../../Components/Form/InputCustomerSelect';
import { invoiceItemsSelector, tableErrorSelector } from '@/Redux/Incominginvoice/selectors';
import { setInvoiceTax, setShowTableError } from '@/Redux/Incominginvoice';
import InputTaxSelect from '../../../Components/Form/InputTaxSelect';
import StickyFormFooter from '../../../Components/Common/StickyFormFooter';
import FormHeader from '../../../Components/Common/FormHeader';

export default function Form({
  storeData,
  statusData,
  producerData,
  customerData,
  formData,
  formRowData = null,
  currencyData,
  unitsData,
  taxData,
}: {
  clinicData: any;
  storeData: any;
  statusData: any;
  producerData: any;
  customerData: any;
  formData: any;
  formRowData?: any;
  currencyData: any;
  unitsData: any;
  taxData: any;
}) {
  const appLang = useSelector(appLangSelector);
  const msg = new Lang({
    messages: lngInvoiceIncoming,
    locale: appLang,
  });
  const dispatch = useAppDispatch();
  const rowRef = useRef<AddDynamicInputFieldsRef | null>(null);
  const invoiceItems = useSelector(invoiceItemsSelector);
  const showTableError = useSelector(tableErrorSelector);

  const [values, setValues] = useState<Record<string, any>>({
    invoice_number: formData.invoice_number ? formData.invoice_number : '',
    invoice_date: formData.invoice_date || new Date(),
    store_id: formData.store_id,
    customer_id: formData.customer_id,
    supplier_id: formData.supplier_id,
    status: formData.status ?? 'draft',
    currency_id: formData.currency_id,
    tax_id: formData.tax_id,
    ttn: formData.ttn,
  });
  const [processing, setProcessing] = useState(false);
  const [recentlySuccessful, setRecentlySuccessful] = useState(false);
  const [errors, setErrors] = useState<Record<string, string>>({});
  const submitting = useRef(false);
  const isPosted = formData.status === 'posted';

  const handleChangeSelect = (e: any) => {
    const key = e.target.id;
    const value = e.target.value;
    setValues((values) => ({
      ...values,
      [key]: value,
    }));
  };

  const selectedTax = taxData?.find((tax: any) => String(tax.id) === String(values.tax_id));
  const taxRate = Number(selectedTax?.rate ?? 0) || 0;

  useEffect(() => {
    dispatch(setInvoiceTax(`tax_${taxRate}`));
  }, [dispatch, taxRate]);

  const handleChangeCalendar = (data: any) => {
    const key = 'invoice_date';
    setValues((values) => ({
      ...values,
      [key]: data,
    }));
  };

  const handleChange = (e: any) => {
    const key = e.target.id;
    const value = e.target.value;
    setValues((values) => ({
      ...values,
      [key]: value,
    }));
  };

  const toCents = (value: unknown) => {
    const amount = Number(value);
    return Number.isFinite(amount) ? Math.round((amount + Number.EPSILON) * 100) : 0;
  };

  const validNumber = (value: unknown, positive = false) =>
    value !== null &&
    value !== undefined &&
    String(value).trim() !== '' &&
    Number.isFinite(Number(value)) &&
    (positive ? Number(value) > 0 : Number(value) >= 0);

  const validId = (value: unknown) => Number.isSafeInteger(Number(value)) && Number(value) > 0;

  const submit = (e: React.FormEvent<HTMLFormElement>) => {
    e.preventDefault();
    if (submitting.current || isPosted) return;

    setErrors({});
    setRecentlySuccessful(false);
    const invalidRows =
      !invoiceItems.length ||
      invoiceItems.some(
        (row: any) =>
          !validId(row.product_id) ||
          !validId(row.unit_id) ||
          !validNumber(row.quantity, true) ||
          !validNumber(row.fact_qty, true) ||
          !validNumber(row.price)
      );
    dispatch(setShowTableError(invalidRows));
    if (invalidRows) return;

    const rows = invoiceItems.map((row: any) => ({
      product_id: row.product_id,
      unit_id: row.unit_id,
      fact_unit_id: row.fact_unit_id,
      pack_qty: row.pack_qty || null,
      quantity: row.quantity,
      fact_qty: row.fact_qty,
      price: row.price,
      total: toCents(row.price) / 100,
      expiry_date: row.expiry_date || null,
    }));

    submitting.current = true;
    setProcessing(true);
    router.post(
      '/invoice-incoming/update',
      {
        ...(formData.id ? { id: formData.id } : {}),
        ...values,
        rows,
      },
      {
        onError: (serverErrors) => setErrors(serverErrors),
        onSuccess: () => setRecentlySuccessful(true),
        onFinish: () => {
          submitting.current = false;
          setProcessing(false);
        },
      }
    );
  };

  // Цена — стоимость всей фактически полученной позиции.
  const netCents = invoiceItems.reduce((sum: number, row: any) => sum + toCents(row.price), 0);
  const taxCents = Math.round((netCents * taxRate) / 100);
  const totalWithoutTax = netCents / 100;
  const totalTax = taxCents / 100;
  const totalWithTax = (netCents + taxCents) / 100;

  return (
    <section>
      <div className="flex flex-col gap-3 mt-2">
        <FormHeader
          title={
            formData?.id
              ? msg.get('invoice_incoming.title.edit')
              : msg.get('invoice_incoming.title.create')
          }
          description={msg.get('invoice_incoming.title.description')}
          backUrl="/invoice-incoming"
        />
      </div>
      <form onSubmit={submit} className="space-y-4 py-6" encType="multipart/form-data">
        <fieldset disabled={processing || isPosted} className="min-w-0 space-y-4">
          <div className="bg-white p-6 rounded-2xl shadow-sm border border-gray-100 flex flex-col gap-4">
            {/* Заголовок карточки */}
            <div className="flex items-center justify-between">
              <div className="flex items-center gap-2">
                <span className="material-symbols-outlined text-blue-600 text-[20px]">
                  description
                </span>
                <h2 className="text-base font-semibold text-gray-900">
                  {msg.get('invoice_incoming.create.title.description')}
                </h2>
              </div>
            </div>

            {/* Сетка полей (4 колонки, 2 ряда) */}
            <div className="grid grid-cols-1 md:grid-cols-5 gap-4">
              {/* 1. Дата */}
              <div className="flex flex-col gap-1.5">
                <div className="w-full flex items-center justify-between">
                  <InputCalendar
                    name={'invoice_date'}
                    values={values}
                    onChange={handleChangeCalendar}
                    label={msg.get('invoice_incoming.date')}
                    className="filter-select-bordered w-full"
                  />
                </div>
              </div>
              {/* 2. Номер накладной */}
              <div className="flex flex-col gap-1.5">
                <div className="w-full flex items-center justify-between">
                  <InputText
                    name={'invoice_number'}
                    placeholder={''}
                    values={values}
                    onChange={handleChange}
                    label={msg.get('invoice_incoming.number')}
                    className="filter-select-bordered-bordered w-full"
                  />
                </div>
              </div>
              <div className="flex flex-col gap-1.5">
                <div className="w-full flex items-center justify-between">
                  <InputText
                    name={'ttn'}
                    placeholder={''}
                    values={values}
                    onChange={handleChange}
                    label={msg.get('invoice_incoming.ttn')}
                    className="filter-select-bordered-bordered w-full"
                  />
                </div>
              </div>

              {/* 3. Статус */}
              <div className="flex flex-col gap-1.5">
                <div className="w-full flex items-center justify-between">
                  <InputSelect
                    translatable={true}
                    name={'status'}
                    values={values}
                    value={values.status}
                    options={statusData}
                    onChange={handleChangeSelect}
                    required
                    className="filter-select-bordered w-full"
                    label={msg.get('invoice_incoming.status')}
                  />
                </div>
              </div>
              {/* 7. Валюта */}
              <div className="flex flex-col gap-1.5">
                <div className="w-full flex items-center justify-between">
                  <InputSelect
                    name={'currency_id'}
                    className="filter-select-bordered w-full"
                    values={values}
                    value={values.currency_id}
                    options={currencyData}
                    onChange={handleChangeSelect}
                    required
                    label={msg.get('invoice_incoming.currency')}
                  />
                </div>
              </div>
            </div>
            <div className="grid grid-cols-1 md:grid-cols-4 gap-4">
              {/* 6. Налог (ПДВ) */}
              <div className="flex flex-col gap-1.5 mt-[-15px]">
                <div className="w-full flex items-center justify-between">
                  <InputTaxSelect
                    name={'tax_id'}
                    className="filter-select-bordered w-full"
                    values={values}
                    value={values.tax_id}
                    options={taxData}
                    onChange={handleChangeSelect}
                    required
                    label={msg.get('invoice_incoming.tax')}
                  />
                </div>
              </div>
              {/* 4. Поставщик */}
              <div className="flex flex-col gap-1.5 mt-[-15px]">
                <InputSelect
                  translatable={false}
                  name={'supplier_id'}
                  className="filter-select-bordered w-full"
                  values={values}
                  value={values.supplier_id}
                  options={producerData}
                  onChange={handleChangeSelect}
                  required
                  label={msg.get('invoice_incoming.producer')}
                />
              </div>

              {/* 5. Склад */}
              <div className="flex flex-col gap-1.5 mt-[-15px]">
                <div className="w-full flex items-center justify-between">
                  <InputSelect
                    name={'store_id'}
                    className="filter-select-bordered w-full"
                    values={values}
                    value={values.store_id}
                    options={storeData}
                    onChange={handleChangeSelect}
                    required
                    label={msg.get('invoice_incoming.store')}
                  />
                </div>
              </div>

              {/* 8. Ответственное лицо */}
              <div className="flex flex-col gap-1.5 mt-[-15px]">
                <div className="w-full flex items-center justify-between">
                  <InputCustomerSelect
                    name={'customer_id'}
                    className="filter-select-bordered w-full"
                    values={values}
                    value={values.customer_id}
                    options={customerData}
                    onChange={handleChangeSelect}
                    required
                    label={msg.get('invoice_incoming.person')}
                  />
                </div>
              </div>
            </div>
          </div>

          <div className="relative rounded-2xl bg-white shadow-sm border border-slate-100 overflow-hidden flex flex-col">
            <div className="p-6 flex flex-col gap-4 border-b border-slate-100 bg-slate-50/50">
              <table className="w-full text-left border-collapse">
                <thead>
                  <tr>
                    <th className="text-slate-400 text-xs uppercase tracking-wider border-b border-slate-100 text-center pb-3">
                      {msg.get('invoice_incoming.product')}
                    </th>
                    <th className="text-slate-400 text-xs uppercase tracking-wider border-b border-slate-100 text-center pb-3">
                      {msg.get('invoice_incoming.qty')}
                    </th>
                    <th className="text-slate-400 text-xs uppercase tracking-wider border-b border-slate-100 text-center pb-3">
                      {msg.get('invoice_incoming.unit')}
                    </th>
                    <th className="text-slate-400 text-xs uppercase tracking-wider border-b border-slate-100 text-center pb-3">
                      {msg.get('invoice_incoming.factqty')}
                    </th>
                    <th className="text-slate-400 text-xs uppercase tracking-wider border-b border-slate-100 text-center pb-3">
                      {msg.get('invoice_incoming.expire')}
                    </th>
                    <th className="text-slate-400 text-xs uppercase tracking-wider border-b border-slate-100 text-center pb-3">
                      {msg.get('invoice_incoming.price')}
                    </th>
                    <th className="text-slate-400 text-xs uppercase tracking-wider border-b border-slate-100 text-center pb-3">
                      {msg.get('invoice_incoming.total')}
                    </th>
                    <th className="text-slate-400 text-xs uppercase tracking-wider border-b border-slate-100 w-btn pb-3">
                      {msg.get('invoice_incoming.actions')}
                    </th>
                  </tr>
                </thead>
                <tbody>
                  {formRowData?.length > 0 ? (
                    <AddDynamicInputFields
                      ref={rowRef}
                      formRowData={formRowData}
                      unitsData={unitsData}
                      msg={msg}
                    />
                  ) : (
                    <AddDynamicInputFields
                      ref={rowRef}
                      msg={msg}
                      unitsData={unitsData}
                      formRowData={[
                        {
                          product_id: '',
                          product: '',
                          unit_id: '',
                          quantity: '',
                          price: '',
                          total: '',
                          tax_amount: '',
                        },
                      ]}
                    />
                  )}
                </tbody>
                {!isPosted && (
                  <tfoot>
                    <tr>
                      <td colSpan={8} className="pt-3">
                        <button
                          type="button"
                          className="flex items-center gap-1.5 px-4 py-2 rounded-xl bg-teal-50 text-teal-700 text-xs font-bold hover:bg-teal-100 transition-colors"
                          onClick={() => rowRef.current?.addRow()}
                        >
                          + {msg.get('invoice_incoming.add_position')}
                        </button>
                      </td>
                    </tr>
                  </tfoot>
                )}
              </table>

              {/* Блок итогов документа в стиле 1С */}
              <div className="flex justify-end items-center gap-6 pt-4 border-t border-slate-200 text-xs font-semibold text-slate-700">
                <div>
                  Всього без ПДВ:{' '}
                  <span className="font-bold text-slate-900">{totalWithoutTax.toFixed(2)} ₴</span>
                </div>
                <div>
                  ПДВ: <span className="font-bold text-slate-900">{totalTax.toFixed(2)} ₴</span>
                </div>
                <div className="text-sm">
                  Всього з ПДВ:{' '}
                  <span className="font-bold text-teal-700 text-base">
                    {totalWithTax.toFixed(2)} ₴
                  </span>
                </div>
              </div>
            </div>
          </div>

          <div className="bg-blue-100 align-items-end">
            <div
              className={`mb-4 clearfix row-invoice-error ${showTableError ? 'block' : 'hidden'}`}
            >
              {msg.get('invoice_incoming.rows.error')}
            </div>
          </div>
        </fieldset>
        {Object.keys(errors).length > 0 && (
          <div role="alert" className="rounded-xl bg-rose-50 p-4 text-sm text-rose-700">
            {Object.entries(errors).map(([key, message]) => (
              <div key={key}>{message}</div>
            ))}
          </div>
        )}

        {/* Master Action Footer Bar */}
        {!isPosted && (
          <StickyFormFooter
            backUrl="/invoice-incoming"
            backLabel={msg.get('invoice_incoming.back') || 'Повернутись'}
            saveLabel={msg.get('invoice_incoming.save') || 'Зберегти'}
            processingLabel="Збереження..."
            successMessage={msg.get('material.saved') || 'Збережено успішно!'}
            processing={processing}
            recentlySuccessful={recentlySuccessful}
            onSave={undefined}
          />
        )}
      </form>
    </section>
  );
}
