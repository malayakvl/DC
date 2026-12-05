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
// ПОЗИЦИОНИРОВАНИЕ, РАЗМЕР И СДВИГ (33-й зуб — клык, зеркально от 43-го)
// ============================================================================
const TOOTH_X = FORMULA_CENTER_X * 2 - 833 - LOCAL_WIDTH; // зеркально от 801
const LABEL_X = FORMULA_CENTER_X * 2 - 894; // зеркально от 852
const LABEL_Y = 847; // было 842 — чуть ниже, вровень с линией подписей
const TOP_Y = 944;
const COMMON_Y = 1142;
const ARC_ANGLE = -7.5;

const COMMON_SCALE_X = 1.0; // ширина бокового вида (1 = базовый размер)
const COMMON_SCALE_Y = 1.47; // высота бокового вида
const COMMON_OFFSET_X = 5; // зеркальный сдвиг бокового вида (px)
const COMMON_OFFSET_Y = 0; // вертикальный сдвиг бокового вида (px)

const TOP_SCALE = 1.178; // масштаб верхнего вида
const TOP_OFFSET_X = -34; // зеркальный сдвиг верхнего вида (px)
const TOP_OFFSET_Y = -10; // вертикальный сдвиг верхнего вида (px)

// Правая половина верхнего вида клыка (сетка 120x120, ось симметрии x = 60):
// каплевидный силуэт как на референсе (более узкий верхний полюс, плавно расширяющийся к центру и округлый снизу)
const HALF_CONTOUR_RIGHT =
  'M 60,14 C 69,14 78,24 85,38 C 92,52 94,68 88,82 C 82,95 72,103 60,103';

const HALF_CONTOUR_CLOSED = `${HALF_CONTOUR_RIGHT} L 60,14 Z`;

const HALF_INNER_RIGHT =
  'M 60,24 C 67,24 74,32 79,44 C 84,55 85,68 80,79 C 75,89 68,94 60,94';

const HALF_INNER_CLOSED = `${HALF_INNER_RIGHT} L 60,24 Z`;

// Деликатная дуга гребня клыка по центру (вместо крестовины/фиссур)
const RIGHT_RIDGE_PATH = 'M 60,60 C 66,59 72,58 77,57';

