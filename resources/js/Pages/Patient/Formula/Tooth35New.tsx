import React from 'react';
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
import PeriodontitStage35 from './periodontit35';
import { excludeToothEffect } from '../../../Constants';

// Центральная вертикальная ось формулы (между 41 и 31)
const FORMULA_CENTER_X = 1049;
const LOCAL_WIDTH = 120;

// ============================================================================
// ПОЗИЦИОНИРОВАНИЕ, РАЗМЕР И СДВИГ (35-й зуб — зеркально от 45-го)
// ============================================================================
const TOOTH_X = FORMULA_CENTER_X * 2 - 650 - LOCAL_WIDTH; // зеркально от 625
const LABEL_X = FORMULA_CENTER_X * 2 - 727; // зеркально от 687
const LABEL_Y = 847; // было 842 — чуть ниже, вровень с линией подписей
const TOP_Y = 915;
const COMMON_Y = 1114;
const ARC_ANGLE = -7;

const COMMON_SCALE_X = 1.29; // ширина бокового вида (1 = базовый размер)
const COMMON_SCALE_Y = 1.3; // высота бокового вида
const COMMON_OFFSET_X = 10; // зеркальный сдвиг бокового вида (px)
const COMMON_OFFSET_Y = 0; // вертикальный сдвиг бокового вида (px)

const TOP_SCALE = 1.0; // масштаб верхнего вида
const TOP_OFFSET_X = -25; // зеркальный сдвиг верхнего вида (px)
const TOP_OFFSET_Y = 0; // вертикальный сдвиг верхнего вида (px)

// Верхний окклюзионный вид премоляра (сетка 120x120)
const PREMOLAR_OCCLUSAL_CONTOUR =
  'M 28,22 C 41,11 53,13 60,13 C 67,13 79,11 92,22 C 103,34 102,50 100,64 C 98,81 87,98 70,104 C 63,106 57,106 50,104 C 33,98 22,81 20,64 C 18,50 17,34 28,22 Z';

const PREMOLAR_OCCLUSAL_INNER =
  'M 36,30 C 46,22 54,23 60,23 C 66,23 74,22 84,30 C 92,39 91,51 90,62 C 88,75 79,88 66,93 C 62,94 58,94 54,93 C 41,88 32,75 30,62 C 29,51 28,39 36,30 Z';

const PREMOLAR_FISSURES = [
  'M 33,60 C 45,56 52,63 60,60 C 68,57 75,63 87,60',
  'M 60,34 C 57,46 63,52 60,60',
  'M 46,59 C 42,52 39,48 36,45',
  'M 74,60 C 78,53 81,49 84,46',
];

const OCCLUSAL_ZONES: { key: string; d: string }[] = [
  {
    key: 'top',
    d: 'M 36,30 C 46,22 54,23 60,23 C 66,23 74,22 84,30 L 73,42 C 65,39 55,39 47,42 Z',
  },
  {
    key: 'right',
    d: 'M 84,30 C 92,39 91,51 90,62 L 75,58 C 76,51 76,46 73,42 Z',
  },
  {
    key: 'bottom',
    d: 'M 90,62 C 88,75 79,88 66,93 C 62,94 58,94 54,93 L 56,76 C 63,77 69,75 75,58 Z',
  },
  {
    key: 'left',
    d: 'M 36,30 L 47,42 C 44,46 44,51 45,58 L 30,62 C 29,51 28,39 36,30 Z',
  },
  {
    key: 'center',
    d: 'M 47,42 C 55,39 65,39 73,42 C 76,46 76,51 75,58 C 69,75 63,77 56,76 L 45,58 C 44,51 44,46 47,42 Z',
  },
];

// Боковой вид премоляра (сетка 120x210): более узкая коронка и один длинный корень
const PREMOLAR_CROWN_CONTOUR =
  'M 23,22 C 33,10 49,11 57,17 C 59,19 61,19 63,17 C 71,11 87,10 97,22 C 104,34 103,52 99,67 L 94,82 C 74,90 46,90 26,82 L 21,67 C 17,52 16,34 23,22 Z';

const PREMOLAR_ROOT_CONTOUR =
  'M 26,80 L 31,172 C 33,195 45,204 56,202 C 66,200 72,186 76,158 L 94,80 Z';

