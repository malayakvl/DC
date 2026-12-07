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
import PeriodontitStage41 from './periodontit41';
import { excludeToothEffect } from '../../../Constants';

type ZoneKey = 'top' | 'right' | 'bottom' | 'left' | 'center';
type HalfZoneKey = 'top' | 'right' | 'bottom' | 'center';
type CommonZoneKey = 'left' | 'center' | 'right';

// ============================================================================
// ПОЗИЦИОНИРОВАНИЕ, РАЗМЕР И СДВИГ (41-й зуб)
// ============================================================================
const TOOTH_X = 954;
const LABEL_X = 995.49;
const LABEL_Y = 817;
const TOP_Y = 921;
const COMMON_Y = 1122;
const ARC_ANGLE = 1;

const COMMON_SCALE_X = 1.04;
const COMMON_SCALE_Y = 1.04;
const COMMON_OFFSET_X = -3;
const COMMON_OFFSET_Y = 0;

const TOP_SCALE = 1.06;
const TOP_OFFSET_X = 4;
const TOP_OFFSET_Y = 0;

// Правая половина верхнего вида нижнего центрального резца (локальная сетка 120x120, ось x = 60)
const HALF_CONTOUR_RIGHT =
  'M 60,36 C 67,36 73,40 79,47 C 85,54 92,58 93,63 C 94,68 90,72 83,75 C 75,78 68,79 60,79';

const HALF_CONTOUR_CLOSED = `${HALF_CONTOUR_RIGHT} L 60,36 Z`;

const HALF_INNER_RIGHT =
  'M 60,44 C 66,44 70,47 75,52 C 79,57 83,60 84,63 C 85,66 82,69 77,71 C 71,73 66,74 60,74';

const HALF_INNER_CLOSED = `${HALF_INNER_RIGHT} L 60,44 Z`;

const RIGHT_TOP_DIVIDERS: string[] = [
  'M 60,55 C 63,55 65,55.5 68,58',
  'M 68,58 L 75,52',
  'M 68,58 C 72.5,56.5 73,60.5 72,63.5',
  'M 72,63.5 L 81,69',
  'M 72,63.5 C 69,65.5 65,66 60,66',
];

// Интерактивные зоны правой половины верхнего вида
const RIGHT_TOP_ZONES: { key: HalfZoneKey; d: string }[] = [
  {
    key: 'top',
    d: 'M 60,44 C 66,44 70,47 75,52 L 68,58 C 65,55.5 63,55 60,55 Z',
  },
  {
    key: 'right',
    d: 'M 75,52 C 79,57 83,60 84,63 C 84.5,65 83.5,67 81,69 L 72,63.5 C 73,60.5 72.5,56.5 68,58 Z',
  },
  {
    key: 'bottom',
    d: 'M 81,69 C 79,70 78,70.6 77,71 C 71,73 66,74 60,74 L 60,66 C 65,66 69,65.5 72,63.5 Z',
  },
  {
    key: 'center',
    d: 'M 60,55 C 63,55 65,55.5 68,58 C 72.5,56.5 73,60.5 72,63.5 C 69,65.5 65,66 60,66 Z',
  },
];

// Боковой вид (локальная сетка 120x250): коронка и длинный тонкий корень 41-го зуба
const CENTRAL_INCISOR_CROWN =
  'M 32,4 C 46,4 66,4 89,4.5 C 92,5 94,7 94,10 C 95,26 94.5,43 92,59 C 90,72 86,85 82,96 C 79,105 75,112 67,116 C 59,120 49,120 42,115 C 36,111 33,105 31,98 C 28,83 27,65 28,46 C 28.5,32 29.5,18 32,4 Z';

const CENTRAL_INCISOR_ROOT =
  'M 31,98 C 33,105 36,111 42,115 C 49,120 59,120 67,116 C 75,112 79,105 82,96 C 80,116 77,145 74,176 C 71,203 68,224 63,236 C 60,242 56,244 52,243 C 48,242 46,237 45,228 C 43,204 41,175 39,148 C 36,127 33,110 31,98 Z';

const COMMON_DIVIDERS: string[] = [
  'M 47,4 C 46,25 44,54 40,78 C 38,85 35,90 30,93',
  'M 75,4 C 74,28 73,56 72,82 C 71.5,91 72.5,96 76,101',
];

