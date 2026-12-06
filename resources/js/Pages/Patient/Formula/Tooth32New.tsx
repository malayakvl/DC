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
import PeriodontitStage32 from './periodontit32';
import { excludeToothEffect } from '../../../Constants';

// Центральная вертикальная ось формулы (между 41 и 31)
// Центральная вертикальная ось формулы (между 41 и 31)
const FORMULA_CENTER_X = 1049;
const LOCAL_WIDTH = 120;

// ============================================================================
// ПОЗИЦИОНИРОВАНИЕ, РАЗМЕР И СДВИГ (32-й зуб — зеркально от 42-го)
// ============================================================================
const TOOTH_X = FORMULA_CENTER_X * 2 - 938 - LOCAL_WIDTH; // зеркально от 888
const LABEL_X = FORMULA_CENTER_X * 2 - 963; // зеркально от 929
const LABEL_Y = 847; // было 842 — чуть ниже, вровень с линией подписей
const TOP_Y = 923;
const COMMON_Y = 1122;
const ARC_ANGLE = -2;

const COMMON_SCALE_X = 1.01; // ширина бокового вида (1 = базовый размер)
const COMMON_SCALE_Y = 1.02; // высота бокового вида
const COMMON_OFFSET_X = 5; // зеркальный сдвиг бокового вида (px)
const COMMON_OFFSET_Y = 0; // вертикальный сдвиг бокового вида (px)

const TOP_SCALE = 1.0; // масштаб верхнего вида (1 = базовый размер)
const TOP_OFFSET_X = 5; // горизонтальный сдвиг верхнего вида (px)
const TOP_OFFSET_Y = 0; // вертикальный сдвиг верхнего вида (px)

// Правая половина верхнего вида нижнего резца (локальная сетка 120x120, ось x = 60)
const HALF_CONTOUR_RIGHT =
  'M 60,36 C 67,36 74,40 81,47 C 87,53 93,57 94,62 C 95,67 91,71 84,74 C 76,77 68,78 60,78';

const HALF_CONTOUR_CLOSED = `${HALF_CONTOUR_RIGHT} L 60,36 Z`;

const HALF_INNER_RIGHT =
  'M 60,44 C 66,44 71,47 76,52 C 80,56 84,59 85,62 C 86,65 83,68 78,70 C 72,72 66,73 60,73';

const HALF_INNER_CLOSED = `${HALF_INNER_RIGHT} L 60,44 Z`;

const RIGHT_TOP_ZONES: { key: 'top' | 'right' | 'bottom' | 'center'; d: string }[] = [
  {
    key: 'top',
    d: 'M 60,44 C 66,44 71,47 76,52 L 69,58 C 66,55.5 63,55 60,55 Z',
  },
  {
    key: 'right',
    d: 'M 76,52 C 80,56 84,59 85,62 C 85.5,64 84.5,66 82,68 L 73,63 C 74,60 73.5,56 69,58 Z',
  },
  {
    key: 'bottom',
    d: 'M 82,68 C 80,69 79,69.6 78,70 C 72,72 66,73 60,73 L 60,65.5 C 65,65.5 69,65 73,63 Z',
  },
  {
    key: 'center',
    d: 'M 60,55 C 63,55 66,55.5 69,58 C 73.5,56 74,60 73,63 C 69,65 65,65.5 60,65.5 Z',
  },
];

// Боковой вид (локальная сетка 120x250): коронка и корень 32-го зуба
const INCISOR_CROWN =
  'M 31,4 C 45,4 65,4 88,4.5 C 91,5 93,7 93,10 C 94,25 93.5,42 91,58 C 89,71 85,84 81,95 C 78,104 74,111 66,115 C 58,119 48,119 41,114 C 35,110 32,104 30,97 C 27,82 26,64 27,45 C 27.5,31 28.5,17 31,4 Z';

const INCISOR_ROOT =
  'M 30,97 C 32,104 35,110 41,114 C 48,119 58,119 66,115 C 74,111 78,104 81,95 C 79,115 76,145 73,178 C 70,206 67,228 62,240 C 59,246 55,248 51,247 C 47,246 45,241 44,232 C 42,208 40,178 38,150 C 35,128 32,110 30,97 Z';

