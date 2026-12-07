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
import PeriodontitStage16 from './periodontit16';
import { excludeToothEffect } from '../../../Constants';

// ============================================================================
// НАСТРОЙКИ ПОЗИЦИИ И РАЗМЕРА ЗУБА 16 (подгоняй под соседние 15 и 17)
// ============================================================================
// const TOOTH_X = 530; // центр зуба 16 по X
// const LABEL_X = 507.5; // подпись "16" по X
// const LABEL_Y = 720; // подпись "16" по Y
// const TOP_Y = 598.5; // центр верхнего вида (окклюзия) по Y
// const COMMON_Y = 320; // центр бокового вида (корень + коронка) по Y
// const UNDERLAY_Y = 430; // центр подсветки/выделения по Y
//
// const TOOTH_TILT_DEG = 0; // наклон вдоль дуги
//
// const COMMON_SCALE_X = 1.1;
// const COMMON_SCALE_Y = 1.2;
// const COMMON_OFFSET_X = 0;
// const COMMON_OFFSET_Y = 0;
//
// const TOP_SCALE = 1.1;
// const TOP_OFFSET_X = 0;
// const TOP_OFFSET_Y = -10;
const TOOTH_X = 530;
const LABEL_X = 507.5;
const LABEL_Y = 720;
const TOP_Y = 592;
const COMMON_Y = 335;

const TOOTH_TILT_DEG = 0;

const COMMON_SCALE_X = 1.12;
const COMMON_SCALE_Y = 1.18;
const COMMON_OFFSET_X = 0;
const COMMON_OFFSET_Y = 0;

const TOP_SCALE = 1.08;
const TOP_OFFSET_X = 0;
const TOP_OFFSET_Y = 0;

// Цвета внутренней жевательной площадки, тёплого свечения и контуров
const ENAMEL_OUTER_FILL = '#ffffff';
const ENAMEL_OUTER_STROKE = '#8c939d';
const OCCLUSAL_INNER_FILL = '#fffbeb';
const OCCLUSAL_INNER_STROKE = '#efe6c2';
const FISSURE_STROKE_IDLE = '#8b95a5';
const FISSURE_STROKE_ACTIVE = '#475569';
const CROWN_OUTLINE_STROKE = '#8f8f8f';
const CROWN_WARM_GLOW_COLOR = '#fff8e6';
const CROWN_WARM_GLOW_ID = 'tooth16WarmGlow';

type ToothZone = 'center' | 'top' | 'bottom' | 'left' | 'right';

interface ZoneConfig {
  key: ToothZone;
  className: string;
  d: string;
}

// Окклюзионный вид верхнего первого моляра: широкая ромбовидная коронка с
// четырьмя развитыми бугорками. Она намеренно массивнее и регулярнее 17.
const TOP_OUTER_D =
  'M-55 -31C-41 -48 -19 -53 -2 -45C17 -53 41 -46 53 -29C63 -10 60 16 47 35C31 51 6 53 -13 45C-33 51 -53 40 -60 20C-66 1 -65 -18 -55 -31Z';

const TOP_INNER_FIELD_D =
  'M-43 -24C-32 -38 -15 -41 -2 -35C12 -41 30 -36 39 -24C48 -9 46 12 36 26C23 39 5 41 -9 35C-25 40 -41 31 -47 15C-52 1 -51 -14 -43 -24Z';

const TOP_ZONES_NEW: ZoneConfig[] = [
  {
    key: 'center',
    className: 'caries-center',
    d: 'M-18 -13C-6 -19 10 -19 20 -12C25 -5 25 6 19 13C9 19 -7 19 -18 13C-23 6 -23 -5 -18 -13Z',
  },
  {
    key: 'top',
    className: 'caries-top',
    d: 'M-37 -35C-16 -46 19 -46 39 -33L20 -12C10 -19 -6 -19 -18 -13L-37 -35Z',
  },
  {
    key: 'bottom',
    className: 'caries-bottom',
    d: 'M-38 34C-18 46 17 46 37 35L19 13C9 19 -7 19 -18 13L-38 34Z',
  },
  {
    key: 'left',
    className: 'caries-left target',
    d: 'M-37 -35L-18 -13C-23 -5 -23 6 -18 13L-38 34C-50 17 -50 -18 -37 -35Z',
  },
  {
    key: 'right',
    className: 'caries-right',
    d: 'M39 -33C50 -17 50 18 37 35L19 13C25 6 25 -5 20 -12L39 -33Z',
  },
];

