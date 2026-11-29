import AuthenticatedLayout from '../../../Layouts/AuthenticatedLayout';
import React, { useMemo, useState } from 'react';
import Lang from 'lang.js';
import lngPlan from '../../../Lang/Plan/translation';
import { useSelector } from 'react-redux';
import { appLangSelector } from '../../../Redux/Layout/selectors';
import { Head, router } from '@inertiajs/react';
import StickyFormFooter from '@/Components/Common/StickyFormFooter';
import Details from '@/Pages/Patient/Partials/Details';

interface PriceCategory {
  id: number;
  name: string;
}

interface PriceService {
  id: number;
  name: string;
  price: string | number;
  duration?: number;
  category_id?: number;
}

interface TreatmentRecordItem {
  id: number;
  patient_id: number;
  treatment_date?: string;
  stage_name?: string;
  type: 'stage' | 'formula' | 'perio' | string;
}

interface DocumentRecordItem {
  id: number;
  patient_id: number;
  category: 'xray' | 'photo' | 'ct' | string;
  tooth?: string | null;
  note?: string | null;
  original_name: string;
  file_path?: string;
  url?: string;
  created_at?: string;
}

interface StageService {
  [key: string]: any;
  id?: number;
  serviceId: number;
  name: string;
  categoryId: number;
  duration?: number;
  unitPrice: number;
  quantity: number;
  toothCode?: string | null;
}

interface TreatmentStage {
  [key: string]: any;
  id: string | number;
  title: string;
  teeth: string[];
  items: StageService[];
}

interface ExistingPlanItem {
  id: number;
  stage_id: number;
  sort_order?: number;
  target_type?: string;
  tooth_code?: string | null;
  service_id?: number | null;
  service_name: string;
  quantity: number | string;
  unit_price: number | string;
}

interface ExistingPlanStage {
  id: number;
  plan_id: number;
  sort_order?: number;
  title: string;
  teeth?: string[] | string | null;
  items?: ExistingPlanItem[];
}

interface ExistingTreatmentPlan {
  id: number;
  patient_id: number;
  curator_id?: number | null;
  lead_doctor_id?: number | null;
  title: string;
  plan_variant?: 'optimal' | 'alternative' | string;
  estimated_duration?: string | null;
  attached_treatment_data_ids?: number[] | string | null;
  attached_document_ids?: number[] | string | null;
  stages?: ExistingPlanStage[];
}

const STAGE_TITLE_PRESETS = [
  'Обстеження та діагностика',
  'Профілактичні проходження',
  'Лікування карієсу / Реставрації',
  'Ендодонтичне лікування',
  'Хірургічний етап',
  'Ортопедичний етап',
];

const ADULT_UPPER_TEETH = [
  '18', '17', '16', '15', '14', '13', '12', '11',
  '21', '22', '23', '24', '25', '26', '27', '28',
];
const ADULT_LOWER_TEETH = [
  '48', '47', '46', '45', '44', '43', '42', '41',
  '31', '32', '33', '34', '35', '36', '37', '38',
];

const CHILD_UPPER_TEETH = ['55', '54', '53', '52', '51', '61', '62', '63', '64', '65'];
const CHILD_LOWER_TEETH = ['85', '84', '83', '82', '81', '71', '72', '73', '74', '75'];

const DOC_CATEGORY_LABELS: Record<string, string> = {
  xray: 'Рентген / ОПТГ',
  photo: 'Фотопротокол',
  ct: 'КТ / 3D',
};

function parseIdArray(val: number[] | string | null | undefined): number[] {
  if (Array.isArray(val)) return val.map(Number).filter((n) => !Number.isNaN(n));
  if (typeof val === 'string' && val.trim() !== '') {
    try {
      const parsed = JSON.parse(val);
      if (Array.isArray(parsed)) return parsed.map(Number).filter((n) => !Number.isNaN(n));
    } catch {
      return [];
    }
  }
  return [];
}

function findServiceCategoryId(
  serviceId: number | null | undefined,
  services: Record<number, PriceService[]>
): number {
  if (!serviceId) return 0;
  for (const [catId, list] of Object.entries(services)) {
    if (Array.isArray(list) && list.some((s) => Number(s.id) === Number(serviceId))) {
      return Number(catId);
    }
  }
  return 0;
}

