import React, { useEffect, useState } from 'react';
import { useDispatch, useSelector } from 'react-redux';
import {
  getActiveToothNumberSelector,
  getDiagnosisSelector,
  getTeethDiagnozisSelector,
} from '@/Redux/Formula/selectors';
import { setToothDiagnoze, setChangeDia, setToothDiagnozeNew } from '@/Redux/Formula';
import Lang from 'lang.js';
import lngFormula from '../../Lang/Formula/translation';
import { appLangSelector } from '@/Redux/Layout/selectors';

type SurfaceKey = 'top' | 'bottom' | 'left' | 'right' | 'center';

interface SurfaceZone {
  key: SurfaceKey;
  code: 'V' | 'L' | 'M' | 'D' | 'O';
  physicalKeys: string[]; // срабатывает и на EN, и на UA/RU раскладке
  title: string;
  subtitle: string;
  field: string;
}

export default function ToothSurfaceBar() {
  const dispatch = useDispatch<any>();
  const diagnozis = useSelector(getDiagnosisSelector);
  const selectedTooth = useSelector(getActiveToothNumberSelector);
  const teethDiagnozis = useSelector(getTeethDiagnozisSelector);
  const toothKey = selectedTooth ? `tooth${selectedTooth}` : null;
  const currentTooth = toothKey ? teethDiagnozis?.[toothKey] : null;
  const [currentZone, setCurrentZone] = useState('');
  const appLang = useSelector(appLangSelector);
  const msgFormula = new Lang({
    messages: lngFormula,
    locale: appLang,
  });
  const SURFACE_ZONES: SurfaceZone[] = [
    {
      key: 'top',
      code: 'V',
      physicalKeys: ['KeyV'],
      title: msgFormula.get('formula.zone_vest'),
      subtitle: 'Top / V',
      field: 'caries_top',
    },
    {
      key: 'bottom',
      code: 'L',
      physicalKeys: ['KeyL'],
      title: msgFormula.get('formula.zone_oral'),
      subtitle: 'Bottom / L',
      field: 'caries_bottom',
    },
    {
      key: 'left',
      code: 'M',
      physicalKeys: ['KeyM'],
      title: msgFormula.get('formula.zone_medial'),
      subtitle: 'Left / M',
      field: 'caries_left',
    },
    {
      key: 'right',
      code: 'D',
      physicalKeys: ['KeyD'],
      title: msgFormula.get('formula.zone_distal'),
      subtitle: 'Right / D',
      field: 'caries_right',
    },
    {
      key: 'center',
      code: 'O',
      physicalKeys: ['KeyO'],
      title: msgFormula.get('formula.zone_oclusal'),
      subtitle: 'Center / O',
      field: 'caries_center',
    },
  ];

  const toggleSurface = (zone: SurfaceZone) => {
    if (!toothKey || !currentTooth) return;
    setCurrentZone(currentZone === zone.key ? '' : zone.key);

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
      setToothDiagnozeNew({
        ...teethDiagnozis,
        [toothKey]: updatedTooth,
      })
    );
    dispatch(setChangeDia(Math.random()));
  };

  // const commitTooth = () => {
  //   console
  //   const newData = {
  //     ...teethDiagnozis,
  //     tooth48: nextTooth48,
  //   };
  //   dispatch(setToothDiagnozeNew(newData));
  // };

  const resetToothSurfaces = () => {
    if (!toothKey || !currentTooth) return;
    setCurrentZone('');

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
            {selectedTooth
              ? `${msgFormula.get('formula.tooth')} #${selectedTooth}`
              : msgFormula.get('formula.select_tooth')}
          </span>
          <span className="text-[11px] font-semibold text-slate-500 uppercase tracking-wider">
            {msgFormula.get('formula.zones')} (V / L / M / D / O)
          </span>
        </div>

        {selectedTooth && (
          <button
            type="button"
            onClick={resetToothSurfaces}
            className="text-[11px] text-slate-500 hover:text-rose-600 font-medium transition-colors"
          >
            {msgFormula.get('formula.unselect_tooth')}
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
              className={`caries-formula-button  ${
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