// Интерактивные зоны правой половины
const RIGHT_ZONES: { key: 'top' | 'right' | 'bottom' | 'center'; d: string }[] = [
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

// Боковой вид клыка (сетка 120x225): выраженный бугорок со смещённым пиком и плавной линией к шейке
const CANINE_CROWN =
  'M 21,42 C 26,27 38,16 52,11 C 57,9.5 62,10 67,13 C 79,20 92,31 98,44 C 103,55 102,68 97,79 L 92,87 C 72,94 48,94 28,87 L 23,79 C 18,67 17,54 21,42 Z';

const CANINE_ROOT =
  'M 28,85 L 32,185 C 34,210 45,222 57,221 C 68,220 75,205 79,173 L 92,85 Z';

const PERIO_ZONES: { key: 'left' | 'right' | 'center' | 'bottom'; d: string }[] = [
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

export default function Tooth33() {
  const dispatch = useDispatch<any>();
  const diagnozis = useSelector(getDiagnosisSelector);
  const subDiagnozis = useSelector(getSubDiagnosisSelector);
  const teethDiagnozis = useSelector(getTeethDiagnozisSelector);
  const tooth33Diagnozis = teethDiagnozis?.tooth33 || teethDiagnozis?.tooth34 || {};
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
    const currentColor = tooth33Diagnozis[colorKey];

    const nextColor = palette.find((c) => c !== currentColor);
    if (nextColor) {
      tooth33Diagnozis[colorKey] = nextColor;
      tooth33Diagnozis[activeKey] = true;
    } else {
      tooth33Diagnozis[activeKey] = !tooth33Diagnozis[activeKey];
    }
  };

  const setColordedPart = (diag: string, toothPart = '') => {
    const targetStore = teethDiagnozis?.tooth33 || teethDiagnozis?.tooth34;
    if (!toothPart || !targetStore) return;

    if (diag === 'caries') {
      const cariesKey = `caries_${toothPart}`;
      tooth33Diagnozis[cariesKey] = !tooth33Diagnozis[cariesKey];
      dispatch(setToothDiagnoze({ ...teethDiagnozis }));
    }

    if (diag === 'seal') {
      cycleSealColor(toothPart as 'top' | 'right' | 'bottom' | 'left' | 'center');
      dispatch(setToothDiagnoze({ ...teethDiagnozis }));
    }

    if (diag === 'wedge_shaped_defect') {
      if (wsDefectColor && tooth33Diagnozis.wedge_shaped_defect_color !== wsDefectColor) {
        tooth33Diagnozis.wedge_shaped_defect_color = wsDefectColor;
      } else {
        tooth33Diagnozis.wedge_shaped_defect_color = !tooth33Diagnozis.wedge_shaped_defect_color;
      }
      dispatch(setToothDiagnoze({ ...teethDiagnozis }));
    }
  };

  const showHideTopCommonView = (type: 'over' | 'leave') => {
    if (excludeToothEffect.includes(diagnozis)) return;

    const el33 = document.getElementById('TH-33');
    const el73 = document.getElementById('TH-73');
    if (!el33) return;

    if (type === 'over') {
      if (teethType === 'adult' && !tooth33Diagnozis.show) {
        el73?.classList.remove('f-tooth-active');
        el33.classList.add('f-tooth-active');
      }
      if (teethType === 'child' && tooth33Diagnozis.show) {
        el73?.classList.add('f-tooth-active');
        el33.classList.remove('f-tooth-active');
      }
    }

    if (type === 'leave') {
      if (teethType === 'adult' && !tooth33Diagnozis.show) {
        el33.classList.remove('f-tooth-active');
        if (teethDiagnozis?.tooth73?.show) {
          el73?.classList.add('f-tooth-active');
        }
      }
      if (teethType === 'child' && tooth33Diagnozis.show) {
        el73?.classList.remove('f-tooth-active');
        el33.classList.add('f-tooth-active');
      }
    }
  };

  const handleToothClick = () => {
    if (excludeToothEffect.indexOf(diagnozis) < 0) {
      tooth33Diagnozis.show = !tooth33Diagnozis.show;
      if (teethDiagnozis?.tooth73) {
        teethDiagnozis.tooth73.show = false;
      }
    }

    dispatch(setSelectedToothNumber(33));
    dispatch(setChangeDia(Math.random()));

    if (diagnozis) {
      const tDiaData = setupDiagnoze(
        33,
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

  const isAbsent = Boolean(tooth33Diagnozis.absent);
  const isImplant = Boolean(tooth33Diagnozis.implant);
  const isShaper = Boolean(tooth33Diagnozis.shaper);
  const isAbutment = Boolean(tooth33Diagnozis.abutment);
  const isStump = Boolean(tooth33Diagnozis.culttab);
  const hasCrown = Boolean(
    tooth33Diagnozis.temporary_crown ||
    tooth33Diagnozis.ceramic_crown ||
    tooth33Diagnozis.mceramic_crown ||
    tooth33Diagnozis.metalic_crown ||
    tooth33Diagnozis.zirconia_crown
  );
  const activeCrownColor =
    tooth33Diagnozis.ceramic_crown_color ||
    tooth33Diagnozis.mceramic_crown_color ||
    tooth33Diagnozis.metalic_crown_color ||
    tooth33Diagnozis.zirconia_crown_color ||
    '';

  const getZoneClass = (key: string) => {
    const hasCaries = Boolean(tooth33Diagnozis[`caries_${key}`]);
    const hasSeal = Boolean(tooth33Diagnozis[`seal_${key}`]);
    const sealColor = tooth33Diagnozis[`seal_${key}_color`] || '';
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
  const commonTransform = `translate(${TOOTH_X + COMMON_OFFSET_X}, ${COMMON_Y + COMMON_OFFSET_Y}) rotate(${ARC_ANGLE} 60 110) translate(60, 110) scale(${-COMMON_SCALE_X}, ${COMMON_SCALE_Y}) translate(-60, -110)`;

  const renderOcclusalHalf = (mirror: boolean) => {
    const mapZoneKey = (key: 'top' | 'right' | 'bottom' | 'center') => {
      if (!mirror) return key;
      if (key === 'right') return 'left';
      return key;
    };

    return (
      <g transform={mirror ? 'translate(120, 0) scale(-1, 1)' : undefined}>
        {!isImplant && !isShaper && !isStump && (
          <>
            <path
              className={`change-color1 ${tooth33Diagnozis.change_color ? 'diagnoze' : ''}`}
              d={HALF_CONTOUR_CLOSED}
              fill="#ffffff"
              stroke="#8c939d"
              strokeWidth="1.4"
            />
            <path d={HALF_INNER_CLOSED} fill="#fffbeb" stroke="#e5e7eb" strokeWidth="0.8" />
          </>
        )}

        {tooth33Diagnozis.tartar && (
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
                  onClick={() => setColordedPart(diagnozis, targetPart)}
                >
                  <path d={d} fill="transparent" />
                  <path className={getZoneClass(targetPart)} d={d} fill="transparent" />
                </g>
              );
            })}
          </g>
        )}

        {tooth33Diagnozis.vinir && (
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
              className={`fissure1 ${tooth33Diagnozis.fissure ? 'diagnoze' : ''}`}
              d={RIGHT_RIDGE_PATH}
              fill="none"
              stroke={tooth33Diagnozis.fissure ? '#475569' : '#94a3b8'}
              strokeWidth={tooth33Diagnozis.fissure ? '2' : '0.9'}
              strokeLinecap="round"
              vectorEffect="non-scaling-stroke"
            />
          </g>
        )}
      </g>
    );
  };

  return (
    <>
      <g id="33" className={`tooth-number-active ${teethType === 'child' ? 'hide-number' : ''}`}>
        <text
          transform={`matrix(1 0 0 1 ${LABEL_X} ${LABEL_Y})`}
          className={`st3 st4 st5 ${selectedTooth === 33 ? 'num-active' : ''}`}
        >
          33
        </text>
      </g>

      <g
        id="TH-33"
        className={`f-tooth-init ${(tooth33Diagnozis.show || allTeeth) && !isAbsent ? 'f-tooth-active' : ''} ${teethType}`}
        onClick={handleToothClick}
      >
        <g
          className={`underlay ${selectedTooth === 33 ? 'selected' : ''}`}
          transform={commonTransform}
          onMouseOver={() => showHideTopCommonView('over')}
          onMouseLeave={() => showHideTopCommonView('leave')}
        >
          <path
            d="M 20,41 C 25,26 37,15 51,10 C 57,8.5 62,9 67,12 C 79,19 93,30 99,43 C 104,55 103,68 98,79 L 80,175 C 76,207 69,222 57,223 C 44,224 33,211 31,185 L 22,79 C 17,67 16,53 20,41 Z"
            fill="transparent"
          />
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

          {tooth33Diagnozis.apex && (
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

          {tooth33Diagnozis.pin && (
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
          id="TH_33"
          className="common-view"
          transform={commonTransform}
          style={{ visibility: isAbsent ? 'hidden' : 'inherit' }}
          onMouseOver={() => showHideTopCommonView('over')}
          onMouseLeave={() => showHideTopCommonView('leave')}
        >
          <g className="dentin">
            {!isImplant && !isShaper && (
              <path
                className={`change-color1 ${tooth33Diagnozis.change_color ? 'diagnoze' : ''}`}
                d={CANINE_CROWN}
                fill="#ffffff"
              />
            )}
            {!isImplant && !isAbutment && !isShaper && (
              <path
                className={`change-color ${tooth33Diagnozis.change_color ? 'diagnoze' : ''}`}
                d={CANINE_ROOT}
                fill="#fde68a"
              />
            )}
          </g>

          <g className="pulp">
            {!isImplant && !isShaper && (
              <path
                className={`target top ${tooth33Diagnozis.channel_class || ''} ${
                  tooth33Diagnozis.pulpit ? 'pulpit' : ''
                } ${tooth33Diagnozis.periodontit ? 'periodontit' : ''}`}
                d="M 52,46 C 56,42 64,42 68,46 L 66,87 L 62,199 L 57,199 L 53,87 Z"
                fill="#fff1f2"
              />
            )}
            <PeriodontitStage34 />
          </g>

          <g
            className="pin"
            style={{
              visibility: tooth33Diagnozis.pin ? 'inherit' : 'hidden',
              opacity: tooth33Diagnozis.pin ? 1 : 0,
            }}
          >
            <path
              d="M 56,56 L 64,56 L 61,176 L 58,176 Z"
              fill={tooth33Diagnozis.pin ? '#dbd9d3' : 'none'}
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
              <path d={CANINE_CROWN} fill="none" stroke="#8c939d" strokeWidth="1.4" />
            </g>
          )}

          {!isStump && !isAbutment && (
            <g className="wedge-shaped">
              <path
                d="M 25,74 C 46,86 74,86 95,74 L 91,88 C 72,96 48,96 29,88 Z"
                fill="transparent"
              />
              <path
                className={tooth33Diagnozis.cervical_caries ? 'cervical-caries' : ''}
                d="M 33,79 C 49,87 71,87 87,79 L 85,86 C 70,92 50,92 35,86 Z"
                fill="transparent"
              />
              <path
                className={[
                  tooth33Diagnozis.wedge_shaped_defect ? 'shaped-defect-stroke' : '',
                  tooth33Diagnozis.seal_cervical ? 'seal-cervical-stroke' : '',
                  tooth33Diagnozis.seal_cervical_color || '',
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
              visibility: tooth33Diagnozis.tartar ? 'inherit' : 'hidden',
              opacity: tooth33Diagnozis.tartar ? 1 : 0,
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
              visibility: tooth33Diagnozis.vinir ? 'inherit' : 'hidden',
              opacity: tooth33Diagnozis.vinir ? 1 : 0,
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
