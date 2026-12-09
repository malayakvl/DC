import AuthenticatedLayout from '../../Layouts/AuthenticatedLayout';
import { Head, useForm, router } from '@inertiajs/react';
import React, { useState } from 'react';
import { useSelector } from 'react-redux';
import { appLangSelector } from '@/Redux/Layout/selectors';
import Lang from 'lang.js';
import lngPatientStatus from '../../Lang/PatientStatus/translation';
import PrimaryButton from '../../Components/Form/PrimaryButton';
import DataTable from '../../Components/Table/DataTable';
import { PaginationType } from '@/Constants';
import ListHeader from '../../Components/Common/ListHeader';
import { Edit3Icon, TrashOffIcon } from 'lucide-react';

export default function List({ listData }: { listData: any }) {
  const appLang = useSelector(appLangSelector);
  const msg = new Lang({
    messages: lngPatientStatus,
    locale: appLang,
  });

  // State для инлайн-формы
  const [isFormOpen, setIsFormOpen] = useState(false);
  const [editingItem, setEditingItem] = useState<any>(null);

  // Inertia Form State (настроено под поля name и discount для статуса пациента)
  const { data, setData, post, processing, errors, reset, clearErrors } = useForm({
    id: null,
    name: '',
    discount: '',
  });

  // Открыть форму на создание
  const handleOpenCreate = () => {
    clearErrors();
    reset();
    setEditingItem(null);
    setData({ id: null, name: '', discount: '' });
    setIsFormOpen(true);
  };

  // Открыть форму на редактирование
  const handleOpenEdit = (item: any) => {
    clearErrors();
    setEditingItem(item);
    setData({
      id: item.id,
      name: item.name || '',
      discount: item.discount || '',
    });
    setIsFormOpen(true);
  };

  // Закрыть форму
  const handleCloseForm = () => {
    setIsFormOpen(false);
    setEditingItem(null);
    reset();
    clearErrors();
  };

  // Сохранение (Создание / Обновление отправляется на ваш метод update/store)
  const handleSubmit = (e: any) => {
    e.preventDefault();
    post(route('patient.status.update'), {
      onSuccess: () => handleCloseForm(),
      preserveScroll: true,
    });
  };

  // Удаление
  const handleDelete = (id: any) => {
    if (confirm(msg.get('status.confirm.delete') || 'Видалити цей статус?')) {
      router.get(`/patient-status/delete/${id}`);
    }
  };

  return (
    <AuthenticatedLayout header={<Head title={msg.get('status.title.list')} />}>
      <Head title={msg.get('status.title.list')} />
      <div className="py-0">
        <div>
          <div className="p-4 sm:p-4 mb-8 content-data bg-content">
            <ListHeader
              title={msg.get('status.title.list')}
              count={listData?.length || 0}
              totalLabel={msg.get('status.title.total')}
              description={msg.get('status.title.description')}
              onCreateClick={handleOpenCreate}
              createLabel={msg.get('status.create')}
              isCreateDisabled={Boolean(editingItem?.id)}
              createHref={null}
            />

            {/* Инлайн-форма */}
            {/* Таблица */}
            <div className="grid grid-cols-1 lg:grid-cols-12 gap-gutter-desktop items-start">
              <section className="lg:col-span-7 overflow-hidden shadow-sm">
                <DataTable paginationType={PaginationType.PATIENTSTATUSES}>
                  {listData?.map((item: any) => (
                    <tr className="hover:bg-slate-50/80 transition-colors" key={item.id}>
                      <td className="py-3 pl-4 font-medium text-slate-900">
                        <span className="whitespace-nowrap pl-3">{item.name}</span>
                      </td>
                      <td className="py-3">
                        {item.discount ? (
                          <span className="inline-flex items-center px-2 py-0.5 rounded-md text-xs font-semibold bg-emerald-50 text-emerald-700 border border-emerald-200/60">
                            {item.discount}%
                          </span>
                        ) : (
                          <span className="text-slate-400 text-xs">—</span>
                        )}
                      </td>
                      <td className="text-right py-3 pr-4">
                        <div className="tbl-actions-block">
                          <button
                            type="button"
                            className="actn-btns"
                            title={msg.get('status.title.edit')}
                            onClick={() => handleOpenEdit(item)}
                          >
                            <Edit3Icon className="actn-icons" />
                          </button>
                          <button
                            type="button"
                            className="actn-btns"
                            title={msg.get('status.title.delete')}
                            onClick={() => handleDelete(item.id)}
                          >
                            <TrashOffIcon className="actn-icons" />
                          </button>
                        </div>
                      </td>
                    </tr>
                  ))}
                </DataTable>
              </section>
              <aside className="aside-block aside-form">
                {isFormOpen && (
                  <section className="mb-6 p-4 bg-white rounded-xl border border-slate-200/80 shadow-sm transition-all">
                    <div className="flex items-center justify-between">
                      <h3>
                        <span className="w-2 h-2 rounded-full bg-teal-500"></span>
                        {!editingItem
                          ? msg.get('status.title.create') || 'Створити статус'
                          : `${msg.get('status.title.edit') || 'Редагувати статус'} (ID: ${editingItem?.id})`}
                      </h3>
                      <button
                        type="button"
                        onClick={handleCloseForm}
                        className="text-slate-400 hover:text-slate-600 text-sm font-bold"
                      >
                        ✕
                      </button>
                    </div>
                    <form onSubmit={handleSubmit}>
                      {/* Назва */}
                      <div className={`mb-2`}>
                        <label>{msg.get('status.name') || 'Назва'}</label>
                        <input
                          type="text"
                          value={data.name}
                          onChange={(e) => setData('name', e.target.value)}
                          placeholder="напр., VIP або Постійний"
                          className="w-full px-3 py-2 text-sm bg-white border border-slate-300 rounded-lg focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-600 outline-none"
                          required
                        />
                        {errors.name && <span className="text-xs text-red-500">{errors.name}</span>}
                      </div>

                      {/* Знижка % / Знижка */}
                      <div className={`mb-2`}>
                        <label>{msg.get('status.discount') || 'Знижка'}</label>
                        <div className="relative flex items-center">
                          <input
                            type="number"
                            min="0"
                            max="100"
                            value={data.discount}
                            onChange={(e) => setData('discount', e.target.value)}
                            placeholder="10"
                            className="w-full px-3 py-2 pr-7 text-sm bg-white border border-slate-300 rounded-lg focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-600 outline-none font-medium"
                          />
                          <span className="absolute right-3 text-xs text-slate-400 font-bold pointer-events-none">
                            %
                          </span>
                        </div>
                        {errors.discount && (
                          <span className="text-xs text-red-500">{errors.discount}</span>
                        )}
                      </div>

                      {/* Кнопка збереження */}
                      <div className="md:col-span-1 flex justify-end pt-3">
                        <PrimaryButton type="submit" disabled={processing}>
                          {processing
                            ? 'Збереження...'
                            : editingItem
                              ? msg.get('status.update') || 'Оновити'
                              : msg.get('status.save') || 'Зберегти'}
                        </PrimaryButton>
                      </div>
                    </form>
                  </section>
                )}
              </aside>
            </div>
          </div>
        </div>
      </div>
    </AuthenticatedLayout>
  );
}
