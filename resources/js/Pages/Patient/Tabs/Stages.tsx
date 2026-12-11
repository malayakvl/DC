import React, { useEffect, useMemo, useState } from 'react';
import Lang from 'lang.js';
import lngStage from '../../../Lang/Stage/translation';
import { useSelector } from 'react-redux';
import { appLangSelector } from '../../../Redux/Layout/selectors';
import { Link, router } from '@inertiajs/react';
import StageModal, { type StageDraft } from '@/Pages/Patient/TreatmentPlan/StageModal';
import type { PlanItem, PlanStage, TreatmentPlan } from './Plans';
import {
  Activity,
  ArrowRight,
  Calendar,
  CheckCircle2,
  ChevronDown,
  ChevronUp,
  ClipboardCheck,
  ExternalLink,
  FileText,
  FolderKanban,
  FolderOpen,
  Layers,
  Paperclip,
  Plus,
  Receipt,
  RefreshCw,
  Stethoscope,
  UserCheck,
  Wallet,
} from 'lucide-react';

interface StagesProps {
  patientData: any;
  treatmentPlans?: TreatmentPlan[];
  documentsData?: any[];
  treatmentData?: any[];
  currency?: string;
  priceCategories?: any[];
  services?: any[];
  onAddItem?: (plan: TreatmentPlan, stage: PlanStage) => void;
  onToggleItemCompleted?: (plan: TreatmentPlan, stage: PlanStage, item: PlanItem) => void;
  onChangeStageStatus?: (
    plan: TreatmentPlan,
    stage: PlanStage,
    nextStatus: 'draft' | 'approved' | 'in_progress' | 'completed'
  ) => void;
  onBindVisit?: (plan: TreatmentPlan, stage: PlanStage, item?: PlanItem) => void;
  onCreateAct?: (plan: TreatmentPlan, stage: PlanStage) => void;
  onCompleteStage?: (plan: TreatmentPlan, stage: PlanStage) => void;
  onOpenDiagnosticRecord?: (recordType: 'formula' | 'treatment_data', id: number) => void;
  onNavigateTab?: (tab: string) => void;
}

type StageFilter = 'all' | 'in_progress' | 'planned' | 'completed';

