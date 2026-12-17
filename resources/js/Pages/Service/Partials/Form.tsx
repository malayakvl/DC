import React, { useRef, useState } from 'react';
import { useSelector } from 'react-redux';
import Lang from 'lang.js';
import { appLangSelector } from '@/Redux/Layout/selectors';
import lngServiceCategories from '../../../Lang/Services/translation';
import AddDynamicInputFields, { AddDynamicInputFieldsRef } from '../Partials/Row';
import { pricingItemsSelector, totalPriceItemsSelector } from '@/Redux/Service/selectors';
import { Sliders } from 'lucide-react';
import StickyFormFooter from '../../../Components/Common/StickyFormFooter';
import FormHeader from '../../../Components/Common/FormHeader';
import { router, useForm } from '@inertiajs/react';

export default function Form({
  categoryData = null,
  clinicData,
  formRowData = null,
  formData,
  unitData,
}: {
  categoryData: any;
  clinicData: any;
  formRowData: any;
  formData: any;
  unitData: any;
}) {
  const appLang = useSelector(appLangSelector);
  const msg = new Lang({
    messages: lngServiceCategories,
    locale: appLang,
  });

  const invoiceItems = useSelector(pricingItemsSelector);
  const totalItemPrice = useSelector(totalPriceItemsSelector);
  const rowRef = useRef<AddDynamicInputFieldsRef | null>(null);

  const [values, setValues] = useState({
    name: formData?.name || '',
    clinic_id: clinicData?.id || '',
    category_id: formData?.category_id || '',
    price: formData?.price || '',
    duration: formData?.duration || '',
  });

  const { processing, recentlySuccessful } = useForm();

  const handleChange = (e: any) => {
    const { id, name, value } = e.target;
    const key = id || name;
    setValues((prev) => ({
      ...prev,
      [key]: value,
    }));
  };

  const submit = (e: any) => {
    e.preventDefault();
    const payload = {
      ...values,
      rows: invoiceItems,
    };

    if (formData?.id) {
      router.post(`/service/update?id=${formData.id}`, payload);
    } else {
      router.post('/service/update', payload);
    }
  };

  return (
    <div className={`w-full mt-3`}>
      <div className="flex flex-col gap-3 mt-2">
        <FormHeader
          title={formData?.id ? msg.get('service.pricing.edit') : msg.get('service.pricing.create')}
          description={msg.get('service.title.description')}
          backUrl="/services"
        />
      </div>
      {/* Верхня навігація та хлібні крихти */}
      <div className="flex items-start gap-3 rounded-lg border border-blue-200 bg-blue-50 p-4 mb-4">
        <div className="mt-0.5 h-5 w-5 shrink-0 text-blue-600" />

        <div className="space-y-1">
          <div className="text-sm font-semibold text-blue-800">Особливості розрахунку вартості</div>

          <p className="text-sm leading-relaxed text-blue-700">
            Калькуляція послуги формується на основі довідкових цін матеріалів. При оформленні акта
            вартість матеріалів розраховується за фактичними закупівельними цінами складських партій
            з урахуванням встановленої націнки. Остаточна вартість послуги може відрізнятися від
            розрахункової.
          </p>
        </div>
      </div>

      {/* Основна форма */}
      <form onSubmit={submit} className="flex flex-col gap-6">
        {/* Основні параметри */}
        <div className="rounded-2xl bg-white p-6 shadow-sm border border-slate-100 flex flex-col gap-4">
          <div className="flex items-center gap-3 pb-2 border-b border-slate-100">
            <div className="w-8 h-8 rounded-lg bg-teal-50 flex items-center justify-center text-teal-700">
              <Sliders className="w-5 h-5" />
            </div>
            <h2 className="text-lg font-bold text-slate-900">Основні параметри послуги</h2>
          </div>
          <div className="flex flex-wrap gap-4 mt-4">
            <div className="flex flex-col gap-1.5">
              <label className="text-xs font-bold text-slate-700 uppercase">
                {msg.get('service.name')}
              </label>
              <input
                id="name"
                className="w-[450px] px-3.5 py-2.5 rounded-xl bg-slate-50 text-slate-900 text-sm border border-slate-200 focus:outline-none focus:bg-white focus:ring-2 focus:ring-teal-500/20 transition-all font-medium"
                type="text"
                value={values.name}
                onChange={handleChange}
                required
              />
            </div>

            <div className="flex flex-col gap-1.5">
              <label className="text-xs font-bold text-slate-700 uppercase">
                {msg.get('service.category')}
              </label>
              <select
                id="category_id"
                className="w-full px-3.5 py-2.5 rounded-xl bg-slate-50 text-slate-900 text-sm border border-slate-200 focus:outline-none focus:bg-white focus:ring-2 focus:ring-teal-500/20 transition-all font-medium cursor-pointer"
                value={values.category_id}
                onChange={handleChange}
                required
              >
                <option value="">{msg.get('service.select.category')}</option>
                {categoryData?.map((cat: any) => (
                  <option key={cat.id} value={cat.id}>
                    {cat.name}
                  </option>
                ))}
              </select>
            </div>

            <div className="flex flex-col gap-1.5">
              <label className="text-xs font-bold text-slate-700 uppercase">
                {msg.get('service.base.price')}
              </label>
              <input
                id="price"
                className="w-full px-3.5 py-2.5 rounded-xl bg-slate-50 text-slate-900 text-sm border border-slate-200 focus:outline-none focus:bg-white focus:ring-2 focus:ring-teal-500/20 transition-all font-bold"
                type="number"
                step="0.01"
                value={values.price}
                onChange={handleChange}
              />
            </div>
            <div className="flex flex-col gap-1.5">
              <label className="text-xs font-bold text-slate-700 uppercase">
                {msg.get('service.duration')}
              </label>
              <input
                id="duration"
                className="w-[130px] px-3.5 py-2.5 rounded-xl bg-slate-50 text-slate-900 text-sm border border-slate-200 focus:outline-none focus:bg-white focus:ring-2 focus:ring-teal-500/20 transition-all font-bold"
                type="text"
                value={values.duration}
                onChange={handleChange}
              />
            </div>
          </div>
        </div>

        {/* Таблиця специфікації матеріалів */}
        <div className="rounded-2xl bg-white shadow-sm border border-slate-100 overflow-hidden flex flex-col">
          <div className="p-6 flex items-center justify-between border-b border-slate-100 bg-slate-50/50">
            <div>
              <h2 className="text-lg font-bold text-slate-900">Специфікація матеріалів</h2>
              <p className="text-xs text-slate-500 mt-0.5">
                Нормативи списання розхідних матеріалів на 1 прийом
              </p>
            </div>
          </div>

          <div className="overflow-x-auto p-4">
            <table className="w-full text-left border-collapse">
              <thead>
                <tr className="text-slate-400 text-xs uppercase tracking-wider border-b border-slate-100">
                  <th className="pb-3 px-3 font-bold">Матеріал / Торгова назва</th>
                  <th className="pb-3 px-3 font-bold w-32">Одиниця</th>
                  <th className="pb-3 px-3 font-bold w-28 text-center">Норма витрати</th>
                  <th className="pb-3 px-3 font-bold w-28 text-center">
                    {msg.get('service.price')}
                  </th>
                  <th className="pb-3 px-3 font-bold w-28 text-center">
                    {msg.get('service.mark_up')}
                  </th>
                  <th className="pb-3 px-3 font-bold w-28 text-center">
                    {msg.get('service.total')}
                  </th>
                  <th className="pb-3 px-3 font-bold w-16 text-center">Дії</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-slate-100 text-sm">
                <AddDynamicInputFields
                  ref={rowRef}
                  formRowData={
                    formRowData?.length > 0
                      ? formRowData
                      : [
                          {
                            product_id: '',
                            product: '',
                            quantity: '',
                            unit_id: '',
                            price: '',
                            total: '',
                          },
                        ]
                  }
                  unitData={unitData}
                />
              </tbody>
              <tfoot>
                <tr>
                  <td colSpan={7}>
                    <button
                      type="button"
                      className="flex items-center gap-1.5 px-4 py-2 rounded-xl bg-teal-50 text-teal-700 text-xs font-bold hover:bg-teal-100 transition-colors"
                      onClick={() => rowRef.current?.addRow()}
                    >
                      + Додати матеріал
                    </button>
                  </td>
                </tr>
              </tfoot>
            </table>
          </div>

          {/* Підсумок собівартості */}
          <div className="p-4 bg-slate-50 border-t border-slate-100 flex items-center justify-between">
            <span className="text-sm font-semibold text-slate-600">
              Підсумок витрат на матеріали:
            </span>
            <div className="flex items-baseline gap-1 px-4 py-2 rounded-xl bg-white shadow-sm border border-slate-100">
              <span className="text-base font-bold text-teal-700 tabular-nums">
                {totalItemPrice.toFixed(2)}
              </span>
              <span className="text-xs font-bold text-teal-700">₴</span>
            </div>
          </div>
        </div>
        {/* Master Action Footer Bar */}
        <StickyFormFooter
          backUrl="/services"
          backLabel={msg.get('service.back') || 'Повернутись'}
          saveLabel={msg.get('service.save') || 'Зберегти'}
          processingLabel="Збереження..."
          successMessage={msg.get('service.saved') || 'Збережено успішно!'}
          processing={processing}
          recentlySuccessful={recentlySuccessful}
          onSave={null}
        />
        {/* Футер із кнопками збереження */}
      </form>
    </div>
  );
}