const COMMON_ZONES: { key: CommonZoneKey; d: string }[] = [
  {
    key: 'left',
    d: 'M 32,4 L 47,4 C 46,25 44,54 40,78 C 38,85 35,90 30,93 C 28,76 27.5,56 28.5,36 C 29,24 30,13 32,4 Z',
  },
  {
    key: 'center',
    d: 'M 47,4 L 75,4 C 74,28 73,56 72,82 C 71.5,91 72.5,96 76,101 C 73,109 69,114 62,117 C 54,120 45,118 39,112 C 34,107 31,101 30,93 C 35,90 38,85 40,78 C 44,54 46,25 47,4 Z',
  },
  {
    key: 'right',
    d: 'M 75,4 L 89,4.5 C 92,5 94,7 94,10 C 95,27 94,47 91,68 C 89.5,80 87,91 83,101 C 79,96 77.5,91 78,82 C 79,56 80,28 75,4 Z',
  },
];

export default function Tooth41() {
  const dispatch = useDispatch<any>();
  const [isHovered, setIsHovered] = useState(false);

  const diagnozis = useSelector(getDiagnosisSelector);
  const subDiagnozis = useSelector(getSubDiagnosisSelector);
  const teethDiagnozis = useSelector(getTeethDiagnozisSelector);
  const tooth41Diagnozis = teethDiagnozis?.tooth41 || {};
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
    e.stopPropagation();
    if (!toothPart) return;

    dispatch(setSelectedToothNumber(41));

    const current41 = { ...tooth41Diagnozis };
    let updated = false;

    if (diag === 'caries') {
      const cariesKey = `caries_${toothPart}`;
      current41[cariesKey] = !current41[cariesKey];
      current41.show = true;
      current41.active = true;
      updated = true;
    }

    if (diag === 'seal') {
      Object.assign(current41, getNextSealPatch(current41, toothPart));
      current41.show = true;
      current41.active = true;
      updated = true;
    }

    if (diag === 'wedge_shaped_defect') {
      if (wsDefectColor && current41.wedge_shaped_defect_color !== wsDefectColor) {
        current41.wedge_shaped_defect_color = wsDefectColor;
      } else {
        current41.wedge_shaped_defect_color = !current41.wedge_shaped_defect_color;
      }
      current41.show = true;
      current41.active = true;
      updated = true;
    }

    if (updated) {
      dispatch(
        setToothDiagnoze({
          ...teethDiagnozis,
          tooth41: current41,
        })
      );
    }
  };

  const showHideTopCommonView = (type: 'over' | 'leave') => {
    if (excludeToothEffect.includes(diagnozis)) return;

    const el41 = document.getElementById('TH-41');
    const el81 = document.getElementById('TH-81');
    if (!el41) return;

    if (type === 'over') {
      if (teethType === 'adult' && !tooth41Diagnozis.show) {
        el81?.classList.remove('f-tooth-active');
        el41.classList.add('f-tooth-active');
      }
    }

    if (type === 'leave') {
      if (teethType === 'adult' && !tooth41Diagnozis.show) {
        el41.classList.remove('f-tooth-active');
        if (teethDiagnozis?.tooth81?.show) {
          el81?.classList.add('f-tooth-active');
        }
      }
    }
  };

  const handleToothClick = () => {
    const nextTeeth = {
      ...teethDiagnozis,
      tooth41: { ...tooth41Diagnozis },
      ...(teethDiagnozis?.tooth81 ? { tooth81: { ...teethDiagnozis.tooth81 } } : {}),
    };

    if (excludeToothEffect.indexOf(diagnozis) < 0) {
      nextTeeth.tooth41.show = !nextTeeth.tooth41.show;
      if (nextTeeth.tooth81) {
        nextTeeth.tooth81.show = false;
      }
    }

    dispatch(setSelectedToothNumber(41));
    dispatch(setChangeDia(Math.random()));

    if (diagnozis) {
      const tDiaData = setupDiagnoze(
        41,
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

  const handleHover = (hover: boolean) => {
    if (
      !excludeToothEffect.includes(diagnozis) &&
      teethType === 'adult' &&
      !tooth41Diagnozis.show
    ) {
      setIsHovered(hover);
    }
  };

  const isAbsent = Boolean(tooth41Diagnozis.absent);
  const isImplant = Boolean(tooth41Diagnozis.implant);
  const isShaper = Boolean(tooth41Diagnozis.shaper);
  const isAbutment = Boolean(tooth41Diagnozis.abutment);
  const isStump = Boolean(tooth41Diagnozis.culttab);
  const hasCrown = Boolean(
    tooth41Diagnozis.temporary_crown ||
    tooth41Diagnozis.ceramic_crown ||
    tooth41Diagnozis.mceramic_crown ||
    tooth41Diagnozis.metalic_crown ||
    tooth41Diagnozis.zirconia_crown
  );
  const activeCrownColor =
    tooth41Diagnozis.ceramic_crown_color ||
    tooth41Diagnozis.mceramic_crown_color ||
    tooth41Diagnozis.metalic_crown_color ||
    tooth41Diagnozis.zirconia_crown_color ||
    '';

  // Разделительные линии зон показываем только в режимах кариеса и пломбы.
  // Наведение, выбор зуба и его активное состояние не должны включать разметку.
  const showZoneGrid = ['caries', 'seal'].includes(diagnozis);

  const getZoneClass = (key: string) => {
    const hasCaries = Boolean(tooth41Diagnozis[`caries_${key}`]);
    const hasSeal = Boolean(tooth41Diagnozis[`seal_${key}`]);
    const sealColor = tooth41Diagnozis[`seal_${key}_color`] || '';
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
  const commonTransform = `translate(${TOOTH_X + COMMON_OFFSET_X}, ${COMMON_Y + COMMON_OFFSET_Y}) rotate(${ARC_ANGLE} 60 125) translate(60, 125) scale(${COMMON_SCALE_X}, ${COMMON_SCALE_Y}) translate(-60, -125)`;
  // Правая половина верхнего вида + отзеркаленная левая половина через x = 60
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
              className={`${tooth41Diagnozis.change_color ? 'diagnoze' : ''}`}
              d={HALF_CONTOUR_CLOSED}
              fill="#ffffff"
              stroke="#c3cad5"
              strokeWidth="1.4"
            />
            <path d={HALF_INNER_CLOSED} fill="#fffbeb" stroke="#e5e7eb" strokeWidth="0.8" />
          </>
        )}

        {tooth41Diagnozis.tartar && (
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
            {RIGHT_TOP_ZONES.map(({ key, d }) => {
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

        {tooth41Diagnozis.vinir && (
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

        {!isImplant && !isShaper && !isStump && !isAbutment && showZoneGrid && (
          <g className="fissures" style={{ pointerEvents: 'none' }}>
            {RIGHT_TOP_DIVIDERS.map((d, idx) => (
              <path
                key={idx}
                onClick={() => alert('zoneClick')}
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
      <g id="41" className={`tooth-number-active ${teethType === 'child' ? 'hide-number' : ''}`}>
        <text
          transform={`matrix(1 0 0 1 ${LABEL_X} ${LABEL_Y})`}
          className={`st3 st4 st5 ${selectedTooth === 41 ? 'num-active' : ''}`}
        >
          41
        </text>
      </g>

      <g
        id="TH-41"
        className={`f-tooth-init ${(tooth41Diagnozis.show || allTeeth) && !isAbsent ? 'f-tooth-active' : ''} ${teethType}`}
        onClick={handleToothClick}
        onMouseEnter={() => handleHover(true)}
        onMouseLeave={() => handleHover(false)}
      >
        <g className={`underlay ${selectedTooth === 41 ? 'selected' : ''}`} pointerEvents="none">
          <defs>
            <mask
              id="underlay-top-mask-41"
              maskUnits="userSpaceOnUse"
              x="-50"
              y="-50"
              width="220"
              height="320"
              style={{ maskType: 'luminance' }}
            >
              <rect x="-50" y="-50" width="220" height="320" fill="white" />
              <path d={HALF_CONTOUR_CLOSED} style={{ fill: 'black', stroke: 'none' }} />
              <path
                d={HALF_CONTOUR_CLOSED}
                transform="translate(120, 0) scale(-1, 1)"
                style={{ fill: 'black', stroke: 'none' }}
              />
            </mask>
            <mask
              id="underlay-common-mask-41"
              maskUnits="userSpaceOnUse"
              x="-50"
              y="-50"
              width="220"
              height="320"
              style={{ maskType: 'luminance' }}
            >
              <rect x="-50" y="-50" width="220" height="320" fill="white" />
              <path d={CENTRAL_INCISOR_CROWN} style={{ fill: 'black', stroke: 'none' }} />
              <path d={CENTRAL_INCISOR_ROOT} style={{ fill: 'black', stroke: 'none' }} />
            </mask>
          </defs>
          <g transform={topTransform} mask="url(#underlay-top-mask-41)">
            <path
              d={`${HALF_CONTOUR_RIGHT} C 52,79 45,78 37,75 C 30,72 26,68 27,63 C 28,58 35,54 41,47 C 47,40 53,36 60,36 Z`}
            />
          </g>
          <g transform={commonTransform} mask="url(#underlay-common-mask-41)">
            <path d={CENTRAL_INCISOR_CROWN} />
            <path d={CENTRAL_INCISOR_ROOT} />
          </g>
        </g>

        {/* ВЕРХНИЙ ВИД: ПРАВАЯ ПОЛОВИНА + ОТЗЕРКАЛЕННАЯ ЛЕВАЯ */}
        <g
          className="top-view"
          transform={topTransform}
          style={{ visibility: isAbsent ? 'hidden' : 'inherit' }}
          onMouseOver={() => showHideTopCommonView('over')}
          onMouseLeave={() => showHideTopCommonView('leave')}
        >
          {renderOcclusalHalf(false)}
          {renderOcclusalHalf(true)}

          {tooth41Diagnozis.apex && (
            <circle cx="60" cy="60" r="8" fill="#e80808" fillOpacity="0.85" />
          )}

          {(isImplant || isShaper) && (
            <g className={isImplant ? 'implant' : 'shaper'}>
              <circle cx="60" cy="60" r="15.5" fill="#e5e7eb" stroke="#6b7280" strokeWidth="1.3" />
              <circle cx="60" cy="60" r="8.5" fill="#d1d5db" stroke="#4b5563" strokeWidth="1.1" />
              <circle cx="60" cy="60" r="3.6" fill="#4b5563" />
            </g>
          )}

          {isAbutment && (
            <g className="abutment">
              <circle cx="60" cy="60" r="16.5" fill="#e5e7eb" stroke="#6b7280" strokeWidth="1.2" />
              <circle cx="60" cy="60" r="7.5" fill="#6b7280" />
            </g>
          )}

          {tooth41Diagnozis.pin && (
            <g className="pin">
              <circle cx="60" cy="60" r="8" fill="#111827" />
            </g>
          )}

          {isStump && (
            <g className="stump">
              <circle cx="60" cy="60" r="15.5" fill="#e2e8f0" stroke="#64748b" strokeWidth="1.2" />
            </g>
          )}
        </g>

        {/* БОКОВОЙ ВИД */}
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
                className={`${tooth41Diagnozis.change_color ? 'diagnoze' : ''}`}
                d={CENTRAL_INCISOR_CROWN}
                fill="#ffffff"
              />
            )}
            {!isImplant && !isAbutment && !isShaper && (
              <path
                className={`change-color ${tooth41Diagnozis.change_color ? 'diagnoze' : ''}`}
                d={CENTRAL_INCISOR_ROOT}
                fill="#fde68a"
              />
            )}
          </g>

          <g className="pulp">
            {!isImplant && !isShaper && (
              <path
                className={`target top ${tooth41Diagnozis.channel_class || ''} ${
                  tooth41Diagnozis.pulpit ? 'pulpit' : ''
                } ${tooth41Diagnozis.periodontit ? 'periodontit' : ''}`}
                d="M 55,58 C 58,56 64,56 67,58 L 64,98 L 58,220 L 54,220 L 56,98 Z"
                fill="#fff"
              />
            )}
            <PeriodontitStage41 />
          </g>

          <g
            className="pin"
            style={{
              visibility: tooth41Diagnozis.pin ? 'inherit' : 'hidden',
              opacity: tooth41Diagnozis.pin ? 1 : 0,
            }}
          >
            <path
              d="M 56,64 L 65,64 L 59,188 L 55,188 Z"
              fill={tooth41Diagnozis.pin ? '#dbd9d3' : 'none'}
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
            <path d="M 55,96 L 66,96 L 59,188 L 55,188 Z" fill="#94a3b8" />
            <path d={CENTRAL_INCISOR_CROWN} fill="#e2e8f0" stroke="#64748b" strokeWidth="1.2" />
          </g>

          <g
            className="abutment hEmpty hIntact hRoot"
            style={{
              visibility: isAbutment ? 'inherit' : 'hidden',
              opacity: isAbutment ? 1 : 0,
            }}
          >
            <path d={CENTRAL_INCISOR_CROWN} fill="#e5e7eb" stroke="#6b7280" strokeWidth="1.2" />
            <path
              d="M 31,96 L 82,96 L 70,116 L 44,116 Z"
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
            <path d="M 46,74 C 53,70 69,70 76,74 L 72,116 L 48,116 Z" fill="#cbd5e1" />
          </g>

          <g
            className="implant"
            style={{
              visibility: isAbutment || isImplant || isShaper ? 'inherit' : 'hidden',
            }}
          >
            <path
              d="M 44,114 L 72,114 L 65,226 C 63,236 51,236 49,226 Z"
              fill="#d1d5db"
              stroke="#4b5563"
              strokeWidth="1.4"
            />
            {[132, 152, 172, 192, 212].map((y, idx) => (
              <line
                key={idx}
                x1="43"
                y1={y}
                x2="73"
                y2={y + 6}
                stroke="#4b5563"
                strokeWidth="1.5"
              />
            ))}
          </g>

          {!isStump && !isAbutment && !isImplant && !isShaper && (
            <g className="toutline">
              <path d={CENTRAL_INCISOR_CROWN} fill="none" stroke="#c3cad5" strokeWidth="1.4" />
              {showZoneGrid && (
                <g className="crown-dividers" style={{ pointerEvents: 'none' }}>
                  {COMMON_DIVIDERS.map((d, idx) => (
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
                d="M 30,88 C 47,98 67,98 84,88 L 81,104 C 65,114 47,114 32,102 Z"
                fill="transparent"
              />
              <path
                className={tooth41Diagnozis.cervical_caries ? 'cervical-caries' : ''}
                d="M 36,93 C 49,101 65,101 78,93 L 76,102 C 64,109 48,109 37,100 Z"
                fill="transparent"
              />
              <path
                className={[
                  tooth41Diagnozis.wedge_shaped_defect ? 'shaped-defect-stroke' : '',
                  tooth41Diagnozis.seal_cervical ? 'seal-cervical-stroke' : '',
                  tooth41Diagnozis.seal_cervical_color || '',
                ]
                  .filter(Boolean)
                  .join(' ')}
                d="M 36,93 C 49,101 65,101 78,93 L 76,102 C 64,109 48,109 37,100 Z"
                fill="none"
              />
            </g>
          )}

          <g
            className="tartar"
            style={{
              visibility: tooth41Diagnozis.tartar ? 'inherit' : 'hidden',
              opacity: tooth41Diagnozis.tartar ? 1 : 0,
            }}
          >
            <path
              d="M 28,84 C 47,96 67,96 86,84 L 83,108 C 65,119 47,119 30,106 Z"
              fill="#eab308"
              fillOpacity="0.65"
            />
          </g>

          {!isStump && !isAbutment && !isImplant && !isShaper && (
            <g className="header caries-filling">
              {COMMON_ZONES.map(({ key, d }) => (
                <g
                  key={key}
                  className="caries-filling"
                  onClick={(e: any) => setColordedPart(e, diagnozis, key)}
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
              visibility: tooth41Diagnozis.vinir ? 'inherit' : 'hidden',
              opacity: tooth41Diagnozis.vinir ? 1 : 0,
            }}
          >
            <path
              className={`vinir-fill ${vinirColor || ''}`}
              d={CENTRAL_INCISOR_CROWN}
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
              d={CENTRAL_INCISOR_CROWN}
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
