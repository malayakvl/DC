import { Transition } from '@headlessui/react';
import { useForm, router } from '@inertiajs/react';
import React, { useEffect, useState } from 'react';
import { createPortal } from 'react-dom';
import { useSelector } from 'react-redux';
import { appLangSelector } from '@/Redux/Layout/selectors';
import Lang from 'lang.js';
import lngScheduler from '../../../Lang/Scheduler/translation';
import {
  minusServiceAction,
  plusServiceAction,
  setServicesAction,
  showScheduleEditPopupAction,
  showSchedulePopupAction,
} from '@/Redux/Scheduler';
import 'rc-time-picker/assets/index.css';
import InputMask from 'react-input-mask';
import dayjs from 'dayjs';
import utc from 'dayjs/plugin/utc';
import InputText from '../../../Components/Form/InputText';
import InputSelect from '../../../Components/Form/InputSelect';
import { useAppDispatch } from '../../../hooks';

dayjs.extend(utc);

import {
  eventsDataSelector,
  newPatientDataSelector,
  patientIdSelector,
  popupCabinetSelector,
  popupDateSelector,
  popupDoctorSelector,
  popupStatusSelector,
  popupTimeSelector,
  servicesSelector,
  showEditPopupSelector,
  popupAssistantSelector,
} from '@/Redux/Scheduler/selectors';
import EventStatus from '../../../Components/Scheduler/EventStatus';
import EventPatient from '../../../Components/Scheduler/EventPatient';
import { setPopupAction, showOverlayAction } from '@/Redux/Layout';
import {
  Trash,
  ListPlus,
  CalendarCheck,
  Clock,
  Check,
  X,
  Plus,
} from 'lucide-react';

