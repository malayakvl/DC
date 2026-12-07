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
import PeriodontitStage14 from './periodontit14';
import { excludeToothEffect } from '../../../Constants';

// ============================================================================
// НАСТРОЙКИ ПОЗИЦИИ И РАЗМЕРА ЗУБА 14
// ============================================================================
// const TOOTH_X = 738;
// const LABEL_X = 717.8535;
// const LABEL_Y = 720;
// const TOP_Y = 594;
// const COMMON_Y = 435;
// const UNDERLAY_Y = 430;
//
// const TOOTH_TILT_DEG = 0;
//
// const COMMON_SCALE_X = 0.96;
// const COMMON_SCALE_Y = 1.02;
// const COMMON_OFFSET_X = 0;
// const COMMON_OFFSET_Y = -50;
//
// const TOP_SCALE = 0.94;
// const TOP_OFFSET_X = 0;
// const TOP_OFFSET_Y = 0; // позиция вид сверху
const TOOTH_X = 738;
const LABEL_X = 717.8535;
const LABEL_Y = 720;
const TOP_Y = 596;
const COMMON_Y = 385;

const TOOTH_TILT_DEG = 0;

const COMMON_SCALE_X = 0.98;
const COMMON_SCALE_Y = 1.02;
const COMMON_OFFSET_X = 0;
const COMMON_OFFSET_Y = 0;

const TOP_SCALE = 1.0;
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

// Верхний первый премоляр: более угловатая, слегка шестигранная площадка, чем
// у 15, с выраженной щёчной половиной.
const TOP_OUTER_D =
  'M-37 -31C-25 -45 -9 -49 1 -42C11 -49 28 -45 38 -31C47 -17 45 9 34 25C22 40 8 45 0 45C-9 45 -23 40 -35 25C-45 9 -47 -17 -37 -31Z';

const TOP_INNER_FIELD_D =
  'M-28 -23C-19 -35 -7 -38 1 -32C9 -38 20 -35 29 -23C37 -12 35 7 26 19C17 31 6 35 0 35C-7 35 -18 31 -27 19C-36 7 -38 -12 -28 -23Z';

const TOP_ZONES_NEW: ZoneConfig[] = [
  {
    key: 'center',
    className: 'caries-center',
    d: 'M-12 -8C-4 -13 5 -13 13 -8C18 -3 18 4 13 8C5 13 -4 13 -12 8C-17 4 -17 -3 -12 -8Z',
  },
  {
    key: 'top',
    className: 'caries-top',
    d: 'M-26 -29C-11 -38 12 -38 27 -29L13 -8C5 -13 -4 -13 -12 -8L-26 -29Z',
  },
  {
    key: 'bottom',
    className: 'caries-bottom',
    d: 'M-27 22L-12 8C-4 13 5 13 13 8L27 22C17 34 7 37 0 37C-7 37 -17 34 -27 22Z',
  },
  {
    key: 'left',
    className: 'caries-left target',
    d: 'M-26 -29L-12 -8C-17 -3 -17 4 -12 8L-27 22C-37 9 -37 -17 -26 -29Z',
  },
  {
    key: 'right',
    className: 'caries-right',
    d: 'M27 -29C37 -17 37 9 27 22L13 8C18 4 18 -3 13 -8L27 -29Z',
  },
];

// Центральная борозда соединяет две ямки, а короткие ветви подчёркивают более
// угловатые треугольные гребни первого премоляра.
const FISSURE_PATHS_NEW = [
  'M-22 1C-13 -4 -5 -3 0 1C6 -3 14 -4 22 1',
  'M0 1C-3 -7 0 -14 6 -21',
  'M0 1C3 8 0 16 -5 22',
];

// Боковой вид: щёчный бугорок немного выше, нёбный короче; коронка менее
// округлая, чем у второго премоляра.
const COMMON_CROWN_D =
  'M-44 17C-42 0 -28 -11 -13 -10C-4 -13 3 -6 8 -5C20 -10 36 -3 43 17C48 39 45 68 32 87C20 102 9 106 0 106C-9 106 -21 102 -33 87C-46 68 -49 39 -44 17Z';

// Частая двухкорневая форма: корни разделяются рано и расходятся умеренно.
const COMMON_ROOT_D =
  'M-42 13C-40 -27 -32 -83 -18 -121C-12 -134 -5 -133 -2 -120C0 -96 -1 -72 -2 -50H2C1 -72 0 -96 2 -120C5 -133 12 -134 18 -121C32 -83 40 -27 43 13C19 -2 -18 -2 -42 13Z';

const ROOT_SEPARATION_RIDGE = 'M0 11C0 -28 -1 -70 0 -109';

const CUSP_RIDGE_PATHS = ['M-29 20C-18 12 -7 12 1 18', 'M1 18C10 11 20 13 30 21'];

