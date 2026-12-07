import React, { useState } from 'react';
import { useDispatch, useSelector } from 'react-redux';
import { setToothDiagnoze, setSelectedToothNumber, setChangeDia } from '../../../Redux/Formula';
import {
  getDiagnosisSelector,
  getSealColor1Selector,
  getSealColor2Selector,
  getSealColor3Selector,
  getSubDiagnosisSelector,
  getTeethDiagnozisSelector,
  getSealServicalColorSelector,
  getVinirColorSelector,
  getCeramicCrownColorSelector,
  getCeramicMCrownColorSelector,
  getMetalicCrownColorSelector,
  getZirconiaCrownColorSelector,
  teethTypeSelector,
  allTeethAdultSelector,
  getActiveToothNumberSelector,
} from '../../../Redux/Formula/selectors';
import setupDiagnoze from '../../../lib/tFunctions';
import PeriodontitStage44 from './periodontit44';
import { excludeToothEffect } from '../../../Constants';

type ZoneKey = 'top' | 'right' | 'bottom' | 'left' | 'center';
type HalfZoneKey = 'top' | 'right' | 'bottom' | 'center';
type PerioZoneKey = 'left' | 'right' | 'center' | 'bottom';

// ============================================================================
// ПОЗИЦИОНИРОВАНИЕ, РАЗМЕР И СДВИГ (43-й зуб — клык)
// ============================================================================
const TOOTH_X = 801;
const LABEL_X = 852;
const LABEL_Y = 817;
const TOP_Y = 928;
const COMMON_Y = 1134;
const ARC_ANGLE = 5.5;

const COMMON_SCALE_X = 1.22;
const COMMON_SCALE_Y = 1.45;
const COMMON_OFFSET_X = -4;
const COMMON_OFFSET_Y = 0;

const TOP_SCALE = 1.26;
const TOP_OFFSET_X = 15;
const TOP_OFFSET_Y = 0;

// Нижний клык уже и менее рельефен, чем верхний: в поперечном виде коронка
// округлая, с плавным переходом от вершины к шейке.
const HALF_CONTOUR_RIGHT = 'M 60,17 C 69,18 78,29 84,43 C 90,57 89,72 82,85 C 76,95 68,100 60,101';
const HALF_CONTOUR_CLOSED = `${HALF_CONTOUR_RIGHT} L 60,17 Z`;

const HALF_INNER_RIGHT = 'M 60,27 C 67,28 74,36 78,47 C 82,57 81,69 76,78 C 72,86 66,91 60,92';
const HALF_INNER_CLOSED = `${HALF_INNER_RIGHT} L 60,27 Z`;

// Мягкая линия центрального гребня вместо молярных фиссур.
const RIGHT_RIDGE_PATH = 'M 60,38 C 65,48 67,58 65,68';

// Разделители зон правой половины верхнего вида
const RIGHT_ZONE_DIVIDERS: string[] = [
  'M 60,39 C 63,39 66,42 69,49',
  'M 69,49 L 79,44',
  'M 69,49 C 73,55 73,63 70,71',
  'M 70,71 L 80,79',
  'M 70,71 C 67,75 64,77 60,77',
];

// Интерактивные зоны правой половины
const RIGHT_ZONES: { key: HalfZoneKey; d: string }[] = [
  {
    key: 'top',
    d: 'M 60,24 C 67,24 74,32 79,44 L 69,49 C 66,42 63,39 60,39 Z',
  },
  {
    key: 'right',
    d: 'M 79,44 C 84,55 85,68 80,79 L 70,71 C 73,63 73,55 69,49 Z',
  },
  {
    key: 'bottom',
    d: 'M 80,79 C 75,89 68,94 60,94 L 60,77 C 64,77 67,75 70,71 Z',
  },
  {
    key: 'center',
    d: 'M 60,39 C 63,39 66,42 69,49 C 73,55 73,63 70,71 C 67,75 64,77 60,77 Z',
  },
];

