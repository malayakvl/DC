import React, { useEffect, useMemo, useState } from 'react';
import Lang from 'lang.js';
import lngPlan from '../../../Lang/Plan/translation';
import { useSelector } from 'react-redux';
import { appLangSelector } from '../../../Redux/Layout/selectors';
import { Link, router } from '@inertiajs/react';
import StageModal, { type StageDraft } from '@/Pages/Patient/TreatmentPlan/StageModal';
import ConfirmModal from '@/Pages/Patient/TreatmentPlan/ConfirmModal';
import { Pencil, Printer } from 'lucide-react';

export interface PlanItem {
  id: number;
  stage_id: number;
  sort_order: number;
  target_type: string;
  tooth_code: string | null;
  diagnosis_code: string | null;
  diagnosis_label: string | null;
  service_id: number | null;
  service_name: string;
  quantity: number;
  unit_label: string;
  unit_price: number;
  discount_percent: number;
  total_price: number;
  is_completed: boolean;
}

export interface PlanStage {
  id: number;
  plan_id: number;
  sort_order: number;
  title: string;
  description: string | null;
  status: string;
  planned_date: string | null;
  teeth: string[];
  total_amount: number;
  items: PlanItem[];
}

export interface TreatmentPlan {
  id: number;
  patient_id: number;
  curator_id: number | null;
  lead_doctor_id: number | null;
  curator_name?: string | null;
  lead_doctor_name?: string | null;
  lead_doctor_last_name?: string | null;
  lead_doctor_first_name?: string | null;
  title: string;
  plan_variant: 'optimal' | 'alternative' | string;
  status: string;
  estimated_duration: string | null;
  notes: string | null;
  source_formula_treatment_id: number | null;
  attached_treatment_data_ids: number[];
  attached_document_ids: number[];
  attached_treatment_records?: any[];
  attached_documents?: any[];
  total_amount: number;
  created_at: string;
  stages: PlanStage[];
}

interface PlansProps {
  patientData: any;
  treatmentPlans?: TreatmentPlan[];
  documentsData?: any[];
  treatmentData?: any[];
  currency?: string;
  onEditPlan?: (plan: TreatmentPlan) => void;
  onAddStage?: (plan: TreatmentPlan) => void;
  onAddItem?: (plan: TreatmentPlan, stage: PlanStage) => void;
  onApprovePlan?: (plan: TreatmentPlan) => void;
  onOpenDiagnosticRecord?: (recordType: 'formula' | 'treatment_data', id: number) => void;
  priceCategories?: any[];
  services?: any[];
}