// Центральная борозда с косым гребнем и короткими добавочными бороздами.
const FISSURE_PATHS_NEW = [
  'M-37 -5C-27 -11 -17 -6 -7 -1C2 4 10 0 20 6C27 10 33 17 39 23',
  'M-7 -1C-11 -13 -7 -24 0 -32',
  'M-7 -1C1 -9 10 -15 20 -22',
  'M-7 -1C-2 10 -3 21 -9 31',
  'M20 6C29 1 35 -7 40 -14',
  'M12 3C18 12 23 20 26 28',
];

// Боковой вид: крупная коронка, выраженные щёчные бугорки и широкая шейка.
const COMMON_CROWN_D =
  'M-52 16C-43 5 -30 1 -19 9C-9 1 4 1 14 8C25 2 40 5 51 17C63 37 63 76 50 97C35 109 13 110 0 104C-13 110 -35 109 -51 97C-64 76 -64 37 -52 16Z';

// Мягкое кремово-тёплое свечение внутри коронки (#fff8e6)
const CROWN_GLOW_AREA_D =
  'M-46 23C-34 14 -22 11 -13 17C-4 11 7 11 17 17C28 12 39 15 46 24C55 42 55 72 43 89C30 99 11 100 0 95C-11 100 -30 99 -43 89C-55 72 -55 42 -46 23Z';

// Три хорошо разведённых корня: нёбный — самый объёмный и длинный, щёчные —
// тоньше. Такой силуэт отделяет 16 и от 17, и от более вариабельной 18.
const COMMON_ROOT_D = [
  'M-51 15',
  'C-53 -33 -46 -91 -34 -128',
  'C-30 -142 -18 -143 -13 -129',
  'C-5 -100 -1 -54 0 -12',
  'H5',
  'C6 -62 10 -115 20 -140',
  'C25 -153 38 -151 42 -136',
  'C49 -106 51 -60 50 -12',
  'H55',
  'C56 -58 60 -100 68 -123',
  'C73 -136 84 -133 87 -119',
  'C91 -87 79 -33 55 15',
  'C27 3 -25 3 -51 15 Z',
].join(' ');

const ROOT_SEPARATION_RIDGES = ['M-5 12C-9 -31 -14 -72 -22 -105', 'M50 12C55 -30 63 -72 75 -105'];

const CROWN_RIDGE_PATHS = ['M-39 18C-25 12 -10 13 0 20', 'M0 20C14 12 32 14 43 22'];

const COMMON_ZONES_NEW: ZoneConfig[] = [
  {
    key: 'center',
    className: 'caries-center',
    d: 'M-15 43C-4 38 10 38 20 43C25 50 25 63 20 69C10 74 -4 74 -15 69C-20 63 -20 50 -15 43Z',
  },
  {
    key: 'top',
    className: 'caries-top',
    d: 'M-45 16C-19 5 22 5 46 16L20 43C10 38 -4 38 -15 43L-45 16Z',
  },
  {
    key: 'bottom',
    className: 'caries-bottom',
    d: 'M-45 93C-24 104 -10 104 0 99C10 104 24 104 46 93L20 69C10 74 -4 74 -15 69L-45 93Z',
  },
  {
    key: 'left',
    className: 'caries-left target',
    d: 'M-45 16L-15 43C-20 50 -20 63 -15 69L-45 93C-56 72 -56 38 -45 16Z',
  },
  {
    key: 'right',
    className: 'caries-right',
    d: 'M46 16C57 38 57 72 46 93L20 69C25 63 25 50 20 43L46 16Z',
  },
];

