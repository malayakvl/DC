import AuthenticatedLayout from '../../Layouts/AuthenticatedLayout';
import { Head, useForm } from '@inertiajs/react';
import React, { useState } from 'react';
import { useSelector } from 'react-redux';
import { appLangSelector } from '@/Redux/Layout/selectors';
import Lang from 'lang.js';
import lngVisitScheduleStatus from '../../Lang/VisitScheduleStatus/translation';
import PrimaryButton from '../../Components/Form/PrimaryButton';
import DataTable from '../../Components/Table/DataTable';
import { PaginationType } from '@/Constants';
import { Link } from '@inertiajs/react';
import ListHeader from '../../Components/Common/ListHeader';
import { Edit3Icon, TrashOffIcon } from 'lucide-react';

export default function List({ listData }: { listData: any }) {
  const appLang = useSelector(appLangSelector);
  const msg = new Lang({
    messages: lngVisitScheduleStatus,
    locale: appLang,
  });

  // State для инлайн-формы
  const [isFormOpen, setIsFormOpen] = useState(false);
  const [editingId, setEditingId] = useState<any>(null);
  const [editingItem, setEditingItem] = useState<any>(null);

  // Inertia Form State
  const { data, setData, post, processing, errors, reset, clearErrors } = useForm({
    id: null,
    name: '',
    color: '#319795', // дефолтный цвет для статуса
  });

  // Открыть форму на создание
  const handleOpenCreate = () => {
    clearErrors();
    reset();
    setEditingId(null);
    setEditingItem(null);
    setData({ id: null, name: '', color: '#319795' });
    setIsFormOpen(true);
  };

  // Открыть форму на редактирование
  const handleOpenEdit = (item: any) => {
    clearErrors();
    setEditingId(item.id);
    setEditingItem(item);
    setData({
      id: item.id,
      name: item.name || '',
      color: item.color || '',
    });
    setIsFormOpen(true);
  };

  // Закрыть форму
  const handleCloseForm = () => {
    setIsFormOpen(false);
    setEditingItem(null);
    setEditingId(null);
    reset();
    clearErrors();
  };

  // Отправка формы создания / обновления
  const handleSubmit = (e: any) => {
    e.preventDefault();
    post('/visit-schedule-status/update', {
      onSuccess: () => {
        handleCloseForm();
      },
      preserveScroll: true,
    });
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
              totalLabel={msg.get('status.title.total') || 'Всього'}
              description={msg.get('status.title.description')}
              onCreateClick={handleOpenCreate}
              createLabel={msg.get('status.title.create')}
              isCreateDisabled={Boolean(editingItem?.id)}
              createHref={null}
            />

            {/* Инлайн-форма для добавления/редактирования статуса */}

            <div className="grid grid-cols-1 lg:grid-cols-12 gap-gutter-desktop items-start">
              <section className="lg:col-span-7 overflow-hidden shadow-sm">
                <DataTable paginationType={PaginationType.VISITSCHEDULESTATUSES}>
                  {listData?.map((item: any) => (
                    <tr className="" key={item.id}>
                      <td>
                        <span className={'pl-3'}>{item.name}</span>
                      </td>
                      <td className="">
                        <div
                          style={{
                            width: '16px',
                            height: '16px',
                            backgroundColor: item.color,
                            borderRadius: '50%',
                          }}
                        />
                      </td>
                      <td>
                        <div className="tbl-actions-block">
                          <button
                            type="button"
                            className="actn-btns"
                            title={msg.get('visit.edit')}
                            onClick={() => handleOpenEdit(item)}
                          >
                            <Edit3Icon className="actn-icons" />
                          </button>
                          <Link
                            className="actn-btns actn-delete"
                            title={msg.get('visit.delete')}
                            href={`/schedule-status/delete/${item.id}`}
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
                      {!editingId
                        ? msg.get('status.title.create')
                        : `${msg.get('status.title.edit')} (ID: ${editingId})`}
                      <button
                        type="button"
                        onClick={handleCloseForm}
                        className="text-slate-400 hover:text-slate-600 text-sm font-bold"
                      >
                        ✕
                      </button>
                    </div>
                    <form onSubmit={handleSubmit}>
                      <div className={`mb-2`}>
                        <label>{msg.get('status.name') || 'Назва'}</label>
                        <input
                          type="text"
                          value={data.name}
                          onChange={(e) => setData('name', e.target.value)}
                          placeholder={msg.get('status.name_tips')}
                          className="w-full px-3.5 py-2 text-sm bg-slate-50/50 border border-slate-200 rounded-xl focus:ring-2 focus:ring-teal-500/20 focus:border-teal-500 outline-none transition"
                          required
                        />
                        {errors.name && (
                          <span className="text-xs text-rose-500">{errors.name}</span>
                        )}
                      </div>

                      <div className={`mb-2`}>
                        <label>{msg.get('status.color')}</label>
                        <input
                          type="color"
                          value={data.color}
                          onChange={(e) => setData('color', e.target.value)}
                          className="w-[70px] h-[38px]  cursor-pointer"
                        />
                        {errors.color && (
                          <span className="text-xs text-rose-500">{errors.color}</span>
                        )}
                      </div>

                      <div className="md:col-span-1 flex justify-end pt-3">
                        <PrimaryButton type="submit" disabled={processing}>
                          {processing ? msg.get('status.saving') : msg.get('status.save')}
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