export default function Edit({
                               plan,
                               patientData,
                               clinicData,
                               curators = [],
                               priceCategories = [],
                               services = {},
                               treatmentData = [],
                               documentsData = [],
                             }: {
  plan: ExistingTreatmentPlan;
  patientData: any;
  clinicData: any;
  curators?: {
    id: number | string;
    first_name: string;
    last_name: string;
    specialization?: string;
  }[];
  priceCategories?: PriceCategory[];
  services?: Record<number, PriceService[]>;
  treatmentData?: TreatmentRecordItem[];
  documentsData?: DocumentRecordItem[];
}) {
  const appLang = useSelector(appLangSelector);
  const msg = new Lang({ messages: lngPlan, locale: appLang });

  const initialStages = useMemo<TreatmentStage[]>(() => {
    const rawStages = Array.isArray(plan?.stages) ? plan.stages : [];
    return rawStages.map((st, sIdx) => {
      const rawItems = Array.isArray(st.items) ? st.items : [];
      const mappedItems: StageService[] = rawItems.map((it, iIdx) => {
        const srvId = Number(it.service_id ?? 0) || -(iIdx + 1);
        return {
          id: it.id,
          serviceId: srvId,
          name: it.service_name,
          categoryId: findServiceCategoryId(it.service_id, services),
          unitPrice: Number(it.unit_price) || 0,
          quantity: Number(it.quantity) || 1,
          toothCode: it.tooth_code ?? null,
        };
      });

      let teethList: string[] = [];
      if (Array.isArray(st.teeth)) {
        teethList = st.teeth.map(String);
      } else if (typeof st.teeth === 'string' && st.teeth.trim() !== '') {
        try {
          const parsed = JSON.parse(st.teeth);
          if (Array.isArray(parsed)) teethList = parsed.map(String);
        } catch {
          teethList = [];
        }
      }

      if (teethList.length === 0) {
        teethList = Array.from(
          new Set(
            mappedItems
              .map((i) => i.toothCode)
              .filter((t): t is string => Boolean(t && String(t).trim()))
              .map((t) => String(t).trim())
          )
        );
      }

      return {
        id: st.id ?? `stage-${sIdx + 1}`,
        title: st.title || `Етап ${sIdx + 1}`,
        teeth: teethList,
        items: mappedItems,
      };
    });
  }, [plan, services]);

  const initialDoctorId = plan?.curator_id ?? plan?.lead_doctor_id ?? curators[0]?.id ?? '';

  // Крок 1: Базова інформація плану
  const [title, setTitle] = useState(plan?.title || '');
  const [variant, setVariant] = useState<'optimal' | 'alternative'>(
    plan?.plan_variant === 'alternative' ? 'alternative' : 'optimal'
  );
  const [recommendedCategoryIds, setRecommendedCategoryIds] = useState<number[]>([]);

  // Крок 2: Куратор, термін та прив'язані записи/документи
  const [curatorId, setCuratorId] = useState<string>(initialDoctorId ? String(initialDoctorId) : '');
  const [duration, setDuration] = useState<string>(
    plan?.estimated_duration || '3–6 місяців (поетапно)'
  );
  const [selectedTreatmentIds, setSelectedTreatmentIds] = useState<number[]>(() =>
    parseIdArray(plan?.attached_treatment_data_ids)
  );
  const [selectedDocumentIds, setSelectedDocumentIds] = useState<number[]>(() =>
    parseIdArray(plan?.attached_document_ids)
  );

  // Крок 3: Етапи плану
  const [stages, setStages] = useState<TreatmentStage[]>(initialStages);

  // Попап створення / редагування етапу
  const [isStageModalOpen, setIsStageModalOpen] = useState(false);
  const [editingStageId, setEditingStageId] = useState<string | number | null>(null);
  const [stageTitle, setStageTitle] = useState('');
  const [dentitionMode, setDentitionMode] = useState<'adult' | 'child'>('adult');
  const [stageTeeth, setStageTeeth] = useState<string[]>([]);
  const [stageItems, setStageItems] = useState<StageService[]>([]);
  const [activeCategoryId, setActiveCategoryId] = useState<number | null>(
    priceCategories[0]?.id ?? null
  );

  const [processing, setProcessing] = useState(false);
  const [recentlySuccessful, setRecentlySuccessful] = useState(false);

  const PLAN_PRESETS = [
    {
      id: 'rehab',
      label: msg.get('plan.rehab_label'),
      title: msg.get('plan.rehab_title'),
      recommendedCategoryIds: [4, 5, 6, 7],
    },
    {
      id: 'sanation',
      label: msg.get('plan.sanation_label'),
      title: msg.get('plan.sanation_title'),
      recommendedCategoryIds: [2, 3, 4, 5],
    },
    {
      id: 'aligners',
      label: msg.get('plan.aligners_label'),
      title: msg.get('plan.aligners_label'),
      recommendedCategoryIds: [2, 3, 4],
    },
    {
      id: 'all-on-x',
      label: msg.get('plan.all-on-x_label'),
      title: msg.get('plan.all-on-x_title'),
      recommendedCategoryIds: [2, 6, 7],
    },
  ];

  const diagnosticRecords = useMemo(
    () =>
      treatmentData.filter(
        (item) => item.type === 'formula' || item.type === 'perio' || item.type === 'psr'
      ),
    [treatmentData]
  );

  const toggleTreatmentRecord = (id: number) => {
    setSelectedTreatmentIds((prev) =>
      prev.includes(id) ? prev.filter((item) => item !== id) : [...prev, id]
    );
  };

  const toggleDocumentRecord = (id: number) => {
    setSelectedDocumentIds((prev) =>
      prev.includes(id) ? prev.filter((item) => item !== id) : [...prev, id]
    );
  };

  const openNewStageModal = () => {
    setEditingStageId(null);
    setStageTitle('');
    setDentitionMode('adult');
    setStageTeeth([]);
    setStageItems([]);
    const defaultCat =
      recommendedCategoryIds.find((id) => (services[id]?.length ?? 0) > 0) ??
      priceCategories[0]?.id ??
      null;
    setActiveCategoryId(defaultCat);
    setIsStageModalOpen(true);
  };

  const openEditStageModal = (stage: TreatmentStage) => {
    setEditingStageId(stage.id);
    setStageTitle(stage.title);
    const hasChildTooth = stage.teeth.some((t) =>
      [...CHILD_UPPER_TEETH, ...CHILD_LOWER_TEETH].includes(t)
    );
    setDentitionMode(hasChildTooth ? 'child' : 'adult');
    setStageTeeth([...stage.teeth]);
    setStageItems(stage.items.map((i) => ({ ...i })));
    setActiveCategoryId(priceCategories[0]?.id ?? null);
    setIsStageModalOpen(true);
  };

  const toggleStageTooth = (tooth: string) => {
    setStageTeeth((prev) =>
      prev.includes(tooth) ? prev.filter((t) => t !== tooth) : [...prev, tooth]
    );
  };

  const addServiceToStage = (srv: PriceService) => {
    const catId = activeCategoryId ?? srv.category_id ?? 0;
    setStageItems((prev) => {
      const idx = prev.findIndex((i) => i.serviceId === srv.id);
      if (idx > -1) {
        const next = [...prev];
        next[idx] = { ...next[idx], quantity: next[idx].quantity + 1 };
        return next;
      }
      return [
        ...prev,
        {
          serviceId: srv.id,
          name: srv.name,
          categoryId: catId,
          duration: srv.duration,
          unitPrice: Number(srv.price) || 0,
          quantity: 1,
        },
      ];
    });
  };

  const updateStageServiceQty = (serviceId: number, delta: number) => {
    setStageItems((prev) =>
      prev
        .map((item) =>
          item.serviceId === serviceId ? { ...item, quantity: item.quantity + delta } : item
        )
        .filter((item) => item.quantity > 0)
    );
  };

  const handleSaveStage = () => {
    const newStage: TreatmentStage = {
      id: editingStageId ?? `stage-${Date.now()}`,
      title: stageTitle.trim() || `Етап ${stages.length + 1}`,
      teeth: stageTeeth,
      items: stageItems,
    };

    setStages((prev) =>
      editingStageId
        ? prev.map((s) => (s.id === editingStageId ? newStage : s))
        : [...prev, newStage]
    );
    setIsStageModalOpen(false);
  };

  const removeStage = (stageId: string | number) => {
    setStages((prev) => prev.filter((s) => s.id !== stageId));
  };

  const currentCategoryServices = useMemo(() => {
    if (!activeCategoryId) return [];
    return services[activeCategoryId] ?? [];
  }, [services, activeCategoryId]);

  const stageTotal = useMemo(
    () => stageItems.reduce((sum, item) => sum + item.unitPrice * item.quantity, 0),
    [stageItems]
  );

  const planTotal = useMemo(
    () =>
      stages.reduce(
        (sum, st) => sum + st.items.reduce((s, i) => s + i.unitPrice * i.quantity, 0),
        0
      ),
    [stages]
  );

  const submit = (e?: any) => {
    if (e?.preventDefault) e.preventDefault();
    setProcessing(true);

    router.put(
      `/patient/${patientData?.id}/plans/${plan.id}`,
      {
        title,
        variant,
        curator_id: curatorId,
        duration,
        treatment_data_ids: selectedTreatmentIds,
        document_ids: selectedDocumentIds,
        stages: stages as any,
        total_amount: planTotal,
      },
      {
        preserveScroll: true,
        onSuccess: () => setRecentlySuccessful(true),
        onFinish: () => setProcessing(false),
      }
    );
  };

  const upperTeethList = dentitionMode === 'adult' ? ADULT_UPPER_TEETH : CHILD_UPPER_TEETH;
  const lowerTeethList = dentitionMode === 'adult' ? ADULT_LOWER_TEETH : CHILD_LOWER_TEETH;

  return (
    <AuthenticatedLayout header={<Head />}>
      <Head title={`${msg.get('plan.title.edit') || 'Редагування плану'} #${plan.id}`} />
      <div className="py-0">
        <div className="p-4 sm:p-4 mb-16 content-data bg-content space-y-4">
          <Details patientData={patientData} clinicData={clinicData} showSubTab={false} />

          <div>
            <h1 className="text-xl font-bold text-on-surface tracking-tight">
              {msg.get('plan.title.edit') || 'Редагування плану лікування'} #{plan.id}
            </h1>
            <p className="text-xs text-on-surface-variant">{msg.get('plan.protocol')}</p>
          </div>

          {/* КРОК 1 */}
          <section className="bg-white rounded-xl border border-slate-200 p-5 shadow-xs space-y-4">
            <div className="flex items-center justify-between pb-3 border-b border-slate-100">
              <div className="flex items-center gap-2.5">
                <span className="w-6 h-6 rounded-full bg-teal-600 text-white font-mono text-xs flex items-center justify-center font-bold">
                  1
                </span>
                <h3 className="text-sm font-bold text-slate-900">{msg.get('plan.base_info')}</h3>
              </div>
              <span className="text-xs text-slate-500 font-mono">
                {msg.get('plan.required_tips')} <span className="text-rose-500 font-bold">*</span>{' '}
                {msg.get('plan.required_tips2')}
              </span>
            </div>

            <div className="space-y-2">
              <div className="flex items-center justify-between">
                <label
                  htmlFor="plan-name-input"
                  className="block text-xs font-semibold text-slate-700"
                >
                  {msg.get('plan.label_name')} <span className="text-rose-500 font-bold">*</span>
                </label>
                <span className="text-xs font-mono text-slate-500">{title.length} / 120</span>
              </div>
              <input
                id="plan-name-input"
                type="text"
                maxLength={120}
                value={title}
                onChange={(e) => setTitle(e.target.value)}
                placeholder={msg.get('plan.placeholder_name')}
                className="w-full bg-white text-slate-900 text-sm font-medium rounded-lg px-3.5 py-2.5 border border-slate-300 focus:outline-none focus:ring-2 focus:ring-teal-500 focus:border-teal-500"
              />

              <div className="pt-1.5 space-y-1.5">
                <span className="text-[11px] font-semibold text-slate-500 uppercase tracking-wider block">
                  {msg.get('plan.quick_presets')}:
                </span>
                <div className="flex flex-wrap gap-2">
                  {PLAN_PRESETS.map((preset) => {
                    const active = title === preset.title;
                    return (
                      <button
                        key={preset.id}
                        type="button"
                        onClick={() => {
                          setTitle(preset.title);
                          setRecommendedCategoryIds(preset.recommendedCategoryIds);
                        }}
                        className={`px-2.5 py-1 rounded-md text-xs font-medium border transition flex items-center gap-1.5 ${
                          active
                            ? 'bg-teal-50 border-teal-500 text-teal-800'
                            : 'bg-slate-100 hover:bg-slate-200/80 text-slate-700 border-slate-200'
                        }`}
                      >
                        <span className="text-teal-600 font-bold">+</span>
                        {preset.label}
                      </button>
                    );
                  })}
                </div>
              </div>
            </div>

            <div className="pt-3 border-t border-slate-100">
              <span className="block text-xs font-semibold text-slate-700 mb-2.5">
                {msg.get('plan.select_type')}:
              </span>
              <div className="grid grid-cols-1 md:grid-cols-2 gap-3">
                <button
                  type="button"
                  onClick={() => setVariant('optimal')}
                  className={`text-left flex items-start gap-3.5 p-4 rounded-xl transition-all border ${
                    variant === 'optimal'
                      ? 'border-2 border-teal-600 bg-teal-50/30'
                      : 'border-slate-200 bg-white hover:border-slate-300'
                  }`}
                >
                  <div className="pt-0.5">
                    <div
                      className={`w-4 h-4 rounded-full border-2 flex items-center justify-center ${
                        variant === 'optimal' ? 'border-teal-600' : 'border-slate-300'
                      }`}
                    >
                      {variant === 'optimal' && (
                        <div className="w-2 h-2 rounded-full bg-teal-600" />
                      )}
                    </div>
                  </div>
                  <div className="space-y-1">
                    <div className="flex items-center gap-2">
                      <span className="text-sm font-bold text-slate-900">
                        {msg.get('plan.optimal_title')}
                      </span>
                      <span className="px-2 py-0.5 rounded text-[10px] font-bold font-mono uppercase bg-teal-100 text-teal-800">
                        {msg.get('plan.optimal_recommend')}
                      </span>
                    </div>
                    <p className="text-xs text-slate-600 leading-relaxed">
                      {msg.get('plan.optimal_description')}
                    </p>
                  </div>
                </button>

                <button
                  type="button"
                  onClick={() => setVariant('alternative')}
                  className={`text-left flex items-start gap-3.5 p-4 rounded-xl transition-all border ${
                    variant === 'alternative'
                      ? 'border-2 border-teal-600 bg-teal-50/30'
                      : 'border-slate-200 bg-white hover:border-slate-300'
                  }`}
                >
                  <div className="pt-0.5">
                    <div
                      className={`w-4 h-4 rounded-full border-2 flex items-center justify-center ${
                        variant === 'alternative' ? 'border-teal-600' : 'border-slate-300'
                      }`}
                    >
                      {variant === 'alternative' && (
                        <div className="w-2 h-2 rounded-full bg-teal-600" />
                      )}
                    </div>
                  </div>
                  <div className="space-y-1">
                    <div className="flex items-center gap-2">
                      <span className="text-sm font-bold text-slate-900">
                        {msg.get('plan.alternate_title')}
                      </span>
                      <span className="px-2 py-0.5 rounded text-[10px] font-bold font-mono uppercase bg-slate-100 text-slate-700">
                        {msg.get('plan.alternate_recommend')}
                      </span>
                    </div>
                    <p className="text-xs text-slate-600 leading-relaxed">
                      {msg.get('plan.alternate_description')}
                    </p>
                  </div>
                </button>
              </div>
            </div>
          </section>

          {/* КРОК 2 */}
          <section className="bg-white rounded-xl border border-slate-200 p-5 shadow-xs space-y-4">
            <div className="flex items-center gap-2.5 pb-3 border-b border-slate-100">
              <span className="w-6 h-6 rounded-full bg-teal-600 text-white font-mono text-xs flex items-center justify-center font-bold">
                2
              </span>
              <h3 className="text-sm font-bold text-slate-900">{msg.get('plan.clinic_params')}</h3>
            </div>

            <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
              <div className="space-y-1.5">
                <label className="block text-xs font-semibold text-slate-700">
                  {msg.get('plan.label_doctor')} <span className="text-rose-500 font-bold">*</span>
                </label>
                <select
                  value={curatorId}
                  onChange={(e) => setCuratorId(e.target.value)}
                  className="w-full bg-white text-slate-900 text-sm font-medium rounded-lg px-3 py-2.5 border border-slate-300 focus:outline-none focus:ring-2 focus:ring-teal-500"
                >
                  <option value="">{msg.get('plan.select_doctor')}</option>
                  {curators.map((c) => (
                    <option key={c.id} value={String(c.id)}>
                      {c.first_name} {c.last_name}
                      {c.specialization ? ` (${c.specialization})` : ''}
                    </option>
                  ))}
                </select>
              </div>

              <div className="space-y-1.5">
                <label className="block text-xs font-semibold text-slate-700">
                  {msg.get('plan.label_termins')}
                </label>
                <select
                  value={duration}
                  onChange={(e) => setDuration(e.target.value)}
                  className="w-full bg-white text-slate-900 text-sm font-medium rounded-lg px-3 py-2.5 border border-slate-300 focus:outline-none focus:ring-2 focus:ring-teal-500"
                >
                  <option value="3–6 місяців (поетапно)">3–6 місяців (поетапно)</option>
                  <option value="1-2-month">{msg.get('plan.1-2-month')}</option>
                  <option value="3–6-month">{msg.get('plan.3–6-month')}</option>
                  <option value="6–12-month">{msg.get('plan.6–12-month')}</option>
                  <option value="more-year">{msg.get('plan.more-year')}</option>
                </select>
              </div>
            </div>

            <div className="grid grid-cols-1 lg:grid-cols-2 gap-4 pt-1">
              <div className="border border-slate-200 rounded-xl p-4 bg-slate-50/50 space-y-2.5">
                <div className="flex items-center justify-between">
                  <h4 className="font-semibold text-xs text-slate-800">
                    {msg.get('plan.title_treatment')}
                  </h4>
                  <span className="text-[11px] font-semibold px-2 py-0.5 rounded-full bg-teal-100 text-teal-800">
                    {selectedTreatmentIds.length} {msg.get('plan.selected')}
                  </span>
                </div>
                <p className="text-[11px] text-slate-500">{msg.get('plan.non_required')}:</p>

                {diagnosticRecords.length === 0 ? (
                  <div className="rounded-lg border border-slate-200 bg-white p-3 text-xs text-slate-500">
                    {msg.get('plan.no_patient_data')}.
                  </div>
                ) : (
                  <div className="space-y-2">
                    {diagnosticRecords.map((rec) => {
                      const checked = selectedTreatmentIds.includes(rec.id);
                      const typeBadge =
                        rec.type === 'formula'
                          ? msg.get('plan.type_formula')
                          : rec.type === 'perio'
                            ? msg.get('plan.type_perio')
                            : msg.get('plan.type_psr');
                      return (
                        <label
                          key={rec.id}
                          className={`flex items-center justify-between gap-2 p-2.5 rounded-lg border cursor-pointer transition ${
                            checked
                              ? 'border-teal-500 bg-teal-50/70'
                              : 'border-slate-200 bg-white hover:bg-slate-50'
                          }`}
                        >
                          <div className="flex items-center gap-2.5 min-w-0">
                            <input
                              type="checkbox"
                              checked={checked}
                              onChange={() => toggleTreatmentRecord(rec.id)}
                              className="rounded border-slate-300 text-teal-600 focus:ring-teal-500"
                            />
                            <div className="min-w-0">
                              <div className="text-xs font-semibold text-slate-900 truncate">
                                {rec.stage_name || typeBadge}
                              </div>
                              {rec.treatment_date && (
                                <div className="text-[11px] text-slate-500">
                                  {msg.get('plan.date_view')}: {rec.treatment_date}
                                </div>
                              )}
                            </div>
                          </div>
                          <span className="shrink-0 text-[10px] font-semibold px-2 py-0.5 rounded bg-white border border-slate-200 text-slate-700">
                            {typeBadge}
                          </span>
                        </label>
                      );
                    })}
                  </div>
                )}
              </div>

              <div className="border border-slate-200 rounded-xl p-4 bg-slate-50/50 space-y-2.5">
                <div className="flex items-center justify-between">
                  <h4 className="font-semibold text-xs text-slate-800">
                    {msg.get('plan.patient_docs')}
                  </h4>
                  <span className="text-[11px] font-semibold px-2 py-0.5 rounded-full bg-teal-100 text-teal-800">
                    {selectedDocumentIds.length} {msg.get('plan.attach')}
                  </span>
                </div>
                <p className="text-[11px] text-slate-500">{msg.get('plan.non_required_docs')}:</p>

                {documentsData.length === 0 ? (
                  <div className="rounded-lg border border-slate-200 bg-white p-3 text-xs text-slate-500">
                    {msg.get('plan.empty_docs')}.
                  </div>
                ) : (
                  <div className="space-y-2 max-h-48 overflow-y-auto pr-1">
                    {documentsData.map((doc) => {
                      const checked = selectedDocumentIds.includes(doc.id);
                      const catLabel = DOC_CATEGORY_LABELS[doc.category] || doc.category;
                      const displayTitle = doc.note?.trim() || doc.original_name;
                      return (
                        <label
                          key={doc.id}
                          className={`flex items-center justify-between gap-2 p-2.5 rounded-lg border cursor-pointer transition ${
                            checked
                              ? 'border-teal-500 bg-teal-50/70'
                              : 'border-slate-200 bg-white hover:bg-slate-50'
                          }`}
                        >
                          <div className="flex items-center gap-2.5 min-w-0">
                            <input
                              type="checkbox"
                              checked={checked}
                              onChange={() => toggleDocumentRecord(doc.id)}
                              className="rounded border-slate-300 text-teal-600 focus:ring-teal-500"
                            />
                            <div className="min-w-0 max-w-[200px]">
                              {doc.url && (
                                <img
                                  width={100}
                                  src={doc.url}
                                  className="w-full h-full object-cover"
                                  alt={doc.category}
                                />
                              )}
                              <div className="text-xs font-semibold text-slate-900 truncate">
                                {displayTitle}
                              </div>
                              <div className="text-[11px] text-slate-500 truncate">
                                {doc.original_name}
                                {doc.tooth ? ` · Локалізація: ${doc.tooth}` : ''}
                              </div>
                            </div>
                          </div>
                          <span className="shrink-0 text-[10px] font-semibold px-2 py-0.5 rounded bg-white border border-slate-200 text-slate-700">
                            {catLabel}
                          </span>
                        </label>
                      );
                    })}
                  </div>
                )}
              </div>
            </div>
          </section>

          {/* КРОК 3 */}
          <section className="bg-white rounded-xl border border-slate-200 p-5 shadow-xs space-y-4">
            <div className="flex items-center justify-between pb-3 border-b border-slate-100">
              <div className="flex items-center gap-2.5">
                <span className="w-6 h-6 rounded-full bg-teal-600 text-white font-mono text-xs flex items-center justify-center font-bold">
                  3
                </span>
                <div>
                  <h3 className="text-sm font-bold text-slate-900">
                    {msg.get('plan.clinic_stages')}
                  </h3>
                  <p className="text-xs text-slate-500">{msg.get('plan.data_stages')}</p>
                </div>
              </div>

              <button
                type="button"
                onClick={openNewStageModal}
                className="px-4 py-2 rounded-lg bg-teal-600 hover:bg-teal-700 text-white text-xs font-semibold transition"
              >
                + {msg.get('plan.add_stage')}
              </button>
            </div>

            {stages.length === 0 ? (
              <div className="rounded-xl border border-dashed border-slate-300 bg-slate-50/70 py-10 px-4 text-center space-y-2">
                <div className="text-sm font-semibold text-slate-700">
                  {msg.get('plan.not_added_stages')}
                </div>
                <p className="text-xs text-slate-500 max-w-md mx-auto">
                  {msg.get('plan.full_stage_description')}
                </p>
              </div>
            ) : (
              <div className="space-y-3">
                {stages.map((stage, idx) => {
                  const stageSum = stage.items.reduce(
                    (acc, item) => acc + item.unitPrice * item.quantity,
                    0
                  );
                  return (
                    <div
                      key={stage.id}
                      className="rounded-xl border border-slate-200 overflow-hidden"
                    >
                      <div className="bg-slate-50 px-4 py-3 border-b border-slate-200 flex flex-wrap items-center justify-between gap-2">
                        <div className="flex items-center gap-2 flex-wrap">
                          <span className="px-2 py-0.5 bg-teal-600 text-white text-[11px] font-bold rounded uppercase">
                            Етап {idx + 1}
                          </span>
                          <span className="text-sm font-bold text-slate-900">{stage.title}</span>
                          {stage.teeth.length > 0 && (
                            <span className="text-xs font-mono px-2 py-0.5 bg-white text-teal-800 border border-teal-200 rounded">
                              {stage.teeth.map((t) => `#${t}`).join(', ')}
                            </span>
                          )}
                        </div>

                        <div className="flex items-center gap-3">
                          <span className="font-mono text-sm font-bold text-teal-800">
                            {stageSum.toFixed(2)} грн
                          </span>
                          <button
                            type="button"
                            onClick={() => openEditStageModal(stage)}
                            className="text-xs font-semibold text-teal-700 hover:underline"
                          >
                            {msg.get('plan.edit')}
                          </button>
                          <button
                            type="button"
                            onClick={() => removeStage(stage.id)}
                            className="text-xs font-semibold text-rose-600 hover:underline"
                          >
                            {msg.get('plan.remove')}
                          </button>
                        </div>
                      </div>

                      <div className="p-4">
                        {stage.items.length === 0 ? (
                          <p className="text-xs text-slate-400">{msg.get('plan.empty_price')}.</p>
                        ) : (
                          <div className="divide-y divide-slate-100">
                            {stage.items.map((item, i) => (
                              <div
                                key={`${item.serviceId}-${i}`}
                                className="py-2 first:pt-0 last:pb-0 flex items-center justify-between text-xs"
                              >
                                <span className="font-medium text-slate-800">
                                  {item.name}
                                  {item.toothCode ? ` (#${item.toothCode})` : ''}
                                </span>
                                <span className="font-semibold text-slate-900">
                                  {item.quantity} × {item.unitPrice.toFixed(2)} грн ={' '}
                                  {(item.quantity * item.unitPrice).toFixed(2)} грн
                                </span>
                              </div>
                            ))}
                          </div>
                        )}
                      </div>
                    </div>
                  );
                })}
              </div>
            )}

            <div className="flex items-center justify-between pt-3 border-t border-slate-100 text-sm">
              <span className="text-slate-600">{msg.get('plan.plan_amount')}:</span>
              <span className="font-mono text-base font-extrabold text-teal-800">
                {planTotal.toFixed(2)}
              </span>
            </div>
          </section>
        </div>

        <StickyFormFooter
          backUrl={`/patient/${patientData?.id}`}
          backLabel={msg.get('plan.back') || 'Повернутись'}
          saveLabel={msg.get('plan.save') || 'Зберегти'}
          processingLabel="Збереження..."
          successMessage={msg.get('plan.saved') || 'Збережено успішно!'}
          processing={processing}
          recentlySuccessful={recentlySuccessful}
          onSave={submit}
        />
      </div>

      {/* Попап створення / редагування етапу */}
      {isStageModalOpen && (
        <div className="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 p-4">
          <div className="w-full max-w-4xl rounded-2xl bg-white border border-slate-200 shadow-xl overflow-hidden max-h-[90vh] flex flex-col treatment-etap-win">
            <div className="flex items-center justify-between px-6 py-4 border-b border-slate-200">
              <div>
                <h4 className="text-base font-bold text-slate-900">
                  {editingStageId ? msg.get('plan.edit_stage') : msg.get('plan.add_stage')}
                </h4>
                <p className="text-xs text-slate-500">{msg.get('plan.select_services')}</p>
              </div>
              <button
                type="button"
                onClick={() => setIsStageModalOpen(false)}
                className="text-xs font-semibold text-slate-500 hover:text-slate-800"
              >
                {msg.get('plan.close')}
              </button>
            </div>

            <div className="p-6 overflow-y-auto space-y-5">
              <div className="space-y-2">
                <label className="block text-xs font-semibold text-slate-700">
                  {msg.get('plan.stage_title_name')} <span className="text-rose-500">*</span>
                </label>
                <input
                  type="text"
                  value={stageTitle}
                  onChange={(e) => setStageTitle(e.target.value)}
                  placeholder={msg.get('plan.stage_title_placeholder')}
                  className="w-full rounded-lg border-slate-300 text-sm font-medium focus:border-teal-500 focus:ring-teal-500"
                />
                <div className="flex flex-wrap gap-1.5">
                  {STAGE_TITLE_PRESETS.map((presetTitle) => (
                    <button
                      key={presetTitle}
                      type="button"
                      onClick={() => setStageTitle(presetTitle)}
                      className="text-[11px] px-2.5 py-1 rounded bg-slate-100 hover:bg-slate-200 text-slate-700 font-medium transition"
                    >
                      {presetTitle}
                    </button>
                  ))}
                </div>
              </div>

              <div className="rounded-xl border border-slate-200 bg-slate-50/50 p-3.5 space-y-2">
                <div className="flex flex-wrap items-center justify-between gap-2 text-xs">
                  <div className="flex items-center gap-2.5">
                    <span className="font-semibold text-slate-700">
                      {msg.get('plan.stage_title_teeth')}:
                    </span>
                    <div className="inline-flex rounded-lg border border-slate-200 bg-white p-0.5">
                      <button
                        type="button"
                        onClick={() => setDentitionMode('adult')}
                        className={`px-2.5 py-1 rounded-md text-[11px] font-semibold transition ${
                          dentitionMode === 'adult'
                            ? 'bg-teal-600 text-white'
                            : 'text-slate-600 hover:text-slate-900'
                        }`}
                      >
                        {msg.get('plan.t_adalt')}
                      </button>
                      <button
                        type="button"
                        onClick={() => setDentitionMode('child')}
                        className={`px-2.5 py-1 rounded-md text-[11px] font-semibold transition ${
                          dentitionMode === 'child'
                            ? 'bg-teal-600 text-white'
                            : 'text-slate-600 hover:text-slate-900'
                        }`}
                      >
                        {msg.get('plan.t_child') || 'Дитячі'}
                      </button>
                    </div>
                  </div>

                  <span className="text-teal-700 font-medium">
                    {stageTeeth.length > 0
                      ? `${msg.get('plan.selected')}: ${stageTeeth.map((t) => `#${t}`).join(', ')}`
                      : msg.get('plan.non_selected_teeth')}
                  </span>
                </div>

                <div className="grid greed-popup-tooth gap-1 text-center font-mono text-xs">
                  {upperTeethList.map((tooth) => {
                    const active = stageTeeth.includes(tooth);
                    return (
                      <button
                        key={tooth}
                        type="button"
                        onClick={() => toggleStageTooth(tooth)}
                        className={`p-1.5 rounded border transition ${
                          active
                            ? 'border-teal-600 bg-teal-600 text-white font-bold'
                            : 'border-slate-200 bg-white text-slate-700 hover:border-teal-400'
                        }`}
                      >
                        {tooth}
                      </button>
                    );
                  })}
                </div>

                <div className="grid greed-popup-tooth gap-1 text-center font-mono text-xs">
                  {lowerTeethList.map((tooth) => {
                    const active = stageTeeth.includes(tooth);
                    return (
                      <button
                        key={tooth}
                        type="button"
                        onClick={() => toggleStageTooth(tooth)}
                        className={`p-1.5 rounded border transition ${
                          active
                            ? 'border-teal-600 bg-teal-600 text-white font-bold'
                            : 'border-slate-200 bg-white text-slate-700 hover:border-teal-400'
                        }`}
                      >
                        {tooth}
                      </button>
                    );
                  })}
                </div>
              </div>

              <div className="space-y-1.5">
                <span className="block text-xs font-semibold text-slate-700">
                  {msg.get('plan.stage_services_title')}:
                </span>
                <div className="grid grid-cols-1 md:grid-cols-12 rounded-xl border border-slate-200 overflow-hidden max-h-[200px] overflow-y-scroll">
                  <div className="md:col-span-4 bg-slate-50 border-b md:border-b-0 md:border-r border-slate-200 p-2 space-y-1">
                    {priceCategories.map((cat) => {
                      const active = activeCategoryId === cat.id;
                      const totalInCat = services[cat.id]?.length ?? 0;
                      const selectedCount = stageItems.filter(
                        (i) => i.categoryId === cat.id
                      ).length;
                      return (
                        <button
                          key={cat.id}
                          type="button"
                          onClick={() => setActiveCategoryId(cat.id)}
                          className={`w-full flex items-center justify-between gap-2 px-3 py-2 rounded-lg text-left text-xs font-medium transition ${
                            active
                              ? 'bg-teal-600 text-white'
                              : 'text-slate-700 hover:bg-slate-200/70'
                          }`}
                        >
                          <span>{cat.name}</span>
                          <span
                            className={`px-1.5 py-0.5 rounded text-[10px] font-bold ${
                              active
                                ? 'bg-teal-700 text-white'
                                : selectedCount > 0
                                  ? 'bg-teal-100 text-teal-800'
                                  : 'bg-slate-200 text-slate-700'
                            }`}
                          >
                            {selectedCount > 0 ? `${selectedCount} / ${totalInCat}` : totalInCat}
                          </span>
                        </button>
                      );
                    })}
                  </div>

                  <div className="md:col-span-8 bg-white p-3 divide-y divide-slate-100 max-h-64 overflow-y-auto">
                    {currentCategoryServices.length === 0 ? (
                      <div className="py-8 text-center text-xs text-slate-400">
                        {msg.get('plan.empty_category')}
                      </div>
                    ) : (
                      currentCategoryServices.map((srv) => (
                        <div
                          key={srv.id}
                          className="py-2.5 first:pt-0 last:pb-0 flex items-center justify-between gap-3"
                        >
                          <div className="min-w-0">
                            <div className="text-xs font-semibold text-slate-900">{srv.name}</div>
                            <div className="text-[11px] text-slate-500">
                              {srv.duration ? `${srv.duration} хв · ` : ''}
                              {Number(srv.price).toFixed(2)} грн
                            </div>
                          </div>
                          <button
                            type="button"
                            onClick={() => addServiceToStage(srv)}
                            className="shrink-0 px-2.5 py-1 rounded-lg border border-teal-600 text-teal-700 hover:bg-teal-600 hover:text-white text-xs font-semibold transition"
                          >
                            + {msg.get('plan.add')}
                          </button>
                        </div>
                      ))
                    )}
                  </div>
                </div>
              </div>

              {stageItems.length > 0 && (
                <div className="rounded-xl border border-slate-200 bg-slate-50 p-3.5 space-y-2">
                  <div className="text-xs font-semibold text-slate-700">
                    {msg.get('plan.selected_stage_services')} ({stageItems.length}):
                  </div>
                  <div className="space-y-1.5">
                    {stageItems.map((item) => (
                      <div
                        key={item.serviceId}
                        className="flex items-center justify-between gap-2 bg-white px-3 py-2 rounded-lg border border-slate-200 text-xs"
                      >
                        <span className="font-medium text-slate-800">{item.name}</span>
                        <div className="flex items-center gap-2 shrink-0">
                          <button
                            type="button"
                            onClick={() => updateStageServiceQty(item.serviceId, -1)}
                            className="w-6 h-6 rounded border border-slate-300 font-bold text-slate-700 hover:bg-slate-100"
                          >
                            -
                          </button>
                          <span className="w-5 text-center font-semibold">{item.quantity}</span>
                          <button
                            type="button"
                            onClick={() => updateStageServiceQty(item.serviceId, 1)}
                            className="w-6 h-6 rounded border border-slate-300 font-bold text-slate-700 hover:bg-slate-100"
                          >
                            +
                          </button>
                          <span className="w-24 text-right font-bold text-slate-900">
                            {(item.unitPrice * item.quantity).toFixed(2)} грн
                          </span>
                        </div>
                      </div>
                    ))}
                  </div>
                </div>
              )}
            </div>

            <div className="px-6 py-4 bg-slate-50 border-t border-slate-200 flex items-center justify-between">
              <div className="text-sm font-bold text-slate-900">
                {msg.get('plan.total_stage')}:{' '}
                <span className="text-teal-700 font-mono">{stageTotal.toFixed(2)} грн</span>
              </div>
              <div className="flex items-center gap-2.5">
                <button
                  type="button"
                  onClick={() => setIsStageModalOpen(false)}
                  className="px-4 py-2 rounded-lg border border-slate-300 bg-white text-xs font-semibold text-slate-700 hover:bg-slate-100"
                >
                  {msg.get('plan.cancel')}
                </button>
                <button
                  type="button"
                  onClick={handleSaveStage}
                  className="px-5 py-2 rounded-lg bg-teal-600 hover:bg-teal-700 text-xs font-semibold text-white"
                >
                  {msg.get('plan.save_stage')}
                </button>
              </div>
            </div>
          </div>
        </div>
      )}
    </AuthenticatedLayout>
  );
}