const COMMON_ZONES: { key: 'left' | 'center' | 'right'; d: string }[] = [
  {
    key: 'left',
    d: 'M 31,4 L 46,4 C 45,25 43,54 39,78 C 37,85 34,90 29,93 C 27,76 26.5,56 27.5,36 C 28,24 29,13 31,4 Z',
  },
  {
    key: 'center',
    d: 'M 46,4 L 74,4 C 73,28 72,56 71,82 C 70.5,91 71.5,96 75,101 C 72,109 68,114 61,117 C 53,120 44,118 38,112 C 33,107 30,101 29,93 C 34,90 37,85 39,78 C 43,54 45,25 46,4 Z',
  },
  {
    key: 'right',
    d: 'M 74,4 L 88,4.5 C 91,5 93,7 93,10 C 94,27 93,47 90,68 C 88.5,80 86,91 82,101 C 78,96 76.5,91 77,82 C 78,56 79,28 74,4 Z',
  },
];

export default function Tooth32() {
  const dispatch = useDispatch<any>();
  const diagnozis = useSelector(getDiagnosisSelector);
  const subDiagnozis = useSelector(getSubDiagnosisSelector);
  const teethDiagnozis = useSelector(getTeethDiagnozisSelector);
  const tooth32Diagnozis = teethDiagnozis?.tooth32 || {};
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
    const currentColor = tooth32Diagnozis[colorKey];

    const nextColor = palette.find((c) => c !== currentColor);
    if (nextColor) {
      tooth32Diagnozis[colorKey] = nextColor;
      tooth32Diagnozis[activeKey] = true;
    } else {
      tooth32Diagnozis[activeKey] = !tooth32Diagnozis[activeKey];
    }
  };

  const setColordedPart = (diag: string, toothPart = '') => {
    if (!toothPart || !teethDiagnozis?.tooth32) return;

    if (diag === 'caries') {
      const cariesKey = `caries_${toothPart}`;
      tooth32Diagnozis[cariesKey] = !tooth32Diagnozis[cariesKey];
      dispatch(setToothDiagnoze({ ...teethDiagnozis }));
    }

    if (diag === 'seal') {
      cycleSealColor(toothPart as 'top' | 'right' | 'bottom' | 'left' | 'center');
      dispatch(setToothDiagnoze({ ...teethDiagnozis }));
    }

    if (diag === 'wedge_shaped_defect') {
      if (wsDefectColor && tooth32Diagnozis.wedge_shaped_defect_color !== wsDefectColor) {
        tooth32Diagnozis.wedge_shaped_defect_color = wsDefectColor;
      } else {
        tooth32Diagnozis.wedge_shaped_defect_color = !tooth32Diagnozis.wedge_shaped_defect_color;
      }
      dispatch(setToothDiagnoze({ ...teethDiagnozis }));
    }
  };

  const showHideTopCommonView = (type: 'over' | 'leave') => {
    if (excludeToothEffect.includes(diagnozis)) return;

    const el32 = document.getElementById('TH-32');
    const el72 = document.getElementById('TH-72');
    if (!el32) return;

    if (type === 'over') {
      if (teethType === 'adult' && !tooth32Diagnozis.show) {
        el72?.classList.remove('f-tooth-active');
        el32.classList.add('f-tooth-active');
      }
    }

    if (type === 'leave') {
      if (teethType === 'adult' && !tooth32Diagnozis.show) {
        el32.classList.remove('f-tooth-active');
        if (teethDiagnozis?.tooth72?.show) {
          el72?.classList.add('f-tooth-active');
        }
      }
    }
  };

  const handleToothClick = () => {
    if (excludeToothEffect.indexOf(diagnozis) < 0) {
      tooth32Diagnozis.show = !tooth32Diagnozis.show;
      if (teethDiagnozis?.tooth72) {
        teethDiagnozis.tooth72.show = false;
      }
    }

    dispatch(setSelectedToothNumber(32));
    dispatch(setChangeDia(Math.random()));

    if (diagnozis) {
      const tDiaData = setupDiagnoze(
        32,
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

  const isAbsent = Boolean(tooth32Diagnozis.absent);
  const isImplant = Boolean(tooth32Diagnozis.implant);
  const isShaper = Boolean(tooth32Diagnozis.shaper);
  const isAbutment = Boolean(tooth32Diagnozis.abutment);
  const isStump = Boolean(tooth32Diagnozis.culttab);
  const hasCrown = Boolean(
    tooth32Diagnozis.temporary_crown ||
    tooth32Diagnozis.ceramic_crown ||
    tooth32Diagnozis.mceramic_crown ||
    tooth32Diagnozis.metalic_crown ||
    tooth32Diagnozis.zirconia_crown
  );
  const activeCrownColor =
    tooth32Diagnozis.ceramic_crown_color ||
    tooth32Diagnozis.mceramic_crown_color ||
    tooth32Diagnozis.metalic_crown_color ||
    tooth32Diagnozis.zirconia_crown_color ||
    '';

  const getZoneClass = (key: string) => {
    const hasCaries = Boolean(tooth32Diagnozis[`caries_${key}`]);
    const hasSeal = Boolean(tooth32Diagnozis[`seal_${key}`]);
    const sealColor = tooth32Diagnozis[`seal_${key}_color`] || '';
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

  const commonTransform = `translate(${TOOTH_X + COMMON_OFFSET_X}, ${COMMON_Y + COMMON_OFFSET_Y}) rotate(${ARC_ANGLE} 60 125) translate(60, 125) scale(${-COMMON_SCALE_X}, ${COMMON_SCALE_Y}) translate(-60, -125)`;
  const topTransform = `translate(${TOOTH_X + TOP_OFFSET_X}, ${TOP_Y + TOP_OFFSET_Y}) rotate(${ARC_ANGLE} 60 60) translate(60, 60) scale(${-TOP_SCALE}, ${TOP_SCALE}) translate(-60, -60)`;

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
              className={`${tooth32Diagnozis.change_color ? 'diagnoze' : ''}`}
              d={HALF_CONTOUR_CLOSED}
              fill="#ffffff"
              stroke="#8c939d"
              strokeWidth="1.4"
            />
            <path d={HALF_INNER_CLOSED} fill="#fffbeb" stroke="#e5e7eb" strokeWidth="0.8" />
          </>
        )}

        {tooth32Diagnozis.tartar && (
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
                  onClick={() => setColordedPart(diagnozis, targetPart)}
                >
                  <path d={d} fill="transparent" />
                  <path className={getZoneClass(targetPart)} d={d} fill="transparent" />
                </g>
              );
            })}
          </g>
        )}

        {tooth32Diagnozis.vinir && (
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
      </g>
    );
  };

  return (
    <>
      <g id="32" className={`tooth-number-active ${teethType === 'child' ? 'hide-number' : ''}`}>
        <text
          transform={`matrix(1 0 0 1 ${LABEL_X} ${LABEL_Y})`}
          className={`st3 st4 st5 ${selectedTooth === 32 ? 'num-active' : ''}`}
        >
          32
        </text>
      </g>

      <g
        id="TH-32"
        className={`f-tooth-init ${(tooth32Diagnozis.show || allTeeth) && !isAbsent ? 'f-tooth-active' : ''} ${teethType}`}
        onClick={handleToothClick}
      >
        <g
          className={`underlay ${selectedTooth === 32 ? 'selected' : ''}`}
          transform={commonTransform}
          onMouseOver={() => showHideTopCommonView('over')}
          onMouseLeave={() => showHideTopCommonView('leave')}
        >
          <path
            d="M 30,3 C 46,3 66,3 89,3.5 C 92,4 94,6 94,9 C 95,27 94,47 91,68 L 74,180 C 71,208 68,230 63,242 C 60,248 55,250 50,249 C 46,248 44,242 43,233 L 28,97 C 26,82 25,64 26,45 C 26.5,30 27.5,16 30,3 Z"
            fill="transparent"
          />
        </g>

        <g
          className="top-view"
          transform={topTransform}
          style={{ visibility: isAbsent ? 'hidden' : 'inherit' }}
          onMouseOver={() => showHideTopCommonView('over')}
          onMouseLeave={() => showHideTopCommonView('leave')}
        >
          {renderOcclusalHalf(false)}
          {renderOcclusalHalf(true)}

          {tooth32Diagnozis.apex && (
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

          {tooth32Diagnozis.pin && (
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

        <g
          id="TH_32"
          className="common-view"
          transform={commonTransform}
          style={{ visibility: isAbsent ? 'hidden' : 'inherit' }}
          onMouseOver={() => showHideTopCommonView('over')}
          onMouseLeave={() => showHideTopCommonView('leave')}
        >
          <g className="dentin">
            {!isImplant && !isShaper && (
              <path
                className={`${tooth32Diagnozis.change_color ? 'diagnoze' : ''}`}
                d={INCISOR_CROWN}
                fill="#ffffff"
              />
            )}
            {!isImplant && !isAbutment && !isShaper && (
              <path
                className={`${tooth32Diagnozis.change_color ? 'diagnoze' : ''}`}
                d={INCISOR_ROOT}
                fill="#fde68a"
              />
            )}
          </g>

          <g className="pulp">
            {!isImplant && !isShaper && (
              <path
                className={`target top ${tooth32Diagnozis.channel_class || ''} ${
                  tooth32Diagnozis.pulpit ? 'pulpit' : ''
                } ${tooth32Diagnozis.periodontit ? 'periodontit' : ''}`}
                d="M 54,58 C 57,56 63,56 66,58 L 63,98 L 57,224 L 53,224 L 55,98 Z"
                fill="transparent"
              />
            )}
            <PeriodontitStage32 />
          </g>

          <g
            className="pin"
            style={{
              visibility: tooth32Diagnozis.pin ? 'inherit' : 'hidden',
              opacity: tooth32Diagnozis.pin ? 1 : 0,
            }}
          >
            <path
              d="M 55,64 L 64,64 L 58,192 L 54,192 Z"
              fill={tooth32Diagnozis.pin ? '#dbd9d3' : 'none'}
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
            <path d="M 54,96 L 65,96 L 58,192 L 54,192 Z" fill="#94a3b8" />
            <path d={INCISOR_CROWN} fill="#e2e8f0" stroke="#64748b" strokeWidth="1.2" />
          </g>

          <g
            className="abutment hEmpty hIntact hRoot"
            style={{
              visibility: isAbutment ? 'inherit' : 'hidden',
              opacity: isAbutment ? 1 : 0,
            }}
          >
            <path d={INCISOR_CROWN} fill="#e5e7eb" stroke="#6b7280" strokeWidth="1.2" />
            <path
              d="M 30,96 L 81,96 L 69,116 L 43,116 Z"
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
            <path d="M 45,74 C 52,70 68,70 75,74 L 71,116 L 47,116 Z" fill="#cbd5e1" />
          </g>

          <g
            className="implant"
            style={{
              visibility: isAbutment || isImplant || isShaper ? 'inherit' : 'hidden',
            }}
          >
            <path
              d="M 43,114 L 71,114 L 64,230 C 62,240 50,240 48,230 Z"
              fill="#d1d5db"
              stroke="#4b5563"
              strokeWidth="1.4"
            />
            {[132, 152, 172, 192, 212].map((y, idx) => (
              <line
                key={idx}
                x1="42"
                y1={y}
                x2="72"
                y2={y + 6}
                stroke="#4b5563"
                strokeWidth="1.5"
              />
            ))}
          </g>

          {!isStump && !isAbutment && !isImplant && !isShaper && (
            <g className="toutline">
              <path d={INCISOR_CROWN} fill="none" stroke="#8c939d" strokeWidth="1.4" />
            </g>
          )}

          {!isStump && !isAbutment && (
            <g className="wedge-shaped">
              <path
                d="M 29,88 C 46,98 66,98 83,88 L 80,104 C 64,114 46,114 31,102 Z"
                fill="transparent"
              />
              <path
                className={tooth32Diagnozis.cervical_caries ? 'cervical-caries' : ''}
                d="M 35,93 C 48,101 64,101 77,93 L 75,102 C 63,109 47,109 36,100 Z"
                fill="transparent"
              />
              <path
                className={[
                  tooth32Diagnozis.wedge_shaped_defect ? 'shaped-defect-stroke' : '',
                  tooth32Diagnozis.seal_cervical ? 'seal-cervical-stroke' : '',
                  tooth32Diagnozis.seal_cervical_color || '',
                ]
                  .filter(Boolean)
                  .join(' ')}
                d="M 35,93 C 48,101 64,101 77,93 L 75,102 C 63,109 47,109 36,100 Z"
                fill="none"
              />
            </g>
          )}

          <g
            className="tartar"
            style={{
              visibility: tooth32Diagnozis.tartar ? 'inherit' : 'hidden',
              opacity: tooth32Diagnozis.tartar ? 1 : 0,
            }}
          >
            <path
              d="M 27,84 C 46,96 66,96 85,84 L 82,108 C 64,119 46,119 29,106 Z"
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
              visibility: tooth32Diagnozis.vinir ? 'inherit' : 'hidden',
              opacity: tooth32Diagnozis.vinir ? 1 : 0,
            }}
          >
            <path
              className={`vinir-fill ${vinirColor || ''}`}
              d={INCISOR_CROWN}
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
              d={INCISOR_CROWN}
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
