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
import PeriodontitStage34 from './periodontit34';
import { excludeToothEffect } from '../../../Constants';

// Центральная вертикальная ось формулы (между 41 и 31)
const FORMULA_CENTER_X = 1049;
const LOCAL_WIDTH = 120;

// ============================================================================
// ПОЗИЦИОНИРОВАНИЕ, РАЗМЕР И СДВИГ (34-й зуб — зеркально от 44-го)
// ============================================================================
const TOOTH_X = FORMULA_CENTER_X * 2 - 740 - LOCAL_WIDTH; // зеркально от 708
const LABEL_X = FORMULA_CENTER_X * 2 - 812; // зеркально от 762
const LABEL_Y = 847; // было 842 — чуть ниже, вровень с линией подписей
const TOP_Y = 934;
const COMMON_Y = 1144;
const ARC_ANGLE = -7.5;

const COMMON_SCALE_X = 1.2; // ширина бокового вида (1 = базовый размер)
const COMMON_SCALE_Y = 1.45; // высота бокового вида
const COMMON_OFFSET_X = -1; // зеркальный сдвиг бокового вида (px)
const COMMON_OFFSET_Y = 0; // вертикальный сдвиг бокового вида (px)

const TOP_SCALE = 1.1; // масштаб верхнего вида
const TOP_OFFSET_X = -24; // зеркальный сдвиг верхнего вида (px)
const TOP_OFFSET_Y = 0; // вертикальный сдвиг верхнего вида (px)

// Верхний окклюзионный вид 34-го премоляра (сетка 120x120)
const PREMOLAR_OCCLUSAL_CONTOUR =
  'M 29,24 C 41,13 53,15 60,15 C 67,15 79,13 91,24 C 101,35 100,50 98,64 C 96,80 86,96 69,102 C 63,104 57,104 51,102 C 34,96 24,80 22,64 C 20,50 19,35 29,24 Z';

const PREMOLAR_OCCLUSAL_INNER =
  'M 37,31 C 46,24 54,25 60,25 C 66,25 74,24 83,31 C 90,39 90,51 88,61 C 86,74 78,86 66,91 C 62,92 58,92 54,91 C 42,86 34,74 32,61 C 30,51 30,39 37,31 Z';

const PREMOLAR_FISSURES = [
  'M 35,59 C 46,56 53,62 60,59 C 67,56 74,62 85,59',
  'M 60,35 C 57,46 62,52 60,59',
  'M 47,58 C 43,52 40,48 37,46',
  'M 73,59 C 77,52 80,49 83,46',
];

const OCCLUSAL_ZONES: { key: string; d: string }[] = [
  {
    key: 'top',
    d: 'M 37,31 C 46,24 54,25 60,25 C 66,25 74,24 83,31 L 72,42 C 65,40 55,40 48,42 Z',
  },
  {
    key: 'right',
    d: 'M 83,31 C 90,39 90,51 88,61 L 74,58 C 75,51 75,46 72,42 Z',
  },
  {
    key: 'bottom',
    d: 'M 88,61 C 86,74 78,86 66,91 C 62,92 58,92 54,91 L 56,75 C 63,76 68,74 74,58 Z',
  },
  {
    key: 'left',
    d: 'M 37,31 L 48,42 C 45,46 45,51 46,58 L 32,61 C 30,51 30,39 37,31 Z',
  },
  {
    key: 'center',
    d: 'M 48,42 C 55,40 65,40 72,42 C 75,46 75,51 74,58 C 68,74 63,76 56,75 L 46,58 C 45,51 45,46 48,42 Z',
  },
];

// Боковой вид 34-го премоляра (сетка 120x215): компактная коронка и один длинный корень
const PREMOLAR_CROWN_CONTOUR =
  'M 25,23 C 35,12 49,13 57,18 C 59,20 61,20 63,18 C 71,13 85,12 95,23 C 102,34 101,51 97,66 L 92,80 C 73,88 47,88 28,80 L 23,66 C 19,51 18,34 25,23 Z';