const PERIO_ZONES: { key: string; d: string }[] = [
  {
    key: 'left',
    d: 'M 23,22 C 17,34 17,52 21,67 L 36,61 C 34,48 34,35 37,25 Z',
  },
  {
    key: 'right',
    d: 'M 97,22 C 103,34 103,52 99,67 L 84,61 C 86,48 86,35 83,25 Z',
  },
  {
    key: 'center',
    d: 'M 37,25 C 50,20 70,20 83,25 L 84,61 C 68,66 52,66 36,61 Z',
  },
  {
    key: 'bottom',
    d: 'M 21,67 C 41,78 79,78 99,67 L 94,82 C 74,90 46,90 26,82 Z',
  },
];

export default function Tooth35() {
  const dispatch = useDispatch<any>();
  const diagnozis = useSelector(getDiagnosisSelector);
  const subDiagnozis = useSelector(getSubDiagnosisSelector);
  const teethDiagnozis = useSelector(getTeethDiagnozisSelector);
  const tooth35Diagnozis = teethDiagnozis?.tooth35 || {};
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

  const cycleSealColor = (part: 'top' | 'right' | 'bottom' | 'left' | 'center') => {
    const activeKey = `seal_${part}` as const;
    const colorKey = `seal_${part}_color` as const;
    const palette = [sealColor1, sealColor2, sealColor3].filter(Boolean);
    const currentColor = tooth35Diagnozis[colorKey];

    const nextColor = palette.find((c) => c !== currentColor);
    if (nextColor) {
      tooth35Diagnozis[colorKey] = nextColor;
      tooth35Diagnozis[activeKey] = true;
    } else {
      tooth35Diagnozis[activeKey] = !tooth35Diagnozis[activeKey];
    }
  };

  const setColordedPart = (diag: string, toothPart = '') => {
    if (!toothPart || !teethDiagnozis?.tooth35) return;

    if (diag === 'caries') {
      const cariesKey = `caries_${toothPart}`;
      tooth35Diagnozis[cariesKey] = !tooth35Diagnozis[cariesKey];
      dispatch(setToothDiagnoze({ ...teethDiagnozis }));
    }

    if (diag === 'seal') {
      cycleSealColor(toothPart as 'top' | 'right' | 'bottom' | 'left' | 'center');
      dispatch(setToothDiagnoze({ ...teethDiagnozis }));
    }

    if (diag === 'wedge_shaped_defect') {
      if (wsDefectColor && tooth35Diagnozis.wedge_shaped_defect_color !== wsDefectColor) {
        tooth35Diagnozis.wedge_shaped_defect_color = wsDefectColor;
      } else {
        tooth35Diagnozis.wedge_shaped_defect_color = !tooth35Diagnozis.wedge_shaped_defect_color;
      }
      dispatch(setToothDiagnoze({ ...teethDiagnozis }));
    }
  };

  const showHideTopCommonView = (type: 'over' | 'leave') => {
    if (excludeToothEffect.includes(diagnozis)) return;

    const el35 = document.getElementById('TH-35');
    const el75 = document.getElementById('TH-75');
    if (!el35) return;

    if (type === 'over') {
      if (teethType === 'adult' && !tooth35Diagnozis.show) {
        el75?.classList.remove('f-tooth-active');
        el35.classList.add('f-tooth-active');
      }
      if (teethType === 'child' && tooth35Diagnozis.show) {
        el75?.classList.add('f-tooth-active');
        el35.classList.remove('f-tooth-active');
      }
    }

    if (type === 'leave') {
      if (teethType === 'adult' && !tooth35Diagnozis.show) {
        el35.classList.remove('f-tooth-active');
        if (teethDiagnozis?.tooth75?.show) {
          el75?.classList.add('f-tooth-active');
        }
      }
      if (teethType === 'child' && tooth35Diagnozis.show) {
        el75?.classList.remove('f-tooth-active');
        el35.classList.add('f-tooth-active');
      }
    }
  };

  const handleToothClick = () => {
    if (excludeToothEffect.indexOf(diagnozis) < 0) {
      tooth35Diagnozis.show = !tooth35Diagnozis.show;
      if (teethDiagnozis?.tooth75) {
        teethDiagnozis.tooth75.show = false;
      }
    }

    dispatch(setSelectedToothNumber(35));
    dispatch(setChangeDia(Math.random()));

    if (diagnozis) {
      const tDiaData = setupDiagnoze(
        35,
        diagnozis,
        subDiagnozis,
        teethDiagnozis,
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

    dispatch(setToothDiagnoze({ ...teethDiagnozis }));
  };

  const isAbsent = Boolean(tooth35Diagnozis.absent);
  const isImplant = Boolean(tooth35Diagnozis.implant);
  const isShaper = Boolean(tooth35Diagnozis.shaper);
  const isAbutment = Boolean(tooth35Diagnozis.abutment);
  const isStump = Boolean(tooth35Diagnozis.culttab);
  const hasCrown = Boolean(
    tooth35Diagnozis.temporary_crown ||
    tooth35Diagnozis.ceramic_crown ||
    tooth35Diagnozis.mceramic_crown ||
    tooth35Diagnozis.metalic_crown ||
    tooth35Diagnozis.zirconia_crown
  );
  const activeCrownColor =
    tooth35Diagnozis.ceramic_crown_color ||
    tooth35Diagnozis.mceramic_crown_color ||
    tooth35Diagnozis.metalic_crown_color ||
    tooth35Diagnozis.zirconia_crown_color ||
    '';

  const getZoneClass = (key: string) => {
    const hasCaries = Boolean(tooth35Diagnozis[`caries_${key}`]);
    const hasSeal = Boolean(tooth35Diagnozis[`seal_${key}`]);
    const sealColor = tooth35Diagnozis[`seal_${key}_color`] || '';
    return [
      'target',
      `caries-${key}`,
      ['caries', 'seal'].includes(diagnozis) ? 'caries-stroke' : '',
      hasCaries ? 'caries-fill' : '',
      hasSeal ? `seal-fill ${sealColor}` : '',
    ]
      .filter(Boolean)
      .join(' ');
  };

  const topTransform = `translate(${TOOTH_X + TOP_OFFSET_X}, ${TOP_Y + TOP_OFFSET_Y}) rotate(${ARC_ANGLE} 60 60) translate(60, 60) scale(${-TOP_SCALE}, ${TOP_SCALE}) translate(-60, -60)`;
  const commonTransform = `translate(${TOOTH_X + COMMON_OFFSET_X}, ${COMMON_Y + COMMON_OFFSET_Y}) rotate(${ARC_ANGLE} 60 105) translate(60, 105) scale(${-COMMON_SCALE_X}, ${COMMON_SCALE_Y}) translate(-60, -105)`;

  return (
    <>
      <g id="35" className={`tooth-number-active ${teethType === 'child' ? 'hide-number' : ''}`}>
        <text
          transform={`matrix(1 0 0 1 ${LABEL_X} ${LABEL_Y})`}
          className={`st3 st4 st5 ${selectedTooth === 35 ? 'num-active' : ''}`}
        >
          35
        </text>
      </g>

      <g
        id="TH-35"
        className={`f-tooth-init ${(tooth35Diagnozis.show || allTeeth) && !isAbsent ? 'f-tooth-active' : ''} ${teethType}`}
        onClick={handleToothClick}
      >
        <g
          className={`underlay ${selectedTooth === 35 ? 'selected' : ''}`}
          transform={commonTransform}
          onMouseOver={() => showHideTopCommonView('over')}
          onMouseLeave={() => showHideTopCommonView('leave')}
        >
          <path
            d="M 22,16 C 35,4 52,5 60,11 C 68,5 85,4 98,16 C 108,30 107,54 102,72 L 82,166 C 77,194 67,207 55,207 C 41,207 28,196 26,170 L 18,72 C 14,54 13,30 22,16 Z"
            fill="transparent"
          />
        </g>

        {/* ВЕРХНИЙ ОККЛЮЗИОННЫЙ ВИД */}
        <g
          className="top-view"
          transform={topTransform}
          style={{ visibility: isAbsent ? 'hidden' : 'inherit' }}
          onMouseOver={() => showHideTopCommonView('over')}
          onMouseLeave={() => showHideTopCommonView('leave')}
        >
          {!isImplant && !isShaper && !isStump && (
            <>
              <path
                className={`change-color1 ${tooth35Diagnozis.change_color ? 'diagnoze' : ''}`}
                d={PREMOLAR_OCCLUSAL_CONTOUR}
                fill="#ffffff"
                stroke="#8c939d"
                strokeWidth="1.4"
              />
              <path d={PREMOLAR_OCCLUSAL_INNER} fill="#fffbeb" stroke="#e5e7eb" strokeWidth="0.8" />
            </>
          )}

          {tooth35Diagnozis.apex && (
            <circle cx="60" cy="60" r="10" fill="#e80808" fillOpacity="0.85" />
          )}

          {(isImplant || isShaper) && (
            <g className={isImplant ? 'implant' : 'shaper'}>
              <circle cx="60" cy="60" r="24" fill="#e5e7eb" stroke="#6b7280" strokeWidth="1.4" />
              <circle cx="60" cy="60" r="12" fill="#d1d5db" stroke="#4b5563" strokeWidth="1.2" />
              <circle cx="60" cy="60" r="5" fill="#4b5563" />
            </g>
          )}

          {isAbutment && (
            <g className="abutment">
              <circle cx="60" cy="60" r="26" fill="#e5e7eb" stroke="#6b7280" strokeWidth="1.3" />
              <circle cx="60" cy="60" r="11" fill="#6b7280" />
            </g>
          )}

          {tooth35Diagnozis.pin && (
            <g className="pin">
              <circle cx="60" cy="60" r="10" fill="#111827" />
            </g>
          )}

          {isStump && (
            <g className="stump">
              <circle cx="60" cy="60" r="24" fill="#e2e8f0" stroke="#64748b" strokeWidth="1.3" />
            </g>
          )}

          {tooth35Diagnozis.tartar && (
            <path
              d={PREMOLAR_OCCLUSAL_CONTOUR}
              fill="none"
              stroke="#eab308"
              strokeWidth="4"
              strokeOpacity="0.6"
            />
          )}

          {!isImplant && !isShaper && !isStump && !isAbutment && (
            <g className="header caries-filling">
              {OCCLUSAL_ZONES.map(({ key, d }) => (
                <g
                  key={key}
                  className="caries-filling"
                  onClick={() => setColordedPart(diagnozis, key)}
                >
                  <path d={d} fill="transparent" />
                  <path className={getZoneClass(key)} d={d} fill="transparent" />
                </g>
              ))}
            </g>
          )}

          {tooth35Diagnozis.vinir && (
            <g className="vinir">
              <path
                className={`vinir-fill ${vinirColor || ''}`}
                d={PREMOLAR_OCCLUSAL_CONTOUR}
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
                d={PREMOLAR_OCCLUSAL_CONTOUR}
                fillOpacity="0.45"
                stroke="#2563eb"
                strokeWidth="1.5"
              />
            </g>
          )}

          {!isImplant && !isShaper && !isStump && !isAbutment && (
            <g className="fissures" style={{ pointerEvents: 'none' }}>
              {PREMOLAR_FISSURES.map((d, idx) => (
                <path
                  key={idx}
                  className={`fissure1 ${tooth35Diagnozis.fissure ? 'diagnoze' : ''}`}
                  d={d}
                  fill="none"
                  stroke={tooth35Diagnozis.fissure ? '#475569' : '#cbd5e1'}
                  strokeWidth={tooth35Diagnozis.fissure ? '2.2' : '0.85'}
                  strokeLinecap="round"
                  strokeLinejoin="round"
                  vectorEffect="non-scaling-stroke"
                />
              ))}
            </g>
          )}
        </g>

        {/* БОКОВОЙ ВИД (КОРОНКА + ОДИН ДЛИННЫЙ КОРЕНЬ) */}
        <g
          id="TH_35"
          className="common-view"
          transform={commonTransform}
          style={{ visibility: isAbsent ? 'hidden' : 'inherit' }}
          onMouseOver={() => showHideTopCommonView('over')}
          onMouseLeave={() => showHideTopCommonView('leave')}
        >
          <g className="dentin">
            {!isImplant && !isShaper && (
              <path
                className={` ${tooth35Diagnozis.change_color ? 'diagnoze' : ''}`}
                d={PREMOLAR_CROWN_CONTOUR}
                fill="#ffffff"
              />
            )}
            {!isImplant && !isAbutment && !isShaper && (
              <path
                className={`change-color ${tooth35Diagnozis.change_color ? 'diagnoze' : ''}`}
                d={PREMOLAR_ROOT_CONTOUR}
                fill="#fde68a"
              />
            )}
          </g>

          <g className="pulp">
            {!isImplant && !isShaper && (
              <path
                className={`target top ${tooth35Diagnozis.channel_class || ''} ${
                  tooth35Diagnozis.pulpit ? 'pulpit' : ''
                } ${tooth35Diagnozis.periodontit ? 'periodontit' : ''}`}
                d="M 46,52 C 53,47 67,47 74,52 L 71,86 L 63,174 L 57,174 L 49,86 Z"
                fill="transparent"
              />
            )}
            <PeriodontitStage35 />
          </g>

          <g
            className="pin"
            style={{
              visibility: tooth35Diagnozis.pin ? 'inherit' : 'hidden',
              opacity: tooth35Diagnozis.pin ? 1 : 0,
            }}
          >
            <path
              d="M 56,60 L 64,60 L 61,158 L 58,158 Z"
              fill={tooth35Diagnozis.pin ? '#dbd9d3' : 'none'}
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
            <path d="M 55,74 L 65,74 L 61,158 L 58,158 Z" fill="#94a3b8" />
            <path d={PREMOLAR_CROWN_CONTOUR} fill="#e2e8f0" stroke="#64748b" strokeWidth="1.2" />
          </g>

          <g
            className="abutment hEmpty hIntact hRoot"
            style={{
              visibility: isAbutment ? 'inherit' : 'hidden',
              opacity: isAbutment ? 1 : 0,
            }}
          >
            <path d={PREMOLAR_CROWN_CONTOUR} fill="#e5e7eb" stroke="#6b7280" strokeWidth="1.2" />
            <path
              d="M 27,78 L 93,78 L 78,96 L 42,96 Z"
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
            <path d="M 45,54 C 53,48 67,48 75,54 L 72,84 L 48,84 Z" fill="#cbd5e1" />
          </g>

          <g
            className="implant"
            style={{
              visibility: isAbutment || isImplant || isShaper ? 'inherit' : 'hidden',
            }}
          >
            <path
              d="M 44,92 L 76,92 L 71,182 C 69,192 51,192 49,182 Z"
              fill="#d1d5db"
              stroke="#4b5563"
              strokeWidth="1.4"
            />
            {[108, 126, 144, 162].map((y, idx) => (
              <line
                key={idx}
                x1="43"
                y1={y}
                x2="77"
                y2={y + 6}
                stroke="#4b5563"
                strokeWidth="1.5"
              />
            ))}
          </g>

          {!isStump && !isAbutment && !isImplant && !isShaper && (
            <g className="toutline">
              <path d={PREMOLAR_CROWN_CONTOUR} fill="none" stroke="#8c939d" strokeWidth="1.4" />
            </g>
          )}

          {!isStump && !isAbutment && (
            <g className="wedge-shaped">
              <path
                d="M 24,72 C 46,84 74,84 96,72 L 92,86 C 72,94 48,94 28,86 Z"
                fill="transparent"
              />
              <path
                className={tooth35Diagnozis.cervical_caries ? 'cervical-caries' : ''}
                d="M 32,77 C 48,85 72,85 88,77 L 86,84 C 71,90 49,90 34,84 Z"
                fill="transparent"
              />
              <path
                className={[
                  tooth35Diagnozis.wedge_shaped_defect ? 'shaped-defect-stroke' : '',
                  tooth35Diagnozis.seal_cervical ? 'seal-cervical-stroke' : '',
                  tooth35Diagnozis.seal_cervical_color || '',
                ]
                  .filter(Boolean)
                  .join(' ')}
                d="M 32,77 C 48,85 72,85 88,77 L 86,84 C 71,90 49,90 34,84 Z"
                fill="none"
              />
            </g>
          )}

          <g
            className="tartar"
            style={{
              visibility: tooth35Diagnozis.tartar ? 'inherit' : 'hidden',
              opacity: tooth35Diagnozis.tartar ? 1 : 0,
            }}
          >
            <path
              d="M 22,70 C 46,82 74,82 98,70 L 95,90 C 74,99 46,99 25,90 Z"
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
                  onClick={() => setColordedPart(diagnozis, key)}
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
              visibility: tooth35Diagnozis.vinir ? 'inherit' : 'hidden',
              opacity: tooth35Diagnozis.vinir ? 1 : 0,
            }}
          >
            <path
              className={`vinir-fill ${vinirColor || ''}`}
              d={PREMOLAR_CROWN_CONTOUR}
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
              d={PREMOLAR_CROWN_CONTOUR}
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