export default function Stages({
  patientData,
  treatmentPlans = [],
  documentsData = [],
  treatmentData = [],
  currency = '₴',
  priceCategories = [],
  services = [],
  onAddItem,
  onToggleItemCompleted,
  onChangeStageStatus,
  onBindVisit,
  onCreateAct,
  onCompleteStage,
  onOpenDiagnosticRecord,
  onNavigateTab,
}: StagesProps) {
  const appLang = useSelector(appLangSelector);
  const msg = new Lang({ messages: lngStage, locale: appLang });

  const plans: TreatmentPlan[] = useMemo(
    () => (Array.isArray(treatmentPlans) ? treatmentPlans : []),
    [treatmentPlans]
  );

  const [selectedPlanId, setSelectedPlanId] = useState<number | null>(() => {
    const active = plans.find((p) => p.status === 'in_progress' || p.status === 'approved');
    return active ? active.id : (plans[0]?.id ?? null);
  });

  const [stageFilter, setStageFilter] = useState<StageFilter>('all');
  const [expandedStageIds, setExpandedStageIds] = useState<Record<number, boolean>>({});
  const [isStageModalOpen, setIsStageModalOpen] = useState(false);
  const [savingStage, setSavingStage] = useState(false);
  const [busyStageId, setBusyStageId] = useState<number | null>(null);
  const [busyItemId, setBusyItemId] = useState<number | string | null>(null);

  // Быстрая форма добавления манипуляции внутри этапа (если не переопределено onAddItem)
  const [quickAddStageId, setQuickAddStageId] = useState<number | null>(null);
  const [quickServiceId, setQuickServiceId] = useState<string>('');
  const [quickTitle, setQuickTitle] = useState<string>('');
  const [quickTooth, setQuickTooth] = useState<string>('');
  const [quickQty, setQuickQty] = useState<string>('1');
  const [quickPrice, setQuickPrice] = useState<string>('0');
  const [savingQuickItem, setSavingQuickItem] = useState(false);

  useEffect(() => {
    if (plans.length === 0) {
      setSelectedPlanId(null);
    } else if (!plans.some((p) => p.id === selectedPlanId)) {
      const preferred = plans.find((p) => p.status === 'in_progress' || p.status === 'approved');
      setSelectedPlanId(preferred ? preferred.id : plans[0].id);
    }
  }, [plans, selectedPlanId]);

  const activePlan = useMemo(
    () => plans.find((p) => p.id === selectedPlanId) || plans[0] || null,
    [plans, selectedPlanId]
  );

  useEffect(() => {
    if (!activePlan?.stages?.length) return;
    setExpandedStageIds((prev) => {
      if (Object.keys(prev).length > 0) return prev;
      const current =
        activePlan.stages.find((s) => s.status === 'in_progress') ||
        activePlan.stages.find((s) => s.status !== 'completed') ||
        activePlan.stages[0];
      return current ? { [current.id]: true } : {};
    });
  }, [activePlan]);

  const toggleStageExpand = (stageId: number) => {
    setExpandedStageIds((prev) => ({
      ...prev,
      [stageId]: !prev[stageId],
    }));
  };

  const formatMoney = (value: number) => {
    const num = Number(value || 0);
    return `${num.toLocaleString('uk-UA', {
      minimumFractionDigits: num % 1 === 0 ? 0 : 2,
      maximumFractionDigits: 2,
    })} ${currency}`;
  };

  const formatDate = (dateStr?: string | null) => {
    if (!dateStr) return null;
    const normalized = dateStr.replace(' ', 'T');
    const date = new Date(normalized);
    if (Number.isNaN(date.getTime())) return dateStr;
    return date.toLocaleDateString('uk-UA', {
      day: '2-digit',
      month: 'short',
      year: 'numeric',
    });
  };

  const STAGE_STATUS_META: Record<
    string,
    { label: string; pillClass: string; dotClass: string; isPulsing?: boolean }
  > = {
    in_progress: {
      label: msg.get('stage.inwork_caption') || 'В процесі лікування',
      pillClass: 'bg-teal-50 border-teal-200 text-teal-700',
      dotClass: 'bg-[#105752]',
      isPulsing: true,
    },
    approved: {
      label: msg.get('stage.approve_caption') || 'Затверджено',
      pillClass: 'bg-emerald-50 border-emerald-200 text-emerald-700',
      dotClass: 'bg-emerald-500',
    },
    completed: {
      label: msg.get('stage.completed_caption') || 'Завершено',
      pillClass: 'bg-slate-100 border-slate-200 text-slate-700',
      dotClass: 'bg-emerald-600',
    },
    draft: {
      label: msg.get('stage.planning_caption') || 'Заплановано',
      pillClass: 'bg-slate-100 border-slate-200 text-slate-600',
      dotClass: 'bg-slate-400',
    },
  };

  const TYPE_LABELS: Record<string, string> = {
    formula: msg.get('stage.type_formula') || 'Зубна формула',
    perio: msg.get('stage.type_perio') || 'Періодонтальна карта',
    psr: msg.get('stage.type_psr') || 'Скринінг пародонту PSR',
  };

  const DOC_CATEGORY_LABELS: Record<string, string> = {
    xray: msg.get('stage.doc_label_xray'),
    photo: msg.get('stage.doc_label_photo'),
    ct: msg.get('stage.doc_label_ct'),
  };

  const getCuratorLabel = (plan: TreatmentPlan) => {
    if (plan.curator_name) return plan.curator_name;
    if (plan.lead_doctor_name) return plan.lead_doctor_name;
    const fullName = [plan.lead_doctor_last_name, plan.lead_doctor_first_name]
      .filter(Boolean)
      .join(' ')
      .trim();
    if (fullName) return fullName;
    if (plan.lead_doctor_id) return `${msg.get('stage.doctor')} #${plan.lead_doctor_id}`;
    if (plan.curator_id) return `${msg.get('stage.curator')} #${plan.curator_id}`;
    return msg.get('stage.not_recommended');
  };

  const getInitials = (name: string) => {
    const parts = name.trim().split(/\s+/);
    if (parts.length >= 2) {
      return `${parts[0][0] || ''}${parts[1][0] || ''}`.toUpperCase();
    }
    return name.slice(0, 2).toUpperCase() || 'ЛК';
  };

  const stageStats = useMemo(() => {
    const stages = activePlan?.stages || [];
    const total = stages.length;
    const inProgress = stages.filter((s) => s.status === 'in_progress').length;
    const completed = stages.filter((s) => s.status === 'completed').length;
    const planned = stages.filter(
      (s) => s.status !== 'in_progress' && s.status !== 'completed'
    ).length;

    const currentStage =
      stages.find((s) => s.status === 'in_progress') ||
      stages.find((s) => s.status !== 'completed') ||
      stages[0] ||
      null;

    const totalItems = stages.reduce((sum, st) => sum + (st.items?.length || 0), 0);
    const completedItems = stages.reduce(
      (sum, st) => sum + (st.items || []).filter((i) => i.is_completed).length,
      0
    );

    const progressPercent =
      total > 0
        ? Math.round(
            ((completed + (totalItems > 0 ? (completedItems / totalItems) * 0.5 : 0)) / total) * 100
          )
        : 0;

    const completedAmount = stages.reduce(
      (sum, st) =>
        sum +
        (st.items || [])
          .filter((i) => i.is_completed)
          .reduce((s, i) => s + Number(i.total_price || 0), 0),
      0
    );

    const currentStagePaid = currentStage
      ? (currentStage.items || [])
          .filter((i) => i.is_completed)
          .reduce((s, i) => s + Number(i.total_price || 0), 0)
      : 0;

    return {
      total,
      inProgress,
      planned,
      completed,
      currentStage,
      totalItems,
      completedItems,
      progressPercent: Math.min(100, progressPercent),
      completedAmount,
      currentStagePaid,
    };
  }, [activePlan]);

  const filteredStages = useMemo(() => {
    const stages = activePlan?.stages || [];
    if (stageFilter === 'all') return stages;
    if (stageFilter === 'in_progress') return stages.filter((s) => s.status === 'in_progress');
    if (stageFilter === 'completed') return stages.filter((s) => s.status === 'completed');
    return stages.filter((s) => s.status !== 'in_progress' && s.status !== 'completed');
  }, [activePlan, stageFilter]);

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
  }, [activePlan, treatmentData]);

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
        categoryLabel,
        title:
          (doc.note && String(doc.note).trim()) ||
          doc.title ||
          doc.name ||
          doc.original_name ||
          `Документ #${numId}`,
        tooth: doc.tooth || null,
        date: doc.created_at || doc.doc_date || null,
        url,
        isImage,
      };
    });
  }, [activePlan, documentsData]);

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

  const handleStageStatusChange = (
    stage: PlanStage,
    nextStatus: 'draft' | 'approved' | 'in_progress' | 'completed'
  ) => {
    if (!activePlan) return;
    if (nextStatus === 'completed' && onCompleteStage) {
      onCompleteStage(activePlan, stage);
      return;
    }
    if (onChangeStageStatus) {
      onChangeStageStatus(activePlan, stage, nextStatus);
      return;
    }
    setBusyStageId(stage.id);
    router.patch(
      `/patient/${patientData.id}/plans/${activePlan.id}/stages/${stage.id}/status`,
      { status: nextStatus },
      {
        preserveScroll: true,
        onFinish: () => setBusyStageId(null),
      }
    );
  };

  const handleToggleItem = (stage: PlanStage, item: PlanItem) => {
    if (!activePlan) return;
    if (onToggleItemCompleted) {
      onToggleItemCompleted(activePlan, stage, item);
      return;
    }
    setBusyItemId(item.id);
    router.patch(
      `/patient/${patientData.id}/plans/${activePlan.id}/stages/${stage.id}/items/${item.id}/toggle`,
      { is_completed: !item.is_completed },
      {
        preserveScroll: true,
        onFinish: () => setBusyItemId(null),
      }
    );
  };

  const openQuickAddForm = (stage: PlanStage) => {
    if (onAddItem) {
      onAddItem(activePlan!, stage);
      return;
    }
    setQuickAddStageId((prev) => (prev === stage.id ? null : stage.id));
    setQuickServiceId('');
    setQuickTitle('');
    setQuickTooth(stage.teeth?.[0] ? String(stage.teeth[0]) : '');
    setQuickQty('1');
    setQuickPrice('0');
  };

  const handleQuickServiceSelect = (serviceIdValue: string) => {
    setQuickServiceId(serviceIdValue);
    const found = (Array.isArray(services) ? services : []).find(
      (s: any) => String(s.id) === String(serviceIdValue)
    );
    if (found) {
      setQuickTitle(found.name || found.title || '');
      const priceVal = found.price ?? found.unit_price ?? 0;
      setQuickPrice(String(priceVal));
    }
  };

  const handleSubmitQuickItem = (e: React.FormEvent, stage: PlanStage) => {
    e.preventDefault();
    if (!activePlan || !quickTitle.trim()) return;
    setSavingQuickItem(true);

    router.post(
      `/patient/${patientData.id}/plans/${activePlan.id}/stages/${stage.id}/items`,
      {
        service_id: quickServiceId ? Number(quickServiceId) : null,
        name: quickTitle.trim(),
        tooth_code: quickTooth.trim() || null,
        quantity: Math.max(1, Number(quickQty) || 1),
        unit_price: Math.max(0, Number(quickPrice) || 0),
      },
      {
        preserveScroll: true,
        onSuccess: () => {
          setQuickAddStageId(null);
          setQuickTitle('');
          setQuickServiceId('');
        },
        onFinish: () => setSavingQuickItem(false),
      }
    );
  };

  if (!activePlan) {
    return (
      <div className="bg-white rounded-2xl border border-slate-200/90 shadow-sm p-10 text-center mt-4">
        <div className="mx-auto w-16 h-16 rounded-2xl bg-teal-50 border border-teal-100 flex items-center justify-center text-teal-600 mb-4">
          <Layers className="w-8 h-8" />
        </div>
        <h3 className="text-lg font-bold text-slate-900 mb-1">
          {msg.get('stage.empty_plans') || 'Немає активних планів лікування'}
        </h3>
        <p className="max-w-md mx-auto text-xs text-slate-500 mb-6">
          {msg.get('stage.descrp_plan_create')}
        </p>
        <Link
          href={`/patient/plan-create/${patientData.id}`}
          className="inline-flex items-center gap-2 px-4 py-2 bg-[#105752] hover:bg-teal-700 text-white text-xs font-semibold rounded-lg shadow-sm transition-colors"
        >
          <Plus className="w-4 h-4" />
          <span>{msg.get('stage.create_treatment_plan') || 'Створити план лікування'}</span>
        </Link>
      </div>
    );
  }

  const curatorName = getCuratorLabel(activePlan);
  const patientFullName =
    [patientData?.last_name, patientData?.first_name, patientData?.middle_name]
      .filter(Boolean)
      .join(' ') || `Пацієнт #${activePlan.patient_id}`;
  const remainingTotal = Math.max(
    0,
    Number(activePlan.total_amount || 0) - stageStats.completedAmount
  );

  return (
    <div className="flex flex-col gap-5 pt-1">
      {/* Top Context Banner */}
      <div className="bg-white border border-slate-200/90 rounded-2xl p-4 shadow-sm flex flex-wrap items-center justify-between gap-4">
        <div className="flex items-center gap-3.5 min-w-0">
          <div className="w-11 h-11 rounded-xl bg-[#105752] text-white flex items-center justify-center shrink-0 shadow-sm">
            <ClipboardCheck className="w-5 h-5" />
          </div>
          <div className="min-w-0">
            <div className="flex items-center gap-2 flex-wrap">
              <h2 className="text-base font-bold text-slate-900 mt-1 mb-1 p-0">
                {msg.get('stage.clinic_road')}: {patientFullName}
              </h2>

              {plans.length > 1 ? (
                <select
                  value={activePlan.id}
                  onChange={(e) => {
                    setExpandedStageIds({});
                    setQuickAddStageId(null);
                    setSelectedPlanId(Number(e.target.value));
                  }}
                  className="font-mono text-xs px-2.5 py-1 rounded-md bg-slate-100 text-slate-800 font-semibold border border-slate-200 focus:outline-none focus:border-teal-500"
                >
                  {plans.map((p) => (
                    <option key={p.id} value={p.id}>
                      {msg.get('stage.plan_caption')} #{p.id} — {p.title}
                    </option>
                  ))}
                </select>
              ) : (
                <span className="font-mono text-xs px-2 py-0.5 rounded-md bg-slate-100 text-slate-700 font-medium border border-slate-200">
                  {msg.get('stage.plan_caption')} #{activePlan.id}
                </span>
              )}

              <span className="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full bg-emerald-50 text-emerald-700 border border-emerald-200 text-xs font-semibold">
                <span className="w-1.5 h-1.5 rounded-full bg-emerald-500" />
                {activePlan.plan_variant === 'alternative'
                  ? msg.get('stage.variant_alternate') || 'Альтернативний план'
                  : msg.get('stage.variant_optimal') || 'Оптимальний протокол'}
              </span>
            </div>
            <p className="text-xs text-slate-500 mt-0.5">
              {activePlan.notes ||
                `${msg.get('stage.curator')}: ${curatorName}. ${msg.get('stage.curator_descr')}`}
            </p>
          </div>
        </div>

        <div className="flex items-center gap-2.5 shrink-0">
          <Link
            href={`/patient/plan-edit/${activePlan.id}`}
            className="h-9 px-3.5 bg-slate-50 hover:bg-slate-100 text-slate-700 border border-slate-200 rounded-lg text-xs font-medium flex items-center gap-1.5 transition-colors shadow-sm"
          >
            <RefreshCw className="w-3.5 h-3.5 text-teal-600" />
            <span>
              ${msg.get('stage.edit_plan')} #{activePlan.id}
            </span>
          </Link>
          <button
            type="button"
            onClick={() => setIsStageModalOpen(true)}
            className="h-9 px-4 bg-[#105752] hover:bg-teal-700 text-white font-semibold rounded-lg text-xs flex items-center gap-1.5 shadow-sm transition-all"
          >
            <Plus className="w-4 h-4" />
            <span>{msg.get('stage.title.create')}</span>
          </button>
        </div>
      </div>

      {/* 4 Clinical KPI Cards */}
      <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4">
        <div className="stage-white-block">
          <div className="stage-title">
            <span className="text-[11px] font-semibold tracking-wider text-[#0f5854] uppercase font-bold">
              {msg.get('stage.active_plan')}
            </span>
            <div className="w-7 h-7 rounded-lg bg-teal-50 text-teal-600 flex items-center justify-center">
              <FolderKanban className="w-4 h-4" />
            </div>
          </div>
          <div>
            <div className="title">
              {activePlan.title} #{activePlan.id}
            </div>
            <p className="text-xs text-slate-500 mt-0.5">
              {activePlan.estimated_duration || `${stageStats.total} клінічних етап(и)`}
            </p>
          </div>
          <div className="mt-1 pt-2.5 border-t border-slate-100 stage-title">
            <span className="inline-flex items-center gap-1.5 text-xs text-teal-600 font-semibold">
              <span className="w-1.5 h-1.5 rounded-full bg-teal-500 animate-pulse" />
              {activePlan.status === 'completed' ? 'Завершено' : 'В роботі'}
            </span>
            <button
              type="button"
              onClick={() => onNavigateTab?.('plany-likuvannya')}
              className="text-xs font-medium text-teal-600 hover:text-teal-700 inline-flex items-center gap-0.5"
            >
              {msg.get('stage.total_pay')} <ArrowRight className="w-3 h-3" />
            </button>
          </div>
        </div>

        <div className="stage-white-block">
          <div className="stage-title">
            <span className="text-[11px] font-semibold tracking-wider text-[#0f5854] uppercase">
              {msg.get('stage.stage_progress')}
            </span>
            <span className="font-mono text-xs font-bold text-teal-700 bg-teal-50 px-2 py-0.5 rounded-md border border-teal-100">
              {stageStats.progressPercent}%
            </span>
          </div>
          <div>
            <div className="text-lg font-bold text-slate-900">
              {stageStats.completed} з {stageStats.total} етапів
            </div>
            <p className="text-xs text-slate-500 mt-0.5">
              {msg.get('stage.done')} {stageStats.completedItems} з {stageStats.totalItems}{' '}
              {msg.get('stage.manipulation')}
            </p>
          </div>
          <div className="mt-1">
            <div className="w-full bg-slate-100 rounded-full h-1.5 overflow-hidden">
              <div
                className="bg-[#105752] h-1.5 rounded-full transition-all duration-300"
                style={{ width: `${stageStats.progressPercent}%` }}
              />
            </div>
            <div className="flex justify-between items-center mt-1.5 text-[11px] text-slate-500 font-medium">
              <span className="truncate max-w-[160px]">
                {stageStats.currentStage
                  ? `Поточний: ${stageStats.currentStage.title}`
                  : 'Етапи відсутні'}
              </span>
              <span>
                {Math.max(0, stageStats.total - stageStats.completed)} {msg.get('stage.in_fututre')}
              </span>
            </div>
          </div>
        </div>

        <div className="stage-white-block">
          <div className="stage-title">
            <span className="text-[11px] font-semibold tracking-wider text-[#0f5854] uppercase">
              {stageStats.currentStage
                ? `${msg.get('stage.stage_finances')} #0${
                    activePlan.stages.findIndex((s) => s.id === stageStats.currentStage?.id) + 1
                  }`
                : msg.get('stage.stage_finances')}
            </span>
            <div className="w-7 h-7 rounded-lg bg-emerald-50 text-emerald-600 flex items-center justify-center">
              <Wallet className="w-4 h-4" />
            </div>
          </div>
          <div>
            <div className="text-xl font-bold font-mono text-slate-900">
              {formatMoney(stageStats.currentStage?.total_amount ?? 0)}
            </div>
            <p className="text-xs text-slate-500 mt-0.5 truncate">
              {stageStats.currentStage?.title || msg.get('stage.stage_budget')}
            </p>
          </div>
          <div className="mt-1 pt-2.5 border-t border-slate-100 stage-title text-xs">
            <span className="text-slate-500">
              {msg.get('stage.done')}:{' '}
              <span className="font-mono font-bold text-teal-700">
                {formatMoney(stageStats.currentStagePaid)}
              </span>
            </span>
            <span className="px-2 py-0.5 rounded bg-slate-100 text-slate-700 border border-slate-200 text-[11px] font-semibold">
              {stageStats.currentStage?.items?.length || 0} поз.
            </span>
          </div>
        </div>

        <div className="stage-white-block">
          <div className="stage-title">
            <span className="text-[11px] font-semibold tracking-wider text-[#0f5854] uppercase">
              {msg.get('stage.nearest_stage')}
            </span>
            <div className="w-7 h-7 rounded-lg bg-teal-50 text-teal-600 flex items-center justify-center">
              <Calendar className="w-4 h-4" />
            </div>
          </div>
          <div>
            <div className="text-sm font-bold text-slate-900">
              {formatDate(stageStats.currentStage?.planned_date) ||
                msg.get('stage.date_not_connected')}
            </div>
            <p className="text-xs text-slate-500 mt-0.5 min-w-[260px] truncate">
              {stageStats.currentStage?.title || msg.get('stage.all_stage_done')}
            </p>
          </div>
          <div className="mt-1 pt-2.5 border-t border-slate-100 stage-title text-xs">
            <span className="text-slate-600 flex items-center gap-1 font-medium truncate max-w-[220px]">
              <Stethoscope className="w-3.5 h-3.5 text-teal-600 shrink-0" />
              <span>{curatorName}</span>
            </span>
            <Link
              href={`/patient/view/${patientData.id}?type=visits`}
              className="text-teal-600 hover:text-teal-700 font-semibold shrink-0"
            >
              {msg.get('stage.visits')}
            </Link>
          </div>
        </div>
      </div>

      {/* Main Workspace Layout: Left Stages Stream (8/9 cols) + Right Sidebar with Plan Diagnostics & Actions (4/3 cols) */}
      <div className="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">
        {/* LEFT WORKSPACE */}
        <div className="lg:col-span-8 xl:col-span-9 flex flex-col gap-4">
          {/* Filter Bar */}
          <div className="bg-white rounded-xl border border-slate-200 p-2.5 px-3.5 shadow-sm flex flex-wrap items-center justify-between gap-3">
            <div className="flex flex-wrap items-center gap-1">
              {(
                [
                  { key: 'all', label: msg.get('stage.all_stages'), count: stageStats.total },
                  {
                    key: 'in_progress',
                    label: msg.get('stage.inprogress_stages'),
                    count: stageStats.inProgress,
                  },
                  {
                    key: 'planned',
                    label: msg.get('stage.planning_stages'),
                    count: stageStats.planned,
                  },
                  {
                    key: 'completed',
                    label: msg.get('stage.done_stages'),
                    count: stageStats.completed,
                  },
                ] as const
              ).map((tab) => {
                const isActive = stageFilter === tab.key;
                return (
                  <button
                    key={tab.key}
                    type="button"
                    onClick={() => setStageFilter(tab.key)}
                    className={`px-3 py-1.5 rounded-lg text-xs flex items-center gap-1.5 transition-colors ${
                      isActive
                        ? 'bg-teal-50 text-teal-700 border border-teal-200 font-semibold'
                        : 'hover:bg-slate-100 text-slate-600 font-medium border border-transparent'
                    }`}
                  >
                    <span>{tab.label}</span>
                    <span
                      className={`px-1.5 py-0.2 rounded-full font-mono text-[10px] ${
                        isActive ? 'bg-[#105752] text-white' : 'bg-slate-100 text-slate-600'
                      }`}
                    >
                      {tab.count}
                    </span>
                  </button>
                );
              })}
            </div>

            <div className="text-xs text-slate-500">
              {msg.get('stage.execution')}:{' '}
              <span className="text-slate-700 font-semibold">
                {msg.get('stage.queue_procedure')}
              </span>
            </div>
          </div>

          {/* Stages Stream */}
          {filteredStages.length === 0 ? (
            <div className="bg-white rounded-2xl border border-slate-200 p-8 text-center text-xs text-slate-500">
              {msg.get('stage.stage_not_found')}
            </div>
          ) : (
            filteredStages.map((stage) => {
              const globalIndex = activePlan.stages.findIndex((s) => s.id === stage.id);
              const stageNumber = String(globalIndex + 1).padStart(2, '0');
              const isExpanded = Boolean(expandedStageIds[stage.id]);
              const isActiveStage = stage.status === 'in_progress';
              const statusMeta = STAGE_STATUS_META[stage.status] || STAGE_STATUS_META.draft;
              const isStageBusy = busyStageId === stage.id;

              const stagePaid = (stage.items || [])
                .filter((i) => i.is_completed)
                .reduce((sum, i) => sum + Number(i.total_price || 0), 0);

              if (!isExpanded) {
                return (
                  <div
                    key={stage.id}
                    className="bg-white rounded-2xl border border-slate-200 shadow-sm p-5 transition-all hover:border-slate-300 relative overflow-hidden"
                  >
                    {isActiveStage && (
                      <div className="absolute left-0 top-0 bottom-0 w-1.5 bg-[#105752]" />
                    )}
                    <div className="flex flex-wrap items-center justify-between gap-4">
                      <div className="flex items-center gap-4 min-w-0">
                        <span
                          className={`px-2.5 py-1 rounded-md font-mono text-xs font-bold ${
                            isActiveStage
                              ? 'bg-[#105752] text-white'
                              : 'bg-slate-100 border border-slate-200 text-slate-600'
                          }`}
                        >
                          #{stageNumber}
                        </span>
                        <div className="min-w-0">
                          <div className="flex items-center gap-2 flex-wrap">
                            <span
                              className={`inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full border text-xs font-semibold ${statusMeta.pillClass}`}
                            >
                              <span
                                className={`w-1.5 h-1.5 rounded-full ${statusMeta.dotClass} ${
                                  statusMeta.isPulsing ? 'animate-pulse' : ''
                                }`}
                              />
                              {statusMeta.label}
                            </span>

                            {stage.teeth?.length > 0 && (
                              <span className="text-xs text-slate-500">
                                {msg.get('stage.localization')}:{' '}
                                <strong className="text-slate-800 font-mono">
                                  {stage.teeth.map((t) => `#${t}`).join(', ')}
                                </strong>
                              </span>
                            )}
                          </div>

                          <h4 className="text-sm text-slate-900 font-bold mt-1">{stage.title}</h4>

                          <div className="flex items-center gap-3 text-xs text-slate-500 mt-1 flex-wrap">
                            <span>
                              {msg.get('stage.manipulation_caption')}:{' '}
                              <strong className="text-slate-700">{stage.items?.length || 0}</strong>
                            </span>
                            {stage.planned_date && (
                              <>
                                <span>•</span>
                                <span>
                                  {msg.get('stage.date_caption')}:{' '}
                                  <strong className="text-slate-700">
                                    {formatDate(stage.planned_date)}
                                  </strong>
                                </span>
                              </>
                            )}
                            {stage.description && (
                              <>
                                <span>•</span>
                                <span className="truncate max-w-md">{stage.description}</span>
                              </>
                            )}
                          </div>
                        </div>
                      </div>

                      <div className="flex items-center gap-4 shrink-0">
                        <div className="text-right">
                          <span className="text-[11px] uppercase text-slate-400 font-semibold">
                            {msg.get('stage.cost_stage')}
                          </span>
                          <div className="text-base font-mono font-bold text-slate-900">
                            {formatMoney(stage.total_amount)}
                          </div>
                        </div>
                        <button
                          type="button"
                          onClick={() => toggleStageExpand(stage.id)}
                          className="h-8 px-3 bg-teal-50 hover:bg-teal-100 text-teal-700 border border-teal-200 font-semibold rounded-lg text-xs inline-flex items-center gap-1 transition-colors"
                        >
                          <span>{msg.get('stage.toggle')}</span>
                          <ChevronDown className="w-4 h-4" />
                        </button>
                      </div>
                    </div>
                  </div>
                );
              }

              return (
                <div
                  key={stage.id}
                  className="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden relative transition-all"
                >
                  <div
                    className={`absolute left-0 top-0 bottom-0 w-1.5 ${
                      isActiveStage ? 'bg-[#105752]' : 'bg-slate-300'
                    }`}
                  />

                  {/* Stage Header */}
                  <div className="p-5 pl-6 bg-slate-50/80 border-b border-slate-200/80">
                    <div className="flex flex-wrap items-start justify-between gap-4">
                      <div className="space-y-1.5">
                        <div className="flex items-center gap-2 flex-wrap">
                          <span className="px-2.5 py-0.5 rounded-md bg-[#105752] text-white font-mono text-xs font-bold">
                            #{stageNumber}
                          </span>
                          <span className="font-mono text-xs text-slate-400">ID: #{stage.id}</span>
                          <span
                            className={`inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full border text-xs font-semibold ${statusMeta.pillClass}`}
                          >
                            <span
                              className={`w-1.5 h-1.5 rounded-full ${statusMeta.dotClass} ${
                                statusMeta.isPulsing ? 'animate-pulse' : ''
                              }`}
                            />
                            {statusMeta.label}
                          </span>

                          {/* Швидке перемикання статусу етапу */}
                          <select
                            aria-label="Статус етапу"
                            disabled={isStageBusy}
                            value={stage.status || 'draft'}
                            onChange={(e) =>
                              handleStageStatusChange(
                                stage,
                                e.target.value as 'draft' | 'approved' | 'in_progress' | 'completed'
                              )
                            }
                            className="h-7 px-2 rounded-md bg-white border border-slate-200 text-xs text-slate-700 font-medium focus:outline-none focus:border-teal-500"
                          >
                            <option value="draft">{msg.get('stage.planning_caption')}</option>
                            <option value="approved">{msg.get('stage.approve_caption')}</option>
                            <option value="in_progress">
                              {msg.get('stage.in_progress_caption')}
                            </option>
                            <option value="completed">{msg.get('stage.completed_caption')}</option>
                          </select>

                          {stage.teeth?.length > 0 && (
                            <div className="flex items-center gap-1 ml-1 text-slate-500 text-xs flex-wrap">
                              <span>{msg.get('stage.target_units')}:</span>
                              {stage.teeth.map((tooth) => (
                                <span
                                  key={tooth}
                                  className="font-mono font-bold text-slate-800 bg-white border border-slate-200 px-1.5 py-0.5 rounded"
                                >
                                  #{tooth}
                                </span>
                              ))}
                            </div>
                          )}
                        </div>

                        <h3 className="text-base text-slate-900 font-bold pt-1 text-left">
                          {stage.title}
                        </h3>

                        <div className="flex items-center gap-3 text-xs text-slate-500 flex-wrap pt-0.5">
                          <span>
                            {msg.get('stage.curator')}:{' '}
                            <strong className="text-slate-800 font-semibold">{curatorName}</strong>
                          </span>
                          {stage.planned_date && (
                            <>
                              <span>•</span>
                              <span>
                                {msg.get('stage.planning_date')}:{' '}
                                <strong className="text-slate-800 font-semibold">
                                  {formatDate(stage.planned_date)}
                                </strong>
                              </span>
                            </>
                          )}
                          {stage.description && (
                            <>
                              <span>•</span>
                              <span>{stage.description}</span>
                            </>
                          )}
                        </div>
                      </div>

                      <div className="flex items-start gap-4 shrink-0">
                        <div className="text-right">
                          <span className="text-[11px] uppercase tracking-wider text-slate-400 font-semibold">
                            {msg.get('stage.stage_total')}
                          </span>
                          <div className="text-xl font-mono font-bold text-slate-900">
                            {formatMoney(stage.total_amount)}
                          </div>
                          {stagePaid > 0 && (
                            <span className="text-xs text-teal-600 font-medium">
                              {msg.get('stage.executed_on')} {formatMoney(stagePaid)}
                            </span>
                          )}
                        </div>

                        <button
                          type="button"
                          onClick={() => toggleStageExpand(stage.id)}
                          className="h-8 px-2.5 bg-white hover:bg-slate-100 text-slate-600 border border-slate-200 rounded-lg text-xs font-medium inline-flex items-center gap-1 transition-colors"
                          title={msg.get('stage.untoggle')}
                        >
                          <span>{msg.get('stage.untoggle')}</span>
                          <ChevronUp className="w-4 h-4" />
                        </button>
                      </div>
                    </div>

                    {/* Linked Diagnostics Strip inside Stage */}
                    {(activePlan.source_formula_treatment_id || attachedMedRecords.length > 0) && (
                      <div className="mt-3 pt-3 border-t border-slate-200/60 flex items-center gap-2 flex-wrap">
                        <span className="text-[11px] uppercase tracking-wider text-slate-400 font-semibold inline-flex items-center gap-1">
                          <Paperclip className="w-3.5 h-3.5" />
                          {msg.get('stage.connected_diagnostic')}:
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
                            className="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-md bg-white border border-slate-200 text-slate-700 hover:text-teal-700 hover:border-teal-300 text-xs font-medium transition-colors"
                          >
                            <span>
                              {msg.get('plan.teeth_formula') || 'Зубна формула'} (#
                              {activePlan.source_formula_treatment_id})
                            </span>
                          </button>
                        )}

                        {attachedMedRecords.map((rec) => (
                          <button
                            key={rec.id}
                            type="button"
                            onClick={() => onOpenDiagnosticRecord?.('treatment_data', rec.id)}
                            className="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-md bg-white border border-slate-200 text-slate-700 hover:text-teal-700 hover:border-teal-300 text-xs font-medium transition-colors"
                          >
                            <span>{rec.label}</span>
                            <span className="font-mono text-slate-400">#{rec.id}</span>
                          </button>
                        ))}
                      </div>
                    )}
                  </div>

                  {/* Manipulations Table */}
                  <div className="p-5 pl-6 space-y-4">
                    <div className="stage-title">
                      <span className="text-sm text-slate-900 font-bold flex items-center gap-2">
                        <CheckCircle2 className="w-4 h-4 text-teal-600" />
                        {msg.get('stage.stage_manipulation')} ({stage.items?.length || 0})
                      </span>
                    </div>

                    <div className="overflow-x-auto rounded-xl border border-slate-200 bg-white">
                      <table className="w-full text-left text-xs border-collapse">
                        <thead>
                          <tr className="bg-slate-50 border-b border-slate-200 text-slate-500 font-semibold uppercase tracking-wider text-[11px]">
                            <th className="py-3 px-4 w-24">{msg.get('stage.tbl_unit')}</th>
                            <th className="py-3 px-4">{msg.get('stage.tbl_service')}</th>
                            <th className="py-3 px-3 text-center w-24">
                              {msg.get('stage.tbl_qty')}
                            </th>
                            <th className="py-3 px-3 text-right w-28">
                              {msg.get('stage.tbl_discount')}
                            </th>
                            <th className="py-3 px-3 text-right w-20">
                              {msg.get('stage.tbl_tarif')}
                            </th>
                            <th className="py-3 px-4 text-right w-28">
                              {msg.get('stage.tbl_total')}
                            </th>
                            <th className="py-3 px-3 text-center w-36">
                              {msg.get('stage.tbl_status')}
                            </th>
                            <th className="py-3 px-4 text-right w-44">
                              {msg.get('stage.tbl_actions')}
                            </th>
                          </tr>
                        </thead>
                        <tbody className="divide-y divide-slate-100">
                          {(stage.items || []).map((item) => {
                            const isItemBusy = busyItemId === item.id;
                            return (
                              <tr key={item.id} className="hover:bg-slate-50/70 transition-colors">
                                <td className="py-3.5 px-4 whitespace-nowrap">
                                  {item.tooth_code ? (
                                    <span className="w-8 h-7 rounded-md bg-teal-50 border border-teal-200 font-mono font-bold text-teal-800 inline-flex items-center justify-center text-xs">
                                      #{item.tooth_code}
                                    </span>
                                  ) : (
                                    <span className="px-2 py-0.5 rounded bg-slate-100 text-slate-600 text-[11px]">
                                      {msg.get('stage.summary_caption') || 'Загальне'}
                                    </span>
                                  )}
                                </td>

                                <td className="py-3.5 px-4">
                                  <div className="text-xs font-semibold text-slate-900">
                                    {item.service_name}
                                  </div>
                                  <div className="flex items-center gap-2 mt-0.5 text-slate-500 text-[11px] flex-wrap">
                                    {item.service_id && (
                                      <span className="font-mono px-1.5 py-0.2 rounded bg-slate-100 text-slate-600 border border-slate-200">
                                        {msg.get('stage.code_caption')}: S-{item.service_id}
                                      </span>
                                    )}
                                    {item.diagnosis_label && <span>{item.diagnosis_label}</span>}
                                  </div>
                                </td>

                                <td className="py-3.5 px-3 text-center font-mono text-slate-600">
                                  {item.quantity} {item.unit_label || 'посл.'}
                                </td>

                                <td className="py-3.5 px-3 text-right font-mono text-slate-600">
                                  {formatMoney(item.unit_price)}
                                </td>

                                <td className="py-3.5 px-3 text-right font-mono text-slate-400">
                                  {item.discount_percent || 0}%
                                </td>

                                <td className="py-3.5 px-4 text-right font-mono font-bold text-slate-900">
                                  {formatMoney(item.total_price)}
                                </td>

                                <td className="py-3.5 px-3 text-center whitespace-nowrap">
                                  <button
                                    type="button"
                                    disabled={isItemBusy}
                                    onClick={() => handleToggleItem(stage, item)}
                                    title={msg.get('stage.click_view_done')}
                                    className={`inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full border text-[11px] font-medium transition-colors ${
                                      item.is_completed
                                        ? 'bg-emerald-50 border-emerald-200 text-emerald-700 hover:bg-emerald-100'
                                        : 'bg-slate-100 border-slate-200 text-slate-700 hover:bg-teal-50 hover:text-teal-700 hover:border-teal-200'
                                    }`}
                                  >
                                    <span
                                      className={`w-1.5 h-1.5 rounded-full ${
                                        item.is_completed ? 'bg-emerald-500' : 'bg-slate-400'
                                      }`}
                                    />
                                    <span>
                                      {item.is_completed
                                        ? msg.get('stage.done_caption') || 'Виконано'
                                        : msg.get('stage.planning_caption')}
                                    </span>
                                  </button>
                                </td>

                                <td className="py-3.5 px-4 text-right whitespace-nowrap">
                                  <button
                                    type="button"
                                    onClick={() => onBindVisit?.(activePlan, stage, item)}
                                    className="h-7 px-2.5 bg-teal-50 hover:bg-teal-100 text-teal-700 border border-teal-200 rounded-md text-xs font-medium inline-flex items-center gap-1 transition-colors"
                                  >
                                    <Calendar className="w-3.5 h-3.5" />
                                    <span>{msg.get('stage.attach_visit')}</span>
                                  </button>
                                </td>
                              </tr>
                            );
                          })}
                        </tbody>
                      </table>
                    </div>

                    {/* Inline Quick-Add Manipulation Form */}
                    {quickAddStageId === stage.id && !onAddItem && (
                      <form
                        onSubmit={(e) => handleSubmitQuickItem(e, stage)}
                        className="p-3.5 rounded-xl bg-slate-50 border border-slate-200 grid grid-cols-1 md:grid-cols-12 gap-2.5 items-end"
                      >
                        <div className="md:col-span-3">
                          <label className="block text-[11px] font-semibold text-slate-600 mb-1">
                            {msg.get('stage.service_from_price')}
                          </label>
                          <select
                            value={quickServiceId}
                            onChange={(e) => handleQuickServiceSelect(e.target.value)}
                            className="w-full h-8 px-2 rounded-lg bg-white border border-slate-200 text-xs text-slate-800"
                          >
                            <option value="">{msg.get('stage.select_service')}</option>
                            {(Array.isArray(services) ? services : []).map((srv: any) => (
                              <option key={srv.id} value={srv.id}>
                                {srv.name || srv.title}
                              </option>
                            ))}
                          </select>
                        </div>

                        <div className="md:col-span-4">
                          <label className="block text-[11px] font-semibold text-slate-600 mb-1">
                            {msg.get('stage.manipulation_name')} *
                          </label>
                          <input
                            type="text"
                            required
                            value={quickTitle}
                            onChange={(e) => setQuickTitle(e.target.value)}
                            placeholder={msg.get('stage.manipulation_placeholder')}
                            className="w-full h-8 px-2.5 rounded-lg bg-white border border-slate-200 text-xs text-slate-800"
                          />
                        </div>

                        <div className="md:col-span-1">
                          <label className="block text-[11px] font-semibold text-slate-600 mb-1">
                            {msg.get('stage.tooth_caption')}
                          </label>
                          <input
                            type="text"
                            value={quickTooth}
                            onChange={(e) => setQuickTooth(e.target.value)}
                            placeholder="46"
                            className="w-full h-8 px-2 rounded-lg bg-white border border-slate-200 text-xs font-mono text-slate-800"
                          />
                        </div>

                        <div className="md:col-span-1">
                          <label className="block text-[11px] font-semibold text-slate-600 mb-1">
                            {msg.get('stage.qty_caption')}
                          </label>
                          <input
                            type="text"
                            min="1"
                            value={quickQty}
                            onChange={(e) => setQuickQty(e.target.value)}
                            className="w-full h-8 px-2 rounded-lg bg-white border border-slate-200 text-xs font-mono text-slate-800"
                          />
                        </div>

                        <div className="md:col-span-1">
                          <label className="block text-[11px] font-semibold text-slate-600 mb-1">
                            {msg.get('stage.price_caption')}
                          </label>
                          <input
                            type="text"
                            min="0"
                            step="0.01"
                            value={quickPrice}
                            onChange={(e) => setQuickPrice(e.target.value)}
                            className="w-full h-8 px-2 rounded-lg bg-white border border-slate-200 text-xs font-mono text-slate-800"
                          />
                        </div>

                        <div className="md:col-span-2 flex items-center gap-1.5">
                          <button
                            type="submit"
                            disabled={savingQuickItem}
                            className="h-8 px-3 bg-[#105752] hover:bg-teal-700 text-white rounded-lg text-xs font-semibold flex-1 transition-colors"
                          >
                            {savingQuickItem ? '...' : msg.get('stage.save')}
                          </button>
                          <button
                            type="button"
                            onClick={() => setQuickAddStageId(null)}
                            className="h-8 px-2.5 bg-white border border-slate-200 hover:bg-slate-100 text-slate-600 rounded-lg text-xs"
                          >
                            ×
                          </button>
                        </div>
                      </form>
                    )}
                  </div>

                  {/* Stage Footer Actions */}
                  <div className="p-3.5 pl-6 bg-slate-50 border-t border-slate-200 flex flex-wrap items-center justify-between gap-3">
                    <button
                      type="button"
                      onClick={() => openQuickAddForm(stage)}
                      className="h-8 px-3.5 bg-white hover:bg-slate-100 text-slate-700 border border-slate-200 rounded-lg text-xs font-semibold inline-flex items-center gap-1.5 transition-colors shadow-2xs"
                    >
                      <Plus className="w-3.5 h-3.5 text-teal-600" />
                      <span>{msg.get('stage.add_manipulation')}</span>
                    </button>

                    <div className="flex flex-wrap items-center gap-2">
                      <button
                        type="button"
                        onClick={() => onBindVisit?.(activePlan, stage)}
                        className="h-8 px-3 bg-white hover:bg-slate-100 text-slate-700 border border-slate-200 rounded-lg text-xs font-medium inline-flex items-center gap-1.5 transition-colors shadow-2xs"
                      >
                        <Calendar className="w-3.5 h-3.5 text-teal-600" />
                        <span>{msg.get('stage.write_visit')}</span>
                      </button>

                      <button
                        type="button"
                        onClick={() => onCreateAct?.(activePlan, stage)}
                        className="h-8 px-3.5 bg-white hover:bg-slate-100 text-slate-700 border border-slate-200 rounded-lg text-xs font-medium inline-flex items-center gap-1.5 transition-colors shadow-2xs"
                      >
                        <Receipt className="w-3.5 h-3.5 text-slate-500" />
                        <span>{msg.get('stage.create_act')}</span>
                      </button>

                      {stage.status !== 'completed' && (
                        <button
                          type="button"
                          disabled={isStageBusy}
                          onClick={() => handleStageStatusChange(stage, 'completed')}
                          className="h-8 px-4 bg-[#105752] hover:bg-teal-700 text-white rounded-lg text-xs font-semibold inline-flex items-center gap-1.5 shadow-sm transition-all"
                        >
                          <CheckCircle2 className="w-3.5 h-3.5" />
                          <span>{msg.get('stage.fix_work')}</span>
                        </button>
                      )}
                    </div>
                  </div>
                </div>
              );
            })
          )}

          {/* Chronological Sequencing Timeline */}
          {activePlan.stages.length > 0 && (
            <div className="bg-white rounded-2xl border border-slate-200 p-5 shadow-sm">
              <div className="flex flex-wrap items-center justify-between gap-2 mb-4">
                <div>
                  <h4 className="text-sm text-slate-900 font-bold">
                    {msg.get('stage.hronological_stage')}
                  </h4>
                  <p className="text-xs text-slate-500">{msg.get('stage.view_date_stage')}</p>
                </div>
                {activePlan.estimated_duration && (
                  <span className="font-mono text-xs text-teal-700 bg-teal-50 border border-teal-200 px-2.5 py-1 rounded-md font-semibold">
                    {msg.get('stage.terms')}: {activePlan.estimated_duration}
                  </span>
                )}
              </div>

              <div className="relative pt-2 pb-1 overflow-x-auto">
                <div className="min-w-[540px] flex items-start justify-between relative px-4">
                  <div className="absolute left-8 right-8 top-4 h-1 bg-slate-100 rounded-full" />

                  {activePlan.stages.map((st, idx) => {
                    const isDone = st.status === 'completed';
                    const isCurrent = st.status === 'in_progress';
                    return (
                      <button
                        key={st.id}
                        type="button"
                        onClick={() => setExpandedStageIds((prev) => ({ ...prev, [st.id]: true }))}
                        className="relative z-10 flex flex-col items-center text-center max-w-[160px] group"
                      >
                        <div
                          className={`w-8 h-8 rounded-full flex items-center justify-center font-mono text-xs font-bold border-2 transition-transform group-hover:scale-105 ${
                            isDone
                              ? 'bg-emerald-600 border-emerald-600 text-white'
                              : isCurrent
                                ? 'bg-white border-teal-600 text-teal-700 ring-4 ring-teal-50'
                                : 'bg-white border-slate-300 text-slate-500'
                          }`}
                        >
                          {idx + 1}
                        </div>
                        <span className="text-xs font-semibold text-slate-800 mt-2 line-clamp-1">
                          {st.title}
                        </span>
                        <span className="font-mono text-[11px] text-slate-500 mt-0.5">
                          {formatDate(st.planned_date) || formatMoney(st.total_amount)}
                        </span>
                      </button>
                    );
                  })}
                </div>
              </div>
            </div>
          )}
        </div>

        {/* RIGHT SIDEBAR: Visits Card, Curator, Plan Diagnostics & Media, Finances */}
        <div className="lg:col-span-4 xl:col-span-3 flex flex-col gap-4">
          {/* Promo / Visits Schedule Card */}
          <div className="bg-gradient-to-br from-teal-800 to-teal-950 text-white rounded-2xl p-5 shadow-sm space-y-3">
            <span className="inline-flex items-center gap-1.5 text-[11px] font-semibold uppercase tracking-wider px-2 py-0.5 rounded bg-white/15 text-white">
              <Activity className="w-3.5 h-3.5" />
              {msg.get('stage.planning_time')}
            </span>
            <h4 className="text-base font-bold text-white leading-snug">
              {msg.get('stage.graphic_stage')}
            </h4>
            <p className="text-xs text-teal-100/90 leading-relaxed">
              {msg.get('stage.stage_block_description')}
            </p>
            <Link
              type="button"
              href={`/patient/view/${patientData.id}?type=visits`}
              className="mt-2 w-full h-9 bg-white text-teal-800 hover:bg-teal-50 rounded-lg text-xs font-bold flex items-center justify-center gap-1.5 transition-colors shadow-sm"
            >
              <span>{msg.get('stage.go_to_visits')}</span>
              <ArrowRight className="w-3.5 h-3.5" />
            </Link>
          </div>

          {/* Curator Card */}
          <div className="bg-white rounded-2xl border border-slate-200 p-5 shadow-sm space-y-3.5">
            <h4 className="text-xs font-bold text-slate-900 uppercase tracking-wide flex items-center gap-1.5">
              <UserCheck className="w-4 h-4 text-teal-600" />
              {msg.get('stage.plan_curator')}
            </h4>
            <div className="flex items-center gap-3 p-2.5 rounded-xl bg-slate-50 border border-slate-100">
              <div className="w-9 h-9 rounded-full bg-teal-100 text-teal-800 flex items-center justify-center text-xs font-bold shrink-0">
                {getInitials(curatorName)}
              </div>
              <div className="min-w-0 flex-1">
                <div className="text-xs font-bold text-slate-900 truncate">{curatorName}</div>
                <div className="text-[11px] text-slate-500 truncate">
                  {msg.get('plan.attached_specialist') || 'Відповідальний лікар'}
                </div>
              </div>
            </div>
          </div>

          {/* Diagnostic Basis & Plan Media Card (перенесено сюди з кожного етапу) */}
          <div className="bg-white rounded-2xl border border-slate-200 p-5 shadow-sm space-y-3">
            <div className="stage-title">
              <h4 className="text-xs font-bold text-slate-900 uppercase tracking-wide flex items-center gap-1.5">
                <FolderOpen className="w-4 h-4 text-teal-600" />
                {msg.get('stage.dia_stage')}
              </h4>
              <span className="text-[11px] text-slate-400 font-medium">
                {(activePlan.source_formula_treatment_id ? 1 : 0) +
                  attachedMedRecords.length +
                  attachedDocuments.length}{' '}
                {msg.get('stage.docs')}
              </span>
            </div>

            <div className="divide-y divide-slate-100">
              {activePlan.source_formula_treatment_id && (
                <button
                  type="button"
                  onClick={() =>
                    onOpenDiagnosticRecord?.(
                      'formula',
                      Number(activePlan.source_formula_treatment_id)
                    )
                  }
                  className="w-full py-2.5 stage-title text-xs text-slate-600 hover:text-teal-700 transition-colors text-left"
                >
                  <span className="flex items-center gap-2 ">
                    <FileText className="w-4 h-4 text-slate-400 shrink-0" />
                    <span>
                      {msg.get('stage.teeth_formula') || 'Зубна формула пацієнта'} #
                      {activePlan.source_formula_treatment_id}
                    </span>
                  </span>
                </button>
              )}

              {attachedMedRecords.map((rec) => (
                <button
                  key={rec.id}
                  type="button"
                  onClick={() => onOpenDiagnosticRecord?.('treatment_data', rec.id)}
                  className="w-full py-2.5 stage-title text-xs text-slate-600 hover:text-teal-700 transition-colors text-left"
                >
                  <span className="flex items-center gap-2">
                    <FileText className="w-4 h-4 text-slate-400 shrink-0" />
                    <span>
                      {rec.label} #{rec.id}
                    </span>
                  </span>
                </button>
              ))}
            </div>

            {/* Знімки та файли плану — компактно в правій колонці */}
            {attachedDocuments.length > 0 && (
              <div className="pt-2 border-t border-slate-100 space-y-2">
                <div className="flex items-center justify-between text-[11px] font-semibold text-slate-500">
                  <span className="inline-flex items-center gap-1">
                    <Paperclip className="w-3.5 h-3.5 text-teal-600" />
                    {msg.get('stage.doc_plans')}
                  </span>
                  <span className="font-mono text-slate-400">{attachedDocuments.length}</span>
                </div>

                <div className="space-y-2 max-h-64 overflow-y-auto pr-0.5">
                  {attachedDocuments.map((doc) => (
                    <div
                      key={doc.id}
                      className="p-2 rounded-xl bg-slate-50 border border-slate-200/80 flex items-center gap-2.5"
                    >
                      {doc.isImage && doc.url ? (
                        <a
                          href={doc.url}
                          target="_blank"
                          rel="noreferrer"
                          className="w-11 h-11 rounded-lg overflow-hidden shrink-0 bg-slate-900 border border-slate-200 block"
                        >
                          <img
                            src={doc.url}
                            alt={doc.title}
                            className="w-full h-full object-cover"
                          />
                        </a>
                      ) : (
                        <div className="w-11 h-11 rounded-lg border border-slate-200 bg-white shrink-0 flex items-center justify-center text-[9px] font-mono font-bold text-slate-600 text-center px-1">
                          {doc.categoryLabel}
                        </div>
                      )}

                      <div className="min-w-0 flex-1">
                        <div className="text-xs font-semibold text-slate-800 truncate">
                          {doc.title}
                        </div>
                        <div className="text-[10px] text-slate-400 font-mono truncate">
                          #{doc.id}
                          {doc.tooth ? ` • #${doc.tooth}` : ''}
                        </div>
                      </div>

                      {doc.url && (
                        <a
                          href={doc.url}
                          target="_blank"
                          rel="noreferrer"
                          title="Відкрити файл"
                          className="p-1.5 rounded-lg text-slate-500 hover:text-teal-700 hover:bg-white transition-colors shrink-0"
                        >
                          <ExternalLink className="w-3.5 h-3.5" />
                        </a>
                      )}
                    </div>
                  ))}
                </div>
              </div>
            )}

            {!activePlan.source_formula_treatment_id &&
              attachedMedRecords.length === 0 &&
              attachedDocuments.length === 0 && (
                <p className="py-1 text-xs text-slate-400">
                  {msg.get('stage.no_attach_records') || 'Діагностичні записи не прикріплено'}
                </p>
              )}
          </div>

          {/* All Stages Financial Summary Card */}
          <div className="bg-white rounded-2xl border border-slate-200 p-5 shadow-sm space-y-3.5">
            <h4 className="text-xs font-bold text-slate-900 uppercase tracking-wide flex items-center gap-1.5">
              <Wallet className="w-4 h-4 text-teal-600" />
              {msg.get('stage.finances_all_stages')}
            </h4>

            <div className="space-y-2.5 text-xs">
              <div className="stage-title">
                <span className="text-slate-500">{msg.get('stage.total_plan_cost')}:</span>
                <span className="font-mono font-bold text-slate-900">
                  {formatMoney(activePlan.total_amount)}
                </span>
              </div>
              <div className="stage-title">
                <span className="text-slate-500">{msg.get('stage.work_done')}:</span>
                <span className="font-mono font-bold text-emerald-600">
                  {formatMoney(stageStats.completedAmount)}
                </span>
              </div>
              <div className="stage-title pt-2 border-t border-slate-100">
                <span className="text-slate-800 font-semibold">
                  {msg.get('stage.planned_balance')}:
                </span>
                <span className="font-mono font-bold text-teal-700">
                  {formatMoney(remainingTotal)}
                </span>
              </div>
            </div>

            <div className="pt-1">
              <Link
                type="button"
                href={`patient/view/${patientData.id}?type=finances`}
                className="w-full h-8 bg-slate-50 hover:bg-slate-100 text-slate-700 border border-slate-200 rounded-lg text-xs font-medium flex items-center justify-center gap-1.5 transition-colors"
              >
                <Receipt className="w-3.5 h-3.5 text-slate-500" />
                <span>{msg.get('stage.go_to_finances')}</span>
              </Link>
            </div>
          </div>
        </div>
      </div>

      {/* Add Stage Modal */}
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
    </div>
  );
}
