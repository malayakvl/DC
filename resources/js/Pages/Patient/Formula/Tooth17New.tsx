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
import PeriodontitStage17 from './periodontit17';
import { excludeToothEffect } from '../../../Constants';

// ============================================================================
// ПОЗИЦИОНИРОВАНИЕ, РАЗМЕР И СДВИГ (настрой под нужный зуб / квадрант)
// ============================================================================
// const TOOTH_X = 390.5; // базовый центр X зуба
// const LABEL_X = 375.5; // позиция подписи номера по X
// const LABEL_Y = 720; // позиция подписи номера по Y
// const TOP_Y = 589.5; // базовый центр Y верхнего вида
// const COMMON_Y = 340; // базовый центр Y бокового вида
// const UNDERLAY_Y = 430; // базовый центр Y подложки
//
// const TOOTH_TILT_DEG = 0; // разворот под изгиб дуги (град.)
//
// const COMMON_SCALE_X = 1.1; // ширина бокового вида
// const COMMON_SCALE_Y = 1.1; // высота бокового вида
// const COMMON_OFFSET_X = 0; // горизонтальный сдвиг бокового вида (px)
// const COMMON_OFFSET_Y = 5; // вертикальный сдвиг бокового вида (px)
//
// const TOP_SCALE = 1.1; // масштаб верхнего вида
// const TOP_OFFSET_X = 0; // горизонтальный сдвиг верхнего вида (px)
// const TOP_OFFSET_Y = 0; // вертикальный сдвиг верхнего вида (px)
const TOOTH_X = 390.5;
const LABEL_X = 375.5;
const LABEL_Y = 720;
const TOP_Y = 588;
const COMMON_Y = 340;

const TOOTH_TILT_DEG = 0;

const COMMON_SCALE_X = 1.1;
const COMMON_SCALE_Y = 1.1;
const COMMON_OFFSET_X = 0;
const COMMON_OFFSET_Y = 5;

const TOP_SCALE = 1.1;
const TOP_OFFSET_X = 0;
const TOP_OFFSET_Y = 0;

// Цвета внутренней жевательной площадки, тёплого пятна коронки и контуров
const ENAMEL_OUTER_FILL = '#ffffff';
const ENAMEL_OUTER_STROKE = '#8c939d';
const OCCLUSAL_INNER_FILL = '#fffbeb';
const OCCLUSAL_INNER_STROKE = '#efe6c2';
const FISSURE_STROKE_IDLE = '#8b95a5';
const FISSURE_STROKE_ACTIVE = '#475569';
const CROWN_OUTLINE_STROKE = '#8f8f8f';
const CROWN_WARM_GRAD_ID = 'tooth17WarmInnerGlow';

type ToothZone = 'center' | 'top' | 'bottom' | 'left' | 'right';

interface ZoneConfig {
  key: ToothZone;
  className: string;
  d: string;
}

// Верхний второй моляр: чуть более узкая ромбовидная коронка. Дистолингвальный
// угол сглажен и уменьшен, но ещё сохраняется как четвёртый бугорок.
const TOP_OUTER_D =
  'M-56 -31C-34 -49 12 -53 44 -40C61 -31 66 -10 58 12C51 34 23 49 -8 51C-35 53 -55 39 -61 16C-65 -2 -63 -20 -56 -31Z';

const TOP_INNER_FIELD_D =
  'M-44 -25C-27 -39 10 -42 35 -32C48 -24 51 -8 44 10C37 28 15 39 -9 40C-31 41 -46 29 -50 11C-53 -4 -50 -18 -44 -25Z';

const TOP_ZONES_NEW: ZoneConfig[] = [
  {
    key: 'center',
    className: 'caries-center',
    d: 'M-20 -10C-8 -16 9 -14 19 -8C24 -2 23 9 17 14C7 19 -9 19 -20 13C-25 7 -25 -4 -20 -10Z',
  },
  {
    key: 'top',
    className: 'caries-top',
    d: 'M-44 -25C-27 -39 10 -42 35 -32L19 -8C9 -14 -8 -16 -20 -10L-44 -25Z',
  },
  {
    key: 'bottom',
    className: 'caries-bottom',
    d: 'M-50 11C-46 29 -31 41 -9 40C15 39 37 28 44 10L17 14C7 19 -9 19 -20 13L-50 11Z',
  },
  {
    key: 'left',
    className: 'caries-left target',
    d: 'M-44 -25C-50 -18 -53 -4 -50 11L-20 13C-25 7 -25 -4 -20 -10L-44 -25Z',
  },
  {
    key: 'right',
    className: 'caries-right',
    d: 'M35 -32C48 -24 51 -8 44 10L17 14C23 9 24 -2 19 -8L35 -32Z',
  },
];

