import React, { useMemo, useState } from 'react';
import Lang from 'lang.js';
import lngPlan from '../../../Lang/Plan/translation';
import { useSelector } from 'react-redux';
import { appLangSelector } from '../../../Redux/Layout/selectors';
import {
  ShieldCheck,
  ListOrdered,
  Calendar,
  Sparkles,
  FileText,
  Paperclip,
  ClipboardCheck,
  Fingerprint,
  KeyRound,
  Shield,
  Check,
  X,
  ArrowRight,
} from 'lucide-react';
import type { TreatmentPlan } from '../Tabs/Plans';

export type VerificationMethod = 'doctor' | 'diia' | 'kep';

export interface ApprovePlanPayload {
  plan_id: number;
  verification_method: VerificationMethod;
  patient_consent: boolean;
  clinical_note: string;
}

interface ConfirmModalProps {
  selectedPlan: TreatmentPlan | null;
  patientData?: any;
  onClose: () => void;
  onConfirm?: (payload: ApprovePlanPayload) => void;
  currency?: string;
  processing?: boolean;
}

export default function ConfirmModal({
  selectedPlan,
  patientData,
  onClose,
  onConfirm,
  currency = '₴',
  processing = false,
}: ConfirmModalProps) {
  const appLang = useSelector(appLangSelector);
  const msg = new Lang({ messages: lngPlan, locale: appLang });

  const [isConsentChecked, setIsConsentChecked] = useState(false);
  const [verificationMethod, setVerificationMethod] = useState<VerificationMethod>('doctor');
  const [clinicalNote, setClinicalNote] = useState(selectedPlan?.notes || '');

  const calculatedTotal = useMemo(() => {
    if (!selectedPlan) return 0;
    const stages = Array.isArray(selectedPlan.stages) ? selectedPlan.stages : [];
    const stagesSum = stages.reduce((acc, stage) => {
      const itemsSum = (stage.items || []).reduce(
        (sum, item) => sum + Number(item.total_price || 0),
        0
      );
      const stageVal = itemsSum > 0 ? itemsSum : Number(stage.total_amount || 0);
      return acc + stageVal;
    }, 0);

    return stagesSum > 0 ? stagesSum : Number(selectedPlan.total_amount || 0);
  }, [selectedPlan]);

  const stagesCount = selectedPlan?.stages?.length || 0;

  const itemsCount = useMemo(
    () => (selectedPlan?.stages || []).reduce((acc, st) => acc + (st.items?.length || 0), 0),
    [selectedPlan]
  );

  const uniqueTeeth = useMemo(() => {
    if (!selectedPlan) return [];
    const set = new Set<string>();
    (selectedPlan.stages || []).forEach((stage) => {
      (stage.teeth || []).forEach((t) => t && set.add(String(t).trim()));
      (stage.items || []).forEach((item) => {
        if (item.tooth_code) {
          String(item.tooth_code)
            .split(',')
            .map((t) => t.trim())
            .filter(Boolean)
            .forEach((t) => set.add(t));
        }
      });
    });
    return Array.from(set);
  }, [selectedPlan]);

  const patientFullName = useMemo(() => {
    if (!selectedPlan) return '';
    const p = patientData || (selectedPlan as any).patient;
    const id = p?.id || selectedPlan.patient_id;
    const fullName =
      p?.full_name ||
      (selectedPlan as any).patient_name ||
      [p?.last_name, p?.first_name, p?.middle_name].filter(Boolean).join(' ').trim();

    return fullName ? `${fullName} (#${id})` : `#${id}`;
  }, [patientData, selectedPlan]);

  const curatorLabel = useMemo(() => {
    if (!selectedPlan) return 'Не призначено';
    if (selectedPlan.curator_name) return selectedPlan.curator_name;
    if (selectedPlan.lead_doctor_name) return selectedPlan.lead_doctor_name;
    const fullName = [selectedPlan.lead_doctor_last_name, selectedPlan.lead_doctor_first_name]
      .filter(Boolean)
      .join(' ')
      .trim();
    if (fullName) return fullName;
    if (selectedPlan.curator_id) return `Куратор #${selectedPlan.curator_id}`;
    if (selectedPlan.lead_doctor_id) return `Лікар #${selectedPlan.lead_doctor_id}`;
    return 'Не призначено';
  }, [selectedPlan]);

  const medRecordIds = useMemo(() => {
    if (!selectedPlan) return [];
    const sourceId = selectedPlan.source_formula_treatment_id
      ? Number(selectedPlan.source_formula_treatment_id)
      : null;

    const rawIds =
      Array.isArray(selectedPlan.attached_treatment_records) &&
      selectedPlan.attached_treatment_records.length > 0
        ? selectedPlan.attached_treatment_records.map((r: any) => Number(r.id))
        : (selectedPlan.attached_treatment_data_ids || []).map(Number);

    return rawIds.filter((id: any) => id && id !== sourceId);
  }, [selectedPlan]);

  const documentIds = useMemo(() => {
    if (!selectedPlan) return [];
    if (
      Array.isArray(selectedPlan.attached_documents) &&
      selectedPlan.attached_documents.length > 0
    ) {
      return selectedPlan.attached_documents.map((d: any) => Number(d.id));
    }
    return (selectedPlan.attached_document_ids || []).map(Number);
  }, [selectedPlan]);

  if (!selectedPlan) return null;

  const formatMoney = (value: number) => {
    const num = Number(value || 0);
    return `${num.toLocaleString('uk-UA', {
      minimumFractionDigits: num % 1 === 0 ? 0 : 2,
      maximumFractionDigits: 2,
    })} ${currency}`;
  };

  const variantBadgeText =
    selectedPlan.plan_variant === 'alternative'
      ? msg.get('plan.variant_alternate') || 'Альтернативний план'
      : msg.get('plan.variant_optimal') || 'Оптимальний план';

  const handleSubmit = () => {
    if (!isConsentChecked || processing) return;
    onConfirm?.({
      plan_id: selectedPlan.id,
      verification_method: verificationMethod,
      patient_consent: isConsentChecked,
      clinical_note: clinicalNote.trim(),
    });
  };

  return (
    <div
      className="fixed inset-0 z-[1000] flex items-center justify-center bg-slate-900/45 backdrop-blur-xs pt-16 pb-4 px-4 sm:p-6"
      id="approve-plan-modal"
      onClick={onClose}
    >
      <div
        className="bg-white rounded-2xl shadow-2xl border border-slate-200 max-w-2xl w-full max-h-[calc(100vh-5rem)] sm:max-h-[88vh] flex flex-col overflow-hidden text-slate-900"
        onClick={(e) => e.stopPropagation()}
      >
        {/* Sticky Header */}
        <div className="px-6 py-4 border-b border-slate-100 flex items-start justify-between gap-4 shrink-0 bg-white">
          <div className="flex items-start gap-3.5 min-w-0">
            <div className="w-10 h-10 rounded-xl bg-teal-50 border border-teal-200 flex items-center justify-center text-teal-700 shrink-0">
              <ShieldCheck className="w-5 h-5" />
            </div>
            <div className="min-w-0">
              <h3 className="text-lg font-bold text-slate-900 tracking-tight leading-snug">
                Затвердити план лікування #{selectedPlan.id}
              </h3>
              <p className="text-xs text-slate-500 mt-0.5 flex flex-wrap items-center gap-x-1.5 gap-y-0.5">
                <span>
                  Пацієнт: <span className="font-medium text-slate-700">{patientFullName}</span>
                </span>
                <span className="text-slate-300">•</span>
                <span>
                  Куратор: <span className="font-medium text-slate-700">{curatorLabel}</span>
                </span>
              </p>
            </div>
          </div>

          <button
            type="button"
            onClick={onClose}
            disabled={processing}
            className="inline-flex items-center gap-1 text-xs font-semibold text-slate-400 hover:text-slate-700 p-1.5 rounded-lg hover:bg-slate-100 transition-colors shrink-0 disabled:opacity-50"
          >
            <X className="w-4 h-4" />
            <span className="hidden sm:inline">{msg.get('confirm.close') || 'Закрити'}</span>
          </button>
        </div>

        {/* Scrollable Body */}
        <div className="p-6 space-y-5 overflow-y-auto flex-1">
          {/* Summary Card */}
          <div className="bg-slate-50 border border-slate-200 rounded-xl p-4">
            <div className="flex flex-col sm:flex-row sm:items-start justify-between gap-3 pb-3.5 border-b border-slate-200/80">
              <div className="min-w-0">
                <div className="flex items-center gap-2 flex-wrap">
                  <h4 className="font-bold text-slate-900 text-base break-words">
                    {selectedPlan.title}
                  </h4>
                  <span className="bg-teal-50 text-teal-700 border border-teal-200 font-semibold px-2.5 py-0.5 rounded-full text-xs inline-flex items-center gap-1.5 shrink-0">
                    <span className="w-1.5 h-1.5 rounded-full bg-[#105752]" />
                    {variantBadgeText}
                  </span>
                </div>
              </div>

              <div className="text-left sm:text-right shrink-0">
                <span className="block text-[11px] font-semibold tracking-wider text-slate-400 uppercase">
                  Загальна сума
                </span>
                <div className="font-mono text-slate-900 font-bold text-xl whitespace-nowrap">
                  {formatMoney(calculatedTotal)}
                </div>
              </div>
            </div>

            {/* Meta Chips */}
            <div className="flex flex-wrap items-center gap-2 pt-3">
              <span className="bg-white border border-slate-200 text-slate-700 px-2.5 py-1 rounded-lg text-xs font-medium inline-flex items-center gap-1.5">
                <ListOrdered className="w-3.5 h-3.5 text-slate-400 shrink-0" />
                <span>
                  {stagesCount} етап(и) ({itemsCount} маніпуляцій)
                </span>
              </span>

              <span className="bg-white border border-slate-200 text-slate-700 px-2.5 py-1 rounded-lg text-xs font-medium inline-flex items-center gap-1.5">
                <Calendar className="w-3.5 h-3.5 text-slate-400 shrink-0" />
                <span>Термін: {selectedPlan.estimated_duration || 'Не вказано'}</span>
              </span>

              {uniqueTeeth.length > 0 && (
                <span className="bg-white border border-slate-200 text-slate-700 px-2.5 py-1 rounded-lg text-xs font-medium inline-flex items-center gap-1.5">
                  <Sparkles className="w-3.5 h-3.5 text-teal-600 shrink-0" />
                  <span className="font-mono">
                    Зуби: {uniqueTeeth.map((t) => `#${t}`).join(', ')}
                  </span>
                </span>
              )}
            </div>

            {/* Diagnostic Basis */}
            {(selectedPlan.source_formula_treatment_id ||
              medRecordIds.length > 0 ||
              documentIds.length > 0) && (
              <div className="flex flex-wrap items-center gap-2 pt-3 mt-3 border-t border-slate-200/60">
                <span className="text-[11px] font-semibold text-slate-400 uppercase tracking-wider mr-0.5">
                  Пов&apos;язана діагностика:
                </span>

                {selectedPlan.source_formula_treatment_id && (
                  <span className="inline-flex items-center gap-1 px-2 py-0.5 rounded-md bg-teal-50/80 border border-teal-200 text-teal-800 text-[11px] font-medium font-mono">
                    Зубна формула (#{selectedPlan.source_formula_treatment_id})
                  </span>
                )}

                {medRecordIds.length > 0 && (
                  <span className="inline-flex items-center gap-1 px-2 py-0.5 rounded-md bg-teal-50/80 border border-teal-200 text-teal-800 text-[11px] font-medium font-mono">
                    <FileText className="w-3 h-3 text-teal-600" />
                    Медзаписи ({medRecordIds.map((id: any) => `#${id}`).join(', ')})
                  </span>
                )}

                {documentIds.length > 0 && (
                  <span className="inline-flex items-center gap-1 px-2 py-0.5 rounded-md bg-teal-50/80 border border-teal-200 text-teal-800 text-[11px] font-medium font-mono">
                    <Paperclip className="w-3 h-3 text-teal-600" />
                    Документи ({documentIds.map((id: any) => `#${id}`).join(', ')})
                  </span>
                )}
              </div>
            )}
          </div>

          {/* Informed Consent Checkbox */}
          <label
            htmlFor="patient-consent"
            className={`p-3.5 rounded-xl border flex items-start gap-3 cursor-pointer select-none transition-colors ${
              isConsentChecked
                ? 'border-teal-400 bg-teal-50/70'
                : 'border-teal-200 bg-teal-50/30 hover:bg-teal-50/50'
            }`}
          >
            <input
              id="patient-consent"
              type="checkbox"
              checked={isConsentChecked}
              onChange={(e) => setIsConsentChecked(e.target.checked)}
              className="mt-0.5 h-4 w-4 rounded border-teal-300 text-teal-600 focus:ring-teal-500 shrink-0"
            />
            <div>
              <span className="block text-xs font-semibold text-slate-900">
                Пацієнт ознайомлений із вартістю, термінами та етапами лікування
              </span>
              <span className="block text-xs text-slate-500 mt-0.5">
                Отримано інформовану згоду пацієнта перед фіксацією графіка
              </span>
            </div>
          </label>

          {/* Verification Methods */}
          <div>
            <label className="block text-xs font-semibold uppercase tracking-wider text-slate-500 mb-2">
              Спосіб підтвердження / верифікації
            </label>
            <div className="grid grid-cols-1 sm:grid-cols-3 gap-2.5">
              <button
                type="button"
                onClick={() => setVerificationMethod('doctor')}
                className={`text-left rounded-xl p-3.5 flex flex-col justify-between gap-2 transition-all ${
                  verificationMethod === 'doctor'
                    ? 'border-2 border-teal-600 bg-teal-50/40 shadow-xs'
                    : 'border border-slate-200 bg-white hover:border-slate-300'
                }`}
              >
                <div className="flex items-center justify-between w-full">
                  <ClipboardCheck
                    className={`w-4 h-4 ${
                      verificationMethod === 'doctor' ? 'text-teal-600' : 'text-slate-500'
                    }`}
                  />
                  {verificationMethod === 'doctor' && (
                    <span className="w-4 h-4 rounded-full bg-[#105752] text-white flex items-center justify-center shrink-0">
                      <Check className="w-2.5 h-2.5 stroke-[3]" />
                    </span>
                  )}
                </div>
                <div>
                  <div className="text-xs font-bold text-slate-900 leading-tight">
                    Підтвердження лікарем
                  </div>
                  <div className="text-[11px] text-slate-500 mt-0.5">Запис у медичну картку</div>
                </div>
              </button>

              <button
                type="button"
                onClick={() => setVerificationMethod('diia')}
                className={`text-left rounded-xl p-3.5 flex flex-col justify-between gap-2 transition-all ${
                  verificationMethod === 'diia'
                    ? 'border-2 border-teal-600 bg-teal-50/40 shadow-xs'
                    : 'border border-slate-200 bg-white hover:border-slate-300'
                }`}
              >
                <div className="flex items-center justify-between w-full">
                  <Fingerprint
                    className={`w-4 h-4 ${
                      verificationMethod === 'diia' ? 'text-teal-600' : 'text-slate-500'
                    }`}
                  />
                  <span className="bg-slate-100 text-slate-600 text-[10px] font-bold px-1.5 py-0.5 rounded font-mono shrink-0">
                    ДІЯ
                  </span>
                </div>
                <div>
                  <div className="text-xs font-bold text-slate-900 leading-tight">Дія.Підпис</div>
                  <div className="text-[11px] text-slate-500 mt-0.5">
                    Авторизація через застосунок
                  </div>
                </div>
              </button>

              <button
                type="button"
                onClick={() => setVerificationMethod('kep')}
                className={`text-left rounded-xl p-3.5 flex flex-col justify-between gap-2 transition-all ${
                  verificationMethod === 'kep'
                    ? 'border-2 border-teal-600 bg-teal-50/40 shadow-xs'
                    : 'border border-slate-200 bg-white hover:border-slate-300'
                }`}
              >
                <div className="flex items-center justify-between w-full">
                  <KeyRound
                    className={`w-4 h-4 ${
                      verificationMethod === 'kep' ? 'text-teal-600' : 'text-slate-500'
                    }`}
                  />
                  <span className="text-[10px] text-slate-400 font-semibold uppercase shrink-0">
                    КЕП
                  </span>
                </div>
                <div>
                  <div className="text-xs font-bold text-slate-900 leading-tight">
                    Клінічний ЕЦП / КЕП
                  </div>
                  <div className="text-[11px] text-slate-500 mt-0.5">Кваліфікований ключ</div>
                </div>
              </button>
            </div>
          </div>

          {/* Clinical Note */}
          <div>
            <label
              className="block text-xs font-semibold text-slate-700 mb-1.5"
              htmlFor="clinical-note"
            >
              Клінічна примітка або коментар до затвердження{' '}
              <span className="text-slate-400 font-normal">(необов&apos;язково)</span>
            </label>
            <textarea
              id="clinical-note"
              rows={2}
              value={clinicalNote}
              onChange={(e) => setClinicalNote(e.target.value)}
              placeholder="Наприклад: План узгоджено на очній консультації, підготовлено до ортопедичного етапу..."
              className="w-full rounded-xl border border-slate-200 p-3 text-xs text-slate-800 placeholder:text-slate-400 focus:border-teal-500 focus:outline-none focus:ring-1 focus:ring-teal-500 transition-colors"
            />
          </div>
        </div>

        {/* Sticky Footer */}
        <div className="bg-slate-50 px-6 py-4 border-t border-slate-200 flex flex-col sm:flex-row sm:items-center justify-between gap-3 shrink-0">
          <div className="flex items-center gap-1.5 text-xs text-slate-500">
            <Shield className="w-4 h-4 text-teal-600 shrink-0" />
            <span>
              Після затвердження статус зміниться на{' '}
              <strong className="text-slate-700 font-semibold">«Затверджено»</strong>
            </span>
          </div>

          <div className="flex items-center gap-2 justify-end shrink-0">
            <button
              type="button"
              onClick={onClose}
              disabled={processing}
              className="px-4 py-2 text-slate-600 hover:text-slate-800 font-medium hover:bg-slate-200/60 rounded-lg text-xs transition-colors whitespace-nowrap shrink-0 disabled:opacity-50"
            >
              Скасувати
            </button>
            <button
              type="button"
              onClick={handleSubmit}
              disabled={!isConsentChecked || processing}
              className="px-4 py-2.5 bg-[#105752] hover:bg-teal-700 disabled:bg-slate-300 disabled:text-slate-500 disabled:cursor-not-allowed text-white font-semibold rounded-lg shadow-xs text-xs transition-colors inline-flex items-center justify-center gap-1.5 whitespace-nowrap shrink-0"
            >
              <span className="no-wrap">{processing ? 'Збереження...' : 'Затвердити план'}</span>
              <ArrowRight className="w-3.5 h-3.5 shrink-0" />
            </button>
          </div>
        </div>
      </div>
    </div>
  );
}
