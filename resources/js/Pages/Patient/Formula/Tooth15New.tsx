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
import PeriodontitStage15 from './periodontit15';
import { excludeToothEffect } from '../../../Constants';

// ============================================================================
// НАСТРОЙКИ ПОЗИЦИИ И РАЗМЕРА ЗУБА 15
// ============================================================================
// const TOOTH_X = 651.5;
// const LABEL_X = 631.1;
// const LABEL_Y = 720;
// const TOP_Y = 595.5;
// const COMMON_Y = 350;
// const UNDERLAY_Y = 430;
//
// const TOOTH_TILT_DEG = 0;
//
// const COMMON_SCALE_X = 0.88;
// const COMMON_SCALE_Y = 1;
// const COMMON_OFFSET_X = 0;
// const COMMON_OFFSET_Y = 30;
//
// const TOP_SCALE = 0.9;
// const TOP_OFFSET_X = 0;
// const TOP_OFFSET_Y = 0;
const TOOTH_X = 651.5;
const LABEL_X = 631.1;
const LABEL_Y = 720;
const TOP_Y = 595;
const COMMON_Y = 365;

const TOOTH_TILT_DEG = 0;

const COMMON_SCALE_X = 0.94;
const COMMON_SCALE_Y = 1.02;
const COMMON_OFFSET_X = 0;
const COMMON_OFFSET_Y = 10;

const TOP_SCALE = 0.98; // убираем излишнее уменьшение 0.90
const TOP_OFFSET_X = 0;
const TOP_OFFSET_Y = 0;

const ENAMEL_OUTER_FILL = '#ffffff';
const ENAMEL_OUTER_STROKE = '#8a8f98';
const OCCLUSAL_INNER_FILL = '#fdf4d7';
const OCCLUSAL_INNER_STROKE = '#f2e6c0';
const CERVICAL_ACCENT_STROKE = '#efe3ba';
const FISSURE_STROKE_IDLE = '#8b95a5';
const FISSURE_STROKE_ACTIVE = '#475569';
const CROWN_OUTLINE_STROKE = '#8a8f98';

type ToothZone = 'center' | 'top' | 'bottom' | 'left' | 'right';

interface ZoneConfig {
  key: ToothZone;
  className: string;
  d: string;
}

// Верхний второй премоляр: компактная овальная жевательная площадка с двумя
// почти равными бугорками, без выраженной асимметрии первого премоляра.
const TOP_OUTER_D =
  'M-33 -34C-22 -47 -8 -50 0 -43C9 -50 23 -47 34 -34C46 -18 45 10 34 28C23 42 9 47 0 47C-9 47 -23 42 -34 28C-45 10 -46 -18 -33 -34Z';

const TOP_INNER_FIELD_D =
  'M-25 -26C-16 -36 -6 -38 0 -32C7 -38 17 -36 26 -26C35 -14 34 7 25 20C16 31 6 34 0 34C-6 34 -16 31 -25 20C-34 7 -35 -14 -25 -26Z';

const TOP_ZONES_NEW: ZoneConfig[] = [
  {
    key: 'center',
    className: 'caries-center',
    d: 'M-11 -8C-4 -12 5 -12 12 -8C17 -3 17 4 12 8C5 12 -4 12 -11 8C-16 4 -16 -3 -11 -8Z',
  },
  {
    key: 'top',
    className: 'caries-top',
    d: 'M-24 -28C-10 -37 11 -37 25 -28L12 -8C5 -12 -4 -12 -11 -8L-24 -28Z',
  },
  {
    key: 'bottom',
    className: 'caries-bottom',
    d: 'M-25 21L-11 8C-4 12 5 12 12 8L25 21C16 33 6 35 0 35C-6 35 -16 33 -25 21Z',
  },
  {
    key: 'left',
    className: 'caries-left target',
    d: 'M-24 -28L-11 -8C-16 -3 -16 4 -11 8L-25 21C-35 8 -35 -16 -24 -28Z',
  },
  {
    key: 'right',
    className: 'caries-right',
    d: 'M25 -28C35 -16 35 8 25 21L12 8C17 4 17 -3 12 -8L25 -28Z',
  },
];