const PREMOLAR_ROOT_CONTOUR =
  'M 28,78 L 33,174 C 35,197 46,207 57,205 C 67,203 73,189 77,160 L 92,78 Z';

const PERIO_ZONES: { key: string; d: string }[] = [
  {
    key: 'left',
    d: 'M 25,23 C 19,34 19,51 23,66 L 37,60 C 35,48 35,36 38,26 Z',
  },
  {
    key: 'right',
    d: 'M 95,23 C 101,34 101,51 97,66 L 83,60 C 85,48 85,36 82,26 Z',
  },
  {
    key: 'center',
    d: 'M 38,26 C 50,21 70,21 82,26 L 83,60 C 68,65 52,65 37,60 Z',
  },
  {
    key: 'bottom',
    d: 'M 23,66 C 42,76 78,76 97,66 L 92,80 C 73,88 47,88 28,80 Z',
  },
];

export default function Tooth34() {
  const dispatch = useDispatch<any>();
  const diagnozis = useSelector(getDiagnosisSelector);
  const subDiagnozis = useSelector(getSubDiagnosisSelector);
  const teethDiagnozis = useSelector(getTeethDiagnozisSelector);
  const tooth34Diagnozis = teethDiagnozis?.tooth34 || {};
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
    const currentColor = tooth34Diagnozis[colorKey];

    const nextColor = palette.find((c) => c !== currentColor);
    if (nextColor) {
      tooth34Diagnozis[colorKey] = nextColor;
      tooth34Diagnozis[activeKey] = true;
    } else {
      tooth34Diagnozis[activeKey] = !tooth34Diagnozis[activeKey];
    }
  };

  const setColordedPart = (diag: string, toothPart = '') => {
    if (!toothPart || !teethDiagnozis?.tooth34) return;

    if (diag === 'caries') {
      const cariesKey = `caries_${toothPart}`;
      tooth34Diagnozis[cariesKey] = !tooth34Diagnozis[cariesKey];
      dispatch(setToothDiagnoze({ ...teethDiagnozis }));
    }

    if (diag === 'seal') {
      cycleSealColor(toothPart as 'top' | 'right' | 'bottom' | 'left' | 'center');
      dispatch(setToothDiagnoze({ ...teethDiagnozis }));
    }

    if (diag === 'wedge_shaped_defect') {
      if (wsDefectColor && tooth34Diagnozis.wedge_shaped_defect_color !== wsDefectColor) {
        tooth34Diagnozis.wedge_shaped_defect_color = wsDefectColor;
      } else {
        tooth34Diagnozis.wedge_shaped_defect_color = !tooth34Diagnozis.wedge_shaped_defect_color;
      }
      dispatch(setToothDiagnoze({ ...teethDiagnozis }));
    }
  };

  const showHideTopCommonView = (type: 'over' | 'leave') => {
    if (excludeToothEffect.includes(diagnozis)) return;

    const el34 = document.getElementById('TH-34');
    const el74 = document.getElementById('TH-74');
    if (!el34) return;

    if (type === 'over') {
      if (teethType === 'adult' && !tooth34Diagnozis.show) {
        el74?.classList.remove('f-tooth-active');
        el34.classList.add('f-tooth-active');
      }
      if (teethType === 'child' && tooth34Diagnozis.show) {
        el74?.classList.add('f-tooth-active');
        el34.classList.remove('f-tooth-active');
      }
    }

    if (type === 'leave') {
      if (teethType === 'adult' && !tooth34Diagnozis.show) {
        el34.classList.remove('f-tooth-active');
        if (teethDiagnozis?.tooth74?.show) {
          el74?.classList.add('f-tooth-active');
        }
      }
      if (teethType === 'child' && tooth34Diagnozis.show) {
        el74?.classList.remove('f-tooth-active');
        el34.classList.add('f-tooth-active');
      }
    }
  };

  const handleToothClick = () => {
    if (excludeToothEffect.indexOf(diagnozis) < 0) {
      tooth34Diagnozis.show = !tooth34Diagnozis.show;
      if (teethDiagnozis?.tooth74) {
        teethDiagnozis.tooth74.show = false;
      }
    }

    if (teethDiagnozis?.tooth35) {
      teethDiagnozis.tooth35.active = false;
    }

    dispatch(setSelectedToothNumber(34));
    dispatch(setChangeDia(Math.random()));

    if (diagnozis) {
      const tDiaData = setupDiagnoze(
        34,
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

  const isAbsent = Boolean(tooth34Diagnozis.absent);
  const isImplant = Boolean(tooth34Diagnozis.implant);
  const isShaper = Boolean(tooth34Diagnozis.shaper);
  const isAbutment = Boolean(tooth34Diagnozis.abutment);
  const isStump = Boolean(tooth34Diagnozis.culttab);
  const hasCrown = Boolean(
    tooth34Diagnozis.temporary_crown ||
    tooth34Diagnozis.ceramic_crown ||
    tooth34Diagnozis.mceramic_crown ||
    tooth34Diagnozis.metalic_crown ||
    tooth34Diagnozis.zirconia_crown
  );
  const activeCrownColor =
    tooth34Diagnozis.ceramic_crown_color ||
    tooth34Diagnozis.mceramic_crown_color ||
    tooth34Diagnozis.metalic_crown_color ||
    tooth34Diagnozis.zirconia_crown_color ||
    '';

  const getZoneClass = (key: string) => {
    const hasCaries = Boolean(tooth34Diagnozis[`caries_${key}`]);
    const hasSeal = Boolean(tooth34Diagnozis[`seal_${key}`]);
    const sealColor = tooth34Diagnozis[`seal_${key}_color`] || '';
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
      <g id="34" className={`tooth-number-active ${teethType === 'child' ? 'hide-number' : ''}`}>
        <text
          transform={`matrix(1 0 0 1 ${LABEL_X} ${LABEL_Y})`}
          className={`st3 st4 st5 ${selectedTooth === 34 ? 'num-active' : ''}`}
        >
          34
        </text>
      </g>

      <g
        id="TH-34"
        className={`f-tooth-init ${(tooth34Diagnozis.show || allTeeth) && !isAbsent ? 'f-tooth-active' : ''} ${teethType}`}
        onClick={handleToothClick}
      >
        <g
          className={`underlay ${selectedTooth === 34 ? 'selected' : ''}`}
          transform={commonTransform}
          onMouseOver={() => showHideTopCommonView('over')}
          onMouseLeave={() => showHideTopCommonView('leave')}
        >
          <path
            d="M 24,18 C 36,6 52,7 60,13 C 68,7 84,6 96,18 C 106,31 105,54 100,71 L 81,170 C 76,198 66,212 55,212 C 41,212 29,200 27,174 L 19,71 C 15,54 15,31 24,18 Z"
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
                className={`${tooth34Diagnozis.change_color ? 'diagnoze' : ''}`}
                d={PREMOLAR_OCCLUSAL_CONTOUR}
                fill="#ffffff"
                stroke="#8c939d"
                strokeWidth="1.4"
              />
              <path d={PREMOLAR_OCCLUSAL_INNER} fill="#fffbeb" stroke="#e5e7eb" strokeWidth="0.8" />
            </>
          )}

          {tooth34Diagnozis.apex && (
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

          {tooth34Diagnozis.pin && (
            <g className="pin">
              <circle cx="60" cy="60" r="10" fill="#111827" />
            </g>
          )}

          {isStump && (
            <g className="stump">
              <circle cx="60" cy="60" r="23" fill="#e2e8f0" stroke="#64748b" strokeWidth="1.3" />
            </g>
          )}

          {tooth34Diagnozis.tartar && (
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

          {tooth34Diagnozis.vinir && (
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
                  className={`fissure1 ${tooth34Diagnozis.fissure ? 'diagnoze' : ''}`}
                  d={d}
                  fill="none"
                  stroke={tooth34Diagnozis.fissure ? '#475569' : '#cbd5e1'}
                  strokeWidth={tooth34Diagnozis.fissure ? '2.2' : '0.85'}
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
          id="TH_34"
          className="common-view"
          transform={commonTransform}
          style={{ visibility: isAbsent ? 'hidden' : 'inherit' }}
          onMouseOver={() => showHideTopCommonView('over')}
          onMouseLeave={() => showHideTopCommonView('leave')}
        >
          <g className="dentin">
            {!isImplant && !isShaper && (
              <path
                className={`change-color-1 ${tooth34Diagnozis.change_color ? 'diagnoze' : ''}`}
                d={PREMOLAR_CROWN_CONTOUR}
                fill="#ffffff"
              />
            )}
            {!isImplant && !isAbutment && !isShaper && (
              <path
                className={`change-color ${tooth34Diagnozis.change_color ? 'diagnoze' : ''}`}
                d={PREMOLAR_ROOT_CONTOUR}
                fill="#fde68a"
              />
            )}
          </g>

          <g className="pulp">
            {!isImplant && !isShaper && (
              <path
                className={`target top ${tooth34Diagnozis.channel_class || ''} ${
                  tooth34Diagnozis.pulpit ? 'pulpit' : ''
                } ${tooth34Diagnozis.periodontit ? 'periodontit' : ''}`}
                d="M 47,52 C 54,47 66,47 73,52 L 70,84 L 63,178 L 57,178 L 50,84 Z"
                fill="transparent"
              />
            )}
            <PeriodontitStage34 />
          </g>

          <g
            className="pin"
            style={{
              visibility: tooth34Diagnozis.pin ? 'inherit' : 'hidden',
              opacity: tooth34Diagnozis.pin ? 1 : 0,
            }}
          >
            <path
              d="M 56,60 L 64,60 L 61,162 L 58,162 Z"
              fill={tooth34Diagnozis.pin ? '#dbd9d3' : 'none'}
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
            <path d="M 55,73 L 65,73 L 61,162 L 58,162 Z" fill="#94a3b8" />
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
              d="M 29,76 L 91,76 L 77,94 L 43,94 Z"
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
            <path d="M 46,54 C 53,48 67,48 74,54 L 71,82 L 49,82 Z" fill="#cbd5e1" />
          </g>

          <g
            className="implant"
            style={{
              visibility: isAbutment || isImplant || isShaper ? 'inherit' : 'hidden',
            }}
          >
            <path
              d="M 45,90 L 75,90 L 70,186 C 68,196 52,196 50,186 Z"
              fill="#d1d5db"
              stroke="#4b5563"
              strokeWidth="1.4"
            />
            {[106, 124, 142, 160].map((y, idx) => (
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
              <path d={PREMOLAR_CROWN_CONTOUR} fill="none" stroke="#8c939d" strokeWidth="1.4" />
            </g>
          )}

          {!isStump && !isAbutment && (
            <g className="wedge-shaped">
              <path
                d="M 26,70 C 47,82 73,82 94,70 L 90,84 C 71,92 49,92 30,84 Z"
                fill="transparent"
              />
              <path
                className={tooth34Diagnozis.cervical_caries ? 'cervical-caries' : ''}
                d="M 34,75 C 49,83 71,83 86,75 L 84,82 C 70,88 50,88 36,82 Z"
                fill="transparent"
              />
              <path
                className={[
                  tooth34Diagnozis.wedge_shaped_defect ? 'shaped-defect-stroke' : '',
                  tooth34Diagnozis.seal_cervical ? 'seal-cervical-stroke' : '',
                  tooth34Diagnozis.seal_cervical_color || '',
                ]
                  .filter(Boolean)
                  .join(' ')}
                d="M 34,75 C 49,83 71,83 86,75 L 84,82 C 70,88 50,88 36,82 Z"
                fill="none"
              />
            </g>
          )}

          <g
            className="tartar"
            style={{
              visibility: tooth34Diagnozis.tartar ? 'inherit' : 'hidden',
              opacity: tooth34Diagnozis.tartar ? 1 : 0,
            }}
          >
            <path
              d="M 24,68 C 47,80 73,80 96,68 L 93,88 C 73,97 47,97 27,88 Z"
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
              visibility: tooth34Diagnozis.vinir ? 'inherit' : 'hidden',
              opacity: tooth34Diagnozis.vinir ? 1 : 0,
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