export default function SchedulerFormEdit({
                                            formData,
                                            clinicData,
                                            cabinetData,
                                            customerData,
                                            assistantData,
                                            currency,
                                            serviceCategories,
                                            services,
                                          }: {
  formData: any;
  clinicData: any;
  cabinetData: any;
  customerData: any;
  assistantData: any;
  currency: any;
  serviceCategories: any;
  services?: any;
}) {
  const appLang = useSelector(appLangSelector);
  const msg = new Lang({
    messages: lngScheduler,
    locale: appLang,
  });
  const dispatch = useAppDispatch();

  const currentEventData = useSelector(eventsDataSelector) || {};
  const doctorId = useSelector(popupDoctorSelector);
  const assistent = useSelector(popupAssistantSelector);
  const cabinetId = useSelector(popupCabinetSelector);
  const timeStart = useSelector(popupTimeSelector);
  const patientId = useSelector(patientIdSelector);
  const eventStatus = useSelector(popupStatusSelector);
  const newPatientData = useSelector(newPatientDataSelector);
  const eventDate = useSelector(popupDateSelector);
  const showPopup = useSelector(showEditPopupSelector);
  const popupServices = useSelector(servicesSelector) || [];

  const formatDate = (date: any) => {
    if (!date) return '';
    if (typeof date === 'string' && /^\d{2}\.\d{2}\.\d{4}$/.test(date.trim())) {
      return date.trim();
    }
    const parsed = dayjs(date);
    return parsed.isValid() ? parsed.format('DD.MM.YYYY') : '';
  };

  const buildInitialValues = () => ({
    id: currentEventData.id || formData?.id || '',
    title: currentEventData.title ?? formData?.title ?? '',
    clinic_id: clinicData?.id,
    cabinet_id: currentEventData.cabinet_id ?? formData?.cabinet_id ?? '',
    doctor_id: currentEventData.doctor_id ?? formData?.doctor_id ?? '',
    assistent_id:
      currentEventData.assistent_id ??
      currentEventData.assistant_id ??
      formData?.assistant_id ??
      '',
    comment: currentEventData.comment ?? formData?.comment ?? '',
    status_id: currentEventData.status_id ?? formData?.status_id ?? '',
    event_date: formatDate(currentEventData.event_date ?? formData?.event_date),
    event_time_from: currentEventData.event_time_from ?? formData?.event_time_from ?? '',
    event_time_to: currentEventData.event_time_to ?? formData?.event_time_to ?? '',
    patient: currentEventData.patient_name ?? '',
    patient_id: currentEventData.patient_id ?? '',
  });

  const [values, setValues] = useState<Record<string, any>>(buildInitialValues);

  useEffect(() => {
    if (!showPopup) return;
    setValues(buildInitialValues());
  }, [showPopup, currentEventData, formData]);

  const { processing, recentlySuccessful } = useForm();
  const [showServices, setShowServices] = useState(false);
  const [selectedCategory, setSelectedCategory] = useState<number | null>(
    serviceCategories?.length ? serviceCategories[0].id : null
  );

  const handleChangeSelect = (e: any) => {
    const key = e.target.id;
    const value = e.target.value;
    setValues((prev) => ({
      ...prev,
      [key]: value,
    }));
  };

  const handleChange = (e: any) => {
    const key = e.target.id;
    const value = e.target.value;
    setValues((prev) => ({
      ...prev,
      [key]: value,
    }));
  };

  const handleChangeDate = (e: React.ChangeEvent<HTMLInputElement>) => {
    setValues((prev) => ({
      ...prev,
      event_date: e.target.value,
    }));
  };

  const handleChangeTimeFrom = (e: React.ChangeEvent<HTMLInputElement>) => {
    const value = e.target.value;
    const regex = /^([01]\d|2[0-3]):([0-5]\d)$/;
    if (regex.test(value)) {
      setValues((prev) => ({
        ...prev,
        event_time_from: value,
      }));
    }
  };

  const handleChangeTimeTo = (e: React.ChangeEvent<HTMLInputElement>) => {
    const value = e.target.value;
    const regex = /^([01]\d|2[0-3]):([0-5]\d)$/;
    if (regex.test(value)) {
      setValues((prev) => ({
        ...prev,
        event_time_to: value,
      }));
    }
  };

  const handleAddBreakInterval = () => {
    const currentEnd = values.event_time_to || currentEventData.event_time_to || '09:30';
    const [hours, minutes] = String(currentEnd).split(':').map(Number);
    if (Number.isNaN(hours) || Number.isNaN(minutes)) return;
    const date = new Date(2025, 0, 1, hours, minutes);
    date.setMinutes(date.getMinutes() + 10);
    const nextEnd = `${date.getHours().toString().padStart(2, '0')}:${date
      .getMinutes()
      .toString()
      .padStart(2, '0')}`;
    setValues((prev) => ({
      ...prev,
      event_time_to: nextEnd,
    }));
  };

  useEffect(() => {
    if (!showPopup) return;
    if (timeStart) {
      setValues((prev) => ({
        ...prev,
        event_time_from: timeStart,
        status_id: eventStatus ?? prev.status_id,
      }));
    }
  }, [showPopup, timeStart, eventStatus]);

  useEffect(() => {
    if (!showPopup) return;
    setValues((prev) => ({
      ...prev,
      event_date: eventDate ? formatDate(eventDate) : prev.event_date,
      doctor_id: doctorId || prev.doctor_id,
      assistent_id: assistent ?? prev.assistent_id,
      status_id: eventStatus ?? prev.status_id,
      cabinet_id: cabinetId || prev.cabinet_id,
    }));
  }, [showPopup, eventDate, doctorId, assistent, eventStatus, cabinetId]);

  const closePopup = () => {
    const bodyEl = document.getElementsByTagName('body')[0];
    if (bodyEl) {
      bodyEl.style.overflow = 'inherit';
    }
    dispatch(showScheduleEditPopupAction(false));
    dispatch(showSchedulePopupAction(false));
    dispatch(showOverlayAction(false));
    dispatch(setPopupAction(false));
  };

  const submit = (e: React.FormEvent) => {
    e.preventDefault();

    const payload: Record<string, any> = {
      ...values,
      newPatientData,
      services: popupServices,
    };

    const rawDate = values.event_date || (eventDate ? formatDate(eventDate) : '');
    if (rawDate && rawDate.includes('.')) {
      const [day, month, year] = rawDate.split('.');
      if (day && month && year) {
        payload.event_date = `${year}-${month.padStart(2, '0')}-${day.padStart(2, '0')}`;
      }
    }

    if (patientId) {
      payload.patientId = patientId;
    }

    const editId = currentEventData.id || formData?.id;
    const url = editId ? `/scheduler/update?id=${editId}` : '/scheduler/update';

    router.post(url, payload, {
      preserveState: true,
      preserveScroll: true,
      onSuccess: () => {
        closePopup();
      },
      onError: (errors) => {
        console.error('Ошибки при сохранении:', errors);
      },
    });
  };

  const totalEstimate = popupServices.reduce(
    (acc: number, item: any) =>
      acc + Number(item.total_price ?? item.price ?? 0) * (item.qty ?? 1),
    0
  );

  const totalDuration = popupServices.reduce(
    (acc: number, item: any) =>
      acc + Number(item.duration || item.time || 0) * (item.qty ?? 1),
    0
  );

  const renderService = (item: any) => {
    const qty = item.qty ?? 1;
    const unitPrice = Number(item.total_price ?? item.price ?? 0);
    return (
      <div
        key={item.id}
        className="flex items-center justify-between px-2.5 py-1.5 bg-gray-50/50 border border-gray-200/80 rounded-lg text-xs sm:text-sm transition"
      >
        <div className="flex-1 min-w-0 pr-2">
          <div className="font-semibold text-slate-900 truncate">{item.name}</div>
          <div className="text-[11px] text-slate-500 font-mono">
            {unitPrice} {currency}
          </div>
        </div>

        <div className="flex items-center gap-1.5 shrink-0">
          <button
            type="button"
            className="w-6 h-6 rounded-md bg-white border border-slate-200 flex items-center justify-center text-slate-700 hover:bg-slate-100 transition cursor-pointer font-semibold"
            onClick={() => dispatch(minusServiceAction(item))}
          >
            −
          </button>
          <span className="w-5 text-center font-semibold text-xs text-slate-800">{qty}</span>
          <button
            type="button"
            className="w-6 h-6 rounded-md bg-white border border-slate-200 flex items-center justify-center text-slate-700 hover:bg-slate-100 transition cursor-pointer font-semibold"
            onClick={() => dispatch(plusServiceAction(item))}
          >
            +
          </button>
        </div>

        <div className="w-20 text-right font-mono font-bold text-xs text-slate-900 ml-2 shrink-0">
          {(unitPrice * qty).toLocaleString('uk-UA')} {currency}
        </div>

        <button
          type="button"
          className="p-1 ml-1 text-slate-400 hover:text-rose-600 rounded-md hover:bg-rose-50 transition cursor-pointer shrink-0"
          onClick={() => dispatch(setServicesAction(item))}
          title="Видалити послугу"
        >
          <Trash className="w-3.5 h-3.5" />
        </button>
      </div>
    );
  };

  if (!showPopup) return null;

  const modalContent = (
    <div
      style={{ zIndex: 9999 }}
      className="fixed inset-0 flex items-start sm:items-center justify-center overflow-y-auto p-3 sm:p-5 bg-slate-900/60 backdrop-blur-xs"
    >
      <section className="w-full max-w-4xl bg-white rounded-2xl shadow-2xl border border-slate-200/90 flex flex-col max-h-[calc(100vh-2rem)] sm:max-h-[calc(100vh-3rem)] overflow-hidden my-auto">
        {/* Шапка */}
        <header className="min-h-[54px] px-4 py-2.5 sm:px-6 border-b border-slate-100 flex items-center justify-between gap-3 bg-white shrink-0">
          <div className="flex items-center gap-2.5 min-w-0 flex-1">
            <div className="w-2 h-5 bg-teal-700 rounded-full shrink-0" />
            <h2
              style={{ lineHeight: '1.35' }}
              className="text-base sm:text-lg font-bold text-slate-900 m-0 p-0"
            >
              {formData?.id || currentEventData?.id
                ? msg.get('scheduler.title.edit.visit')
                : msg.get('scheduler.title.create.visit')}
            </h2>
          </div>

          <div className="flex items-center gap-2 shrink-0">
            <EventStatus />
            <button
              type="button"
              onClick={closePopup}
              aria-label={msg.get('scheduler.close')}
              className="p-1.5 text-slate-400 hover:text-slate-600 hover:bg-slate-100 rounded-full transition-colors cursor-pointer shrink-0"
            >
              <X className="w-4 h-4" />
            </button>
          </div>
        </header>

        {/* Тело формы */}
        <form
          id="scheduler-edit-form"
          onSubmit={submit}
          encType="multipart/form-data"
          className="flex-1 min-h-0 overflow-y-auto px-4 py-2.5 sm:px-6 space-y-2.5 text-sm text-slate-700"
        >
          {/* Пациент */}
          <section className="min-w-0">
            <EventPatient
              values={values}
              editPatientData={{ patient: values.patient, patient_id: values.patient_id }}
            />
          </section>

          {/* Заголовок / тип услуги */}
          <section className="w-full min-w-0">
            <InputText
              name="title"
              values={values}
              onChange={handleChange}
              className="w-full bg-slate-50 border border-slate-200/90 text-slate-900 rounded-xl px-3 py-1.5 text-sm focus:outline-none focus:ring-2 focus:ring-teal-700/20 focus:border-teal-700 transition"
              label={msg.get('scheduler.form.title')}
            />
          </section>

          {/* Кабинет, врач, ассистент */}
          <section className="grid grid-cols-1 md:grid-cols-3 gap-2.5">
            <div className="space-y-1 min-w-0">
              <label className="block text-[11px] font-bold tracking-wider uppercase text-slate-500">
                {msg.get('scheduler.cabinet')}
              </label>
              <InputSelect
                name="cabinet_id"
                className="w-full bg-slate-50 border border-slate-200 text-slate-900 text-sm rounded-xl px-3 py-1.5 focus:outline-none focus:ring-2 focus:ring-teal-700/20 focus:border-teal-700 cursor-pointer font-medium"
                values={values}
                value={values.cabinet_id}
                options={cabinetData}
                onChange={handleChangeSelect}
                required
                label={null}
              />
            </div>

            <div className="space-y-1 min-w-0">
              <label className="block text-[11px] font-bold tracking-wider uppercase text-slate-500">
                {msg.get('scheduler.doctor')}
              </label>
              <InputSelect
                name="doctor_id"
                values={values}
                value={values.doctor_id}
                options={customerData}
                defaultValue={formData?.doctor_id}
                onChange={handleChangeSelect}
                className="w-full bg-slate-50 border border-slate-200 text-slate-900 text-sm rounded-xl px-3 py-1.5 focus:outline-none focus:ring-2 focus:ring-teal-700/20 focus:border-teal-700 cursor-pointer font-medium"
                required
                label={null}
              />
            </div>

            <div className="space-y-1 min-w-0">
              <label className="block text-[11px] font-bold tracking-wider uppercase text-slate-500">
                {msg.get('scheduler.assistant')}
              </label>
              <InputSelect
                name="assistent_id"
                values={values}
                value={values.assistent_id}
                options={assistantData}
                defaultValue=""
                onChange={handleChangeSelect}
                className="w-full bg-slate-50 border border-slate-200 text-slate-900 text-sm rounded-xl px-3 py-1.5 focus:outline-none focus:ring-2 focus:ring-teal-700/20 focus:border-teal-700 cursor-pointer font-medium"
                required
                label={null}
              />
            </div>
          </section>

          {/* Дата и время */}
          <section className="bg-slate-50/90 border border-slate-200/90 rounded-xl p-2.5 space-y-2">
            <div className="grid grid-cols-1 sm:grid-cols-3 gap-2.5">
              <div className="min-w-0">
                <label className="block text-[11px] font-bold uppercase tracking-wider text-slate-500 mb-1">
                  {msg.get('scheduler.visit.date')}
                </label>
                <div className="relative flex items-center">
                  <InputMask
                    mask="99.99.9999"
                    name="event_date"
                    value={values.event_date ?? ''}
                    onChange={handleChangeDate}
                    className="w-full bg-white border border-slate-200 rounded-xl pl-3 pr-8 py-1.5 text-sm font-semibold text-slate-800 focus:outline-none focus:ring-2 focus:ring-teal-700/20 focus:border-teal-700"
                  />
                  <CalendarCheck className="w-4 h-4 text-slate-400 absolute right-2.5 pointer-events-none" />
                </div>
              </div>

              <div className="min-w-0">
                <label className="block text-[11px] font-bold uppercase tracking-wider text-slate-500 mb-1">
                  {msg.get('scheduler.start')}
                </label>
                <div className="relative flex items-center">
                  <InputMask
                    mask="99:99"
                    name="time_start"
                    value={values.event_time_from ?? ''}
                    onChange={handleChangeTimeFrom}
                    className="w-full bg-white border border-slate-200 rounded-xl pl-3 pr-8 py-1.5 text-sm font-mono font-semibold text-slate-800 focus:outline-none focus:ring-2 focus:ring-teal-700/20 focus:border-teal-700"
                  />
                  <Clock className="w-4 h-4 text-slate-400 absolute right-2.5 pointer-events-none" />
                </div>
              </div>

              <div className="min-w-0">
                <label className="block text-[11px] font-bold uppercase tracking-wider text-slate-500 mb-1">
                  {msg.get('scheduler.end')}
                </label>
                <div className="relative flex items-center">
                  <InputMask
                    mask="99:99"
                    name="time_end"
                    value={values.event_time_to ?? ''}
                    onChange={handleChangeTimeTo}
                    className="w-full bg-white border border-slate-200 rounded-xl pl-3 pr-8 py-1.5 text-sm font-mono font-semibold text-slate-800 focus:outline-none focus:ring-2 focus:ring-teal-700/20 focus:border-teal-700"
                  />
                  <Clock className="w-4 h-4 text-slate-400 absolute right-2.5 pointer-events-none" />
                </div>
              </div>
            </div>

            <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-1.5 pt-1.5 border-t border-slate-200/70">
              <div className="flex items-center gap-2 text-emerald-700 text-xs font-semibold min-w-0">
                <span className="flex h-4 w-4 items-center justify-center rounded-full bg-emerald-100 text-emerald-600 shrink-0">
                  <Check className="w-3 h-3" />
                </span>
                <span>Час вільний: лікар, асистент та кабінет доступні для запису</span>
              </div>
              <button
                type="button"
                onClick={handleAddBreakInterval}
                className="text-xs font-semibold text-teal-700 hover:text-teal-900 transition cursor-pointer shrink-0 self-start sm:self-auto"
              >
                + Інтервал перерви (10 хв)
              </button>
            </div>
          </section>

          {/* Услуги */}
          <section className="space-y-2">
            <div className="flex items-center justify-between gap-2">
              <button
                type="button"
                onClick={() => setShowServices(!showServices)}
                className="inline-flex items-center gap-1.5 px-3 py-1 rounded-xl bg-white text-slate-700 text-xs sm:text-sm font-semibold hover:bg-slate-50 border border-slate-200 transition cursor-pointer"
              >
                <ListPlus className="w-4 h-4 text-slate-500" />
                <span>{msg.get('scheduler.btn.add')}</span>
              </button>

              <span className="text-xs font-medium text-slate-500 shrink-0">
                Обрано послуг: <b className="text-slate-800">{popupServices.length}</b>
              </span>
            </div>

            {popupServices.length > 0 && (
              <div className="space-y-1.5 max-h-32 overflow-y-auto pr-0.5">
                {popupServices.map((item: any) => renderService(item))}
              </div>
            )}

            {showServices && (
              <div className="border border-slate-200 rounded-xl overflow-hidden grid grid-cols-1 md:grid-cols-12 bg-white">
                <div className="md:col-span-4 bg-slate-50/70 border-b md:border-b-0 md:border-r border-slate-200 p-2">
                  <div className="text-[11px] font-bold uppercase tracking-wider text-slate-500 px-2 py-1">
                    Категорії
                  </div>
                  <div className="space-y-1 max-h-36 overflow-y-auto pr-1">
                    {serviceCategories?.map((category: any) => {
                      const isActive = selectedCategory === category.id;
                      const count = services?.[category.id]?.length ?? 0;
                      return (
                        <button
                          key={category.id}
                          type="button"
                          onClick={() => setSelectedCategory(category.id)}
                          className={`w-full flex items-center justify-between px-2.5 py-1.5 rounded-lg text-xs transition cursor-pointer ${
                            isActive
                              ? 'bg-teal-900 text-white font-semibold'
                              : 'text-slate-700 font-medium hover:bg-slate-100'
                          }`}
                        >
                          <span className="truncate text-left pr-2">{category.name}</span>
                          <span
                            className={`text-[11px] px-1.5 py-0.5 rounded-full font-bold shrink-0 ${
                              isActive
                                ? 'bg-teal-700 text-teal-100'
                                : 'bg-slate-200/70 text-slate-600'
                            }`}
                          >
                            {count}
                          </span>
                        </button>
                      );
                    })}
                  </div>
                </div>

                <div className="md:col-span-8 p-2 bg-white">
                  <div className="text-[11px] font-bold uppercase tracking-wider text-slate-500 mb-1.5">
                    Послуги категорії
                  </div>
                  <div className="max-h-36 overflow-y-auto space-y-1.5 pr-1">
                    {(!selectedCategory || (services?.[selectedCategory] || []).length === 0) && (
                      <div className="text-xs text-slate-400 text-center py-4">
                        У даній категорії ще немає послуг
                      </div>
                    )}

                    {((selectedCategory !== null && services?.[selectedCategory]) || []).map(
                      (service: any) => {
                        const isSelected = popupServices.some(
                          (item: any) => item.id === service.id
                        );
                        const priceVal = service.total_price ?? service.price ?? 0;
                        return (
                          <div
                            key={service.id}
                            className={`flex items-center justify-between px-2.5 py-1.5 rounded-lg border transition ${
                              isSelected
                                ? 'border-teal-600/40 bg-teal-50/35'
                                : 'border-slate-200/80 bg-white hover:bg-slate-50/70'
                            }`}
                          >
                            <div className="text-xs font-semibold text-slate-800 truncate min-w-0 pr-2">
                              {service.name}
                            </div>
                            <div className="flex items-center gap-2 shrink-0">
                              <span className="text-xs font-bold text-slate-800 whitespace-nowrap">
                                {priceVal} {currency}
                              </span>
                              <button
                                type="button"
                                onClick={(e) => {
                                  e.stopPropagation();
                                  dispatch(setServicesAction(service));
                                }}
                                title={
                                  isSelected
                                    ? 'Вже додано (натисніть, щоб видалити)'
                                    : 'Додати послугу'
                                }
                                className={`w-7 h-7 rounded-lg flex items-center justify-center transition cursor-pointer ${
                                  isSelected
                                    ? 'bg-teal-700 text-white hover:bg-teal-800'
                                    : 'bg-slate-100 text-slate-700 hover:bg-teal-700 hover:text-white'
                                }`}
                              >
                                {isSelected ? (
                                  <Check className="w-3.5 h-3.5" />
                                ) : (
                                  <Plus className="w-3.5 h-3.5" />
                                )}
                              </button>
                            </div>
                          </div>
                        );
                      }
                    )}
                  </div>
                </div>
              </div>
            )}
          </section>
        </form>

        {/* Низ: сметная полоса + кнопки */}
        <div className="border-t border-slate-200/90 bg-white px-4 py-2 sm:px-6 space-y-2 shrink-0">
          <div className="bg-slate-50 border border-slate-200/90 rounded-xl px-3 py-1.5 flex items-center justify-between gap-3">
            <div className="flex items-center gap-2 min-w-0 flex-1">
              <span className="inline-flex items-center justify-center w-6 h-6 rounded-md bg-teal-700 text-white font-bold text-xs shrink-0">
                ₴
              </span>
              <span className="text-xs text-slate-600 font-medium truncate">
                Орієнтовний кошторис візиту:
              </span>
            </div>

            <div className="text-xs sm:text-sm font-bold text-slate-900 whitespace-nowrap shrink-0">
              {totalEstimate.toLocaleString('uk-UA')} {currency}
              {totalDuration > 0 && (
                <span className="text-[11px] font-normal text-slate-500 ml-1.5">
                  ({totalDuration} хв)
                </span>
              )}
            </div>
          </div>

          <footer className="flex items-center justify-between gap-3">
            <div className="flex items-center gap-2.5 shrink-0">
              <button
                type="button"
                onClick={closePopup}
                className="px-4 py-1.5 rounded-xl border border-slate-300 text-slate-600 hover:bg-slate-100 font-medium text-xs sm:text-sm transition cursor-pointer"
              >
                {msg.get('scheduler.close')}
              </button>

              <Transition
                show={recentlySuccessful}
                enter="transition-opacity ease-in duration-300"
                enterFrom="opacity-0"
                enterTo="opacity-100"
                leave="transition-opacity ease-out duration-300"
                leaveTo="opacity-0"
              >
                <span className="text-xs text-emerald-700 font-semibold flex items-center gap-1 whitespace-nowrap">
                  <Check className="w-4 h-4" />
                  {msg.get('scheduler.saved')}
                </span>
              </Transition>
            </div>

            <button
              type="submit"
              form="scheduler-edit-form"
              disabled={processing}
              className="inline-flex items-center justify-center gap-2 px-5 py-1.5 rounded-xl bg-teal-700 hover:bg-teal-800 text-white font-bold text-xs sm:text-sm shadow-sm transition active:scale-[0.99] disabled:opacity-60 disabled:cursor-not-allowed cursor-pointer shrink-0"
            >
              <Check className="w-4 h-4 text-teal-200" />
              <span>{processing ? 'Обробка...' : msg.get('scheduler.save')}</span>
            </button>
          </footer>
        </div>
      </section>
    </div>
  );

  if (typeof document !== 'undefined' && document.body) {
    return createPortal(modalContent, document.body);
  }

  return modalContent;
}