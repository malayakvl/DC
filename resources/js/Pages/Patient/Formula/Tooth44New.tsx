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
import PeriodontitStage44 from './periodontit44';
import { excludeToothEffect } from '../../../Constants';

// ============================================================================
// ПОЗИЦИОНИРОВАНИЕ, РАЗМЕР И СДВИГ (44-й зуб)
// ============================================================================
const TOOTH_X = 708;
const LABEL_X = 762;
const LABEL_Y = 847;
const TOP_Y = 934;
const COMMON_Y = 1144;
const ARC_ANGLE = 7.5;

const COMMON_SCALE_X = 1.2; // ширина бокового вида (1 = базовый размер)
const COMMON_SCALE_Y = 1.45; // высота бокового вида
const COMMON_OFFSET_X = 1; // горизонтальный сдвиг бокового вида (px)
const COMMON_OFFSET_Y = 0; // вертикальный сдвиг бокового вида (px)

const TOP_SCALE = 1.1; // масштаб верхнего вида
const TOP_OFFSET_X = 19; // горизонтальный сдвиг верхнего вида (px)
const TOP_OFFSET_Y = 0; // вертикальный сдвиг верхнего вида (px)

// Нижний первый премоляр: компактная ромбовидная жевательная поверхность,
// крупный щёчный бугорок и небольшой нефункциональный язычный бугорок.
const PREMOLAR_OCCLUSAL_CONTOUR =
  'M 23,57 C 30,43 41,28 55,14 C 59,10 63,11 67,17 C 76,31 89,44 96,56 C 86,68 75,79 65,90 C 61,94 58,94 55,90 C 44,78 32,67 23,57 Z';

const PREMOLAR_OCCLUSAL_INNER =
  'M 31,57 C 37,45 46,34 56,23 C 59,20 61,20 64,24 C 72,35 81,45 88,56 C 79,65 70,74 63,82 C 61,85 59,85 57,82 C 48,73 39,65 31,57 Z';

// Центральная борозда обходит поперечный гребень, который соединяет оба бугорка.
const PREMOLAR_FISSURES = [
  'M 33,59 C 41,55 49,55 56,59',
  'M 64,59 C 71,59 78,57 86,54',
  'M 35,60 C 39,64 43,67 47,71',
];

const TRANSVERSE_RIDGE_PATH = 'M 60,29 C 58,40 59,50 60,59 C 61,67 61,73 60,79';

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

// Щечный силуэт: высокий щёчный бугорок над длинным единым корнем.
const PREMOLAR_CROWN_CONTOUR =
  'M 23,33 C 29,24 39,18 50,14 C 55,9 60,8 65,15 C 72,23 84,24 94,31 C 101,42 101,53 97,65 L 92,79 C 73,88 48,88 29,79 L 23,65 C 18,53 17,42 23,33 Z';

const PREMOLAR_ROOT_CONTOUR =
  'M 29,78 C 30,104 32,132 36,158 C 40,185 46,204 53,213 C 56,217 60,217 64,212 C 71,200 75,181 78,158 C 82,130 87,102 92,78 Z';

const ROOT_PULP_CONTOUR =
  'M 47,51 C 53,45 66,45 72,52 L 69,84 C 66,118 63,153 60,182 C 59,191 57,196 55,196 C 52,195 51,190 51,181 L 50,84 Z';

const BUCCAL_RIDGE_PATH = 'M 58,16 C 56,31 57,45 58,60';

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