export default function Plans({
  patientData,
  treatmentPlans = [],
  documentsData = [],
  treatmentData = [],
  currency = '₴',
  onAddStage,
  onAddItem,
  onOpenDiagnosticRecord,
  priceCategories = [],
  services = [],
}: PlansProps) {
  const appLang = useSelector(appLangSelector);
  const msg = new Lang({ messages: lngPlan, locale: appLang });
  const [isStageModalOpen, setIsStageModalOpen] = useState(false);
  const [savingStage, setSavingStage] = useState(false);
  const [isConfirmModalOpen, setIsConfirmModalOpen] = useState(false);
  const [selectedPlanModal, setSelectedPlanModal] = useState<any>(null);

  const STATUS_LABELS: Record<string, { label: string; badgeClass: string }> = {
    draft: {
      label: msg.get('plan.draft_cation'),
      badgeClass: 'bg-slate-100 text-slate-700 border-slate-200',
    },
    approved: {
      label: msg.get('plan.confirm_caption'),
      badgeClass: 'bg-emerald-50 text-emerald-700 border-emerald-200',
    },
    in_progress: {
      label: msg.get('plan.inwork_caption'),
      badgeClass: 'bg-amber-50 text-amber-700 border-amber-200',
    },
    completed: {
      label: msg.get('plan.finish_caption'),
      badgeClass: 'bg-teal-50 text-teal-700 border-teal-200',
    },
  };

  const VARIANT_LABELS: Record<string, string> = {
    optimal: msg.get('plan.variant_optimal'),
    alternative: msg.get('plan.variant_alternate'),
  };

  const TYPE_LABELS: Record<string, string> = {
    formula: msg.get('plan.type_formula') || 'Зубна формула',
    perio: msg.get('plan.type_perio') || 'Періо карта',
    psr: msg.get('plan.type_psr') || 'ПСР',
  };

  const DOC_CATEGORY_LABELS: Record<string, string> = {
    xray: msg.get('plan.doc_label_xray'),
    photo: msg.get('plan.doc_label_photo'),
    ct: msg.get('plan.doc_label_ct'),
  };

  const plans: TreatmentPlan[] = useMemo(
    () => (Array.isArray(treatmentPlans) ? treatmentPlans : []),
    [treatmentPlans]
  );

  const [selectedPlanId, setSelectedPlanId] = useState<number | null>(
    plans.length > 0 ? plans[0].id : null
  );

  useEffect(() => {
    if (plans.length === 0) {
      setSelectedPlanId(null);
    } else if (!plans.some((p) => p.id === selectedPlanId)) {
      setSelectedPlanId(plans[0].id);
    }
  }, [plans, selectedPlanId]);

  const activePlan = useMemo(
    () => plans.find((p) => p.id === selectedPlanId) || plans[0] || null,
    [plans, selectedPlanId]
  );

  const handleOpenAddStage = (plan: TreatmentPlan | null) => {
    if (onAddStage && plan) {
      onAddStage(plan);
      return;
    }
    setIsStageModalOpen(true);
  };

  const handleSaveNewStage = (stageDraft: StageDraft) => {
    if (!activePlan) return;
    setSavingStage(true);

    router.post(
      `/patient/${patientData.id}/plans/${activePlan.id}/stages`,
      {
        title: stageDraft.title,
        teeth: stageDraft.teeth,
        items: (stageDraft.items || []).map((item: any) => ({
          service_id: item.serviceId ?? item.service_id ?? null,
          name: item.name,
          category_id: item.categoryId ?? item.category_id ?? null,
          quantity: Number(item.quantity ?? 1),
          unit_price: Number(item.unitPrice ?? item.unit_price ?? 0),
        })),
      },
      {
        preserveScroll: true,
        onSuccess: () => setIsStageModalOpen(false),
        onFinish: () => setSavingStage(false),
      }
    );
  };

  const siblingVariants = useMemo(() => {
    if (!activePlan) return [];
    const normalizedTitle = (activePlan.title || '').trim().toLowerCase();
    const matches = plans.filter((p) => (p.title || '').trim().toLowerCase() === normalizedTitle);
    return matches.length > 1 ? matches : [];
  }, [plans, activePlan]);

  const formatMoney = (value: number) => {
    const num = Number(value || 0);
    return `${num.toLocaleString('uk-UA', {
      minimumFractionDigits: num % 1 === 0 ? 0 : 2,
      maximumFractionDigits: 2,
    })} ${currency}`;
  };

  const formatDateTime = (dateStr?: string | null) => {
    if (!dateStr) return '—';
    const normalized = dateStr.replace(' ', 'T');
    const date = new Date(normalized);
    if (Number.isNaN(date.getTime())) return dateStr;
    return date.toLocaleString('uk-UA', {
      day: '2-digit',
      month: 'long',
      year: 'numeric',
      hour: '2-digit',
      minute: '2-digit',
    });
  };

  const getCuratorLabel = (plan: TreatmentPlan) => {
    if (plan.curator_name) return plan.curator_name;
    if (plan.lead_doctor_name) return plan.lead_doctor_name;
    const fullName = [plan.lead_doctor_last_name, plan.lead_doctor_first_name]
      .filter(Boolean)
      .join(' ')
      .trim();
    if (fullName) return fullName;
    if (plan.curator_id) return `Куратор #${plan.curator_id}`;
    if (plan.lead_doctor_id) return `Лікар #${plan.lead_doctor_id}`;
    return 'Не призначено';
  };

  const totalItemsCount = activePlan
    ? activePlan.stages.reduce((acc, st) => acc + (st.items?.length || 0), 0)
    : 0;

  const completedAmount = activePlan
    ? activePlan.stages.reduce(
        (acc, st) =>
          acc +
          (st.items || [])
            .filter((i) => i.is_completed)
            .reduce((s, i) => s + Number(i.total_price || 0), 0),
        0
      )
    : 0;

  const remainingAmount = activePlan
    ? Math.max(0, Number(activePlan.total_amount || 0) - completedAmount)
    : 0;

  const attachedMedRecords = useMemo(() => {
    if (!activePlan) return [];

    const sourceFormulaId = activePlan.source_formula_treatment_id
      ? Number(activePlan.source_formula_treatment_id)
      : null;

    const planRecords: any[] = Array.isArray(activePlan.attached_treatment_records)
      ? activePlan.attached_treatment_records
      : [];

    const sourceList =
      planRecords.length > 0
        ? planRecords
        : (activePlan.attached_treatment_data_ids || []).map((id) => {
            const found = Array.isArray(treatmentData)
              ? treatmentData.find((rec: any) => Number(rec.id) === Number(id))
              : null;
            return found ?? { id: Number(id) };
          });

    return sourceList
      .map((rec: any) => {
        const numId = Number(rec.id);
        const rawType = String(rec.type ?? '').trim();
        const typeKey = rawType.toLowerCase();

        const label =
          (rec.stage_name && String(rec.stage_name).trim()) ||
          rec.diagnosis ||
          TYPE_LABELS[typeKey] ||
          rawType ||
          `Медзапис #${numId}`;

        return {
          id: numId,
          type: rec.type || null,
          label,
          date: rec.treatment_date || null,
        };
      })
      .filter((rec) => rec.id !== sourceFormulaId);
  }, [activePlan, treatmentData, msg]);

  const attachedDocuments = useMemo(() => {
    if (!activePlan) return [];

    const planDocs: any[] = Array.isArray(activePlan.attached_documents)
      ? activePlan.attached_documents
      : [];

    const sourceList =
      planDocs.length > 0
        ? planDocs
        : (activePlan.attached_document_ids || []).map((id) => {
            const found = Array.isArray(documentsData)
              ? documentsData.find((doc: any) => Number(doc.id) === Number(id))
              : null;
            return found ?? { id: Number(id) };
          });

    return sourceList.map((doc: any) => {
      const numId = Number(doc.id);
      const rawUrl = doc.url || doc.file_url || doc.file_path || null;
      const url =
        rawUrl && !/^https?:\/\//i.test(rawUrl) && !rawUrl.startsWith('/')
          ? `/storage/${rawUrl}`
          : rawUrl;

      const category = doc.category || null;
      const categoryLabel =
        DOC_CATEGORY_LABELS[String(category || '').toLowerCase()] || category || 'Файл';

      const isImage =
        typeof doc.is_image === 'boolean'
          ? doc.is_image
          : Boolean(
              (typeof doc.mime_type === 'string' && doc.mime_type.startsWith('image/')) ||
              (typeof url === 'string' && /\.(jpe?g|png|webp|gif)(\?|$)/i.test(url))
            );

      return {
        id: numId,
        category,
        categoryLabel,
        title:
          (doc.note && String(doc.note).trim()) ||
          doc.title ||
          doc.name ||
          doc.original_name ||
          `Документ #${numId}`,
        originalName: doc.original_name || null,
        tooth: doc.tooth || null,
        date: doc.created_at || doc.doc_date || null,
        url,
        isImage,
      };
    });
  }, [activePlan, documentsData]);

  return (
    <>
      {/* Top Header */}
      <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 pt-1">
        <div>
          <h2 className="text-xl font-bold text-slate-900 tracking-tight">
            {msg.get('plan.text_header_plans')}
          </h2>
          <span className="text-xs text-slate-500 block mt-0.5">
            {msg.get('plan.complex_plan_text')}
          </span>
        </div>
        <Link
          href={`/patient/plan-create/${patientData.id}`}
          className="inline-flex items-center justify-center gap-2 px-4 py-2 bg-[#0f4f4a] hover:bg-teal-700 text-white text-sm font-semibold rounded-lg shadow-sm hover:shadow transition-all focus:outline-none focus:ring-2 focus:ring-teal-500 focus:ring-offset-2"
          id="openModalBtnTop"
        >
          <svg
            className="w-4 h-4 stroke-[2.2]"
            fill="none"
            stroke="currentColor"
            viewBox="0 0 24 24"
          >
            <path d="M12 4v16m8-8H4" strokeLinecap="round" strokeLinejoin="round" />
          </svg>
          <span>{msg.get('plan.create_treatment_plan')}</span>
        </Link>
      </div>

      {/* Empty State */}
      {!activePlan ? (
        <div className="bg-white rounded-2xl border border-slate-200/90 shadow-sm p-8 sm:p-14 text-center mt-4">
          <div className="mx-auto w-20 h-20 rounded-2xl bg-teal-50 border border-teal-100 flex items-center justify-center text-teal-600 shadow-sm ring-8 ring-teal-50/60 mb-6">
            <svg
              className="w-10 h-10 stroke-[1.6]"
              fill="none"
              stroke="currentColor"
              viewBox="0 0 24 24"
            >
              <path
                d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-3 7h3m-3 4h3m-6-4h.01M9 16h.01"
                strokeLinecap="round"
                strokeLinejoin="round"
              />
            </svg>
          </div>
          <h3 className="text-xl font-bold text-slate-900 tracking-tight mb-2">
            {msg.get('plan.empty_plans')}
          </h3>
          <p className="max-w-xl mx-auto text-sm text-slate-500 leading-relaxed mb-8">
            {msg.get('plan.empty_plan_descritpion')}
          </p>
          <div className="mb-14">
            <Link
              href={`/patient/plan-create/${patientData.id}`}
              className="inline-flex items-center justify-center gap-2 px-4 py-2 bg-[#105752] hover:bg-teal-700 text-white text-sm font-semibold rounded-lg shadow-sm hover:shadow transition-all focus:outline-none focus:ring-2 focus:ring-teal-500 focus:ring-offset-2"
              id="openModalBtnCenter"
            >
              <svg
                className="w-5 h-5 stroke-[2.2]"
                fill="none"
                stroke="currentColor"
                viewBox="0 0 24 24"
              >
                <path d="M12 4v16m8-8H4" strokeLinecap="round" strokeLinejoin="round" />
              </svg>
              <span>{msg.get('plan.create_first_plan')}</span>
            </Link>
          </div>
          <div className="max-w-5xl mx-auto grid grid-cols-1 md:grid-cols-3 gap-5 text-left border-t border-slate-100 pt-6">
            <div className="p-5 rounded-xl bg-slate-50 border border-slate-200/80 hover:border-slate-300 transition-colors">
              <h4 className="text-sm font-semibold text-slate-800 mb-1 flex items-center gap-1.5">
                {msg.get('plan.sync_cart')}
                <span className="text-[10px] bg-teal-100 text-teal-800 font-mono px-1.5 py-0.5 rounded font-semibold">
                  Auto
                </span>
              </h4>
              <p className="text-xs text-slate-500 leading-normal">
                {msg.get('plan.auto_import')} (
                <span className="font-mono text-teal-700 font-medium">#16, #48</span>).
              </p>
            </div>
            <div className="p-5 rounded-xl bg-slate-50 border border-slate-200/80 hover:border-slate-300 transition-colors">
              <h4 className="text-sm font-semibold text-slate-800 mb-1">
                {msg.get('plan.optimal_aternate')}
              </h4>
              <p className="text-xs text-slate-500 leading-normal">
                {msg.get('plan.optimal_aleternate_description')}
              </p>
            </div>
            <div className="p-5 rounded-xl bg-slate-50 border border-slate-200/80 hover:border-slate-300 transition-colors">
              <h4 className="text-sm font-semibold text-slate-800 mb-1">
                {msg.get('plan.dia_pidpys')}
              </h4>
              <p className="text-xs text-slate-500 leading-normal">
                {msg.get('plan.dia_pidpys_description')}
              </p>
            </div>
          </div>
        </div>
      ) : (
        <div className="mt-4 flex flex-col gap-5">
          {/* Multiple Plans Switcher */}
          {plans.length > 1 && (
            <div className="bg-white border border-slate-200 rounded-xl p-3.5 shadow-sm flex flex-col lg:flex-row lg:items-center justify-between gap-3">
              <div className="flex items-center gap-2 text-xs text-slate-500 shrink-0">
                <span className="font-semibold uppercase tracking-wider text-slate-400">
                  {msg.get('plan.total_plans')}:
                </span>
                <span className="font-mono bg-slate-100 text-slate-700 px-2 py-0.5 rounded-full font-semibold">
                  {plans.length}
                </span>
              </div>

              <div className="flex flex-wrap items-center gap-2">
                {plans.map((plan) => {
                  const isSelected = plan.id === activePlan.id;
                  const statusMeta = STATUS_LABELS[plan.status] || STATUS_LABELS.draft;

                  return (
                    <button
                      key={plan.id}
                      type="button"
                      onClick={() => setSelectedPlanId(plan.id)}
                      className={`px-3.5 py-2 rounded-lg border text-xs transition-all flex items-center gap-2 ${
                        isSelected
                          ? 'bg-[#105752] text-white border-teal-600 shadow-sm font-semibold'
                          : 'bg-slate-50/70 text-slate-700 border-slate-200 hover:border-teal-300 hover:bg-white font-medium'
                      }`}
                    >
                      <span className="font-mono opacity-80">#{plan.id}</span>
                      <span>{plan.title}</span>
                      <span
                        className={`px-1.5 py-0.5 rounded text-[11px] font-mono ${
                          isSelected
                            ? 'bg-teal-700 text-teal-50'
                            : 'bg-white text-slate-600 border border-slate-200'
                        }`}
                      >
                        {formatMoney(plan.total_amount)}
                      </span>
                      <span
                        className={`px-2 py-0.5 rounded-full text-[11px] ${
                          isSelected ? 'bg-white/15 text-white' : statusMeta.badgeClass
                        }`}
                      >
                        {statusMeta.label}
                      </span>
                    </button>
                  );
                })}
              </div>
            </div>
          )}

          {/* Top Action & Title Strip */}
          <div className="bg-white border border-slate-200 rounded-xl p-5 shadow-sm flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4">
            <div className="flex flex-col gap-1.5">
              <div className="flex items-center gap-2 text-xs text-slate-500">
                <span className="font-mono">
                  {msg.get('plan.patient_caption')} #{activePlan.patient_id}
                </span>
                <span className="text-slate-300">/</span>
                <span className="font-mono font-medium text-slate-700">План #{activePlan.id}</span>
              </div>

              <div className="flex flex-wrap items-center gap-2.5">
                <h3 className="text-2xl font-bold text-slate-900 tracking-tight">
                  {activePlan.title} #{activePlan.id}
                </h3>

                {siblingVariants.length > 1 ? (
                  <div className="inline-flex items-center rounded-lg bg-slate-100 p-0.5 border border-slate-200">
                    {siblingVariants.map((variantPlan) => {
                      const isCurrent = variantPlan.id === activePlan.id;
                      return (
                        <button
                          key={variantPlan.id}
                          type="button"
                          onClick={() => setSelectedPlanId(variantPlan.id)}
                          className={`px-2.5 py-1 rounded-md text-xs font-semibold transition-all ${
                            isCurrent
                              ? 'bg-white text-teal-700 shadow-xs border border-slate-200/70'
                              : 'text-slate-600 hover:text-slate-900'
                          }`}
                        >
                          {variantPlan.plan_variant === 'alternative' ? 'План Б' : 'План А'} ·{' '}
                          {formatMoney(variantPlan.total_amount)}
                        </button>
                      );
                    })}
                  </div>
                ) : (
                  <span className="bg-teal-50 text-teal-700 border border-teal-200 font-semibold px-2.5 py-0.5 rounded-full text-xs inline-flex items-center gap-1.5">
                    <span className="w-1.5 h-1.5 rounded-full bg-[#105752]" />
                    {VARIANT_LABELS[activePlan.plan_variant] || activePlan.plan_variant}
                  </span>
                )}

                <span
                  className={`border text-xs px-2.5 py-0.5 rounded-full font-medium ${
                    (STATUS_LABELS[activePlan.status] || STATUS_LABELS.draft).badgeClass
                  }`}
                >
                  {(STATUS_LABELS[activePlan.status] || STATUS_LABELS.draft).label}
                </span>
              </div>
            </div>

            <div className="flex flex-wrap items-center gap-2">
              <Link
                type="button"
                href={`/patient/plan-edit/${activePlan.id}`}
                className="inline-flex items-center gap-1.5 border border-slate-200 bg-white text-slate-700 hover:bg-slate-50 text-xs font-semibold px-3 py-2 rounded-lg transition-colors shadow-sm"
              >
                <Pencil className="w-4 h-4" />
                <span>{msg.get('plan.edit_plan')}</span>
              </Link>
              <button
                type="button"
                onClick={() => window.print()}
                className="inline-flex items-center gap-1.5 border border-slate-200 bg-white text-slate-700 hover:bg-slate-50 text-xs font-semibold px-3 py-2 rounded-lg transition-colors shadow-sm"
                title={msg.get('plan.print_a4')}
              >
                <Printer className="w-4 h-4" />
                <span>{msg.get('plan.print')}</span>
              </button>
              <button
                type="button"
                onClick={() => {
                  setSelectedPlanModal(activePlan);
                  setIsConfirmModalOpen(true);
                }}
                className="inline-flex items-center gap-1.5 bg-[#105752] hover:bg-teal-700 text-white font-semibold px-4 py-2 rounded-lg shadow-sm text-xs transition-colors"
              >
                <span>{msg.get('plan.approve_plan')}</span>
              </button>
            </div>
          </div>

          {/* 4 KPI Indicators Bento Grid */}
          <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
            <div className="bg-white border border-slate-200 rounded-xl p-5 shadow-sm flex flex-col justify-between">
              <span className="text-xs uppercase font-semibold tracking-wider text-slate-400">
                {msg.get('plan.plan_total_amount')}
              </span>
              <div className="mt-3">
                <div className="text-2xl font-bold font-mono text-slate-900 tracking-tight">
                  {formatMoney(activePlan.total_amount)}
                </div>
                <span className="text-xs text-slate-500">{msg.get('plan.plan_fully_amount')}</span>
              </div>
            </div>

            <div className="bg-white border border-slate-200 rounded-xl p-5 shadow-sm flex flex-col justify-between">
              <span className="text-xs uppercase font-semibold tracking-wider text-slate-400">
                {msg.get('plan.approximate_tems')}
              </span>
              <div className="mt-3">
                <div className="text-base font-semibold text-slate-900">
                  {activePlan.estimated_duration || 'Не вказано'}
                </div>
                <span className="text-xs text-slate-500">
                  {msg.get('plan.reabilitation_stage')}
                </span>
              </div>
            </div>

            <div className="bg-white border border-slate-200 rounded-xl p-5 shadow-sm flex flex-col justify-between">
              <span className="text-xs uppercase font-semibold tracking-wider text-slate-400">
                {msg.get('plan.clinic_curator')}
              </span>
              <div className="mt-3">
                <div className="text-base font-semibold text-slate-900">
                  {getCuratorLabel(activePlan)}
                </div>
                <span className="text-xs text-slate-500">
                  {msg.get('plan.attached_specialist')}
                </span>
              </div>
            </div>

            <div className="bg-white border border-slate-200 rounded-xl p-5 shadow-sm flex flex-col justify-between">
              <span className="text-xs uppercase font-semibold tracking-wider text-slate-400">
                {msg.get('plan.terms_treatment')}
              </span>
              <div className="mt-3">
                <div className="text-base font-semibold text-slate-900">
                  {activePlan.stages.length} етап(и)
                </div>
                <span className="text-xs text-slate-500">
                  {totalItemsCount} {msg.get('plan.items_count_caption')}
                </span>
              </div>
            </div>
          </div>

          {/* Diagnostic Connections Strip */}
          <div className="bg-white border border-slate-200 rounded-xl px-5 py-3.5 shadow-sm flex flex-col md:flex-row md:items-center justify-between gap-3 text-xs">
            <div className="flex flex-wrap items-center gap-2">
              <span className="text-slate-400 uppercase font-semibold tracking-wider mr-1">
                {msg.get('plan.diagnostic_basis')}:
              </span>

              {activePlan.source_formula_treatment_id && (
                <button
                  type="button"
                  onClick={() =>
                    onOpenDiagnosticRecord?.(
                      'formula',
                      Number(activePlan.source_formula_treatment_id)
                    )
                  }
                  className="inline-flex items-center gap-1.5 px-3 py-1.5 bg-teal-50/70 hover:bg-teal-50 border border-teal-200 hover:border-teal-400 rounded-lg font-mono text-teal-800 font-semibold transition-colors"
                >
                  <span>
                    {msg.get('plan.teeth_formula')} #{activePlan.source_formula_treatment_id}
                  </span>
                </button>
              )}

              {attachedMedRecords.map((rec) => (
                <button
                  key={rec.id}
                  type="button"
                  onClick={() => onOpenDiagnosticRecord?.('treatment_data', rec.id)}
                  className="inline-flex items-center gap-1.5 px-3 py-1.5 bg-slate-50 hover:bg-teal-50 border border-slate-200 hover:border-teal-400 rounded-lg text-slate-800 font-medium transition-colors"
                >
                  <span className="font-semibold">{rec.label}</span>
                  <span className="font-mono text-slate-500">#{rec.id}</span>
                </button>
              ))}

              {!activePlan.source_formula_treatment_id && attachedMedRecords.length === 0 && (
                <span className="text-slate-400">{msg.get('plan.no_attach_records')}</span>
              )}
            </div>

            <div className="text-slate-500 font-mono">
              {msg.get('plan.created_by')}: {formatDateTime(activePlan.created_at)}
            </div>
          </div>

          {/* Main Two-Column Layout */}
          <div className="grid grid-cols-1 xl:grid-cols-12 gap-6 items-start">
            {/* Left Column: Stages, Manipulations & Attached Files (8 cols) */}
            <div className="xl:col-span-8 flex flex-col gap-4">
              {/* Stages Section Header */}
              <div className="flex items-center justify-between bg-white border border-slate-200 rounded-xl px-5 py-3.5 shadow-sm">
                <div className="flex items-center gap-2.5">
                  <h4 className="font-bold text-slate-900 text-base">
                    {msg.get('plan.clinic_stage_treatment')}
                  </h4>
                  <span className="bg-slate-100 text-slate-600 border border-slate-200 text-xs font-mono px-2 py-0.5 rounded-full font-medium">
                    {activePlan.stages.length} {msg.get('plan.stages_caption')}
                  </span>
                </div>
                <button
                  type="button"
                  onClick={() => handleOpenAddStage(activePlan)}
                  className="inline-flex items-center gap-1.5 bg-[#105752] hover:bg-teal-700 text-white rounded-lg px-3.5 py-2 text-xs font-semibold transition-colors shadow-sm"
                >
                  <span>+ {msg.get('plan.add_stage_caption')}</span>
                </button>
              </div>

              {activePlan.stages.map((stage, stageIndex) => {
                const stageStatus = STATUS_LABELS[stage.status] || STATUS_LABELS.draft;

                return (
                  <div
                    key={stage.id}
                    className="bg-white border border-slate-200 rounded-xl overflow-hidden shadow-sm"
                  >
                    {/* Stage Header */}
                    <div className="px-5 py-4 bg-white border-b border-slate-200 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                      <div className="flex items-center gap-3">
                        <span className="bg-[#105752] text-white font-bold rounded-lg px-2.5 py-1 text-sm shadow-sm">
                          {stageIndex + 1}
                        </span>
                        <div>
                          <div className="flex items-center gap-2 flex-wrap">
                            <h4 className="font-bold text-slate-900 text-base">{stage.title}</h4>
                            <span className="font-mono text-xs text-slate-400">
                              ID: #{stage.id}
                            </span>
                          </div>
                          <div className="flex items-center gap-2 mt-1 flex-wrap">
                            {stage.teeth?.map((tooth) => (
                              <span
                                key={tooth}
                                className="bg-teal-50 text-teal-700 border border-teal-200 rounded px-2 py-0.5 text-xs font-semibold font-mono"
                              >
                                {msg.get('plan.tooth')} #{tooth}
                              </span>
                            ))}
                            <span
                              className={`border rounded-full px-2 py-0.5 text-xs ${stageStatus.badgeClass}`}
                            >
                              {stageStatus.label}
                            </span>
                          </div>
                        </div>
                      </div>

                      <div className="text-left sm:text-right">
                        <span className="block text-[11px] font-semibold text-slate-400 uppercase tracking-wider">
                          {msg.get('plan.stage_summary')}
                        </span>
                        <span className="font-bold text-lg text-slate-900 font-mono">
                          {formatMoney(stage.total_amount)}
                        </span>
                      </div>
                    </div>

                    {/* Manipulations Table */}
                    <div className="overflow-x-auto">
                      <table className="w-full text-left text-sm">
                        <thead className="bg-slate-50/80 text-slate-500 text-xs uppercase tracking-wider font-semibold border-b border-slate-200">
                          <tr>
                            <th className="py-3 px-4 w-12 text-center">№</th>
                            <th className="py-3 px-3 w-24">{msg.get('plan.tbl_tooth_caption')}</th>
                            <th className="py-3 px-4">{msg.get('plan.tbl_services_caption')}</th>
                            <th className="py-3 px-3 text-center w-24">
                              {msg.get('plan.tbl_qty_caption')}
                            </th>
                            <th className="py-3 px-3 text-right w-28">
                              {msg.get('plan.tbl_price_per_unit_caption')}
                            </th>
                            <th className="py-3 px-3 text-center w-20">
                              {msg.get('plan.tbl_discount_caption')}
                            </th>
                            <th className="py-3 px-4 text-right w-28">
                              {msg.get('plan.tbl_total_caption')}
                            </th>
                            <th className="py-3 px-3 text-center w-32">
                              {msg.get('plan.tbl_status_caption')}
                            </th>
                          </tr>
                        </thead>
                        <tbody className="divide-y divide-slate-100">
                          {stage.items.map((item, idx) => (
                            <tr key={item.id} className="hover:bg-slate-50/70 transition-colors">
                              <td className="py-3.5 px-4 text-center font-mono text-slate-400 text-xs">
                                {idx + 1}
                              </td>
                              <td className="py-3.5 px-3">
                                {item.tooth_code ? (
                                  <span className="bg-teal-100 text-teal-800 font-bold rounded px-1.5 py-0.5 text-xs font-mono inline-block">
                                    #{item.tooth_code}
                                  </span>
                                ) : (
                                  <span className="bg-slate-100 text-slate-600 rounded px-1.5 py-0.5 text-xs">
                                    {msg.get('plan.summary_caption')}
                                  </span>
                                )}
                              </td>
                              <td className="py-3.5 px-4">
                                <div className="font-semibold text-slate-900">
                                  {item.service_name}
                                </div>
                                {item.service_id && (
                                  <div className="text-xs text-slate-500 font-mono mt-0.5">
                                    {msg.get('plan.service_code')}: S-{item.service_id}
                                  </div>
                                )}
                              </td>
                              <td className="py-3.5 px-3 text-center font-mono text-slate-700 text-xs">
                                {item.quantity} {item.unit_label || 'посл.'}
                              </td>
                              <td className="py-3.5 px-3 text-right font-mono text-slate-700 text-xs">
                                {formatMoney(item.unit_price)}
                              </td>
                              <td className="py-3.5 px-3 text-center font-mono text-slate-400 text-xs">
                                {item.discount_percent || 0}%
                              </td>
                              <td className="py-3.5 px-4 text-right font-mono font-bold text-slate-900">
                                {formatMoney(item.total_price)}
                              </td>
                              <td className="py-3.5 px-3 text-center">
                                {item.is_completed ? (
                                  <span className="inline-flex items-center gap-1 bg-emerald-50 text-emerald-700 text-xs px-2 py-0.5 rounded-full font-medium">
                                    <span className="w-1.5 h-1.5 rounded-full bg-emerald-500" />
                                    {msg.get('plan.done_caption')}
                                  </span>
                                ) : (
                                  <span className="inline-flex items-center gap-1 bg-slate-100 text-slate-600 text-xs px-2 py-0.5 rounded-full font-medium">
                                    <span className="w-1.5 h-1.5 rounded-full bg-slate-400" />
                                    {msg.get('plan.notdone_caption')}
                                  </span>
                                )}
                              </td>
                            </tr>
                          ))}
                        </tbody>
                      </table>
                    </div>

                    {/* Stage Footer */}
                    <div className="p-4 bg-white border-t border-slate-200 flex items-center justify-between gap-2">
                      <button
                        type="button"
                        onClick={() => onAddItem?.(activePlan, stage)}
                        className="inline-flex items-center gap-1.5 text-teal-700 hover:text-teal-800 hover:bg-teal-50 px-3 py-1.5 rounded-lg text-xs font-semibold transition-colors"
                      >
                        <span>+ {msg.get('plan.add_manipulation_to_stage')}</span>
                      </button>
                      <div className="text-xs text-slate-500 font-mono">
                        {msg.get('plan.total_on_stage')} {stageIndex + 1}:{' '}
                        <strong className="text-slate-900 text-sm font-bold">
                          {formatMoney(stage.total_amount)}
                        </strong>
                      </div>
                    </div>
                  </div>
                );
              })}

              {/* Add Next Stage Dashed Button */}
              <button
                type="button"
                onClick={() => handleOpenAddStage(activePlan)}
                className="w-full py-3.5 px-4 rounded-xl border border-dashed border-slate-300 text-slate-600 hover:text-teal-700 hover:border-teal-500 bg-white font-medium text-sm flex items-center justify-center gap-2 transition-all shadow-sm"
              >
                <span>
                  + {msg.get('plan.add_next_stage')} ({msg.get('plan.stage')}{' '}
                  {activePlan.stages.length + 1})
                </span>
              </button>

              {/* Attached Files Block */}
              {attachedDocuments.length > 0 && (
                <div className="bg-white border border-slate-200 rounded-xl p-5 shadow-sm flex flex-col gap-4">
                  <div className="flex items-center justify-between border-b border-slate-100 pb-3">
                    <h4 className="font-bold text-slate-900 text-sm">
                      {msg.get('plan.attached_datas')}
                    </h4>
                    <span className="text-xs font-semibold text-slate-400 uppercase tracking-wider">
                      {attachedDocuments.length} {msg.get('plan.files_caption')}
                    </span>
                  </div>
                  <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    {attachedDocuments.map((doc) => (
                      <div
                        key={doc.id}
                        className="p-3 rounded-xl border border-slate-200 bg-slate-50/50 flex items-center justify-between gap-3"
                      >
                        <div className="flex items-center gap-3 min-w-0">
                          {doc.isImage && doc.url ? (
                            <a
                              href={doc.url}
                              target="_blank"
                              rel="noreferrer"
                              className="w-16 h-16 rounded-lg overflow-hidden border border-slate-200 bg-white shrink-0 block"
                            >
                              <img
                                src={doc.url}
                                alt={doc.title}
                                className="w-full h-full object-cover"
                              />
                            </a>
                          ) : (
                            <div className="w-16 h-16 rounded-lg border border-slate-200 bg-white shrink-0 flex items-center justify-center text-[11px] font-mono font-bold text-slate-500">
                              {doc.categoryLabel}
                            </div>
                          )}
                          <div className="min-w-0">
                            <span className="inline-block px-2 py-0.5 rounded bg-teal-50 text-teal-800 border border-teal-200 text-[10px] font-semibold mb-1">
                              {doc.categoryLabel}
                            </span>
                            <div className="font-mono font-semibold text-slate-900 text-sm truncate">
                              {doc.title}
                            </div>
                            <div className="text-xs text-slate-500 font-mono truncate">
                              #{doc.id}
                              {doc.tooth ? ` • Зуб #${doc.tooth}` : ''}
                              {doc.date ? ` • ${doc.date}` : ''}
                            </div>
                          </div>
                        </div>
                        {doc.url && (
                          <a
                            href={doc.url}
                            target="_blank"
                            rel="noreferrer"
                            className="shrink-0 px-3 py-1.5 rounded-lg border border-slate-200 bg-white hover:bg-slate-50 text-slate-700 text-xs font-semibold transition-colors"
                          >
                            Відкрити
                          </a>
                        )}
                      </div>
                    ))}
                  </div>
                </div>
              )}
            </div>

            {/* Right Column: Financial Summary & Notes (4 cols) */}
            <div className="xl:col-span-4 flex flex-col gap-4">
              <div className="bg-white border border-slate-200 rounded-xl p-5 shadow-sm flex flex-col gap-4">
                <div className="flex items-center justify-between border-b border-slate-100 pb-3">
                  <h4 className="font-bold text-slate-900 text-sm">Фінансове зведення плану</h4>
                  <span className="text-xs font-semibold text-slate-400 uppercase tracking-wider">
                    {activePlan.stages.length} етап(и)
                  </span>
                </div>

                <div className="flex flex-col gap-2">
                  {activePlan.stages.map((stage, idx) => (
                    <div
                      key={stage.id}
                      className="p-3 rounded-lg border border-slate-200 bg-slate-50/50 flex items-center justify-between gap-2"
                    >
                      <div className="min-w-0">
                        <div className="text-xs font-semibold text-slate-800 max-w-[390px] truncate">
                          Етап {idx + 1}: {stage.title}
                        </div>
                        <div className="text-[11px] text-slate-500">
                          {stage.items.length} маніпуляцій
                        </div>
                      </div>
                      <span className="font-mono font-bold text-xs text-slate-900 shrink-0">
                        {formatMoney(stage.total_amount)}
                      </span>
                    </div>
                  ))}
                </div>

                <div className="pt-3 border-t border-slate-100 flex flex-col gap-1.5 text-xs">
                  <div className="flex justify-between items-center text-slate-600">
                    <span>Загалом план:</span>
                    <span className="font-mono font-medium text-slate-900">
                      {formatMoney(activePlan.total_amount)}
                    </span>
                  </div>
                  <div className="flex justify-between items-center text-slate-600">
                    <span>Виконано / закрито:</span>
                    <span className="font-mono font-medium text-slate-900">
                      {formatMoney(completedAmount)}
                    </span>
                  </div>
                  <div className="flex justify-between items-center pt-2 border-t border-slate-100">
                    <span className="font-bold text-sm text-slate-900">ДО СПЛАТИ:</span>
                    <span className="text-xl font-bold font-mono text-teal-700">
                      {formatMoney(remainingAmount)}
                    </span>
                  </div>
                </div>
              </div>

              {activePlan.notes && (
                <div className="bg-white border border-slate-200 rounded-xl p-5 shadow-sm flex flex-col gap-2">
                  <h4 className="font-bold text-slate-900 text-sm">Клінічні примітки</h4>
                  <div className="p-3 rounded-lg bg-slate-50 border border-slate-200 text-slate-600 text-xs leading-relaxed">
                    {activePlan.notes}
                  </div>
                </div>
              )}
            </div>
          </div>

          <StageModal
            isOpen={isStageModalOpen}
            onClose={() => setIsStageModalOpen(false)}
            onSave={handleSaveNewStage}
            priceCategories={priceCategories}
            services={services}
            defaultStageNumber={(activePlan?.stages.length || 0) + 1}
            processing={savingStage}
            currency={currency}
          />
          {isConfirmModalOpen && (
            <ConfirmModal
              onClose={() => setIsConfirmModalOpen(false)}
              selectedPlan={selectedPlanModal}
              currency={currency}
            />
          )}
        </div>
      )}
    </>
  );
}
