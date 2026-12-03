import React, { useEffect, useState } from 'react';
import Lang from 'lang.js';
import { useSelector } from 'react-redux';
import { appLangSelector } from '@/Redux/Layout/selectors';
import lngScheduler from '../../Lang/Scheduler/translation';
import { findPatientsAction } from '@/Redux/Scheduler/actions';
import { patientsDataSelector } from '@/Redux/Scheduler/selectors';
import { setSchedulePatientIdAction } from '@/Redux/Scheduler';
import { UserPlus, Mail, Phone, User, Book, X } from 'lucide-react';
import { useAppDispatch } from '../../hooks';

interface EventPatientProps {
  editPatientData?: {
    patient: any;
    patient_id: any;
  } | null;
  values?: any;
}

export default function EventPatient({ editPatientData = null }: EventPatientProps) {
  const dispatch = useAppDispatch();
  const appLang = useSelector(appLangSelector);
  const msg = new Lang({
    messages: lngScheduler,
    locale: appLang,
  });
  const patientsData = useSelector(patientsDataSelector);
  const [addPatient, setAddPatient] = useState(false);
  const [patientData, setPatientData] = useState<Record<string, any>>({
    firstName: '',
    lastName: '',
    email: '',
    phone: '',
    patient: '',
    patientExistId: null,
  });
  const [showPatientsList, setShowPatientsList] = useState(false);

  const handleChange = (e: any) => {
    const key = e.target.id;
    const value = e.target.value;
    setPatientData((values) => ({
      ...values,
      [key]: value,
    }));
    if (value.length > 3) {
      dispatch(findPatientsAction(value) as any);
    }
  };

  const clearSelectedPatient = () => {
    setPatientData({
      firstName: '',
      lastName: '',
      email: '',
      phone: '',
      patient: '',
      patientExistId: null,
    });
    dispatch(setSchedulePatientIdAction(null as any));
  };

  const renderPatientsList = () => {
    if (patientsData.length === 0 || !showPatientsList) {
      return null;
    }

    return (
      <div className="absolute z-50 left-0 right-0 mt-1 bg-white border border-slate-200 rounded-xl shadow-lg max-h-56 overflow-y-auto">
        {patientsData.map((patient: any) => (
          <div
            key={patient.id}
            className="flex items-center px-3.5 py-2 hover:bg-slate-50 cursor-pointer transition border-b border-slate-100 last:border-none"
            onClick={() => {
              setShowPatientsList(false);
              setAddPatient(false);
              setPatientData((prev) => ({
                ...prev,
                patient: `${patient.last_name} ${patient.first_name}`,
                patientExistId: patient.patient_id,
                primaryPhone: patient.primary_phone || '',
                medicalCardNo: patient.medical_card_no || '',
                discount: patient.discount || 0,
                balance: patient.balance || 0,
                gender: patient.gender || '',
                birthday: patient.birthday || '',
                importantInfo: patient.important_info || '',
                phone: patient.primary_phone,
                first_name: patient.first_name,
                last_name: patient.last_name,
                registered_at: patient.registered_at,
                lastVisit: patient.last_visit,
              }));
              dispatch(setSchedulePatientIdAction(patient.patient_id));
            }}
          >
            <div className="w-7 h-7 rounded-full bg-teal-50 text-teal-800 flex items-center justify-center font-bold text-xs mr-2.5 shrink-0">
              {patient.last_name?.[0]}
              {patient.first_name?.[0]}
            </div>

            <div className="flex-1 min-w-0">
              <div className="text-xs sm:text-sm font-medium text-slate-900 truncate">
                {patient.last_name} {patient.first_name}
              </div>
              <div className="text-[11px] text-slate-500">
                {patient.primary_phone || 'Без телефону'}
              </div>
            </div>

            <svg
              className="text-slate-400 ml-2 shrink-0"
              width="15"
              height="15"
              viewBox="0 0 24 24"
              fill="none"
            >
              <path
                d="M9 18L15 12L9 6"
                stroke="currentColor"
                strokeWidth="2"
                strokeLinecap="round"
                strokeLinejoin="round"
              />
            </svg>
          </div>
        ))}
      </div>
    );
  };

  useEffect(() => {
    setShowPatientsList(true);
  }, [patientsData]);

  return (
    <div className="relative">
      <div>
        <label className="block text-[11px] font-bold tracking-wider uppercase text-slate-500 mb-1.5">
          {msg.get('scheduler.patient')} <span className="text-rose-500">*</span>
        </label>

        {/* Ряд: білий інпут пошуку зліва + окрема кнопка створення картки справа */}
        <div className="flex items-stretch gap-2.5">
          <div className="relative flex-1 min-w-0 flex items-center px-3.5 py-2 rounded-xl bg-white border border-slate-200/90 focus-within:ring-2 focus-within:ring-teal-700/20 focus-within:border-teal-700 transition-all">
            <User className="w-4 h-4 text-teal-700/80 mr-2.5 shrink-0" />

            <input
              className="w-full bg-transparent text-xs sm:text-sm text-slate-900 placeholder:text-slate-400 focus:outline-none min-w-0 border-none"
              id="patient"
              placeholder="Введіть ПІБ, телефон або номер картки пацієнта..."
              type="text"
              value={patientData.patient || editPatientData?.patient || ''}
              onChange={handleChange}
              autoComplete="off"
            />

            {patientData.patientExistId && (
              <div className="flex items-center gap-1.5 shrink-0 pl-2">
                {patientData.medicalCardNo && (
                  <span className="inline-flex items-center gap-1 px-2 py-0.5 rounded-lg bg-slate-50 border border-slate-200 text-slate-700 text-xs font-medium">
                    <Book className="w-3.5 h-3.5 text-slate-400" />
                    {patientData.medicalCardNo}
                  </span>
                )}
                <button
                  type="button"
                  onClick={clearSelectedPatient}
                  className="p-1 text-slate-400 hover:text-slate-600 rounded-md hover:bg-slate-100 transition cursor-pointer"
                  title="Очистити пацієнта"
                >
                  <X className="w-3.5 h-3.5" />
                </button>
              </div>
            )}

            {renderPatientsList()}
          </div>

          {!patientData.patientExistId && (
            <button
              onClick={() => setAddPatient(!addPatient)}
              className={`px-3.5 py-2 rounded-xl transition flex items-center justify-center gap-2 text-xs sm:text-sm font-semibold shrink-0 border cursor-pointer ${
                addPatient
                  ? 'bg-teal-700 text-white border-teal-700'
                  : 'bg-teal-50/70 hover:bg-teal-100/80 text-teal-900 border-teal-200/90'
              }`}
              type="button"
              title={msg.get('scheduler.add.patient')}
            >
              <UserPlus className="w-4 h-4 shrink-0" />
              <span className="hidden sm:inline">+ Створити нову картку</span>
            </button>
          )}
        </div>
      </div>

      {/* Плашка обраного пацієнта */}
      {patientData.patientExistId && (
        <div className="mt-2 p-2.5 bg-slate-50/90 border border-slate-200/90 rounded-xl flex flex-wrap items-center justify-between gap-2 text-xs text-slate-600">
          <div className="flex items-center gap-2.5">
            <div className="w-6 h-6 rounded-full bg-teal-700 text-white flex items-center justify-center text-[11px] font-bold shrink-0">
              {patientData?.first_name?.[0]}
              {patientData?.last_name?.[0]}
            </div>
            <div className="flex flex-wrap items-center gap-1.5 sm:gap-0">
              <span className="font-semibold text-slate-900">
                {patientData?.primaryPhone || 'Без телефону'}
              </span>
              {patientData.lastVisit && (
                <>
                  <span className="mx-1.5 text-slate-300 hidden sm:inline">•</span>
                  <span className="text-slate-500">Останній візит: {patientData.lastVisit}</span>
                </>
              )}
            </div>
          </div>

          <div className="flex items-center gap-2 text-xs">
            {patientData.importantInfo && (
              <span className="inline-flex items-center gap-1 px-2 py-0.5 rounded-lg bg-amber-50 border border-amber-200 text-amber-800 font-medium">
                <span className="material-symbols-outlined text-[14px] text-amber-600">
                  warning
                </span>
                {patientData.importantInfo}
              </span>
            )}

            <span
              className={`inline-flex items-center gap-1 px-2 py-0.5 rounded-lg border font-semibold ${
                Number(patientData.balance) < 0
                  ? 'bg-rose-50 border-rose-200 text-rose-700'
                  : Number(patientData.balance) > 0
                    ? 'bg-sky-50 border-sky-200 text-sky-700'
                    : 'bg-white border-slate-200 text-slate-700'
              }`}
            >
              <span className="material-symbols-outlined text-[14px]">
                {Number(patientData.balance) < 0 ? 'account_balance_wallet' : 'check_circle'}
              </span>
              Баланс: {patientData.balance} ₴
            </span>
          </div>
        </div>
      )}

      {/* Компактна форма створення нового пацієнта */}
      {addPatient && (
        <div className="mt-2.5 p-3 bg-white rounded-xl border border-slate-200/90 shadow-sm space-y-2.5">
          <div className="flex items-center justify-between border-b border-slate-100 pb-1.5">
            <h2 className="text-xs sm:text-sm font-bold text-slate-800 flex items-center gap-1.5">
              <UserPlus className="w-4 h-4 text-teal-700" />
              {msg.get('scheduler.add.patient')}
            </h2>
            <button
              type="button"
              onClick={() => setAddPatient(false)}
              className="text-slate-400 hover:text-slate-600 text-xs font-medium cursor-pointer"
            >
              Скасувати
            </button>
          </div>

          <div className="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
            <div>
              <label className="block text-[11px] font-semibold text-slate-600 mb-1">
                {msg.get('scheduler.form.firstName')} <span className="text-rose-500">*</span>
              </label>
              <div className="flex items-center w-full px-3 py-1.5 rounded-xl bg-white border border-slate-200/90 focus-within:ring-2 focus-within:ring-teal-700/20 focus-within:border-teal-700 transition-all">
                <User className="w-4 h-4 text-slate-400 mr-2 shrink-0" />
                <input
                  className="w-full bg-transparent text-xs sm:text-sm text-slate-900 focus:outline-none"
                  id="firstName"
                  type="text"
                  placeholder="Ім'я"
                  value={patientData.firstName}
                  onChange={handleChange}
                />
              </div>
            </div>

            <div>
              <label className="block text-[11px] font-semibold text-slate-600 mb-1">
                {msg.get('scheduler.form.lastName')} <span className="text-rose-500">*</span>
              </label>
              <div className="flex items-center w-full px-3 py-1.5 rounded-xl bg-white border border-slate-200/90 focus-within:ring-2 focus-within:ring-teal-700/20 focus-within:border-teal-700 transition-all">
                <User className="w-4 h-4 text-slate-400 mr-2 shrink-0" />
                <input
                  className="w-full bg-transparent text-xs sm:text-sm text-slate-900 focus:outline-none"
                  id="lastName"
                  type="text"
                  placeholder="Прізвище"
                  value={patientData.lastName}
                  onChange={handleChange}
                />
              </div>
            </div>
          </div>

          <div className="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
            <div>
              <label className="block text-[11px] font-semibold text-slate-600 mb-1">
                {msg.get('scheduler.form.email')}
              </label>
              <div className="flex items-center w-full px-3 py-1.5 rounded-xl bg-white border border-slate-200/90 focus-within:ring-2 focus-within:ring-teal-700/20 focus-within:border-teal-700 transition-all">
                <Mail className="w-4 h-4 text-slate-400 mr-2 shrink-0" />
                <input
                  className="w-full bg-transparent text-xs sm:text-sm text-slate-900 focus:outline-none "
                  id="email"
                  type="email"
                  placeholder="email@example.com"
                  value={patientData.email}
                  onChange={handleChange}
                />
              </div>
            </div>

            <div>
              <label className="block text-[11px] font-semibold text-slate-600 mb-1">
                {msg.get('scheduler.form.phone')} <span className="text-rose-500">*</span>
              </label>
              <div className="flex items-center w-full px-3 py-1.5 rounded-xl bg-white border border-slate-200/90 focus-within:ring-2 focus-within:ring-teal-700/20 focus-within:border-teal-700 transition-all">
                <Phone className="w-4 h-4 text-slate-400 mr-2 shrink-0" />
                <input
                  className="w-full bg-transparent text-xs sm:text-sm text-slate-900 focus:outline-none"
                  id="phone"
                  type="text"
                  placeholder="+380 (...)"
                  value={patientData.phone}
                  onChange={handleChange}
                />
              </div>
            </div>
          </div>
        </div>
      )}
    </div>
  );
}