// Центральная борозда, косой гребень и короткие щёчные/нёбные борозды.
// Они подчёркивают четыре бугорка без заимствования контура из референса.
const FISSURE_PATHS_NEW = [
  'M-36 -7C-26 -13 -15 -7 -6 -2C3 3 12 1 22 7C29 11 35 17 39 23',
  'M-6 -2C-9 -13 -5 -23 2 -30',
  'M-6 -2C2 -10 10 -14 19 -21',
  'M-6 -2C-1 7 0 18 -4 29',
  'M22 7C29 3 35 -3 39 -10',
  'M15 4C21 12 26 18 29 25',
];

const COMMON_ZONES_NEW: ZoneConfig[] = [
  {
    key: 'center',
    className: 'caries-center',
    d: 'M-16 40C-5 35 9 35 20 41C25 47 25 60 20 67C10 72 -4 72 -15 67C-20 61 -21 48 -16 40Z',
  },
  {
    key: 'top',
    className: 'caries-top',
    d: 'M-49 15C-31 3 -26 2 -19 8C-9 0 5 0 15 7C26 2 40 5 51 16L20 41C9 35 -5 35 -16 40L-49 15Z',
  },
  {
    key: 'bottom',
    className: 'caries-bottom',
    d: 'M-56 81C-49 92 -33 97 -18 91C-11 87 -6 87 2 90C17 96 38 93 50 83L20 67C10 72 -4 72 -15 67L-56 81Z',
  },
  {
    key: 'left',
    className: 'caries-left target',
    d: 'M-49 15C-60 34 -63 61 -56 81L-15 67C-20 61 -21 48 -16 40L-49 15Z',
  },
  {
    key: 'right',
    className: 'caries-right',
    d: 'M51 16C59 35 58 64 50 83L20 67C25 60 25 47 20 41L51 16Z',
  },
];

const IMPLANT_RINGS_NEW = [
  { cy: -84, rx: 14, ry: 3.5 },
  { cy: -70, rx: 16.5, ry: 4 },
  { cy: -56, rx: 19, ry: 4 },
  { cy: -42, rx: 21.5, ry: 4.5 },
  { cy: -28, rx: 24, ry: 4.5 },
  { cy: -14, rx: 26.5, ry: 5 },
];

// Боковой вид: более короткая коронка, два неравных щёчных бугорка и меньшая
// дистальная половина, чем у первого верхнего моляра.
const COMMON_CROWN_D =
  'M-52 15C-40 5 -29 1 -19 8C-9 0 5 0 15 7C26 2 40 5 51 16C59 35 58 64 50 83C38 93 17 96 2 90C-6 87 -11 87 -18 91C-33 97 -49 92 -56 81C-63 61 -63 34 -52 15Z';

// Тёплое жёлтое пятно внутри коронки (как на эталоне)
const CROWN_WARM_PATCH_D =
  'M-45 25C-31 15 -18 13 -9 19C0 13 12 13 21 19C31 15 41 18 46 27C52 43 51 65 43 77C30 86 14 88 2 83C-6 80 -11 80 -18 84C-30 89 -42 84 -47 75C-53 60 -53 41 -45 25Z';

// Три корня ещё раздельны, но стоят ближе и расходятся меньше, чем у 16.
const COMMON_ROOT_D =
  'M-50 14C-50 -29 -40 -78 -27 -105C-21 -116 -13 -114 -9 -102C-4 -78 -1 -37 0 1H4C6 -43 11 -86 21 -110C26 -120 34 -119 38 -107C46 -80 48 -40 48 -1H51C53 -37 56 -75 62 -97C66 -107 73 -104 76 -92C80 -66 71 -26 56 14C30 -2 -25 -2 -50 14Z';

const CROWN_RIDGE_PATHS = ['M-35 17C-22 12 -8 13 1 19', 'M1 19C16 12 33 14 44 21'];