// Боковой вид нижнего клыка: узкая длинная коронка, умеренная вершина и
// тонкий единый корень с лёгким дистальным изгибом в апикальной трети.
const CANINE_CROWN =
  'M 27,45 C 31,31 40,20 52,13 C 57,10 61,11 65,16 C 75,26 87,34 93,47 C 97,58 96,69 92,79 L 88,86 C 71,92 49,92 32,86 L 27,79 C 22,68 21,56 27,45 Z';

// Додати поруч із LABIAL_RIDGE_PATH:
const CANINE_CROWN_RIDGE_PATHS = [
  // Ліва та права лінії граней коронки до пришийкової лінії
  'M 38,28 C 35,43 35,61 37,81',
  'M 82,28 C 85,43 85,61 83,81',
  // Поперечна лінія через середину коронки
  'M 36,60 C 51,65 69,65 84,60',
];

const CANINE_ROOT =
  'M 32,84 C 32,106 33,129 35,152 C 37,179 40,204 48,220 C 51,226 55,230 59,229 C 64,228 67,222 69,213 C 74,190 76,164 78,139 C 80,116 84,99 88,84 Z';

const ROOT_PULP_CONTOUR =
  'M 52,47 C 56,43 64,43 68,47 L 66,85 C 64,119 63,159 61,196 C 60,211 59,216 57,216 C 55,215 54,210 54,197 L 53,85 Z';

const LABIAL_RIDGE_PATH = 'M 58,16 C 57,31 59,48 59,71';
const CERVICAL_LINE_PATH = 'M 27,79 C 48,88 72,88 92,79';

const PERIO_ZONES: { key: PerioZoneKey; d: string }[] = [
  {
    key: 'left',
    d: 'M 21,42 C 17,54 18,67 23,79 L 36,72 C 33,61 33,49 37,38 Z',
  },
  {
    key: 'right',
    d: 'M 98,44 C 102,55 103,68 97,79 L 84,72 C 87,61 87,49 82,38 Z',
  },
  {
    key: 'center',
    d: 'M 37,38 C 48,27 71,27 82,38 L 84,72 C 68,77 52,77 36,72 Z',
  },
  {
    key: 'bottom',
    d: 'M 23,79 C 43,88 77,88 97,79 L 92,87 C 72,94 48,94 28,87 Z',
  },
];

