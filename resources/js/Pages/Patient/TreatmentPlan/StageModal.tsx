import React, { useEffect, useMemo, useState } from 'react';
import Lang from 'lang.js';
import lngPlan from '../../../Lang/Plan/translation';
import { useSelector } from 'react-redux';
import { appLangSelector } from '../../../Redux/Layout/selectors';

export interface PriceCategory {
  id: number;
  name: string;
}

export interface PriceService {
  id: number;
  name: string;
  price: string | number;
  duration?: number;
  category_id?: number;
}

export interface StageServiceItem {
  serviceId: number;
  name: string;
  categoryId: number;
  duration?: number;
  unitPrice: number;
  quantity: number;
}

export interface StageDraft {
  id?: string | number;
  title: string;
  teeth: string[];
  items: StageServiceItem[];
}

interface StageModalProps {
  isOpen: boolean;
  onClose: () => void;
  onSave?: (stage: StageDraft) => void;
  initialStage?: StageDraft | null;
  priceCategories?: PriceCategory[];
  services?: Record<number, PriceService[]>;
  recommendedCategoryIds?: number[];
  defaultStageNumber?: number;
  processing?: boolean;
  currency?: string;
}



const ADULT_UPPER_TEETH = [
  '18',
  '17',
  '16',
  '15',
  '14',
  '13',
  '12',
  '11',
  '21',
  '22',
  '23',
  '24',
  '25',
  '26',
  '27',
  '28',
];
const ADULT_LOWER_TEETH = [
  '48',
  '47',
  '46',
  '45',
  '44',
  '43',
  '42',
  '41',
  '31',
  '32',
  '33',
  '34',
  '35',
  '36',
  '37',
  '38',
];

const CHILD_UPPER_TEETH = ['55', '54', '53', '52', '51', '61', '62', '63', '64', '65'];
const CHILD_LOWER_TEETH = ['85', '84', '83', '82', '81', '71', '72', '73', '74', '75'];