export default function Tooth44() {
  const dispatch = useDispatch<any>();
  const diagnozis = useSelector(getDiagnosisSelector);
  const subDiagnozis = useSelector(getSubDiagnosisSelector);
  const teethDiagnozis = useSelector(getTeethDiagnozisSelector);
  const tooth44Diagnozis = teethDiagnozis?.tooth44 || {};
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
    const currentColor = tooth44Diagnozis[colorKey];

    const nextColor = palette.find((c) => c !== currentColor);
    if (nextColor) {
      tooth44Diagnozis[colorKey] = nextColor;
      tooth44Diagnozis[activeKey] = true;
    } else {
      tooth44Diagnozis[activeKey] = !tooth44Diagnozis[activeKey];
    }
  };

  const setColordedPart = (diag: string, toothPart = '') => {
    if (!toothPart || !teethDiagnozis?.tooth44) return;

    if (diag === 'caries') {
      const cariesKey = `caries_${toothPart}`;
      tooth44Diagnozis[cariesKey] = !tooth44Diagnozis[cariesKey];
      dispatch(setToothDiagnoze({ ...teethDiagnozis }));
    }

    if (diag === 'seal') {
      cycleSealColor(toothPart as 'top' | 'right' | 'bottom' | 'left' | 'center');
      dispatch(setToothDiagnoze({ ...teethDiagnozis }));
    }

    if (diag === 'wedge_shaped_defect') {
      if (wsDefectColor && tooth44Diagnozis.wedge_shaped_defect_color !== wsDefectColor) {
        tooth44Diagnozis.wedge_shaped_defect_color = wsDefectColor;
      } else {
        tooth44Diagnozis.wedge_shaped_defect_color = !tooth44Diagnozis.wedge_shaped_defect_color;
      }
      dispatch(setToothDiagnoze({ ...teethDiagnozis }));
    }
  };

  const showHideTopCommonView = (type: 'over' | 'leave') => {
    if (excludeToothEffect.includes(diagnozis)) return;

    const el44 = document.getElementById('TH-44');
    const el84 = document.getElementById('TH-84');
    if (!el44) return;

    if (type === 'over') {
      if (teethType === 'adult' && !tooth44Diagnozis.show) {
        el84?.classList.remove('f-tooth-active');
        el44.classList.add('f-tooth-active');
      }
      if (teethType === 'child' && tooth44Diagnozis.show) {
        el84?.classList.add('f-tooth-active');
        el44.classList.remove('f-tooth-active');
      }
    }

    if (type === 'leave') {
      if (teethType === 'adult' && !tooth44Diagnozis.show) {
        el44.classList.remove('f-tooth-active');
        if (teethDiagnozis?.tooth84?.show) {
          el84?.classList.add('f-tooth-active');
        }
      }
      if (teethType === 'child' && tooth44Diagnozis.show) {
        el84?.classList.remove('f-tooth-active');
        el44.classList.add('f-tooth-active');
      }
    }
  };

  const handleToothClick = () => {
    if (excludeToothEffect.indexOf(diagnozis) < 0) {
      tooth44Diagnozis.show = !tooth44Diagnozis.show;
      if (teethDiagnozis?.tooth84) {
        teethDiagnozis.tooth84.show = false;
      }
    }

    if (teethDiagnozis?.tooth45) {
      teethDiagnozis.tooth45.active = false;
    }

    dispatch(setSelectedToothNumber(44));
    dispatch(setChangeDia(Math.random()));

    if (diagnozis) {
      const tDiaData = setupDiagnoze(
        44,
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

  const isAbsent = Boolean(tooth44Diagnozis.absent);
  const isImplant = Boolean(tooth44Diagnozis.implant);
  const isShaper = Boolean(tooth44Diagnozis.shaper);
  const isAbutment = Boolean(tooth44Diagnozis.abutment);
  const isStump = Boolean(tooth44Diagnozis.culttab);
  const hasCrown = Boolean(
    tooth44Diagnozis.temporary_crown ||
    tooth44Diagnozis.ceramic_crown ||
    tooth44Diagnozis.mceramic_crown ||
    tooth44Diagnozis.metalic_crown ||
    tooth44Diagnozis.zirconia_crown
  );
  const activeCrownColor =
    tooth44Diagnozis.ceramic_crown_color ||
    tooth44Diagnozis.mceramic_crown_color ||
    tooth44Diagnozis.metalic_crown_color ||
    tooth44Diagnozis.zirconia_crown_color ||
    '';

  const getZoneClass = (key: string) => {
    const hasCaries = Boolean(tooth44Diagnozis[`caries_${key}`]);
    const hasSeal = Boolean(tooth44Diagnozis[`seal_${key}`]);
    const sealColor = tooth44Diagnozis[`seal_${key}_color`] || '';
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

  const topTransform = `translate(${TOOTH_X + TOP_OFFSET_X}, ${TOP_Y + TOP_OFFSET_Y}) rotate(${ARC_ANGLE} 60 60) translate(60, 60) scale(${TOP_SCALE}) translate(-60, -60)`;
  const commonTransform = `translate(${TOOTH_X + COMMON_OFFSET_X}, ${COMMON_Y + COMMON_OFFSET_Y}) rotate(${ARC_ANGLE} 60 105) translate(60, 105) scale(${COMMON_SCALE_X}, ${COMMON_SCALE_Y}) translate(-60, -105)`;

  return (
    <>
      <g id="44" className={`tooth-number-active ${teethType === 'child' ? 'hide-number' : ''}`}>
        <text
          transform={`matrix(1 0 0 1 ${LABEL_X} ${LABEL_Y})`}
          className={`st3 st4 st5 ${selectedTooth === 44 ? 'num-active' : ''}`}
        >
          44
        </text>
      </g>

      <g
        id="TH-44"
        className={`f-tooth-init ${(tooth44Diagnozis.show || allTeeth) && !isAbsent ? 'f-tooth-active' : ''} ${teethType}`}
        onClick={handleToothClick}
      >
        <g
          className={`underlay ${selectedTooth === 44 ? 'selected' : ''}`}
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
                className={`${tooth44Diagnozis.change_color ? 'diagnoze' : ''}`}
                d={PREMOLAR_OCCLUSAL_CONTOUR}
                fill="#ffffff"
                stroke="#c5c8cd"
                strokeWidth="1.4"
              />
              <path d={PREMOLAR_OCCLUSAL_INNER} fill="#fffbeb" stroke="#e5e7eb" strokeWidth="0.8" />
            </>
          )}

          {tooth44Diagnozis.apex && (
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

          {tooth44Diagnozis.pin && (
            <g className="pin">
              <circle cx="60" cy="60" r="10" fill="#111827" />
            </g>
          )}

          {isStump && (
            <g className="stump">
              <circle cx="60" cy="60" r="23" fill="#e2e8f0" stroke="#64748b" strokeWidth="1.3" />
            </g>
          )}

          {tooth44Diagnozis.tartar && (
            <path
              d={PREMOLAR_OCCLUSAL_CONTOUR}
              fill="none"
              stroke="#c3cad5"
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

          {tooth44Diagnozis.vinir && (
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
              <path
                d={TRANSVERSE_RIDGE_PATH}
                fill="none"
                stroke="#e5e7eb"
                strokeWidth="1.1"
                strokeLinecap="round"
                vectorEffect="non-scaling-stroke"
              />
              {PREMOLAR_FISSURES.map((d, idx) => (
                <path
                  key={idx}
                  className={`fissure1 ${tooth44Diagnozis.fissure ? 'diagnoze' : ''}`}
                  d={d}
                  fill="none"
                  stroke={tooth44Diagnozis.fissure ? '#475569' : '#cbd5e1'}
                  strokeWidth={tooth44Diagnozis.fissure ? '2.2' : '0.85'}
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
          id="TH_44"
          className="common-view"
          transform={commonTransform}
          style={{ visibility: isAbsent ? 'hidden' : 'inherit' }}
          onMouseOver={() => showHideTopCommonView('over')}
          onMouseLeave={() => showHideTopCommonView('leave')}
        >
          <g className="dentin">
            {!isImplant && !isShaper && (
              <path
                className={`change-color-1 ${tooth44Diagnozis.change_color ? 'diagnoze' : ''}`}
                d={PREMOLAR_CROWN_CONTOUR}
                fill="#ffffff"
              />
            )}
            {!isImplant && !isAbutment && !isShaper && (
              <path
                className={`change-color ${tooth44Diagnozis.change_color ? 'diagnoze' : ''}`}
                d={PREMOLAR_ROOT_CONTOUR}
                fill="#fde68a"
              />
            )}
          </g>

          <g className="pulp">
            {!isImplant && !isShaper && (
              <path
                className={`target top ${tooth44Diagnozis.channel_class || ''} ${
                  tooth44Diagnozis.pulpit ? 'pulpit' : ''
                } ${tooth44Diagnozis.periodontit ? 'periodontit' : ''}`}
                d={ROOT_PULP_CONTOUR}
                fill="#fff"
              />
            )}
            <PeriodontitStage44 />
          </g>

          <g
            className="pin"
            style={{
              visibility: tooth44Diagnozis.pin ? 'inherit' : 'hidden',
              opacity: tooth44Diagnozis.pin ? 1 : 0,
            }}
          >
            <path
              d="M 56,60 L 64,60 L 61,162 L 58,162 Z"
              fill={tooth44Diagnozis.pin ? '#dbd9d3' : 'none'}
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
              <path d={PREMOLAR_CROWN_CONTOUR} fill="none" stroke="#c3cad5" strokeWidth="1.4" />
              <path
                className="cusp-ridge"
                d={BUCCAL_RIDGE_PATH}
                fill="none"
                stroke="#cbd5e1"
                strokeWidth="0.75"
                strokeLinecap="round"
                vectorEffect="non-scaling-stroke"
              />
            </g>
          )}

          {!isStump && !isAbutment && (
            <g className="wedge-shaped">
              <path
                d="M 26,70 C 47,82 73,82 94,70 L 90,84 C 71,92 49,92 30,84 Z"
                fill="transparent"
              />
              <path
                className={tooth44Diagnozis.cervical_caries ? 'cervical-caries' : ''}
                d="M 34,75 C 49,83 71,83 86,75 L 84,82 C 70,88 50,88 36,82 Z"
                fill="transparent"
              />
              <path
                className={[
                  tooth44Diagnozis.wedge_shaped_defect ? 'shaped-defect-stroke' : '',
                  tooth44Diagnozis.seal_cervical ? 'seal-cervical-stroke' : '',
                  tooth44Diagnozis.seal_cervical_color || '',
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
              visibility: tooth44Diagnozis.tartar ? 'inherit' : 'hidden',
              opacity: tooth44Diagnozis.tartar ? 1 : 0,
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
              visibility: tooth44Diagnozis.vinir ? 'inherit' : 'hidden',
              opacity: tooth44Diagnozis.vinir ? 1 : 0,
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