const COMMON_ZONES_NEW: ZoneConfig[] = [
  {
    key: 'center',
    className: 'caries-center',
    d: 'M-13 42C-4 37 5 37 14 42C19 48 19 61 14 67C5 72 -4 72 -13 67C-18 61 -18 48 -13 42Z',
  },
  {
    key: 'top',
    className: 'caries-top',
    d: 'M-34 26C-31 12 -14 8 0 8C14 8 31 12 34 26L14 42C5 37 -4 37 -13 42L-34 26Z',
  },
  {
    key: 'bottom',
    className: 'caries-bottom',
    d: 'M-25 81L-13 67C-4 72 5 72 14 67L25 81C15 92 7 95 0 95C-7 95 -15 92 -25 81Z',
  },
  {
    key: 'left',
    className: 'caries-left target',
    d: 'M-34 26L-13 42C-18 48 -18 61 -13 67L-25 81C-35 67 -38 45 -34 26Z',
  },
  {
    key: 'right',
    className: 'caries-right',
    d: 'M34 26C38 45 35 67 25 81L14 67C19 61 19 48 14 42L34 26Z',
  },
];

const IMPLANT_RINGS_NEW = [
  { cy: -86, rx: 13, ry: 3.5 },
  { cy: -71.5, rx: 15, ry: 3.8 },
  { cy: -57, rx: 17, ry: 4 },
  { cy: -42.5, rx: 19, ry: 4.2 },
  { cy: -28, rx: 21, ry: 4.5 },
  { cy: -13.5, rx: 23, ry: 4.8 },
];

