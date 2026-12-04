import AuthenticatedLayout from '../../Layouts/AuthenticatedLayout';
import { Head, useForm, Link, usePage } from '@inertiajs/react';
import React, { useState } from 'react';
import { useSelector } from 'react-redux';
import { appLangSelector } from '@/Redux/Layout/selectors';
import Lang from 'lang.js';
import lngCabinet from '../../Lang/Cabinet/translation';
import PrimaryButton from '../../Components/Form/PrimaryButton';
import DataTable from '../../Components/Table/DataTable';
import { PaginationType } from '@/Constants';
import ListHeader from '../../Components/Common/ListHeader';
import { Edit3Icon, TrashOffIcon } from 'lucide-react';

export default function List({ listData }: { listData: any }) {
  const appLang = useSelector(appLangSelector);
  const msg = new Lang({
    messages: lngCabinet,
    locale: appLang,
  });
  const { auth } = usePage<{
    auth: {
      user: any;
      can: any;
      role: string[] | any[];
    };
  }>().props;
  const user = auth.user;

  // State для инлайн-формы
  const [isFormOpen, setIsFormOpen] = useState(false);
  const [editingItem, setEditingItem] = useState<any>(null);

  // Inertia Form State
  const { data, setData, post, processing, errors, reset, clearErrors } = useForm({
    id: null,
    name: '',
    filial_id: user.filial_id,
    place_count: '',
  });

  // Открыть форму на создание
  const handleOpenCreate = () => {
    clearErrors();
    reset();
    setEditingItem(null);
    setData({ id: null, name: '', filial_id: '', place_count: '' });
    setIsFormOpen(true);
  };

  // Открыть форму на редактирование
  const handleOpenEdit = (item: any) => {
    clearErrors();
    setEditingItem(item);
    setData({
      id: item.id,
      name: item.name || '',
      filial_id: item.filial_id || '',
      place_count: item.place_count || '',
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

  // Сохранение (Создание / Обновление)
  const handleSubmit = (e: any) => {
    e.preventDefault();
    post(route('cabinet.update'), {
      onSuccess: () => handleCloseForm(),
      preserveScroll: true,
    });
  };

  // Удаление кабинета
  return (
    <AuthenticatedLayout header={<Head title={msg.get('cabinet.title.list')} />}>
      <Head title={msg.get('cabinet.title.list')} />
      <div className="py-0">
        <div>
          <div className="p-4 sm:p-4 mb-8 content-data bg-content">
            <ListHeader
              title={msg.get('cabinet.title.list')}
              count={listData?.length || 0}
              totalLabel={msg.get('cabinet.title.total') || 'Всього'}
              description={msg.get('cabinet.title.description')}
              onCreateClick={handleOpenCreate}
              createLabel={msg.get('cabinet.title.create')}
              isCreateDisabled={Boolean(editingItem?.id)}
              createHref={null}
            />

            {/* Инлайн-форма */}
            {/* Таблиця */}
            <div className="grid grid-cols-1 lg:grid-cols-12 gap-gutter-desktop items-start">
              <section className="lg:col-span-7 overflow-hidden shadow-sm">
                <DataTable paginationType={PaginationType.CABINETS}>
                  {listData?.map((item: any) => (
                    <tr className="hover:bg-slate-50/80 transition-colors" key={item.id}>
                      <td className="py-3 font-medium text-slate-900">
                        <span className={'pl-3'}>{item.name}</span>
                      </td>
                      <td className="py-3">
                        <span className="inline-flex items-center px-2 py-0.5 rounded-md text-xs font-semibold bg-slate-100 text-slate-700">
                          {item.place_count}
                        </span>
                      </td>
                      <td>
                        <div className="tbl-actions-block">
                          <button
                            type="button"
                            className="actn-btns"
                            title={msg.get('cabinet.edit')}
                            onClick={() => handleOpenEdit(item)}
                          >
                            <Edit3Icon className="actn-icons" />
                          </button>
                          <Link
                            className="actn-btns actn-delete"
                            title={msg.get('cabinet.delete')}
                            href={`/cabinet/delete/${item.id}`}
                            method="delete"
                            as="button"
                            preserveScroll
                          >
                            <TrashOffIcon className="actn-icons" />
                          </Link>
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
                          ? msg.get('cabinet.title.create') || 'Створити кабінет'
                          : `${msg.get('cabinet.edit') || 'Редагувати'} (ID: ${editingItem?.id})`}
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
                      {/* Назва кабінету */}
                      <div className={`mb-2`}>
                        <label>{msg.get('cabinet.name') || 'Назва'}</label>
                        <input
                          type="text"
                          value={data.name}
                          onChange={(e) => setData('name', e.target.value)}
                          placeholder="напр., Кабінет №1"
                          className="w-full px-3 py-2 text-sm bg-white border border-slate-300 rounded-lg focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-600 outline-none"
                          required
                        />
                        {errors.name && <span className="text-xs text-red-500">{errors.name}</span>}
                      </div>

                      {/* Кількість місць / Крісел */}
                      <div className={`mb-2`}>
                        <label>{msg.get('cabinet.place_count') || 'Кількість місць'}</label>
                        <input
                          type="number"
                          min="1"
                          value={data.place_count}
                          onChange={(e) => setData('place_count', e.target.value)}
                          placeholder="1"
                          className="w-full px-3 py-2 text-sm bg-white border border-slate-300 rounded-lg focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-600 outline-none font-medium"
                        />
                        {errors.place_count && (
                          <span className="text-xs text-red-500">{errors.place_count}</span>
                        )}
                      </div>

                      {/* Кнопка збереження */}
                      <div className="md:col-span-1 flex justify-end pt-3">
                        <PrimaryButton type="submit" disabled={processing}>
                          {processing
                            ? 'Збереження...'
                            : editingItem
                              ? msg.get('cabinet.update') || 'Оновити'
                              : msg.get('cabinet.save') || 'Зберегти'}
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
