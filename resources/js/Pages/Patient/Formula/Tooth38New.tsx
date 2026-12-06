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
import PeriodontitStage38 from './periodontit38';
import { excludeToothEffect } from '../../../Constants';

type ToothZone = 'center' | 'top' | 'bottom' | 'left' | 'right';

// Центральная вертикальная ось формулы (между 41 и 31)
const FORMULA_CENTER_X = 1049;
const LOCAL_WIDTH = 120;

// ============================================================================
// ПОЗИЦИОНИРОВАНИЕ, РАЗМЕР И СДВИГ (38-й зуб — зеркально от 48-го)
// ============================================================================
const TOOTH_X = FORMULA_CENTER_X * 2 - 229 - LOCAL_WIDTH; // зеркально от 205
const LABEL_X = FORMULA_CENTER_X * 2 - 302; // зеркально от 302
const LABEL_Y = 847; // было 842 — чуть ниже, вровень с линией подписей
const TOP_Y = 875;
const COMMON_Y = 1020;
const UNDERLAY_Y = 865;

const TOOTH_TILT_DEG = -11; // противоположный знак угла наклона под дугу

const COMMON_SCALE_X = 1.5; // ширина бокового вида
const COMMON_SCALE_Y = 1.4; // высота бокового вида
const COMMON_OFFSET_X = -10; // зеркальный сдвиг бокового вида (px)
const COMMON_OFFSET_Y = 29; // вертикальный сдвиг бокового вида (px)

const TOP_SCALE = 1.5; // масштаб верхнего вида
const TOP_OFFSET_X = -50; // зеркальный сдвиг верхнего вида (px)
const TOP_OFFSET_Y = 10; // вертикальный сдвиг верхнего вида (px)

// Нижний третий моляр — самый вариабельный из постоянных моляров.
// Здесь использован самостоятельный усреднённый вариант: более округлая,
// слегка асимметричная коронка и сужение в дистальном направлении.
const OCCLUSAL_CONTOUR =
  'M 23,27 C 31,17 43,13 54,16 C 63,13 78,15 88,22 C 99,30 102,43 100,55 C 104,67 101,81 92,92 C 83,103 69,107 57,104 C 46,108 32,104 23,95 C 15,87 16,73 13,62 C 16,51 14,38 23,27 Z';

// Внутренняя жевательная площадка оставляет неровный эмалевый валик.
const OCCLUSAL_INNER_FIELD =
  'M 30,33 C 38,25 47,24 55,27 C 63,24 75,26 83,32 C 91,39 92,49 90,59 C 94,69 90,79 83,86 C 76,94 65,96 57,93 C 48,97 37,93 30,85 C 24,78 26,69 23,61 C 26,51 23,40 30,33 Z';

const OCCLUSAL_ZONES: { key: ToothZone; d: string; className: string }[] = [
  {
    key: 'top',
    className: 'caries-top',
    d: 'M 34,28 C 44,21 53,24 60,23 C 67,24 76,21 86,28 L 75,41 C 66,38 54,38 45,41 Z',
  },
  {
    key: 'right',
    className: 'caries-right',
    d: 'M 86,28 C 95,38 93,50 96,60 C 93,70 95,82 86,92 L 75,78 C 78,66 78,54 75,41 Z',
  },
  {
    key: 'bottom',
    className: 'caries-bottom',
    d: 'M 86,92 C 76,99 67,96 60,97 C 53,96 44,99 34,92 L 45,78 C 54,82 66,82 75,78 Z',
  },
  {
    key: 'left',
    className: 'caries-left',
    d: 'M 34,92 C 25,82 27,70 24,60 C 27,50 25,38 34,28 L 45,41 C 42,54 42,66 45,78 Z',
  },
  {
    key: 'center',
    className: 'caries-center',
    d: 'M 45,41 C 54,38 66,38 75,41 C 78,54 78,66 75,78 C 66,82 54,82 45,78 C 42,66 42,54 45,41 Z',
  },
];

// Короткая, несимметричная фиссурная сеть с центральной ямкой: у третьего
// моляра рисунок обычно менее регулярный, чем у 36–37.
const FISSURE_PATHS = [
  'M 27,58 C 34,55 39,58 44,61 C 49,64 53,62 57,59 C 62,57 66,59 70,62 C 76,66 82,62 87,57',
  'M 55,30 C 52,38 57,44 55,50 C 53,55 54,58 57,59',
  'M 57,59 C 60,67 56,74 59,81 C 60,85 60,88 59,91',
  'M 44,61 C 41,56 37,52 33,49',
  'M 70,62 C 76,65 80,69 82,74',
  'M 57,59 C 62,54 66,49 67,43',
];