const IMPLANT_RINGS_NEW = [
  { cy: -86, rx: 14, ry: 3.5 },
  { cy: -71.5, rx: 16.5, ry: 4 },
  { cy: -57, rx: 19, ry: 4 },
  { cy: -42.5, rx: 21.5, ry: 4.5 },
  { cy: -28, rx: 24, ry: 4.5 },
  { cy: -13.5, rx: 26.5, ry: 5 },
];

export default function Tooth16New() {
  const dispatch = useDispatch<any>();
  const [isHovered, setIsHovered] = useState(false);

  const diagnozis = useSelector(getDiagnosisSelector);
  const subDiagnozis = useSelector(getSubDiagnosisSelector);
  const teethDiagnozis = useSelector(getTeethDiagnozisSelector);
  const tooth = teethDiagnozis.tooth16;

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
        tooth16: {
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
      const nextColor = palette.find((color) => color !== currentColor);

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
    const nextShow = !excludeToothEffect.includes(diagnozis) ? !tooth.show : tooth.show;
    const nextState = {
      ...teethDiagnozis,
      tooth16: { ...tooth, show: nextShow },
    };

    dispatch(setSelectedToothNumber(16));
    dispatch(setChangeDia(Math.random()));

    if (diagnozis) {
      const updated = setupDiagnoze(
        16,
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
      'caries-shape',
      baseClass,
      ['caries', 'seal'].includes(diagnozis) ? 'caries-stroke' : '',
      tooth[`caries_${zone}`] ? 'caries-fill' : '',
      tooth[`seal_${zone}`] ? `seal-fill ${tooth[`seal_${zone}_color`] || ''}` : '',
    ]
      .filter(Boolean)
      .join(' ');

  const topTransform = `translate(${TOOTH_X + TOP_OFFSET_X}, ${TOP_Y + TOP_OFFSET_Y}) scale(${TOP_SCALE}) rotate(${TOOTH_TILT_DEG})`;
  const commonTransform = `translate(${TOOTH_X + COMMON_OFFSET_X}, ${COMMON_Y + COMMON_OFFSET_Y}) scale(${COMMON_SCALE_X}, ${COMMON_SCALE_Y}) rotate(${TOOTH_TILT_DEG})`;

  return (
    <>
      <g id="16" className={`tooth-number-active ${teethType === 'child' ? 'hide-number' : ''}`}>
        <text
          transform={`matrix(1 0 0 1 ${LABEL_X} ${LABEL_Y})`}
          className={`st3 st4 st5 ${selectedTooth === 16 ? 'num-active' : ''}`}
        >
          16
        </text>
      </g>

      <g
        id="TH-16"
        className={`f-tooth-init ${isActive ? 'f-tooth-active' : ''} ${teethType}`}
        onClick={handleToothClick}
        onMouseEnter={() => handleHover(true)}
        onMouseLeave={() => handleHover(false)}
      >
        <defs>
          <radialGradient id={CROWN_WARM_GLOW_ID} cx="50%" cy="46%" r="56%">
            <stop offset="0%" stopColor={CROWN_WARM_GLOW_COLOR} stopOpacity="1" />
            <stop offset="58%" stopColor={CROWN_WARM_GLOW_COLOR} stopOpacity="0.88" />
            <stop offset="100%" stopColor={CROWN_WARM_GLOW_COLOR} stopOpacity="0" />
          </radialGradient>
        </defs>

        <g className={`underlay ${selectedTooth === 16 ? 'selected' : ''}`} pointerEvents="none">
          <defs>
            <mask
              id="underlay-top-mask-16"
              maskUnits="userSpaceOnUse"
              x="-120"
              y="-100"
              width="240"
              height="200"
              style={{ maskType: 'luminance' }}
            >
              <rect x="-120" y="-100" width="240" height="200" fill="white" />
              <path d={TOP_OUTER_D} style={{ fill: 'black', stroke: 'none' }} />
            </mask>
            <mask
              id="underlay-common-mask-16"
              maskUnits="userSpaceOnUse"
              x="-120"
              y="-190"
              width="260"
              height="340"
              style={{ maskType: 'luminance' }}
            >
              <rect x="-120" y="-190" width="260" height="340" fill="white" />
              <path d={COMMON_CROWN_D} style={{ fill: 'black', stroke: 'none' }} />
              <path d={COMMON_ROOT_D} style={{ fill: 'black', stroke: 'none' }} />
            </mask>
          </defs>
          <g transform={topTransform} mask="url(#underlay-top-mask-16)">
            <path d={TOP_OUTER_D} />
          </g>
          <g transform={commonTransform} mask="url(#underlay-common-mask-16)">
            <path d={COMMON_CROWN_D} />
            <path d={COMMON_ROOT_D} />
          </g>
        </g>

        <g
          id="T_16_up"
          className="top-view"
          transform={topTransform}
          style={{ visibility: tooth.absent ? 'hidden' : 'inherit' }}
        >
          {!isProstheticOrApex && (
            <>
              <path
                className={`st46 ${tooth.change_color ? 'diagnoze-opacity' : ''}`}
                d={TOP_OUTER_D}
                fill={ENAMEL_OUTER_FILL}
                stroke={ENAMEL_OUTER_STROKE}
                strokeWidth="1.4"
              />
              <path
                d={TOP_INNER_FIELD_D}
                fill={OCCLUSAL_INNER_FILL}
                stroke={OCCLUSAL_INNER_STROKE}
                strokeWidth="0.9"
              />
            </>
          )}

          {tooth.apex && (
            <g className="pulp">
              <path className="change-color apex" d={TOP_OUTER_D} fill="#ffffff" />
              <ellipse cx="-12" cy="-8" rx="7" ry="5" fill="#e80808" />
              <ellipse cx="12" cy="-8" rx="7" ry="5" fill="#e80808" />
              <ellipse cx="0" cy="11" rx="8.5" ry="6" fill="#e80808" />
            </g>
          )}

          {isImplantLike && (
            <g className="implant hEmpty hIntact hRoot">
              <circle className="st48" cx="0" cy="0" r="26" />
              <circle className="st47" cx="0" cy="0" r="18" />
              <circle className="st45" cx="0" cy="0" r="9" />
            </g>
          )}

          {tooth.abutment && (
            <g className="abutment hEmpty hIntact hRoot">
              <path className="st47" d={TOP_OUTER_D} />
              <ellipse className="st47" cx="0" cy="0" rx="21" ry="16" />
              <circle className="st45" cx="0" cy="0" r="10.5" />
            </g>
          )}

          {tooth.pin && (
            <g className="pin">
              <circle cx="0" cy="0" r="10" fill="#1f2937" />
            </g>
          )}

          {tooth.culttab && (
            <g className="stump hEmpty hIntact hImplant">
              <path className="st47" d={TOP_OUTER_D} />
              <ellipse className="st47" cx="0" cy="0" rx="20" ry="15" />
            </g>
          )}

          <g className="tartar hImplant hEmpty" style={{ opacity: tooth.tartar ? 1 : 0 }}>
            <path
              className="st61 level2"
              d="M-51 -48C-24 -64 28 -64 54 -47C69 -24 69 24 53 48C28 64 -24 64 -50 47C-66 24 -66 -24 -51 -48Z"
            />
            <path className="st61 level1" d={TOP_OUTER_D} />
          </g>

          {!isProstheticOrApex && (
            <g className="header caries-filling">
              {TOP_ZONES_NEW.map(({ key, className, d }) => (
                <path
                  key={key}
                  className={getZoneClassName(key, className)}
                  d={d}
                  onClick={(e) => handleZoneClick(e, key)}
                />
              ))}
            </g>
          )}

          <g className="hEmpty hImplant hRoot">
            <g
              className="vinir"
              style={{
                visibility: tooth.vinir ? 'inherit' : 'hidden',
                opacity: tooth.vinir ? 1 : 0,
              }}
            >
              <path
                className={`vinir-fill ${tooth.vinir_color || ''}`}
                d="M-46 -44C-20 -58 24 -58 49 -42L39 -33C19 -46 -16 -46 -37 -35L-46 -44Z"
              />
            </g>
          </g>

          {hasCrown && (
            <g className="crown">
              <path className={`st46 target ${crownClasses}`} d={TOP_OUTER_D} />
            </g>
          )}

          {!isProstheticOrApex && (
            <g className="fissures hEmpty hRoot hImplant" style={{ pointerEvents: 'none' }}>
              {FISSURE_PATHS_NEW.map((d, index) => (
                <path
                  key={`fissure-${index}`}
                  className={`fissure1 ${tooth.fissure ? 'diagnoze' : ''}`}
                  d={d}
                  fill="none"
                  stroke={tooth.fissure ? FISSURE_STROKE_ACTIVE : FISSURE_STROKE_IDLE}
                  strokeWidth={tooth.fissure ? '2' : '1'}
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
          <g className="dentin">
            {!isImplantLike && !tooth.abutment && (
              <g>
                <path
                  className={`st9 change-color ${tooth.change_color ? 'diagnoze' : ''}`}
                  d={COMMON_ROOT_D}
                />
                {!tooth.apex && !hasCrown && (
                  <>
                    <path d={COMMON_CROWN_D} fill="#ffffff" stroke="none" />
                    <path
                      d={CROWN_GLOW_AREA_D}
                      fill={`url(#${CROWN_WARM_GLOW_ID})`}
                      stroke="none"
                    />
                  </>
                )}
              </g>
            )}
          </g>

          {!isImplantLike && !tooth.abutment && (
            <g className="root-separation-ridges" pointerEvents="none">
              {ROOT_SEPARATION_RIDGES.map((d) => (
                <path
                  key={d}
                  d={d}
                  fill="none"
                  stroke="#f4c95d"
                  strokeWidth="0.75"
                  strokeLinecap="round"
                  vectorEffect="non-scaling-stroke"
                />
              ))}
            </g>
          )}

          <g className="pulp">
            {/* Пульповая камера в коронке */}
            <g className="pulpitis-pfilling">
              <path
                className={`pulp-channel ${tooth.channel_class || ''}`}
                d="M-15 12H19L12 42H-8L-15 12Z"
                style={{ opacity: 0.65 }}
              />
            </g>
            {/* Три корневых канала */}
            <g className="pulpitis-pfilling">
              <path
                className={`pulp-channel ${tooth.channel_class || ''} ${tooth.pulpit ? 'pulpit' : ''} ${tooth.periodontit ? 'periodontit' : ''}`}
                d="M-33 -128C-26 -99 -15 -47 -10 12H-6C-9 -47 -19 -99 -29 -130L-33 -128ZM21 -138C14 -101 9 -43 6 12H10C13 -43 18 -101 25 -136L21 -138ZM67 -121C60 -87 55 -38 51 12H55C58 -38 63 -87 71 -119L67 -121Z"
              />
            </g>
            {/* Апикальные / запломбированные сегменты трёх каналов */}
            <g className="pulpitis-pfilling">
              <path
                className={`pulp-channel ${tooth.channel_class || ''} ${tooth.pulpit ? 'pulpit' : ''} ${tooth.periodontit ? 'periodontit' : ''} top-sealed-part`}
                d="M-35 -133L-32 -127L-28 -129L-31 -135L-35 -133ZM20 -142L19 -137L24 -136L25 -141L20 -142ZM66 -125L65 -120L70 -119L71 -124L66 -125Z"
              />
            </g>
            <PeriodontitStage16 />
          </g>

          <g className="pin" style={{ opacity: tooth.pin ? 1 : 0 }}>
            <path
              className="st57"
              d="M14 -88H20L18 38H14V-88Z"
              style={{ fill: tooth.pin ? '#dbd9d3' : 'none' }}
            />
          </g>

          {tooth.culttab && (
            <g className="stump hEmpty hIntact hImplant">
              <path className="st14" d="M13 -98H21L19 12H13V-98Z" />
              <path className="st15" d="M-43 10L-19 -2H24L47 10L41 36H-37L-43 10Z" />
            </g>
          )}

          {tooth.abutment && (
            <g className="abutment hEmpty hIntact hRoot">
              <path className="st16" d="M-26 -4H30L39 12H-35L-26 -4Z" />
              <path className="st17" d={COMMON_CROWN_D} />
            </g>
          )}

          {(tooth.abutment || isImplantLike) && (
            <g className="implant hEmpty hIntact hRoot">
              <path className="st18" d="M-15 -96C-5 -103 10 -103 20 -96L28 -2H-23L-15 -96Z" />
              {IMPLANT_RINGS_NEW.map((ring, index) => (
                <ellipse
                  key={`implant-ring-${index}`}
                  className="st19"
                  cx="2.5"
                  cy={ring.cy}
                  rx={ring.rx}
                  ry={ring.ry}
                />
              ))}
            </g>
          )}

          {!isProstheticOrApex && (
            <g className="toutline hRoot hImplant hEmpty">
              <path
                className="st46"
                d={COMMON_CROWN_D}
                fill="none"
                stroke={CROWN_OUTLINE_STROKE}
                strokeWidth="1.8"
                strokeLinecap="round"
                strokeLinejoin="round"
              />
              <g className="cusp-ridges" pointerEvents="none">
                {CROWN_RIDGE_PATHS.map((d) => (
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
            <g className="wedge-shaped hRoot hImplant hEmpty">
              <path
                className={`st7 ${tooth?.cervical_caries ? 'cervical-caries' : ''} st60 ${
                  tooth?.wedge_shaped_defect ? 'shaped-defect-stroke' : ''
                } ${tooth?.seal_cervical ? 'seal-cervical-stroke' : ''} ${
                  tooth.seal_cervical_color || ''
                }`}
                d="M-46 10C-22 -1 22 -1 48 10L45 17C22 7 -19 7 -43 17L-46 10Z"
              />
            </g>
          )}

          <g className="tartar" style={{ opacity: tooth.tartar ? 1 : 0 }}>
            <path
              className="st61 level2"
              d="M-53 7C-25 -10 25 -10 55 7L52 17C24 4 -21 4 -50 17L-53 7Z"
            />
            <path
              className="st61 level1"
              d="M-50 9C-23 -6 22 -6 52 9L49 16C22 5 -19 5 -47 16L-50 9Z"
            />
          </g>

          <g className="header caries-filling">
            {COMMON_ZONES_NEW.map(({ key, className, d }) => (
              <g key={key} className="caries-filling" onClick={(e) => handleZoneClick(e, key)}>
                <path className="st58" d={d} />
                <path className={getZoneClassName(key, className)} d={d} />
              </g>
            ))}
          </g>

          <g className="hEmpty hImplant hRoot">
            <g
              className="vinir"
              style={{
                visibility: tooth.vinir ? 'inherit' : 'hidden',
                opacity: tooth.vinir ? 1 : 0,
              }}
            >
              <path
                className={`vinir-fill ${tooth.vinir_color || ''}`}
                d="M-50 14C-24 2 24 2 50 14L46 24C22 13 -19 13 -46 24L-50 14Z"
              />
            </g>
          </g>

          {hasCrown && (
            <g className="crown">
              <path className={crownClasses} d={COMMON_CROWN_D} />
            </g>
          )}
        </g>
      </g>
    </>
  );
}
