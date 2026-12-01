import AuthenticatedLayout from '../../Layouts/AuthenticatedLayout';
import { Head, router, useForm } from '@inertiajs/react';
import React, { useState } from 'react';
import { useSelector } from 'react-redux';
import { appLangSelector } from '@/Redux/Layout/selectors';
import Lang from 'lang.js';
import lngCustomer from '../../Lang/Customer/translation';
import StickyFormFooter from '../../Components/Common/StickyFormFooter';
import FormHeader from '../../Components/Common/FormHeader';
import { InputColor } from '../../Components/Form/InputColor';
import Checkbox from '@/Components/Form/Checkbox';

export default function AssignFilialEdit({
                                           clinicData,
                                           filialData,
                                           rolesData,
                                           customer,
                                           assignedData,
                                         }: {
  clinicData: any;
  filialData: any;
  rolesData: any;
  customer: any;
  assignedData: any;
}) {
  const appLang = useSelector(appLangSelector);
  const msg = new Lang({
    messages: lngCustomer,
    locale: appLang,
  });
  const { processing, recentlySuccessful } = useForm();

  const [values, setValues] = useState({
    permissions: assignedData || [],
  });

  const submit = (e: any) => {
    e.preventDefault();
    router.post('/customer/assign-submit', {
      customerId: customer.id,
      clinicId: clinicData.id,
      values,
    });
  };

  return (
    <AuthenticatedLayout
      header={<Head title={msg.get('customer.attach') || "Прив'язка до філій"} />}
    >
      <Head title={msg.get('customer.attach') || "Прив'язка до філій"} />
      <div className="py-0">
        <div>
          <div className="p-4 sm:p-6 mb-8 content-data bg-content flex flex-col gap-6">
            <FormHeader
              title={msg.get('customer.attach')}
              description={msg.get('customer.title.description')}
              backUrl="/customers"
            />

            {/* Staff Summary Banner Card */}
            <section className="bg-white rounded-xl p-4 sm:p-5 shadow-xs relative overflow-hidden border border-slate-100">
              <div className="absolute right-0 top-0 bottom-0 w-80 bg-gradient-to-l from-teal-500/5 via-emerald-500/5 to-transparent pointer-events-none hidden md:block"></div>
              <div className="flex flex-col lg:flex-row items-start lg:items-center justify-between gap-4 relative z-10">
                <div className="flex items-center gap-4">
                  <div className="relative shrink-0">
                    <div
                      className="absolute -bottom-1 -right-1 w-5 h-5 rounded-full bg-gradient-to-br from-teal-800 to-teal-950 flex items-center justify-center text-white shadow-xs"
                      title="Співробітник"
                    >
                      <span className="material-symbols-outlined text-[12px]">grade</span>
                    </div>
                  </div>
                  <div className="flex flex-col">
                    <div className="flex items-center gap-2 flex-wrap">
                      <span className="text-lg font-bold text-slate-900">{customer.name}</span>
                      <span className="px-2 py-0.5 rounded-full bg-teal-50 text-teal-700 text-xs font-semibold uppercase">
                        {customer.position || 'Лікар / Співробітник'}
                      </span>
                    </div>
                    <div className="flex items-center gap-4 mt-1 text-xs sm:text-sm text-slate-500 flex-wrap">
                      {customer.phone && (
                        <span className="inline-flex items-center gap-1">
                          <span className="material-symbols-outlined text-[16px] text-teal-600">
                            call
                          </span>
                          <span>{customer.phone}</span>
                        </span>
                      )}
                      {customer.email && (
                        <span className="inline-flex items-center gap-1">
                          <span className="material-symbols-outlined text-[16px] text-teal-600">
                            mail
                          </span>
                          <span>{customer.email}</span>
                        </span>
                      )}
                    </div>
                  </div>
                </div>
              </div>
            </section>

            {/* Main Form */}
            <form onSubmit={submit} className="flex flex-col gap-6">
              <div className="grid grid-cols-1 lg:grid-cols-2 gap-6">
                {filialData?.map((item: any) => {
                  const currentPermission = values.permissions.find(
                    (_data: any) => _data.filial_id === item.id
                  );
                  const isAssigned = Boolean(currentPermission);
                  const activeColor = currentPermission?.color || customer.color || '#0d9488';
                  const activeRoleId = currentPermission?.role_id || '';
                  // default true, если поле ещё не пришло с бэка
                  const isInScheduler = currentPermission?.in_scheduler ?? true;

                  return (
                    <section
                      key={item.id}
                      className="bg-white rounded-xl p-5 shadow-xs flex flex-col justify-between relative overflow-hidden border border-slate-100 group hover:shadow-md transition-shadow"
                    >
                      <div className="absolute top-0 left-0 right-0 h-1 bg-gradient-to-br from-teal-800 to-teal-950"></div>

                      <div className="flex flex-col gap-4">
                        {/* Branch Header */}
                        <div className="flex items-start justify-between gap-2 pb-2 border-b border-slate-100">
                          <div className="flex items-center gap-3">
                            <div className="w-10 h-10 rounded-lg bg-slate-50 flex items-center justify-center text-teal-600 shrink-0">
                              <span className="material-symbols-outlined text-[24px]">
                                apartment
                              </span>
                            </div>
                            <div>
                              <div className="flex items-center gap-2">
                                <h2 className="text-base font-bold text-slate-900">{item.name}</h2>
                                {isAssigned && (
                                  <span className="px-2 py-0.5 rounded-full bg-emerald-50 text-emerald-700 text-[11px] font-semibold uppercase">
                                    {msg.get('customer.connect')}
                                  </span>
                                )}
                              </div>
                              <p className="text-xs text-slate-500 flex items-center gap-1 mt-0.5">
                                <span className="material-symbols-outlined text-[14px] opacity-70">
                                  location_on
                                </span>
                                <span>{item.address || 'Філія медичної мережі'}</span>
                              </p>
                            </div>
                          </div>
                        </div>

                        {/* Color */}
                        <div className="flex flex-col gap-2 pt-1">
                          <InputColor
                            defaultColor={activeColor}
                            style="w-full"
                            icon="palette"
                            name={`color_${item.id}`}
                            label={msg.get('customer.color') || 'Колір у розкладі'}
                            placeholder="#0d9488"
                            tips={null}
                            disabled={!isAssigned}
                          />
                        </div>

                        {/* Role */}
                        <div className="flex flex-col gap-1.5">
                          <label className="text-xs font-semibold text-slate-700 uppercase tracking-wider flex items-center justify-between">
                            <span>{msg.get('customer.role') || 'Роль у цій філії'}</span>
                          </label>
                          <div className="relative">
                            <select
                              id={`role_id_${item.id}`}
                              value={activeRoleId}
                              onChange={(e) => {
                                const tmpPerm = [...values.permissions];
                                const filialId = item.id;
                                const existingIdx = tmpPerm.findIndex(
                                  (obj) => obj.filial_id === filialId
                                );
                                const val = e.target.value;

                                if (existingIdx !== -1) {
                                  if (val) {
                                    tmpPerm[existingIdx].role_id = val;
                                  } else {
                                    // снимаем привязку полностью
                                    tmpPerm.splice(existingIdx, 1);
                                  }
                                } else if (val) {
                                  tmpPerm.push({
                                    filial_id: filialId,
                                    role_id: val,
                                    color: customer.color || '#0d9488',
                                    in_scheduler: true, // ← default
                                  });
                                }
                                setValues((vals) => ({ ...vals, permissions: tmpPerm }));
                              }}
                              className="filter-select w-full text-[13px]"
                            >
                              <option value="">{msg.get('customer.select_role')}</option>
                              {rolesData?.map((role: any) => (
                                <option key={role.id} value={role.id}>
                                  {role.name}
                                </option>
                              ))}
                            </select>
                            <span className="material-symbols-outlined absolute right-3 top-1/2 -translate-y-1/2 text-slate-400 pointer-events-none text-[20px]">
                              unfold_more
                            </span>
                          </div>
                        </div>

                        {/* in_scheduler — теперь per filial */}
                        <div className="flex flex-col gap-1.5">
                          <label className="text-xs font-semibold text-slate-700 uppercase tracking-wider flex items-center justify-between">
                            <span>{msg.get('customer.in_scheduler') || 'Веде прийом'}</span>
                          </label>
                          <Checkbox
                            name={`in_scheduler_${item.id}`}
                            id={`in_scheduler_${item.id}`}
                            checked={isInScheduler}
                            disabled={!isAssigned}
                            onChange={(e: React.ChangeEvent<HTMLInputElement>) => {
                              const tmpPerm = [...values.permissions];
                              const existingIdx = tmpPerm.findIndex(
                                (obj) => obj.filial_id === item.id
                              );

                              if (existingIdx !== -1) {
                                tmpPerm[existingIdx] = {
                                  ...tmpPerm[existingIdx],
                                  in_scheduler: e.target.checked,
                                };
                                setValues((vals) => ({ ...vals, permissions: tmpPerm }));
                              }
                            }}
                          />
                        </div>
                      </div>
                    </section>
                  );
                })}
              </div>

              <StickyFormFooter
                backUrl="/customers"
                backLabel={msg.get('customer.back') || 'Повернутись'}
                saveLabel={msg.get('customer.save') || 'Зберегти'}
                processingLabel="Збереження..."
                successMessage={msg.get('customer.saved') || 'Збережено успішно!'}
                processing={processing}
                recentlySuccessful={recentlySuccessful}
                onSave={null}
              />
            </form>
          </div>
        </div>
      </div>
    </AuthenticatedLayout>
  );
}