export default function Tooth14() {
  const dispatch = useDispatch<any>();
  const [isHovered, setIsHovered] = useState(false);

  const diagnozis = useSelector(getDiagnosisSelector);
  const subDiagnozis = useSelector(getSubDiagnosisSelector);
  const teethDiagnozis = useSelector(getTeethDiagnozisSelector);
  const tooth = teethDiagnozis.tooth14;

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
        tooth14: {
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
      tooth14: { ...tooth, show: nextShow },
      ...(teethDiagnozis.tooth54 ? { tooth54: { ...teethDiagnozis.tooth54, show: false } } : {}),
    };

    dispatch(setSelectedToothNumber(14));
    dispatch(setChangeDia(Math.random()));

    if (diagnozis) {
      const updated = setupDiagnoze(
        14,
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
      <g id="14" className={`tooth-number-active ${teethType === 'child' ? 'hide-number' : ''}`}>
        <text
          transform={`matrix(1 0 0 1 ${LABEL_X} ${LABEL_Y})`}
          className={`st3 st4 st5 ${selectedTooth === 14 ? 'num-active' : ''}`}
        >
          14
        </text>
      </g>

      <g
        id="TH-14"
        className={`f-tooth-init ${isActive ? 'f-tooth-active' : ''} ${teethType}`}
        onClick={handleToothClick}
        onMouseEnter={() => handleHover(true)}
        onMouseLeave={() => handleHover(false)}
      >
        <g className={`underlay ${selectedTooth === 14 ? 'selected' : ''}`} pointerEvents="none">
          <defs>
            <mask
              id="underlay-top-mask-14"
              maskUnits="userSpaceOnUse"
              x="-100"
              y="-100"
              width="200"
              height="200"
              style={{ maskType: 'luminance' }}
            >
              <rect x="-100" y="-100" width="200" height="200" fill="white" />
              <path d={TOP_OUTER_D} style={{ fill: 'black', stroke: 'none' }} />
            </mask>
            <mask
              id="underlay-common-mask-14"
              maskUnits="userSpaceOnUse"
              x="-100"
              y="-200"
              width="200"
              height="360"
              style={{ maskType: 'luminance' }}
            >
              <rect x="-100" y="-200" width="200" height="360" fill="white" />
              <path d={COMMON_CROWN_D} style={{ fill: 'black', stroke: 'none' }} />
              <path d={COMMON_ROOT_D} style={{ fill: 'black', stroke: 'none' }} />
            </mask>
          </defs>
          <g transform={topTransform} mask="url(#underlay-top-mask-14)">
            <path d={TOP_OUTER_D} />
          </g>
          <g transform={commonTransform} mask="url(#underlay-common-mask-14)">
            <path d={COMMON_CROWN_D} />
            <path d={COMMON_ROOT_D} />
          </g>
        </g>

        <g
          id="T_14_up"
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
              <ellipse cx="0" cy="0" rx="9" ry="12.5" fill="#e80808" />
            </g>
          )}

          {isImplantLike && (
            <g className="implant hEmpty hIntact hRoot">
              <circle className="st48" cx="0" cy="0" r="22.5" />
              <circle className="st47" cx="0" cy="0" r="15.5" />
              <circle className="st45" cx="0" cy="0" r="8" />
            </g>
          )}

          {tooth.abutment && (
            <g className="abutment hEmpty hIntact hRoot">
              <path className="st47" d={TOP_OUTER_D} />
              <ellipse className="st47" cx="0" cy="0" rx="19" ry="14.5" />
              <circle className="st45" cx="0" cy="0" r="9.5" />
            </g>
          )}

          {tooth.pin && (
            <g className="pin">
              <circle cx="0" cy="0" r="9.5" fill="#1f2937" />
            </g>
          )}

          {tooth.culttab && (
            <g className="stump hEmpty hIntact hImplant">
              <path className="st47" d={TOP_OUTER_D} />
              <ellipse className="st47" cx="0" cy="0" rx="18" ry="13.5" />
            </g>
          )}

          <g className="tartar hImplant hEmpty" style={{ opacity: tooth.tartar ? 1 : 0 }}>
            <path
              className="st61 level2"
              d="M-38 -42C-17 -55 18 -55 39 -42C53 -25 53 14 39 32C25 49 10 53 0 53C-10 53 -25 49 -39 32C-53 14 -53 -25 -38 -42Z"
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
                d="M-34 -37C-15 -49 16 -49 35 -37L27 -29C12 -38 -11 -38 -26 -29L-34 -37Z"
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
              className="root-separation-ridge"
              d={ROOT_SEPARATION_RIDGE}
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
                d="M-35 24C-12 20 12 20 35 24"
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
                d="M-11 12H15L10 42H-6L-11 12Z"
              />
            </g>
            <g className="pulpitis-pfilling">
              <path
                className={`pulp-channel ${tooth.channel_class || ''} ${tooth.pulpit ? 'pulpit' : ''} ${tooth.periodontit ? 'periodontit' : ''}`}
                d="M-13 -121C-10.5 -86 -9 -40 -7.5 12H-4C-5.5 -40 -7 -86 -9.5 -121H-13ZM10 -121C7.5 -86 5.5 -40 4 12H7.5C9 -40 11 -86 13.5 -121H10Z"
              />
            </g>
            <g className="pulpitis-pfilling">
              <path
                className={`pulp-channel ${tooth.channel_class || ''} ${tooth.pulpit ? 'pulpit' : ''} ${tooth.periodontit ? 'periodontit' : ''} top-sealed-part`}
                d="M-12.5 -132L-13 -121H-9.5L-9 -132H-12.5ZM9.5 -132L10 -121H13.5L13 -132H9.5Z"
              />
            </g>
            <PeriodontitStage14 />
          </g>

          <g className="pin" style={{ opacity: tooth.pin ? 1 : 0 }}>
            <path
              className="st57"
              d="M-10.5 -94H-7L-6 38H-9.5L-10.5 -94ZM6.5 -94H10L9.5 38H6L6.5 -94Z"
              style={{ fill: tooth.pin ? '#dbd9d3' : 'none' }}
            />
          </g>

          {tooth.culttab && (
            <g className="stump hEmpty hIntact hImplant">
              <path className="st14" d="M-2 -104H2L1 12H-1L-2 -104Z" />
              <path className="st15" d="M-38 10L-16 -2H20L41 10L36 36H-32L-38 10Z" />
            </g>
          )}

          {tooth.abutment && (
            <g className="abutment hEmpty hIntact hRoot">
              <path className="st16" d="M-23 -4H26L34 12H-30L-23 -4Z" />
              <path className="st17" d={COMMON_CROWN_D} />
            </g>
          )}

          {(tooth.abutment || isImplantLike) && (
            <g className="implant hEmpty hIntact hRoot">
              <path className="st18" d="M-13 -102C-4 -109 8 -109 17 -102L24 -2H-20L-13 -102Z" />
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
                {CUSP_RIDGE_PATHS.map((d) => (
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
                d="M-40 12C-18 -1 19 -1 42 12L39 18C18 6 -16 6 -37 18L-40 12Z"
              />
            </g>
          )}

          <g className="tartar" style={{ opacity: tooth.tartar ? 1 : 0 }}>
            <path
              className="st61 level2"
              d="M-47 14C-44 -5 -20 -11 0 -11C20 -11 44 -5 47 14L43 20C39 4 19 0 0 0C-19 0 -39 4 -43 20L-47 14Z"
            />
            <path
              className="st61 level1"
              d="M-44 15C-41 -2 -18 -7 0 -7C18 -7 41 -2 44 15L40 20C37 6 17 2 0 2C-17 2 -37 6 -40 20L-44 15Z"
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
                d="M-43 16C-40 -2 -18 -7 0 -7C18 -7 40 -2 43 16L40 26C36 12 16 8 0 8C-16 8 -36 12 -40 26L-43 16Z"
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
