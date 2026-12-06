import React, { useEffect } from 'react';
import { useDispatch, useSelector } from 'react-redux';
import {
  allTeethAdultSelector,
  getActiveToothNumberSelector,
  getDiagnosisSelector,
  // getSelectedToothNumberSelector, // проверь точное имя селектора выбранного зуба в Redux/Formula/selectors
  getTeethDiagnozisSelector,
} from '../../Redux/Formula/selectors';
import { setToothDiagnoze, setChangeDia } from '@/Redux/Formula';

type SurfaceKey = 'top' | 'bottom' | 'left' | 'right' | 'center';

interface SurfaceZone {
  key: SurfaceKey;
  code: 'V' | 'L' | 'M' | 'D' | 'O';
  physicalKeys: string[]; // срабатывает и на EN, и на UA/RU раскладке
  title: string;
  subtitle: string;
  field: string;
}

const SURFACE_ZONES: SurfaceZone[] = [
  {
    key: 'top',
    code: 'V',
    physicalKeys: ['KeyV'],
    title: 'Вестибулярна',
    subtitle: 'Top / V',
    field: 'caries_top',
  },
  {
    key: 'bottom',
    code: 'L',
    physicalKeys: ['KeyL'],
    title: 'Оральна',
    subtitle: 'Bottom / L',
    field: 'caries_bottom',
  },
  {
    key: 'left',
    code: 'M',
    physicalKeys: ['KeyM'],
    title: 'Медіальна',
    subtitle: 'Left / M',
    field: 'caries_left',
  },
  {
    key: 'right',
    code: 'D',
    physicalKeys: ['KeyD'],
    title: 'Дистальна',
    subtitle: 'Right / D',
    field: 'caries_right',
  },
  {
    key: 'center',
    code: 'O',
    physicalKeys: ['KeyO'],
    title: 'Оклюзійна',
    subtitle: 'Center / O',
    field: 'caries_center',
  },
];

export default function ToothSurfaceBar() {
  const dispatch = useDispatch<any>();
  const diagnozis = useSelector(getDiagnosisSelector);
  const selectedTooth = useSelector(getActiveToothNumberSelector);
  const teethDiagnozis = useSelector(getTeethDiagnozisSelector);

  const toothKey = selectedTooth ? `tooth${selectedTooth}` : null;
  const currentTooth = toothKey ? teethDiagnozis?.[toothKey] : null;

  const toggleSurface = (zone: SurfaceZone) => {
    if (!toothKey || !currentTooth) return;

    const nextZoneValue = !currentTooth[zone.field];
    const updatedTooth = {
      ...currentTooth,
      [zone.field]: nextZoneValue,
    };

    // Если хотя бы одна зона кариеса активна — ставим общий флаг caries = true
    const hasAnyCaries =
      updatedTooth.caries_top ||
      updatedTooth.caries_bottom ||
      updatedTooth.caries_left ||
      updatedTooth.caries_right ||
      updatedTooth.caries_center;

    updatedTooth.caries = Boolean(hasAnyCaries);

    dispatch(
      setToothDiagnoze({
        ...teethDiagnozis,
        [toothKey]: updatedTooth,
      })
    );
    dispatch(setChangeDia(Math.random()));
  };

  const resetToothSurfaces = () => {
    if (!toothKey || !currentTooth) return;

    dispatch(
      setToothDiagnoze({
        ...teethDiagnozis,
        [toothKey]: {
          ...currentTooth,
          caries: false,
          caries_top: false,
          caries_bottom: false,
          caries_left: false,
          caries_right: false,
          caries_center: false,
        },
      })
    );
    dispatch(setChangeDia(Math.random()));
  };

  // Хоткеи V / L / M / D / O по физическому коду клавиши (e.code)
  useEffect(() => {
    if (diagnozis !== 'caries') return;

    const handleKeyDown = (e: KeyboardEvent) => {
      const target = e.target as HTMLElement | null;
      const isInput =
        target?.tagName === 'INPUT' || target?.tagName === 'TEXTAREA' || target?.isContentEditable;

      if (isInput || e.ctrlKey || e.metaKey || e.altKey) return;

      const matchedZone = SURFACE_ZONES.find((z) => z.physicalKeys.includes(e.code));
      if (!matchedZone) return;

      e.preventDefault();
      toggleSurface(matchedZone);
    };

    window.addEventListener('keydown', handleKeyDown);
    return () => window.removeEventListener('keydown', handleKeyDown);
  }, [diagnozis, toothKey, currentTooth, teethDiagnozis]);

  if (diagnozis !== 'caries') return null;

  return (
    <div className="mt-2 p-2.5 bg-slate-50 border border-slate-200 rounded-xl">
      <div className="flex items-center justify-between mb-2">
        <div className="flex items-center gap-2">
          <span className="bg-emerald-50 text-teal-800 text-[11px] font-bold px-2 py-0.5 rounded-md border border-emerald-200">
            {selectedTooth ? `Зуб #${selectedTooth}` : 'Оберіть зуб'}
          </span>
          <span className="text-[11px] font-semibold text-slate-500 uppercase tracking-wider">
            Зони поверхні (V / L / M / D / O)
          </span>
        </div>

        {selectedTooth && (
          <button
            type="button"
            onClick={resetToothSurfaces}
            className="text-[11px] text-slate-500 hover:text-rose-600 font-medium transition-colors"
          >
            Скинути зуб
          </button>
        )}
      </div>

      <div className="grid grid-cols-2 sm:grid-cols-3 gap-1.5">
        {SURFACE_ZONES.map((zone) => {
          const isActive = Boolean(currentTooth?.[zone.field]);

          return (
            <button
              key={zone.key}
              type="button"
              disabled={!selectedTooth}
              onClick={() => toggleSurface(zone)}
              className={`flex items-center justify-between px-2.5 py-1.5 rounded-lg border text-left transition-all ${
                !selectedTooth
                  ? 'opacity-50 cursor-not-allowed bg-white border-slate-200'
                  : isActive
                    ? 'bg-rose-50 border-rose-400 shadow-2xs'
                    : 'bg-white border-slate-200 hover:border-slate-300'
              }`}
            >
              <div>
                <div className="text-xs font-bold text-slate-800 leading-tight">{zone.title}</div>
                <div className="text-[10px] text-slate-400 leading-tight mt-0.5">
                  {isActive ? 'Карієс' : zone.subtitle}
                </div>
              </div>

              <span
                className={`w-5 h-5 rounded-full flex items-center justify-center text-[10px] font-bold shrink-0 ${
                  isActive
                    ? 'bg-rose-500 text-white'
                    : 'bg-slate-100 text-slate-500 border border-slate-200'
                }`}
              >
                {zone.code}
              </span>
            </button>
          );
        })}
      </div>
    </div>
  );
}