// Щечный вид: три бугорка читаются в силуэте, дистальный край компактнее.
const LATERAL_CROWN_CONTOUR =
  'M 17,26 C 23,16 34,11 44,14 C 51,17 55,22 59,20 C 65,16 70,12 78,13 C 87,14 94,18 99,25 C 104,33 105,43 102,52 C 101,61 98,68 94,76 L 90,82 C 73,90 49,89 28,82 L 21,75 C 16,66 13,57 14,48 C 14,39 12,32 17,26 Z';

const FUSED_ROOTS_CONTOUR =
  'M 27,79 C 28,98 29,116 31,133 C 33,153 35,169 40,178 C 45,187 52,188 57,180 C 61,174 62,162 63,149 C 65,163 67,175 72,181 C 78,187 85,183 88,174 C 92,161 91,141 92,122 L 94,79 Z';

const ROOT_PULP_CONTOUR =
  'M 38,52 C 47,47 72,47 81,52 L 78,76 C 74,81 68,83 63,81 L 66,143 C 68,158 67,170 64,175 L 60,176 L 58,114 L 54,176 L 49,175 C 46,169 46,158 48,144 L 53,81 C 47,83 42,81 38,76 Z';

const LATERAL_RIDGE_PATHS = [
  'M 25,35 C 35,30 45,31 54,36',
  'M 62,35 C 71,29 82,31 91,36',
  'M 54,36 C 57,40 60,41 64,36',
];

const LATERAL_ZONES: { key: Exclude<ToothZone, 'top'>; d: string; className: string }[] = [
  {
    key: 'left',
    className: 'caries-left',
    d: 'M 19,20 C 12,33 12,52 17,67 L 33,61 C 30,48 30,34 34,24 Z',
  },
  {
    key: 'right',
    className: 'caries-right',
    d: 'M 101,20 C 108,33 108,52 103,67 L 87,61 C 90,48 90,34 86,24 Z',
  },
  {
    key: 'center',
    className: 'caries-center',
    d: 'M 34,24 C 48,19 72,19 86,24 L 87,61 C 69,67 51,67 33,61 Z',
  },
  {
    key: 'bottom',
    className: 'caries-bottom',
    d: 'M 17,67 C 38,79 82,79 103,67 L 97,82 C 76,91 44,91 23,82 Z',
  },
];