export default function Tooth43() {
  const dispatch = useDispatch<any>();
  const [isHovered, setIsHovered] = useState(false);

  const diagnozis = useSelector(getDiagnosisSelector);
  const subDiagnozis = useSelector(getSubDiagnosisSelector);
  const teethDiagnozis = useSelector(getTeethDiagnozisSelector);
  const tooth43Diagnozis = teethDiagnozis?.tooth43 || {};
  const sealColor1 = useSelector(getSealColor1Selector);
  const sealColor2 = useSelector(getSealColor2Selector);
  const sealColor3 = useSelector(getSealColor3Selector);
  const wsDefectColor = useSelector(getSealServicalColorSelector);
  const vinirColor = useSelector(getVinirColorSelector);
  const ceramicCrownColor = useSelector(getCeramicCrownColorSelector);
  const mceramicCrownColor = useSelector(getCeramicMCrownColorSelector);
  const metalicCrownColor = useSelector(getMetalicCrownColorSelector);
  const zirconiaCrownColor = useSelector(getZirconiaCrownColorSelector);
  const teethType = useSelector(teethTypeSelector);
  const selectedTooth = useSelector(getActiveToothNumberSelector);
  const allTeeth = useSelector(allTeethAdultSelector);

  const getNextSealPatch = (currentState: Record<string, any>, part: ZoneKey) => {
    const activeKey = `seal_${part}`;
    const colorKey = `seal_${part}_color`;
    const palette = [sealColor1, sealColor2, sealColor3].filter(Boolean);
    const currentColor = currentState[colorKey];
    const nextColor = palette.find((c) => c !== currentColor);

    if (nextColor) {
      return {
        [activeKey]: true,
        [colorKey]: nextColor,
      };
    }

    return {
      [activeKey]: !currentState[activeKey],
    };
  };

  const setColordedPart = (e: React.MouseEvent, diag: string, toothPart: ZoneKey) => {
    // Клик по отдельной зоне не должен запускать общий обработчик выбора зуба.
    e.stopPropagation();
    if (!toothPart) return;

    dispatch(setSelectedToothNumber(43));

    const current43 = { ...tooth43Diagnozis };
    let updated = false;

    if (diag === 'caries') {
      const cariesKey = `caries_${toothPart}`;
      current43[cariesKey] = !current43[cariesKey];
      current43.show = true;
      current43.active = true;
      updated = true;
    }

    if (diag === 'seal') {
      Object.assign(current43, getNextSealPatch(current43, toothPart));
      current43.show = true;
      current43.active = true;
      updated = true;
    }

    if (diag === 'wedge_shaped_defect') {
      if (wsDefectColor && current43.wedge_shaped_defect_color !== wsDefectColor) {
        current43.wedge_shaped_defect_color = wsDefectColor;
      } else {
        current43.wedge_shaped_defect_color = !current43.wedge_shaped_defect_color;
      }
      current43.show = true;
      current43.active = true;
      updated = true;
    }

    if (updated) {
      dispatch(
        setToothDiagnoze({
          ...teethDiagnozis,
          tooth43: current43,
        })
      );
    }
  };

  const showHideTopCommonView = (type: 'over' | 'leave') => {
    if (excludeToothEffect.includes(diagnozis)) return;

    const el43 = document.getElementById('TH-43');
    const el83 = document.getElementById('TH-83');
    if (!el43) return;

    if (type === 'over') {
      if (teethType === 'adult' && !tooth43Diagnozis.show) {
        el83?.classList.remove('f-tooth-active');
        el43.classList.add('f-tooth-active');
      }
      if (teethType === 'child' && tooth43Diagnozis.show) {
        el83?.classList.add('f-tooth-active');
        el43.classList.remove('f-tooth-active');
      }
    }

    if (type === 'leave') {
      if (teethType === 'adult' && !tooth43Diagnozis.show) {
        el43.classList.remove('f-tooth-active');
        if (teethDiagnozis?.tooth83?.show) {
          el83?.classList.add('f-tooth-active');
        }
      }
      if (teethType === 'child' && tooth43Diagnozis.show) {
        el83?.classList.remove('f-tooth-active');
        el43.classList.add('f-tooth-active');
      }
    }
  };

  const handleToothClick = () => {
    const nextTeeth = {
      ...teethDiagnozis,
      tooth43: { ...tooth43Diagnozis },
      ...(teethDiagnozis?.tooth83 ? { tooth83: { ...teethDiagnozis.tooth83 } } : {}),
    };

    if (excludeToothEffect.indexOf(diagnozis) < 0) {
      nextTeeth.tooth43.show = !nextTeeth.tooth43.show;
      if (nextTeeth.tooth83) {
        nextTeeth.tooth83.show = false;
      }
    }

    dispatch(setSelectedToothNumber(43));
    dispatch(setChangeDia(Math.random()));

    if (diagnozis) {
      const tDiaData = setupDiagnoze(
        43,
        diagnozis,
        subDiagnozis,
        nextTeeth,
        dispatch,
        vinirColor,
        ceramicCrownColor,
        mceramicCrownColor,
        metalicCrownColor,
        zirconiaCrownColor,
        wsDefectColor
      );
      dispatch(setToothDiagnoze(tDiaData));
      return;
    }

    dispatch(setToothDiagnoze(nextTeeth));
  };

  const isAbsent = Boolean(tooth43Diagnozis.absent);
  const isImplant = Boolean(tooth43Diagnozis.implant);
  const isShaper = Boolean(tooth43Diagnozis.shaper);
  const isAbutment = Boolean(tooth43Diagnozis.abutment);
  const isStump = Boolean(tooth43Diagnozis.culttab);
  const hasCrown = Boolean(
    tooth43Diagnozis.temporary_crown ||
    tooth43Diagnozis.ceramic_crown ||
    tooth43Diagnozis.mceramic_crown ||
    tooth43Diagnozis.metalic_crown ||
    tooth43Diagnozis.zirconia_crown
  );
  const activeCrownColor =
    tooth43Diagnozis.ceramic_crown_color ||
    tooth43Diagnozis.mceramic_crown_color ||
    tooth43Diagnozis.metalic_crown_color ||
    tooth43Diagnozis.zirconia_crown_color ||
    '';

  // Линии зон отображаются только в режимах кариеса и пломбы.
  const showZoneGrid = ['caries', 'seal'].includes(diagnozis);

  const getZoneClass = (key: string) => {
    const hasCaries = Boolean(tooth43Diagnozis[`caries_${key}`]);
    const hasSeal = Boolean(tooth43Diagnozis[`seal_${key}`]);
    const sealColor = tooth43Diagnozis[`seal_${key}_color`] || '';
    return [
      'caries-shape',
      'target',
      `caries-${key}`,
      ['caries', 'seal'].includes(diagnozis) ? 'caries-stroke' : '',
      hasCaries ? 'caries-fill' : '',
      hasSeal ? `seal-fill ${sealColor}` : '',
    ]
      .filter(Boolean)
      .join(' ');
  };

  const topTransform = `translate(${TOOTH_X + TOP_OFFSET_X}, ${TOP_Y + TOP_OFFSET_Y}) rotate(${ARC_ANGLE} 60 60) translate(60, 60) scale(${TOP_SCALE}) translate(-60, -60)`;
  const commonTransform = `translate(${TOOTH_X + COMMON_OFFSET_X}, ${COMMON_Y + COMMON_OFFSET_Y}) rotate(${ARC_ANGLE} 60 110) translate(60, 110) scale(${COMMON_SCALE_X}, ${COMMON_SCALE_Y}) translate(-60, -110)`;

  const renderOcclusalHalf = (mirror: boolean) => {
    const mapZoneKey = (key: HalfZoneKey): ZoneKey => {
      if (mirror && key === 'right') return 'left';
      return key;
    };

    return (
      <g transform={mirror ? 'translate(120, 0) scale(-1, 1)' : undefined}>
        {!isImplant && !isShaper && !isStump && (
          <>
            <path
              className={`change-color1 ${tooth43Diagnozis.change_color ? 'diagnoze' : ''}`}
              d={HALF_CONTOUR_CLOSED}
              fill="#ffffff"
              stroke="#c3cad5"
              strokeWidth="1.4"
            />
            <path d={HALF_INNER_CLOSED} fill="#fffbeb" stroke="#e5e7eb" strokeWidth="0.8" />
          </>
        )}

        {tooth43Diagnozis.tartar && (
          <path
            d={HALF_CONTOUR_RIGHT}
            fill="none"
            stroke="#eab308"
            strokeWidth="4"
            strokeOpacity="0.6"
          />
        )}

        {!isImplant && !isShaper && !isStump && !isAbutment && (
          <g className="header caries-filling">
            {RIGHT_ZONES.map(({ key, d }) => {
              const targetPart = mapZoneKey(key);
              return (
                <g
                  key={key}
                  className="caries-filling"
                  onClick={(e) => setColordedPart(e, diagnozis, targetPart)}
                >
                  <path d={d} fill="transparent" />
                  <path className={getZoneClass(targetPart)} d={d} fill="transparent" />
                </g>
              );
            })}
          </g>
        )}

        {tooth43Diagnozis.vinir && (
          <g className="vinir">
            <path
              className={`vinir-fill ${vinirColor || ''}`}
              d={HALF_CONTOUR_CLOSED}
              fill="#f8fafc"
              fillOpacity="0.55"
              stroke="#94a3b8"
              strokeWidth="1.4"
            />
          </g>
        )}

        {hasCrown && (
          <g className="crown">
            <path
              className={`target temporary-crown crown-fill ${diagnozis || ''} ${activeCrownColor}`}
              d={HALF_CONTOUR_CLOSED}
              fillOpacity="0.45"
              stroke="#2563eb"
              strokeWidth="1.5"
            />
          </g>
        )}

        {!isImplant && !isShaper && !isStump && !isAbutment && (
          <g className="fissures" style={{ pointerEvents: 'none' }}>
            <path
              className={`fissure1 ${tooth43Diagnozis.fissure ? 'diagnoze' : ''}`}
              d={RIGHT_RIDGE_PATH}
              fill="none"
              stroke={tooth43Diagnozis.fissure ? '#475569' : '#cbd5e1'}
              strokeWidth={tooth43Diagnozis.fissure ? '2' : '0.75'}
              strokeLinecap="round"
              vectorEffect="non-scaling-stroke"
            />
            {showZoneGrid &&
              RIGHT_ZONE_DIVIDERS.map((d, idx) => (
                <path
                  key={idx}
                  d={d}
                  fill="none"
                  stroke="#9ea7b3"
                  strokeWidth="1"
                  strokeLinecap="round"
                  strokeLinejoin="round"
                  vectorEffect="non-scaling-stroke"
                />
              ))}
          </g>
        )}
      </g>
    );
  };

  return (
    <>
      <g id="43" className={`tooth-number-active ${teethType === 'child' ? 'hide-number' : ''}`}>
        <text
          transform={`matrix(1 0 0 1 ${LABEL_X} ${LABEL_Y})`}
          className={`st3 st4 st5 ${selectedTooth === 43 ? 'num-active' : ''}`}
        >
          43
        </text>
      </g>

      <g
        id="TH-43"
        className={`f-tooth-init ${(tooth43Diagnozis.show || allTeeth) && !isAbsent ? 'f-tooth-active' : ''} ${teethType}`}
        onClick={handleToothClick}
        onMouseEnter={() => setIsHovered(true)}
        onMouseLeave={() => setIsHovered(false)}
      >
        <g className={`underlay ${selectedTooth === 43 ? 'selected' : ''}`} pointerEvents="none">
          <defs>
            <mask id="underlay-top-mask-43" maskUnits="userSpaceOnUse"
                  x="-50" y="-50" width="220" height="320" style={{ maskType: 'luminance' }}>
              <rect x="-50" y="-50" width="220" height="320" fill="white" />
              <path d={HALF_CONTOUR_CLOSED} style={{ fill: 'black', stroke: 'none' }} />
              <path d={HALF_CONTOUR_CLOSED} transform="translate(120, 0) scale(-1, 1)"
                    style={{ fill: 'black', stroke: 'none' }} />
            </mask>
            <mask id="underlay-common-mask-43" maskUnits="userSpaceOnUse"
                  x="-50" y="-50" width="220" height="320" style={{ maskType: 'luminance' }}>
              <rect x="-50" y="-50" width="220" height="320" fill="white" />
              <path d={CANINE_CROWN} style={{ fill: 'black', stroke: 'none' }} />
              <path d={CANINE_ROOT} style={{ fill: 'black', stroke: 'none' }} />
            </mask>
          </defs>
          <g transform={topTransform} mask="url(#underlay-top-mask-43)">
            <path d={`${HALF_CONTOUR_RIGHT} C 52,100 44,95 38,85 C 31,72 30,57 36,43 C 42,29 51,18 60,17 Z`} />
          </g>
          <g transform={commonTransform} mask="url(#underlay-common-mask-43)">
            <path d={CANINE_CROWN} />
            <path d={CANINE_ROOT} />
          </g>
        </g>

        {/* ВЕРХНИЙ ВИД КЛЫКА: ПРАВАЯ ПОЛОВИНА + ОТЗЕРКАЛЕННАЯ ЛЕВАЯ */}
        <g
          className="top-view"
          transform={topTransform}
          style={{ visibility: isAbsent ? 'hidden' : 'inherit' }}
          onMouseOver={() => showHideTopCommonView('over')}
          onMouseLeave={() => showHideTopCommonView('leave')}
        >
          {renderOcclusalHalf(false)}
          {renderOcclusalHalf(true)}

          {tooth43Diagnozis.apex && (
            <circle cx="60" cy="60" r="10" fill="#e80808" fillOpacity="0.85" />
          )}

          {(isImplant || isShaper) && (
            <g className={isImplant ? 'implant' : 'shaper'}>
              <circle cx="60" cy="60" r="23" fill="#e5e7eb" stroke="#6b7280" strokeWidth="1.4" />
              <circle cx="60" cy="60" r="11.5" fill="#d1d5db" stroke="#4b5563" strokeWidth="1.2" />
              <circle cx="60" cy="60" r="4.8" fill="#4b5563" />
            </g>
          )}

          {isAbutment && (
            <g className="abutment">
              <circle cx="60" cy="60" r="25" fill="#e5e7eb" stroke="#6b7280" strokeWidth="1.3" />
              <circle cx="60" cy="60" r="10.5" fill="#6b7280" />
            </g>
          )}

          {tooth43Diagnozis.pin && (
            <g className="pin">
              <circle cx="60" cy="60" r="10" fill="#111827" />
            </g>
          )}

          {isStump && (
            <g className="stump">
              <circle cx="60" cy="60" r="23" fill="#e2e8f0" stroke="#64748b" strokeWidth="1.3" />
            </g>
          )}
        </g>

        {/* БОКОВОЙ ВИД КЛЫКА */}
        <g
          className="common-view"
          transform={commonTransform}
          style={{ visibility: isAbsent ? 'hidden' : 'inherit' }}
          onMouseOver={() => showHideTopCommonView('over')}
          onMouseLeave={() => showHideTopCommonView('leave')}
        >
          <g className="dentin">
            {!isImplant && !isShaper && (
              <path
                className={`change-color1 ${tooth43Diagnozis.change_color ? 'diagnoze' : ''}`}
                d={CANINE_CROWN}
                fill="#ffffff"
              />
            )}
            {!isImplant && !isAbutment && !isShaper && (
              <path
                className={`change-color ${tooth43Diagnozis.change_color ? 'diagnoze' : ''}`}
                d={CANINE_ROOT}
                fill="#fde68a"
              />
            )}
          </g>

          <g className="pulp">
            {!isImplant && !isShaper && (
              <path
                className={`target top ${tooth43Diagnozis.channel_class || ''} ${
                  tooth43Diagnozis.pulpit ? 'pulpit' : ''
                } ${tooth43Diagnozis.periodontit ? 'periodontit' : ''}`}
                d={ROOT_PULP_CONTOUR}
                fill="#fff"
              />
            )}
            <PeriodontitStage44 />
          </g>

          <g
            className="pin"
            style={{
              visibility: tooth43Diagnozis.pin ? 'inherit' : 'hidden',
              opacity: tooth43Diagnozis.pin ? 1 : 0,
            }}
          >
            <path
              d="M 56,56 L 64,56 L 61,176 L 58,176 Z"
              fill={tooth43Diagnozis.pin ? '#dbd9d3' : 'none'}
              stroke="#9ca3af"
              strokeWidth="1"
            />
          </g>

          <g
            className="stump"
            style={{
              visibility: isStump ? 'inherit' : 'hidden',
              opacity: isStump ? 1 : 0,
            }}
          >
            <path d="M 55,74 L 65,74 L 61,176 L 58,176 Z" fill="#94a3b8" />
            <path d={CANINE_CROWN} fill="#e2e8f0" stroke="#64748b" strokeWidth="1.2" />
          </g>

          <g
            className="abutment hEmpty hIntact hRoot"
            style={{
              visibility: isAbutment ? 'inherit' : 'hidden',
              opacity: isAbutment ? 1 : 0,
            }}
          >
            <path d={CANINE_CROWN} fill="#e5e7eb" stroke="#6b7280" strokeWidth="1.2" />
            <path
              d="M 28,80 L 92,80 L 77,98 L 43,98 Z"
              fill="#d1d5db"
              stroke="#4b5563"
              strokeWidth="1.2"
            />
          </g>

          <g
            className="shaper"
            style={{
              visibility: isShaper ? 'inherit' : 'hidden',
              opacity: isShaper ? 1 : 0,
            }}
          >
            <path d="M 46,52 C 53,46 67,46 74,52 L 71,86 L 49,86 Z" fill="#cbd5e1" />
          </g>

          <g
            className="implant"
            style={{
              visibility: isAbutment || isImplant || isShaper ? 'inherit' : 'hidden',
            }}
          >
            <path
              d="M 45,94 L 75,94 L 70,202 C 68,212 52,212 50,202 Z"
              fill="#d1d5db"
              stroke="#4b5563"
              strokeWidth="1.4"
            />
            {[112, 132, 152, 172].map((y, idx) => (
              <line
                key={idx}
                x1="44"
                y1={y}
                x2="76"
                y2={y + 6}
                stroke="#4b5563"
                strokeWidth="1.5"
              />
            ))}
          </g>

          {!isStump && !isAbutment && !isImplant && !isShaper && (
            <g className="toutline">
              <path d={CANINE_CROWN} fill="none" stroke="#c3cad5" strokeWidth="1.4" />
              <path
                d={CERVICAL_LINE_PATH}
                fill="none"
                stroke="#cbd5e1"
                strokeWidth="0.85"
                strokeLinecap="round"
                vectorEffect="non-scaling-stroke"
              />
              <path
                className="labial-ridge"
                d={LABIAL_RIDGE_PATH}
                fill="none"
                stroke="#cbd5e1"
                strokeWidth="0.75"
                strokeLinecap="round"
                vectorEffect="non-scaling-stroke"
              />
              {showZoneGrid && (
                <g className="cusp-ridges" style={{ pointerEvents: 'none' }}>
                  {CANINE_CROWN_RIDGE_PATHS.map((d, idx) => (
                    <path
                      key={idx}
                      d={d}
                      fill="none"
                      stroke="#9ea7b3"
                      strokeWidth="1"
                      strokeLinecap="round"
                      strokeLinejoin="round"
                      vectorEffect="non-scaling-stroke"
                    />
                  ))}
                </g>
              )}
            </g>
          )}

          {!isStump && !isAbutment && (
            <g className="wedge-shaped">
              <path
                d="M 25,74 C 46,86 74,86 95,74 L 91,88 C 72,96 48,96 29,88 Z"
                fill="transparent"
              />
              <path
                className={tooth43Diagnozis.cervical_caries ? 'cervical-caries' : ''}
                d="M 33,79 C 49,87 71,87 87,79 L 85,86 C 70,92 50,92 35,86 Z"
                fill="transparent"
              />
              <path
                className={[
                  tooth43Diagnozis.wedge_shaped_defect ? 'shaped-defect-stroke' : '',
                  tooth43Diagnozis.seal_cervical ? 'seal-cervical-stroke' : '',
                  tooth43Diagnozis.seal_cervical_color || '',
                ]
                  .filter(Boolean)
                  .join(' ')}
                d="M 33,79 C 49,87 71,87 87,79 L 85,86 C 70,92 50,92 35,86 Z"
                fill="none"
              />
            </g>
          )}

          <g
            className="tartar"
            style={{
              visibility: tooth43Diagnozis.tartar ? 'inherit' : 'hidden',
              opacity: tooth43Diagnozis.tartar ? 1 : 0,
            }}
          >
            <path
              d="M 23,72 C 46,84 74,84 97,72 L 94,92 C 74,101 46,101 26,92 Z"
              fill="#eab308"
              fillOpacity="0.65"
            />
          </g>

          {!isStump && !isAbutment && !isImplant && !isShaper && (
            <g className="header caries-filling">
              {PERIO_ZONES.map(({ key, d }) => (
                <g
                  key={key}
                  className={`caries-filling ${key === 'bottom' ? 'bottom' : ''}`}
                  onClick={(e) => setColordedPart(e, diagnozis, key)}
                >
                  <path d={d} fill="transparent" />
                  <path className={getZoneClass(key)} d={d} fill="transparent" />
                </g>
              ))}
            </g>
          )}

          <g
            className="vinir"
            style={{
              visibility: tooth43Diagnozis.vinir ? 'inherit' : 'hidden',
              opacity: tooth43Diagnozis.vinir ? 1 : 0,
            }}
          >
            <path
              className={`vinir-fill ${vinirColor || ''}`}
              d={CANINE_CROWN}
              fill="#f8fafc"
              fillOpacity="0.55"
              stroke="#94a3b8"
              strokeWidth="1.4"
            />
          </g>

          <g
            className="crown"
            style={{
              visibility: hasCrown ? 'inherit' : 'hidden',
              opacity: hasCrown ? 1 : 0,
            }}
          >
            <path
              className={`target temporary-crown crown-fill ${diagnozis || ''} ${activeCrownColor}`}
              d={CANINE_CROWN}
              fillOpacity="0.45"
              stroke="#2563eb"
              strokeWidth="1.5"
            />
          </g>
        </g>
      </g>
    </>
  );
}