// Центральная фиссура с короткими бороздами от ямок: рисунок проще, чем у
// моляров, но больше не выглядит как единственная случайная дуга.
const FISSURE_PATHS_NEW = [
  'M-20 1C-13 -3 -6 -2 0 1C6 -2 13 -3 20 1',
  'M0 1C-3 -7 -1 -14 4 -20',
  'M0 1C3 9 0 16 -5 22',
];

// Боковой вид: две почти равные вершины бугорков и несколько более короткая,
// округлая коронка, характерная для второго верхнего премоляра.
const COMMON_CROWN_D =
  'M-41 17C-37 1 -25 -8 -13 -5C-7 -2 -4 -2 0 -6C5 -2 8 -2 14 -5C26 -8 37 1 41 17C46 39 43 67 31 85C21 99 9 104 0 104C-9 104 -21 99 -31 85C-43 67 -46 39 -41 17Z';

// Обычно один корень: он достаточно ровный, с лёгким дистальным изгибом у
// верхушки, в отличие от часто двухкорневого первого премоляра.
const COMMON_ROOT_D =
  'M-39 13C-36 -28 -25 -84 -11 -120C-6 -134 4 -136 11 -123C25 -88 37 -31 41 13C19 -2 -17 -2 -39 13Z';

const ROOT_RIDGE_PATH = 'M1 10C0 -28 1 -70 5 -108';

const CROWN_RIDGE_PATHS = ['M-29 19C-17 12 -7 12 0 18', 'M0 18C8 12 18 12 29 19'];

const COMMON_ZONES_NEW: ZoneConfig[] = [
  {
    key: 'center',
    className: 'caries-center',
    d: 'M-12 42C-4 37 5 37 13 42C18 48 18 61 13 67C5 72 -4 72 -12 67C-17 61 -17 48 -12 42Z',
  },
  {
    key: 'top',
    className: 'caries-top',
    d: 'M-32 26C-29 12 -13 8 0 8C13 8 29 12 32 26L13 42C5 37 -4 37 -12 42L-32 26Z',
  },
  {
    key: 'bottom',
    className: 'caries-bottom',
    d: 'M-24 80L-12 67C-4 72 5 72 13 67L24 80C14 91 7 94 0 94C-7 94 -14 91 -24 80Z',
  },
  {
    key: 'left',
    className: 'caries-left target',
    d: 'M-32 26L-12 42C-17 48 -17 61 -12 67L-24 80C-33 66 -36 45 -32 26Z',
  },
  {
    key: 'right',
    className: 'caries-right',
    d: 'M32 26C36 45 33 66 24 80L13 67C18 61 18 48 13 42L32 26Z',
  },
];

const IMPLANT_RINGS_NEW = [
  { cy: -86, rx: 12.5, ry: 3.5 },
  { cy: -71.5, rx: 14.5, ry: 3.8 },
  { cy: -57, rx: 16.5, ry: 4 },
  { cy: -42.5, rx: 18.5, ry: 4.2 },
  { cy: -28, rx: 20.5, ry: 4.5 },
  { cy: -13.5, rx: 22.5, ry: 4.8 },
];

