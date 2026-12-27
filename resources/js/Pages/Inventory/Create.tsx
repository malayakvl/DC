import React, { useRef, useState } from 'react';
import { Head, router } from '@inertiajs/react';
import axios from 'axios';
import AuthenticatedLayout from '../../Layouts/AuthenticatedLayout';
import FormHeader from '../../Components/Common/FormHeader';
import StickyFormFooter from '../../Components/Common/StickyFormFooter';

type InventoryType = 'full' | 'partial';
type Props = {
  storeData: { id: number | string; name: string }[];
  typeData: { id: InventoryType; name: string }[];
  formData: { store_id: number | string | null; inventory_type: InventoryType; comment: string | null };
  permissions: { edit: boolean; view: boolean };
};

export default function Create({ storeData, typeData, formData, permissions }: Props) {
  const [storeId, setStoreId] = useState(String(formData.store_id ?? ''));
  const [inventoryType, setInventoryType] = useState(formData.inventory_type);
  const [comment, setComment] = useState(formData.comment ?? '');
  const [processing, setProcessing] = useState(false);
  const [errors, setErrors] = useState<string[]>([]);
  const [createdId, setCreatedId] = useState<number | null>(null);
  const submitting = useRef(false);

  async function submit(event: React.FormEvent<HTMLFormElement>) {
    event.preventDefault();
    if (submitting.current || createdId !== null) return;
    if (!storeId) { setErrors(['Оберіть склад.']); return; }
    submitting.current = true;
    setProcessing(true);
    setErrors([]);
    try {
      const { data } = await axios.post<{ id: number }>('/inventory/update', {
        store_id: Number(storeId), inventory_type: inventoryType, comment: comment.trim() || null,
      }, { headers: { Accept: 'application/json' } });
      setCreatedId(data.id);
      if (permissions.edit) router.visit(`/inventory/edit/${data.id}`);
      else if (permissions.view) router.visit(`/inventory/view/${data.id}`);
    } catch (error) {
      const response = axios.isAxiosError(error) ? error.response?.data : null;
      const messages = response?.errors ? Object.values(response.errors).flat().map(String) : [];
      setErrors(messages.length ? messages : [response?.message || 'Не вдалося створити документ. Перевірте реєстр перед повторною спробою.']);
    } finally {
      submitting.current = false;
      setProcessing(false);
    }
  }

  const locked = processing || createdId !== null;
  return (
    <AuthenticatedLayout header={<Head />}>
      <Head title="Створення інвентаризації" />
      <div className="p-4 sm:p-4 mb-0 content-data bg-content">
        <FormHeader title="Створення інвентаризації" description="Налаштування нового документа" backUrl="/inventory" />
        <form onSubmit={submit} className="mt-6 space-y-4">
          <div className="bg-white rounded-xl border border-slate-200 shadow-sm p-5 space-y-5">
            <fieldset disabled={locked} className="space-y-5">
              <label className="block text-sm font-medium text-slate-700">
                Склад <span className="text-red-500">*</span>
                <select required value={storeId} onChange={e => setStoreId(e.target.value)} className="mt-2 block w-full max-w-xl rounded-lg border-slate-200 text-sm focus:border-teal-500 focus:ring-teal-500">
                  <option value="">Оберіть склад</option>
                  {storeData.map(store => <option key={store.id} value={store.id}>{store.name}</option>)}
                </select>
              </label>
              {!storeData.length && <p className="text-sm text-amber-700">У поточній філії немає доступних складів.</p>}
              <fieldset className="space-y-2">
                <legend className="text-sm font-medium text-slate-700 mb-2">Тип інвентаризації *</legend>
                {typeData.map(type => (
                  <label key={type.id} className={`flex items-start gap-3 p-4 rounded-xl border cursor-pointer ${inventoryType === type.id ? 'border-teal-500 bg-teal-50/50' : 'border-slate-200'}`}>
                    <input type="radio" name="inventory_type" value={type.id} checked={inventoryType === type.id} onChange={() => setInventoryType(type.id)} className="mt-1 text-teal-600 focus:ring-teal-500" />
                    <span><span className="block text-sm font-semibold text-slate-800">{type.name}</span><span className="block text-xs text-slate-500 mt-1">{type.id === 'full' ? 'Перерахунок усіх залишків обраного складу.' : 'Перерахунок окремих обраних матеріалів.'}</span></span>
                  </label>
                ))}
              </fieldset>
              <label className="block text-sm font-medium text-slate-700">Коментар
                <textarea rows={3} maxLength={10000} value={comment} onChange={e => setComment(e.target.value)} placeholder="Додайте коментар за потреби..." className="mt-2 block w-full rounded-lg border-slate-200 text-sm focus:border-teal-500 focus:ring-teal-500" />
              </label>
            </fieldset>
            <p className="text-xs text-slate-500">Номер і дата формуються автоматично. Склад і тип після створення змінити не можна. Чернетка не змінює складські залишки.</p>
          </div>
          {errors.length > 0 && <div role="alert" className="rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-700">{errors.map((message, index) => <p key={index}>{message}</p>)}</div>}
          {createdId !== null ? <div role="status" className="rounded-lg border border-teal-200 bg-teal-50 p-4 text-sm text-teal-800">Чернетку створено. {permissions.edit ? <a className="underline" href={`/inventory/edit/${createdId}`}>Відкрити документ</a> : permissions.view ? <a className="underline" href={`/inventory/view/${createdId}`}>Переглянути документ</a> : 'Для подальшої роботи потрібні відповідні права доступу.'}</div> :
            <StickyFormFooter backUrl="/inventory" backLabel="Повернутись" saveLabel="Створити чернетку" processingLabel="Створення..." successMessage="Чернетку створено" processing={processing || !storeData.length} recentlySuccessful={false} onSave={undefined} />}
        </form>
      </div>
    </AuthenticatedLayout>
  );
}