export default function Tooth17New() {
  const dispatch = useDispatch<any>();
  const [isHovered, setIsHovered] = useState(false);

  const diagnozis = useSelector(getDiagnosisSelector);
  const subDiagnozis = useSelector(getSubDiagnosisSelector);
  const teethDiagnozis = useSelector(getTeethDiagnozisSelector);
  const tooth = teethDiagnozis.tooth17;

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
        tooth17: {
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
      tooth17: { ...tooth, show: nextShow },
    };

    dispatch(setSelectedToothNumber(17));
    dispatch(setChangeDia(Math.random()));

    if (diagnozis) {
      const updated = setupDiagnoze(
        17,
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
      <g id="17" className={`tooth-number-active ${teethType === 'child' ? 'hide-number' : ''}`}>
        <text
          transform={`matrix(1 0 0 1 ${LABEL_X} ${LABEL_Y})`}
          className={`tooth-num-label ${selectedTooth === 17 ? 'num-active' : ''}`}
        >
          17
        </text>
      </g>

      <g
        id="TH-17"
        className={`f-tooth-init ${isActive ? 'f-tooth-active' : ''} ${teethType}`}
        onClick={handleToothClick}
        onMouseEnter={() => handleHover(true)}
        onMouseLeave={() => handleHover(false)}
      >
        <defs>
          <radialGradient id={CROWN_WARM_GRAD_ID} cx="50%" cy="45%" r="58%">
            <stop offset="0%" stopColor="#fff3bd" stopOpacity="0.95" />
            <stop offset="65%" stopColor="#fff9db" stopOpacity="0.72" />
            <stop offset="100%" stopColor="#ffffff" stopOpacity="0" />
          </radialGradient>
        </defs>

        <g
          className={`underlay ${selectedTooth === 17 ? 'selected' : ''}`}
          pointerEvents="none"
          style={{ visibility: 'inherit' }}
        >
          <defs>
            <mask
              id="underlay-top-mask-17"
              maskUnits="userSpaceOnUse"
              x="-100"
              y="-150"
              width="220"
              height="300"
              style={{ maskType: 'luminance' }}
            >
              <rect x="-100" y="-150" width="220" height="300" fill="white" />
              <path d={TOP_OUTER_D} style={{ fill: 'black', stroke: 'none' }} />
            </mask>
            <mask
              id="underlay-common-mask-17"
              maskUnits="userSpaceOnUse"
              x="-100"
              y="-150"
              width="220"
              height="300"
              style={{ maskType: 'luminance' }}
            >
              <rect x="-100" y="-150" width="220" height="300" fill="white" />
              <path d={COMMON_CROWN_D} style={{ fill: 'black', stroke: 'none' }} />
              <path d={COMMON_ROOT_D} style={{ fill: 'black', stroke: 'none' }} />
            </mask>
          </defs>
          <g transform={topTransform} mask="url(#underlay-top-mask-17)">
            <path d={TOP_OUTER_D} />
          </g>
          <g transform={commonTransform} mask="url(#underlay-common-mask-17)">
            <path d={COMMON_CROWN_D} />
            <path d={COMMON_ROOT_D} />
          </g>
        </g>

        <g
          id="T_17_up"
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
              <ellipse cx="-12.5" cy="-8.5" rx="7.5" ry="5.5" fill="#e80808" />
              <ellipse cx="12.5" cy="-8.5" rx="7.5" ry="5.5" fill="#e80808" />
              <ellipse cx="0" cy="11.5" rx="9" ry="6" fill="#e80808" />
            </g>
          )}

          {isImplantLike && (
            <g className="implant hEmpty hIntact hRoot">
              <circle className="st48" cx="0" cy="0" r="27" />
              <circle className="st47" cx="0" cy="0" r="19" />
              <circle className="st45" cx="0" cy="0" r="9.5" />
            </g>
          )}

          {tooth.abutment && (
            <g className="abutment hEmpty hIntact hRoot">
              <path className="st47" d={TOP_OUTER_D} />
              <ellipse className="st47" cx="0" cy="0" rx="22" ry="17" />
              <circle className="st45" cx="0" cy="0" r="11" />
            </g>
          )}

          {tooth.pin && (
            <g className="pin">
              <circle cx="0" cy="0" r="10.5" fill="#1f2937" />
            </g>
          )}

          {tooth.culttab && (
            <g className="stump hEmpty hIntact hImplant">
              <path className="st47" d={TOP_OUTER_D} />
              <ellipse className="st47" cx="0" cy="0" rx="21" ry="16" />
            </g>
          )}

          <g className="tartar" style={{ opacity: tooth.tartar ? 1 : 0 }}>
            <path
              className=""
              d="M-56.5 -49.5C-27.5 -66.5 32.5 -66.5 61.5 -49.5C78.5 -24.5 78.5 25.5 61.5 50.5C32.5 67.5 -27.5 67.5 -56.5 50.5C-73.5 25.5 -73.5 -24.5 -56.5 -49.5Z"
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
                d="M-51.5 -45.5C-25.5 -61.5 30.5 -61.5 56.5 -45.5L45.5 -41.5C21.5 -53.5 -21.5 -53.5 -45.5 -41.5L-51.5 -45.5Z"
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
                  className={`change-color ${tooth.change_color ? 'diagnoze' : ''}`}
                  d={COMMON_ROOT_D}
                />
                {!tooth.apex && !hasCrown && (
                  <>
                    <path d={COMMON_CROWN_D} fill="#ffffff" stroke="none" />
                    <path
                      d={CROWN_WARM_PATCH_D}
                      fill={`url(#${CROWN_WARM_GRAD_ID})`}
                      stroke="none"
                    />
                  </>
                )}
              </g>
            )}
          </g>

          <g className="pulp">
            {/* Пульповая камера в коронке */}
            <g className="pulpitis-pfilling">
              <path
                className={`pulp-channel ${tooth.channel_class || ''}`}
                d="M-15 12H19L11.5 41H-8L-15 12Z"
                style={{ opacity: 0.65 }}
              />
            </g>
            {/* Три корневых канала */}
            <g className="pulp-channel pulpitis-pfilling">
              <path
                className={`pulp-channel ${tooth.channel_class || ''} ${tooth.pulpit ? 'pulpit' : ''} ${tooth.periodontit ? 'periodontit' : ''}`}
                d="M-29 -101C-23 -77 -14 -35 -9 12H-5C-7 -35 -16 -78 -25 -102L-29 -101ZM22 -108C15 -80 9 -35 6 12H10C12 -35 18 -81 25 -107L22 -108ZM61 -94C55 -69 51 -30 48 12H52C54 -30 59 -68 65 -93L61 -94Z"
              />
            </g>
            {/* Апикальные / запломбированные сегменты трёх каналов */}
            <g className="pulpitis-pfilling">
              <path
                className={`pulp-channel ${tooth.channel_class || ''} ${tooth.pulpit ? 'pulpit' : ''} ${tooth.periodontit ? 'periodontit' : ''} top-sealed-part`}
                d="M-30 -104L-28 -99L-24 -101L-26 -106L-30 -104ZM21 -112L20 -107L25 -106L26 -111L21 -112ZM60 -98L59 -93L64 -92L65 -97L60 -98Z"
              />
            </g>
            <PeriodontitStage17 />
          </g>

          <g className="pin" style={{ opacity: tooth.pin ? 1 : 0 }}>
            <path
              className="st57"
              d="M13.5 -85H19.5L17.5 38H13.5V-85Z"
              style={{ fill: tooth.pin ? '#dbd9d3' : 'none' }}
            />
          </g>

          {tooth.culttab && (
            <g className="stump hEmpty hIntact hImplant">
              <path className="st14" d="M12.5 -95H20.5L18.5 12H12.5V-95Z" />
              <path className="st15" d="M-45.5 8L-21.5 -4H26.5L50.5 8L44.5 36H-39.5L-45.5 8Z" />
            </g>
          )}

          {tooth.abutment && (
            <g className="abutment hEmpty hIntact hRoot">
              <path className="st16" d="M-27.5 -6H32.5L42.5 12H-37.5L-27.5 -6Z" />
              <path className="st17" d={COMMON_CROWN_D} />
            </g>
          )}

          {(tooth.abutment || isImplantLike) && (
            <g className="implant hEmpty hIntact hRoot">
              <path
                className="st18"
                d="M-15.5 -94C-5.5 -101 10.5 -101 20.5 -94L28.5 -2H-23.5L-15.5 -94Z"
              />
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
                d="M-49 9C-24 -2 28 -2 54 9L51 16C25 5 -20 5 -46 16L-49 9Z"
              />
            </g>
          )}

          <g className="tartar" style={{ opacity: tooth.tartar ? 1 : 0 }}>
            <path
              className="st61 level2"
              d="M-56.5 6C-27.5 -11 32.5 -11 61.5 6L57.5 16C28.5 2 -23.5 2 -52.5 16L-56.5 6Z"
            />
            <path
              className="st61 level1"
              d="M-53.5 8C-25.5 -7 30.5 -7 58.5 8L55.5 15C26.5 3 -21.5 3 -50.5 15L-53.5 8Z"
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
                d="M-53 12C-25 -4 30 -4 58 12L52.5 23C24.5 9 -19.5 9 -47.5 23L-53 12Z"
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