export default function Tooth15() {
  const dispatch = useDispatch<any>();
  const [isHovered, setIsHovered] = useState(false);

  const diagnozis = useSelector(getDiagnosisSelector);
  const subDiagnozis = useSelector(getSubDiagnosisSelector);
  const teethDiagnozis = useSelector(getTeethDiagnozisSelector);
  const tooth = teethDiagnozis.tooth15;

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
        tooth15: {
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
      tooth15: { ...tooth, show: nextShow },
      ...(teethDiagnozis.tooth55 ? { tooth55: { ...teethDiagnozis.tooth55, show: false } } : {}),
    };

    dispatch(setSelectedToothNumber(15));
    dispatch(setChangeDia(Math.random()));

    if (diagnozis) {
      const updated = setupDiagnoze(
        15,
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
      <g id="15" className={`tooth-number-active ${teethType === 'child' ? 'hide-number' : ''}`}>
        <text
          transform={`matrix(1 0 0 1 ${LABEL_X} ${LABEL_Y})`}
          className={`st3 st4 st5 ${selectedTooth === 15 ? 'num-active' : ''}`}
        >
          15
        </text>
      </g>

      <g
        id="TH-15"
        className={`f-tooth-init ${isActive ? 'f-tooth-active' : ''} ${teethType}`}
        onClick={handleToothClick}
        onMouseEnter={() => handleHover(true)}
        onMouseLeave={() => handleHover(false)}
      >
        <g className={`underlay ${selectedTooth === 15 ? 'selected' : ''}`} pointerEvents="none">
          <defs>
            <mask
              id="underlay-top-mask-15"
              maskUnits="userSpaceOnUse"
              x="-80"
              y="-80"
              width="160"
              height="160"
              style={{ maskType: 'luminance' }}
            >
              <rect x="-80" y="-80" width="160" height="160" fill="white" />
              <path d={TOP_OUTER_D} style={{ fill: 'black', stroke: 'none' }} />
            </mask>
            <mask
              id="underlay-common-mask-15"
              maskUnits="userSpaceOnUse"
              x="-80"
              y="-170"
              width="160"
              height="310"
              style={{ maskType: 'luminance' }}
            >
              <rect x="-80" y="-170" width="160" height="310" fill="white" />
              <path d={COMMON_CROWN_D} style={{ fill: 'black', stroke: 'none' }} />
              <path d={COMMON_ROOT_D} style={{ fill: 'black', stroke: 'none' }} />
            </mask>
          </defs>
          <g transform={topTransform} mask="url(#underlay-top-mask-15)">
            <path d={TOP_OUTER_D} />
          </g>
          <g transform={commonTransform} mask="url(#underlay-common-mask-15)">
            <path d={COMMON_CROWN_D} />
            <path d={COMMON_ROOT_D} />
          </g>
        </g>

        <g
          id="T_15_up"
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
                strokeWidth="1.25"
              />
              <path
                d={TOP_INNER_FIELD_D}
                fill={OCCLUSAL_INNER_FILL}
                stroke={OCCLUSAL_INNER_STROKE}
                strokeWidth="0.7"
              />
            </>
          )}

          {tooth.apex && (
            <g className="pulp">
              <path className="change-color apex" d={TOP_OUTER_D} fill="#ffffff" />
              <ellipse cx="0" cy="0" rx="8.5" ry="12" fill="#e80808" />
            </g>
          )}

          {isImplantLike && (
            <g className="implant hEmpty hIntact hRoot">
              <circle className="st48" cx="0" cy="0" r="22" />
              <circle className="st47" cx="0" cy="0" r="15" />
              <circle className="st45" cx="0" cy="0" r="7.5" />
            </g>
          )}

          {tooth.abutment && (
            <g className="abutment hEmpty hIntact hRoot">
              <path className="st47" d={TOP_OUTER_D} />
              <ellipse className="st47" cx="0" cy="0" rx="18" ry="14" />
              <circle className="st45" cx="0" cy="0" r="9" />
            </g>
          )}

          {tooth.pin && (
            <g className="pin">
              <circle cx="0" cy="0" r="9" fill="#1f2937" />
            </g>
          )}

          {tooth.culttab && (
            <g className="stump hEmpty hIntact hImplant">
              <path className="st47" d={TOP_OUTER_D} />
              <ellipse className="st47" cx="0" cy="0" rx="17" ry="13" />
            </g>
          )}

          <g className="tartar hImplant hEmpty" style={{ opacity: tooth.tartar ? 1 : 0 }}>
            <path
              className="st61 level2"
              d="M-36 -41C-16 -53 17 -53 37 -41C50 -24 50 13 37 31C23 47 9 51 0 51C-9 51 -23 47 -37 31C-50 13 -50 -24 -36 -41Z"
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
                d="M-32 -36C-14 -47 15 -47 33 -36L25 -28C11 -37 -10 -37 -24 -28L-32 -36Z"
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
                  strokeWidth={tooth.fissure ? '1.8' : '1.15'}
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
              </g>
            )}
          </g>

          {!isImplantLike && !tooth.abutment && (
            <path
              className="root-ridge"
              d={ROOT_RIDGE_PATH}
              fill="none"
              stroke="#f4c95d"
              strokeWidth="0.7"
              strokeLinecap="round"
              pointerEvents="none"
              vectorEffect="non-scaling-stroke"
            />
          )}

          {!isProstheticOrApex && (
            <g style={{ pointerEvents: 'none' }}>
              <path d={COMMON_CROWN_D} fill={ENAMEL_OUTER_FILL} stroke="none" />
              <path
                d="M-33 24C-11 20 11 20 33 24"
                fill="none"
                stroke={CERVICAL_ACCENT_STROKE}
                strokeWidth="0.7"
              />
            </g>
          )}

          <g className="pulp">
            <g className="pulpitis-pfilling">
              <path
                className={`pulp-channel ${tooth.channel_class || ''}`}
                d="M-10 12H14L9 42H-6L-10 12Z"
              />
            </g>
            <g className="pulpitis-pfilling">
              <path
                className={`pulp-channel ${tooth.channel_class || ''} ${tooth.pulpit ? 'pulpit' : ''} ${tooth.periodontit ? 'periodontit' : ''}`}
                d="M-2.5 -120C-1 -88 -1 -40 -2 12H2C2.5 -40 2.5 -88 1 -120H-2.5Z"
              />
            </g>
            <g className="pulpitis-pfilling">
              <path
                className={`pulp-channel ${tooth.channel_class || ''} ${tooth.pulpit ? 'pulpit' : ''} ${tooth.periodontit ? 'periodontit' : ''} top-sealed-part`}
                d="M-2 -132L-2.5 -120H1L1.5 -132H-2Z"
              />
            </g>
            <PeriodontitStage15 />
          </g>

          <g className="pin" style={{ opacity: tooth.pin ? 1 : 0 }}>
            <path
              className="st57"
              d="M-2 -92H2L1 38H-1L-2 -92Z"
              style={{ fill: tooth.pin ? '#dbd9d3' : 'none' }}
            />
          </g>

          {tooth.culttab && (
            <g className="stump hEmpty hIntact hImplant">
              <path className="st14" d="M-2 -102H2L1 12H-1L-2 -102Z" />
              <path className="st15" d="M-36 10L-15 -2H19L39 10L34 36H-31L-36 10Z" />
            </g>
          )}

          {tooth.abutment && (
            <g className="abutment hEmpty hIntact hRoot">
              <path className="st16" d="M-22 -4H25L33 12H-29L-22 -4Z" />
              <path className="st17" d={COMMON_CROWN_D} />
            </g>
          )}

          {(tooth.abutment || isImplantLike) && (
            <g className="implant hEmpty hIntact hRoot">
              <path className="st18" d="M-12 -100C-4 -107 8 -107 16 -100L23 -2H-19L-12 -100Z" />
              {IMPLANT_RINGS_NEW.map((ring, index) => (
                <ellipse
                  key={`implant-ring-${index}`}
                  className="st19"
                  cx="2"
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
                strokeWidth="1.45"
              />
              <g className="cusp-ridges" pointerEvents="none">
                {CROWN_RIDGE_PATHS.map((d) => (
                  <path
                    key={d}
                    d={d}
                    fill="none"
                    stroke="#cbd5e1"
                    strokeWidth="0.7"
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
                d="M-38 12C-17 -1 18 -1 40 12L37 18C17 6 -15 6 -35 18L-38 12Z"
              />
            </g>
          )}

          <g className="tartar" style={{ opacity: tooth.tartar ? 1 : 0 }}>
            <path
              className="st61 level2"
              d="M-45 14C-42 -5 -19 -11 0 -11C19 -11 42 -5 45 14L41 20C37 4 18 0 0 0C-18 0 -37 4 -41 20L-45 14Z"
            />
            <path
              className="st61 level1"
              d="M-42 15C-39 -2 -17 -7 0 -7C17 -7 39 -2 42 15L38 20C35 6 16 2 0 2C-16 2 -35 6 -38 20L-42 15Z"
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
                d="M-41 16C-38 -2 -17 -7 0 -7C17 -7 38 -2 41 16L38 26C34 12 15 8 0 8C-15 8 -34 12 -38 26L-41 16Z"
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