export default function Tooth38() {
  const dispatch = useDispatch<any>();
  const [isHovered, setIsHovered] = useState(false);

  const diagnozis = useSelector(getDiagnosisSelector);
  const subDiagnozis = useSelector(getSubDiagnosisSelector);
  const teethDiagnozis = useSelector(getTeethDiagnozisSelector);
  const tooth = teethDiagnozis?.tooth38 || {};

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

  const updateToothState = (patch: Record<string, any>) => {
    dispatch(
      setToothDiagnoze({
        ...teethDiagnozis,
        tooth38: {
          ...tooth,
          ...patch,
        },
      })
    );
  };

  const handleZoneClick = (e: React.MouseEvent, zone: ToothZone) => {
    e.stopPropagation();

    if (diagnozis === 'caries') {
      const key = `caries_${zone}`;
      updateToothState({ [key]: !tooth[key] });
      return;
    }

    if (diagnozis === 'seal') {
      const activeKey = `seal_${zone}`;
      const colorKey = `seal_${zone}_color`;
      const currentColor = tooth[colorKey];
      const palette = [sealColor1, sealColor2, sealColor3].filter(Boolean);
      const nextColor = palette.find((c) => c !== currentColor);

      if (nextColor) {
        updateToothState({ [colorKey]: nextColor, [activeKey]: true });
      } else {
        updateToothState({ [activeKey]: !tooth[activeKey] });
      }
      return;
    }

    if (diagnozis === 'wedge_shaped_defect') {
      if (tooth.wedge_shaped_defect_color !== wsDefectColor && wsDefectColor !== '') {
        updateToothState({ wedge_shaped_defect_color: wsDefectColor });
      } else {
        updateToothState({
          wedge_shaped_defect_color: !tooth.wedge_shaped_defect_color,
        });
      }
    }
  };

  const handleToothClick = () => {
    console.log('handleToothClick')
    const nextShow = !excludeToothEffect.includes(diagnozis) ? !tooth.show : tooth.show;
    const nextState = {
      ...teethDiagnozis,
      tooth38: { ...tooth, show: nextShow },
    };

    dispatch(setSelectedToothNumber(38));
    dispatch(setChangeDia(Math.random()));

    if (diagnozis) {
      const updated = setupDiagnoze(
        38,
        diagnozis,
        subDiagnozis,
        nextState,
        dispatch,
        vinirColor,
        ceramicCrownColor,
        mceramicCrownColor,
        metalicCrownColor,
        zirconiaCrownColor,
        wsDefectColor
      );
      dispatch(setToothDiagnoze(updated));
    } else {
      dispatch(setToothDiagnoze(nextState));
    }
  };

  const handleHover = (hover: boolean) => {
    if (!excludeToothEffect.includes(diagnozis) && teethType === 'adult' && !tooth.show) {
      setIsHovered(hover);
    }
  };

  const hasCrown =
    tooth.temporary_crown ||
    tooth.ceramic_crown ||
    tooth.mceramic_crown ||
    tooth.metalic_crown ||
    tooth.zirconia_crown;

  const isImplantLike = tooth.implant || tooth.shaper;
  const isProstheticOrApex =
    tooth.culttab || tooth.abutment || tooth.implant || tooth.shaper || tooth.apex;

  const isActive = ((tooth.show || allTeeth) && !tooth.absent) || isHovered;

  const crownClasses = [
    'temporary-crown',
    'crown-fill',
    diagnozis,
    tooth.ceramic_crown_color,
    tooth.mceramic_crown_color,
    tooth.metalic_crown_color,
    tooth.zirconia_crown_color,
  ]
    .filter(Boolean)
    .join(' ');

  const getZoneClassName = (zone: ToothZone, baseClass: string) =>
    [
      'st8',
      baseClass,
      ['caries', 'seal'].includes(diagnozis) ? 'caries-stroke' : '',
      tooth[`caries_${zone}`] ? 'caries-fill' : '',
      tooth[`seal_${zone}`] ? `seal-fill ${tooth[`seal_${zone}_color`] || ''}` : '',
    ]
      .filter(Boolean)
      .join(' ');

  // Разворачиваем геометрию зуба по X относительно локального центра (x = 60), сохраняя наклон и масштаб
  const underlayTransform = `translate(${TOOTH_X + COMMON_OFFSET_X - 30}, ${UNDERLAY_Y + COMMON_OFFSET_Y}) rotate(${TOOTH_TILT_DEG} 60 165) translate(60, 0) scale(${-COMMON_SCALE_X}, ${COMMON_SCALE_Y}) translate(-60, 0)`;
  const commonTransform = `translate(${TOOTH_X + COMMON_OFFSET_X}, ${COMMON_Y + COMMON_OFFSET_Y}) rotate(${TOOTH_TILT_DEG} 60 65) translate(60, 65) scale(${-COMMON_SCALE_X}, ${COMMON_SCALE_Y}) translate(-60, -65)`;
  const topTransform = `translate(${TOOTH_X + TOP_OFFSET_X }, ${TOP_Y + TOP_OFFSET_Y}) rotate(${TOOTH_TILT_DEG} 60 60) translate(60, 60) scale(${-TOP_SCALE}, ${TOP_SCALE}) translate(-60, -60)`;

  return (
    <>
      <g id="38" className={`tooth-number-active ${teethType === 'child' ? 'hide-number' : ''}`}>
        <text
          transform={`matrix(1 0 0 1 ${LABEL_X} ${LABEL_Y})`}
          className={`st3 st4 st5 ${selectedTooth === 38 ? 'num-active' : ''}`}
        >
          38
        </text>
      </g>

      <g
        id="TH-38"
        className={`f-tooth-init ${isActive ? 'f-tooth-active' : ''} ${teethType}`}
        onClick={handleToothClick}
        onMouseEnter={() => handleHover(true)}
        onMouseLeave={() => handleHover(false)}
      >
        <g
          transform={underlayTransform}
          className={`underlay ${selectedTooth === 38 ? 'selected' : ''}`}
        >
          <path
            className="st40"
            d="M 20,12 C 44,0 76,0 100,12 C 116,24 118,52 112,80 C 107,102 113,126 115,152 C 117,186 105,244 85,296 C 75,322 62,336 48,332 C 34,328 24,300 18,264 C 12,224 7,182 9,148 C 11,122 14,102 8,80 C 2,52 4,24 20,12 Z"
          />
        </g>

        <g
          className="top-view"
          transform={topTransform}
          style={{ visibility: tooth.absent ? 'hidden' : 'inherit' }}
        >
          {!isProstheticOrApex && (
            <>
              <path
                className={`st46 ${tooth.change_color ? 'diagnoze-opacity' : ''}`}
                d={OCCLUSAL_CONTOUR}
                fill="#ffffff"
                stroke="#8c939d"
                strokeWidth="1.4"
              />
              <path d={OCCLUSAL_INNER_FIELD} fill="#fffbeb" stroke="#e5e7eb" strokeWidth="0.8" />
            </>
          )}

          {tooth.apex && (
            <g className="pulp">
              <path className="st24 change-color apex" d={OCCLUSAL_CONTOUR} fill="#ffffff" />
              <circle cx="45" cy="46" r="7.5" fill="#e80808" />
              <circle cx="75" cy="46" r="7.5" fill="#e80808" />
              <circle cx="60" cy="74" r="8" fill="#e80808" />
            </g>
          )}

          {isImplantLike && (
            <g className="implant">
              <circle className="st48" cx="60" cy="60" r="28" />
              <circle className="st50 st51" cx="60" cy="60" r="18" />
              <path
                className="st52"
                d="M 48,60 L 72,60 M 60,48 L 60,72 M 51,51 L 69,69 M 69,51 L 51,69"
              />
            </g>
          )}

          {(tooth.abutment || tooth.culttab) && (
            <g className={tooth.abutment ? 'abutment' : 'stump'}>
              <path className="st47" d={OCCLUSAL_CONTOUR} />
              <path className="st47" d={OCCLUSAL_INNER_FIELD} />
              {tooth.abutment && <circle className="st45" cx="60" cy="60" r="12" />}
            </g>
          )}

          {tooth.pin && (
            <g className="pin">
              <circle cx="60" cy="60" r="10.5" fill="#1f2937" />
            </g>
          )}

          {tooth.tartar && (
            <g className="tartar">
              <path
                className="st61 level1"
                fillRule="evenodd"
                d="M 18,12 C 40,2 80,2 102,12 C 115,32 114,50 116,60 C 114,70 115,88 102,108 C 80,118 40,118 18,108 C 5,88 6,70 4,60 C 6,50 5,32 18,12 Z M 26,18 C 14,29 16,47 12,60 C 16,73 14,91 26,102 C 38,111 51,106 60,108 C 69,106 82,111 94,102 C 106,91 104,73 108,60 C 104,47 106,29 94,18 C 82,9 69,14 60,12 C 51,14 38,9 26,18 Z"
              />
            </g>
          )}

          {!isProstheticOrApex && (
            <g className="header caries-filling">
              {OCCLUSAL_ZONES.map(({ key, d, className }) => (
                <path
                  key={key}
                  className={getZoneClassName(key, className)}
                  d={d}
                  onClick={(e) => handleZoneClick(e, key)}
                />
              ))}
            </g>
          )}

          {tooth.vinir && (
            <g className="vinir">
              <path
                className={`vinir-fill ${tooth.vinir_color || ''}`}
                d="M 15,86 C 36,112 84,112 105,86 L 97,79 C 78,100 42,100 23,79 Z"
              />
            </g>
          )}

          {hasCrown && (
            <g className="crown">
              <path className={`st46 target ${crownClasses}`} d={OCCLUSAL_CONTOUR} />
            </g>
          )}

          {!isProstheticOrApex && (
            <g className="fissures" style={{ pointerEvents: 'none' }}>
              {FISSURE_PATHS.map((d, idx) => (
                <path
                  key={idx}
                  className={`fissure1 ${tooth.fissure ? 'diagnoze' : ''}`}
                  d={d}
                  fill="none"
                  stroke={tooth.fissure ? '#475569' : '#cbd5e1'}
                  strokeWidth={tooth.fissure ? '2.2' : '0.85'}
                  strokeLinecap="round"
                  strokeLinejoin="round"
                  vectorEffect="non-scaling-stroke"
                />
              ))}
            </g>
          )}
        </g>

        <g
          className="common-view"
          transform={commonTransform}
          style={{ visibility: tooth.absent ? 'hidden' : 'inherit' }}
        >
          {!isImplantLike && !tooth.abutment && (
            <g className="dentin">
              <path
                className={`st10 change-color ${tooth.change_color ? 'diagnoze' : ''}`}
                d={FUSED_ROOTS_CONTOUR}
              />
            </g>
          )}

          <g className="pulp">
            <path
              className={`st22 target top ${tooth.channel_class || ''} ${tooth.pulpit ? 'pulpit' : ''} ${tooth.periodontit ? 'periodontit' : ''}`}
              d={ROOT_PULP_CONTOUR}
            />
            <PeriodontitStage38 />
          </g>

          {tooth.pin && (
            <g className="pin">
              <path
                className="st57"
                d="M 46,64 L 52,65 L 45,144 L 40,143 Z"
                style={{ fill: '#dbd9d3' }}
              />
            </g>
          )}

          {tooth.culttab && (
            <g className="stump">
              <path className="st14" d="M 46,76 L 54,76 L 45,144 L 40,143 Z" />
              <path
                className="st15"
                d="M 24,22 C 42,14 78,14 96,22 L 97,78 C 76,88 44,88 23,78 Z"
              />
            </g>
          )}

          {tooth.abutment && (
            <g className="abutment">
              <path
                className="st17"
                d="M 26,20 C 44,12 76,12 94,20 L 96,76 C 74,86 46,86 24,76 Z"
              />
              <path className="st16" d="M 24,76 L 96,76 L 80,94 L 40,94 Z" />
            </g>
          )}

          {(tooth.abutment || isImplantLike) && (
            <g className="implant">
              <path className="st18" d="M 42,90 L 78,90 L 72,166 C 70,174 50,174 48,166 Z" />
              <line className="st19" x1="41" y1="104" x2="79" y2="110" />
              <line className="st19" x1="42" y1="120" x2="78" y2="126" />
              <line className="st19" x1="44" y1="136" x2="76" y2="142" />
              <line className="st19" x1="46" y1="152" x2="74" y2="158" />
            </g>
          )}

          {!isProstheticOrApex && (
            <g className="toutline">
              <path
                className={`st46 ${tooth.change_color ? 'diagnoze' : ''}`}
                d={LATERAL_CROWN_CONTOUR}
                fill="#ffffff"
                stroke="#8c939d"
                strokeWidth="1.4"
              />
              <g className="cusp-ridges" pointerEvents="none">
                {LATERAL_RIDGE_PATHS.map((d) => (
                  <path
                    key={d}
                    d={d}
                    fill="none"
                    stroke="#cbd5e1"
                    strokeWidth="0.75"
                    strokeLinecap="round"
                    vectorEffect="non-scaling-stroke"
                  />
                ))}
              </g>
            </g>
          )}

          {!tooth.culttab && !tooth.abutment && (
            <g className="wedge-shaped">
              <path
                className={`st7 ${tooth.cervical_caries ? 'cervical-caries' : ''} st60 ${
                  tooth.wedge_shaped_defect ? 'shaped-defect-stroke' : ''
                } ${tooth.seal_cervical ? 'seal-cervical-stroke' : ''} ${
                  tooth.seal_cervical_color || ''
                }`}
                d="M 23,72 C 44,82 76,82 97,72 L 94,82 C 75,91 45,91 26,82 Z"
              />
            </g>
          )}

          {tooth.tartar && (
            <g className="tartar">
              <path
                className="st61 level1"
                d="M 17,70 C 42,82 78,82 103,70 L 100,90 C 76,100 44,100 20,90 Z"
              />
            </g>
          )}

          {!isProstheticOrApex && (
            <g className="header caries-filling">
              {LATERAL_ZONES.map(({ key, d, className }) => (
                <path
                  key={key}
                  className={getZoneClassName(key, className)}
                  d={d}
                  onClick={(e) => handleZoneClick(e, key)}
                />
              ))}
            </g>
          )}

          {tooth.vinir && (
            <g className="vinir">
              <path className={`vinir-fill ${tooth.vinir_color || ''}`} d={LATERAL_CROWN_CONTOUR} />
            </g>
          )}

          {hasCrown && (
            <g className="crown">
              <path className={crownClasses} d={LATERAL_CROWN_CONTOUR} />
            </g>
          )}
        </g>
      </g>
    </>
  );
}