export default function StageModal({
  isOpen,
  onClose,
  onSave,
  initialStage = null,
  priceCategories = [],
  services = {},
  recommendedCategoryIds = [],
  defaultStageNumber = 1,
  processing = false,
  currency = 'грн',
}: StageModalProps) {
  const appLang = useSelector(appLangSelector);
  const msg = new Lang({ messages: lngPlan, locale: appLang });
  const [stageTitle, setStageTitle] = useState('');
  const [dentitionMode, setDentitionMode] = useState<'adult' | 'child'>('adult');
  const [stageTeeth, setStageTeeth] = useState<string[]>([]);
  const [stageItems, setStageItems] = useState<StageServiceItem[]>([]);
  const [activeCategoryId, setActiveCategoryId] = useState<number | null>(
    priceCategories[0]?.id ?? null
  );
  const STAGE_TITLE_PRESETS = [
    msg.get('plan.preset_review_diagnostic'),
    msg.get('plan.preset_profilactic'),
    msg.get('plan.preset_treatment_rest'),
    msg.get('plan.preset_endo'),
    msg.get('plan.preset_surgey'),
    msg.get('plan.preset_orto'),
  ];

  useEffect(() => {
    if (!isOpen) return;

    if (initialStage) {
      setStageTitle(initialStage.title || '');
      const hasChildTooth = (initialStage.teeth || []).some((t) =>
        [...CHILD_UPPER_TEETH, ...CHILD_LOWER_TEETH].includes(t)
      );
      setDentitionMode(hasChildTooth ? 'child' : 'adult');
      setStageTeeth([...(initialStage.teeth || [])]);
      setStageItems((initialStage.items || []).map((i) => ({ ...i })));
      setActiveCategoryId(priceCategories[0]?.id ?? null);
    } else {
      setStageTitle('');
      setDentitionMode('adult');
      setStageTeeth([]);
      setStageItems([]);
      const defaultCat =
        recommendedCategoryIds.find((id) => (services[id]?.length ?? 0) > 0) ??
        priceCategories[0]?.id ??
        null;
      setActiveCategoryId(defaultCat);
    }
  }, [isOpen, initialStage?.id]);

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

  const currentCategoryServices = useMemo(() => {
    if (!activeCategoryId) return [];
    return services[activeCategoryId] ?? [];
  }, [services, activeCategoryId]);

  const stageTotal = useMemo(
    () => stageItems.reduce((sum, item) => sum + item.unitPrice * item.quantity, 0),
    [stageItems]
  );

  if (!isOpen) return null;

  const upperTeethList = dentitionMode === 'adult' ? ADULT_UPPER_TEETH : CHILD_UPPER_TEETH;
  const lowerTeethList = dentitionMode === 'adult' ? ADULT_LOWER_TEETH : CHILD_LOWER_TEETH;

  const handleSubmit = () => {
    onSave?.({
      id: initialStage?.id,
      title: stageTitle.trim() || `Етап ${defaultStageNumber}`,
      teeth: stageTeeth,
      items: stageItems,
    });
  };

  return (
    <div className="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 p-4">
      <div className="w-full max-w-4xl rounded-2xl bg-white border border-slate-200 shadow-xl overflow-hidden max-h-[90vh] flex flex-col treatment-etap-win">
        <div className="flex items-center justify-between px-6 py-4 border-b border-slate-200">
          <div>
            <h4 className="text-base font-bold text-slate-900">
              {initialStage?.id ? msg.get('plan.edit_stage') : msg.get('plan.add_stage')}
            </h4>
            <p className="text-xs text-slate-500">{msg.get('plan.select_services')}</p>
          </div>
          <button
            type="button"
            onClick={onClose}
            disabled={processing}
            className="text-xs font-semibold text-slate-500 hover:text-slate-800 disabled:opacity-50"
          >
            {msg.get('plan.close')}
          </button>
        </div>

        <div className="p-6 overflow-y-auto space-y-5">
          {/* Назва етапу та швидкі пресети */}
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

          {/* Вибір зубів (FDI) + перемикач Дорослі / Дитячі */}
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
                        ? 'bg-[#105752] text-white'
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
                        ? 'bg-[#105752] text-white'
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
                        ? 'border-teal-600 bg-[#105752] text-white font-bold'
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
                        ? 'border-teal-600 bg-[#105752] text-white font-bold'
                        : 'border-slate-200 bg-white text-slate-700 hover:border-teal-400'
                    }`}
                  >
                    {tooth}
                  </button>
                );
              })}
            </div>
          </div>

          {/* Вибір послуг із прайсу */}
          <div className="space-y-1.5">
            <span className="block text-xs font-semibold text-slate-700">
              {msg.get('plan.stage_services_title')}:
            </span>
            <div className="grid grid-cols-1 md:grid-cols-12 rounded-xl border border-slate-200 overflow-hidden max-h-[220px]">
              <div className="md:col-span-4 bg-slate-50 border-b md:border-b-0 md:border-r border-slate-200 p-2 space-y-1 overflow-y-auto max-h-[220px]">
                {priceCategories.map((cat) => {
                  const active = activeCategoryId === cat.id;
                  const totalInCat = services[cat.id]?.length ?? 0;
                  const selectedCount = stageItems.filter((i) => i.categoryId === cat.id).length;
                  return (
                    <button
                      key={cat.id}
                      type="button"
                      onClick={() => setActiveCategoryId(cat.id)}
                      className={`w-full flex items-center justify-between gap-2 px-3 py-2 rounded-lg text-left text-xs font-medium transition ${
                        active ? 'bg-[#105752] text-white' : 'text-slate-700 hover:bg-slate-200/70'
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

              <div className="md:col-span-8 bg-white p-3 divide-y divide-slate-100 overflow-y-auto max-h-[220px]">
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
                          {Number(srv.price).toFixed(2)} {currency}
                        </div>
                      </div>
                      <button
                        type="button"
                        onClick={() => addServiceToStage(srv)}
                        className="shrink-0 px-2.5 py-1 rounded-lg border border-teal-600 text-teal-700 hover:bg-[#105752] hover:text-white text-xs font-semibold transition"
                      >
                        + {msg.get('plan.add')}
                      </button>
                    </div>
                  ))
                )}
              </div>
            </div>
          </div>

          {/* Обрані послуги в етапі */}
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
                        {(item.unitPrice * item.quantity).toFixed(2)} {currency}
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
            <span className="text-teal-700 font-mono">
              {stageTotal.toFixed(2)} {currency}
            </span>
          </div>
          <div className="flex items-center gap-2.5">
            <button
              type="button"
              onClick={onClose}
              disabled={processing}
              className="px-4 py-2 rounded-lg border border-slate-300 bg-white text-xs font-semibold text-slate-700 hover:bg-slate-100 disabled:opacity-50"
            >
              {msg.get('plan.cancel')}
            </button>
            <button
              type="button"
              onClick={handleSubmit}
              disabled={processing}
              className="px-5 py-2 rounded-lg bg-[#105752] hover:bg-teal-700 text-xs font-semibold text-white disabled:opacity-50"
            >
              {processing ? 'Збереження...' : msg.get('plan.save_stage')}
            </button>
          </div>
        </div>
      </div>
    </div>
  );
}
