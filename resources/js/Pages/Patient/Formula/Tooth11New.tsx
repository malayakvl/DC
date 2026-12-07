import React, { useState } from 'react';
import { useDispatch, useSelector } from 'react-redux';
import { setToothDiagnoze, setSelectedToothNumber, setChangeDia } from '@/Redux/Formula';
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
} from '@/Redux/Formula/selectors';
import setupDiagnoze from '../../../lib/tFunctions';
import PeriodontitStage11 from './periodontit11';
import { excludeToothEffect } from '@/Constants';

// ============================================================================
// ПЕРЕМЕННЫЕ ПОЗИЦИОНИРОВАНИЯ И МАСШТАБА (ЗУБ 11)
// ============================================================================
// const TOOTH_X = 998.5;
// const LABEL_X = 981.6768;
// const LABEL_Y = 720;
// const TOP_Y = 604.5;
// const COMMON_Y = 432;
// const UNDERLAY_Y = 431;
//
// const TOOTH_TILT_DEG = 0;
//
// const COMMON_SCALE_X = 1.1;
// const COMMON_SCALE_Y = 1;
// const COMMON_OFFSET_X = -10;
// const COMMON_OFFSET_Y = 0;
//
// const TOP_SCALE = 1;
// const TOP_OFFSET_X = 0;
// const TOP_OFFSET_Y = 0;
const TOOTH_X = 998.5;
const LABEL_X = 981.6768;
const LABEL_Y = 720;
const TOP_Y = 604.5;
const COMMON_Y = 432;

const TOOTH_TILT_DEG = 0;

const COMMON_SCALE_X = 1.05; // чуть мягче 1.1
const COMMON_SCALE_Y = 1.0;
const COMMON_OFFSET_X = -5; // плавнее -10
const COMMON_OFFSET_Y = 0;

const TOP_SCALE = 1.02;
const TOP_OFFSET_X = 0;
const TOP_OFFSET_Y = 0;

const CROWN_BASE_FILL = '#ffffff';
const TOP_INNER_FILL = '#fdf6e2';
const CROWN_OUTLINE_STROKE = '#8f8f8f';

// ============================================================================
// МОДИФИЦИРОВАННАЯ ГЕОМЕТРИЯ ЗУБА 11 (ОТНОСИТЕЛЬНО ЦЕНТРА (0, 0))
// ============================================================================
type Pt = [number, number];

function buildSmoothClosedPath(points: Pt[], tension = 0.22): string {
  const n = points.length;
  if (n < 3) return '';
  let d = `M ${points[0][0].toFixed(2)} ${points[0][1].toFixed(2)}`;

  for (let i = 0; i < n; i++) {
    const p0 = points[(i - 1 + n) % n];
    const p1 = points[i];
    const p2 = points[(i + 1) % n];
    const p3 = points[(i + 2) % n];

    const cp1x = p1[0] + (p2[0] - p0[0]) * tension;
    const cp1y = p1[1] + (p2[1] - p0[1]) * tension;
    const cp2x = p2[0] - (p3[0] - p1[0]) * tension;
    const cp2y = p2[1] - (p3[1] - p1[1]) * tension;

    d += ` C ${cp1x.toFixed(2)} ${cp1y.toFixed(2)}, ${cp2x.toFixed(2)} ${cp2y.toFixed(2)}, ${p2[0].toFixed(2)} ${p2[1].toFixed(2)}`;
  }

  return `${d} Z`;
}

// Верхний вид: широкий лопатообразный центральный резец. Мезиальный угол
// сохраняет более собранную форму, а дистальный плавнее и округлее.
const TOP_OUTLINE_PTS: Pt[] = [
  [0, -30],
  [27, -28],
  [44, -16],
  [42, 1],
  [27, 16],
  [15, 30],
  [0, 35],
  [-15, 29],
  [-27, 14],
  [-41, 0],
  [-42, -15],
  [-27, -27],
];

const TOP_DENTIN_PTS: Pt[] = [
  [0, -22],
  [20, -20],
  [34, -10],
  [31, 3],
  [19, 12],
  [10, 22],
  [0, 27],
  [-10, 22],
  [-19, 11],
  [-30, 1],
  [-32, -10],
  [-20, -19],
];

const TOP_VINIR_PTS: Pt[] = [
  [0, -31],
  [28, -29],
  [45, -17],
  [44, -9],
  [23, -18],
  [0, -19],
  [-23, -18],
  [-43, -9],
  [-44, -16],
  [-28, -28],
];

// Боковой вид: широкая трапециевидная коронка и один длинный, сужающийся
// конусный корень с мягко закруглённой верхушкой.
const COMMON_CROWN_PTS: Pt[] = [
  [-40, -8],
  [-13, -14],
  [13, -11],
  [29, -5],
  [41, 41],
  [44, 78],
  [38, 90],
  [3, 94],
  [-30, 90],
  [-40, 74],
  [-43, 22],
];

const COMMON_ROOT_PTS: Pt[] = [
  [-24, -187],
  [-8, -189],
  [5, -129],
  [17, -66],
  [30, -6],
  [13, -11],
  [-13, -14],
  [-40, -8],
  [-43, -43],
  [-37, -118],
];

const COMMON_CERVICAL_PTS: Pt[] = [
  [-36, -9],
  [-9, -15],
  [15, -12],
  [28, -5],
  [29, 13],
  [-37, 13],
];

const TOP_OUTLINE_D = buildSmoothClosedPath(TOP_OUTLINE_PTS, 0.22);
const TOP_DENTIN_D = buildSmoothClosedPath(TOP_DENTIN_PTS, 0.22);
const TOP_VINIR_D = buildSmoothClosedPath(TOP_VINIR_PTS, 0.22);

const COMMON_CROWN_D = buildSmoothClosedPath(COMMON_CROWN_PTS, 0.2);
const COMMON_ROOT_D = buildSmoothClosedPath(COMMON_ROOT_PTS, 0.21);
const COMMON_CERVICAL_D = buildSmoothClosedPath(COMMON_CERVICAL_PTS, 0.2);

// Едва заметные вертикальные валики сохраняют гладкую лабиальную поверхность,
// но убирают ощущение плоской пиктограммы.
const LABIAL_RIDGE_PATHS = [
  'M-24 -2C-27 24 -27 54 -23 77',
  'M6 -6C3 26 3 58 5 91',
  'M27 -1C31 24 32 51 28 75',
];

type ToothZone = 'center' | 'top' | 'bottom' | 'left' | 'right';

export default function Tooth11() {
  const dispatch = useDispatch<any>();
  const [isHovered, setIsHovered] = useState(false);

  const diagnozis = useSelector(getDiagnosisSelector);
  const subDiagnozis = useSelector(getSubDiagnosisSelector);
  const teethDiagnozis = useSelector(getTeethDiagnozisSelector);
  const tooth11Diagnozis = teethDiagnozis.tooth11;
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

  const updateTooth11 = (patch: Record<string, any>) => {
    dispatch(
      setToothDiagnoze({
        ...teethDiagnozis,
        tooth11: {
          ...tooth11Diagnozis,
          ...patch,
        },
      })
    );
  };

  const setColordedPart = (currentDiagnozis: any, toothPart: ToothZone) => {
    if (currentDiagnozis === 'caries') {
      const key = `caries_${toothPart}`;
      updateTooth11({ [key]: !tooth11Diagnozis[key] });
      return;
    }

    if (currentDiagnozis === 'seal') {
      const activeKey = `seal_${toothPart}`;
      const colorKey = `seal_${toothPart}_color`;
      const currentColor = tooth11Diagnozis[colorKey];
      const palette = [sealColor1, sealColor2, sealColor3].filter(Boolean);
      const nextColor = palette.find((c) => c !== currentColor);

      if (nextColor) {
        updateTooth11({ [colorKey]: nextColor, [activeKey]: true });
      } else {
        updateTooth11({ [activeKey]: !tooth11Diagnozis[activeKey] });
      }
      return;
    }

    if (currentDiagnozis === 'wedge_shaped_defect') {
      if (tooth11Diagnozis.wedge_shaped_defect_color !== wsDefectColor && wsDefectColor !== '') {
        updateTooth11({ wedge_shaped_defect_color: wsDefectColor });
      } else {
        updateTooth11({
          wedge_shaped_defect_color: !tooth11Diagnozis.wedge_shaped_defect_color,
        });
      }
    }
  };

  const handleHover = (hover: boolean) => {
    if (
      !excludeToothEffect.includes(diagnozis) &&
      teethType === 'adult' &&
      !tooth11Diagnozis.show
    ) {
      setIsHovered(hover);
    }
  };

  const isActive = ((tooth11Diagnozis.show || allTeeth) && !tooth11Diagnozis.absent) || isHovered;

  const hasCrown =
    tooth11Diagnozis.temporary_crown ||
    tooth11Diagnozis.ceramic_crown ||
    tooth11Diagnozis.mceramic_crown ||
    tooth11Diagnozis.metalic_crown ||
    tooth11Diagnozis.zirconia_crown;

  const isImplantLike = tooth11Diagnozis.implant || tooth11Diagnozis.shaper;
  const isProstheticOrApex =
    tooth11Diagnozis.culttab ||
    tooth11Diagnozis.abutment ||
    tooth11Diagnozis.implant ||
    tooth11Diagnozis.shaper ||
    tooth11Diagnozis.apex;

  const crownClasses = [
    'st46',
    'target',
    'temporary-crown',
    'crown-fill',
    diagnozis,
    tooth11Diagnozis.ceramic_crown_color,
    tooth11Diagnozis.mceramic_crown_color,
    tooth11Diagnozis.metalic_crown_color,
    tooth11Diagnozis.zirconia_crown_color,
  ]
    .filter(Boolean)
    .join(' ');

  const hasCervicalDiag =
    Boolean(tooth11Diagnozis?.cervical_caries) ||
    Boolean(tooth11Diagnozis?.wedge_shaped_defect) ||
    Boolean(tooth11Diagnozis?.seal_cervical);

  const topTransform = `translate(${TOOTH_X + TOP_OFFSET_X}, ${TOP_Y + TOP_OFFSET_Y}) scale(${TOP_SCALE}) rotate(${TOOTH_TILT_DEG})`;
  const commonTransform = `translate(${TOOTH_X + COMMON_OFFSET_X}, ${COMMON_Y + COMMON_OFFSET_Y}) scale(${COMMON_SCALE_X}, ${COMMON_SCALE_Y}) rotate(${TOOTH_TILT_DEG})`;

  return (
    <>
      <g id="11" className={`tooth-number-active ${teethType === 'child' ? 'hide-number' : ''}`}>
        <text
          transform={`matrix(1 0 0 1 ${LABEL_X} ${LABEL_Y})`}
          className={`st3 st4 st5 ${selectedTooth === 11 ? 'num-active' : ''}`}
        >
          11
        </text>
      </g>

      <g
        id="TH-11"
        className={`f-tooth-init ${isActive ? 'f-tooth-active' : ''} ${teethType}`}
        onClick={() => {
          const nextShow = !excludeToothEffect.includes(diagnozis)
            ? !tooth11Diagnozis.show
            : tooth11Diagnozis.show;
          const nextState = {
            ...teethDiagnozis,
            tooth11: { ...tooth11Diagnozis, show: nextShow },
            ...(teethDiagnozis.tooth51
              ? { tooth51: { ...teethDiagnozis.tooth51, show: false } }
              : {}),
          };

          dispatch(setSelectedToothNumber(11));
          dispatch(setChangeDia(Math.random()));

          if (diagnozis) {
            const tDiaData = setupDiagnoze(
              11,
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
            dispatch(setToothDiagnoze(tDiaData));
          } else {
            dispatch(setToothDiagnoze(nextState));
          }
        }}
        onMouseEnter={() => handleHover(true)}
        onMouseLeave={() => handleHover(false)}
      >
        <g
          className={`underlay ${selectedTooth === 11 ? 'selected' : ''}`}
          style={{ visibility: 'inherit' }}
          pointerEvents="none"
        >
          <defs>
            <mask
              id="underlay-top-mask-11"
              maskUnits="userSpaceOnUse"
              x="-100"
              y="-240"
              width="200"
              height="380"
              style={{ maskType: 'luminance' }}
            >
              <rect x="-100" y="-240" width="200" height="380" fill="white" />
              <path d={TOP_OUTLINE_D} style={{ fill: 'black', stroke: 'none' }} />
            </mask>
            <mask
              id="underlay-common-mask-11"
              maskUnits="userSpaceOnUse"
              x="-100"
              y="-240"
              width="200"
              height="380"
              style={{ maskType: 'luminance' }}
            >
              <rect x="-100" y="-240" width="200" height="380" fill="white" />
              <path d={COMMON_CROWN_D} style={{ fill: 'black', stroke: 'none' }} />
              <path d={COMMON_ROOT_D} style={{ fill: 'black', stroke: 'none' }} />
            </mask>
          </defs>
          <g transform={topTransform} mask="url(#underlay-top-mask-11)">
            <path d={TOP_OUTLINE_D} />
          </g>
          <g transform={commonTransform} mask="url(#underlay-common-mask-11)">
            <path d={COMMON_CROWN_D} />
            <path d={COMMON_ROOT_D} />
          </g>
        </g>

        {/* ВЕРХНИЙ ВИД */}
        <g
          className="top-view"
          transform={topTransform}
          style={{
            visibility: tooth11Diagnozis.absent ? 'hidden' : 'inherit',
          }}
        >
          <g className="dentin">
            {!tooth11Diagnozis.culttab && !isImplantLike && (
              <path
                className={`st24 ${tooth11Diagnozis.apex ? 'apex' : ''}`}
                d={TOP_DENTIN_D}
                fill={TOP_INNER_FILL}
              />
            )}
            {(tooth11Diagnozis.apex || tooth11Diagnozis.change_color) && (
              <path
                className={`st24 change-color ${tooth11Diagnozis.change_color ? 'diagnoze-opacity' : ''} ${tooth11Diagnozis.apex ? 'apex' : ''}`}
                d={TOP_DENTIN_D}
                fill={TOP_INNER_FILL}
              />
            )}
          </g>

          {tooth11Diagnozis.apex && (
            <g className="pulp">
              <g className="pulpitis-pfilling">
                <path
                  className="st22 target"
                  d="M-7 0 C-7 2.5 -2.5 6 0 8 C3 6 7.5 2.5 7.5 0 C7.5 -2.6 4.5 -3 0 -3 C-4.5 -3 -7 -1.8 -7 0 Z"
                  style={{ fill: '#e80808' }}
                />
              </g>
            </g>
          )}

          {isImplantLike && (
            <g className="implant">
              <circle className="st48" cx="0" cy="0" r="23.5" />
              <g className="st27">
                <mask id="implant_11_v2" className="st49">
                  <circle className="st50 st51" cx="0" cy="0" r="18.5" />
                  <circle className="st52" cx="0" cy="0" r="15" />
                </mask>
                <circle className="st50 st51" cx="0" cy="0" r="18.5" />
              </g>
            </g>
          )}

          {tooth11Diagnozis.abutment && (
            <g className="abutment" style={{ opacity: 1 }}>
              <path className="st47" d={TOP_OUTLINE_D} />
              <path className="st47" d={TOP_DENTIN_D} />
              <circle className="st45" cx="0" cy="0" r="14.5" />
            </g>
          )}

          <g className="pin" style={{ opacity: tooth11Diagnozis.pin ? 1 : 0 }}>
            <circle
              className="st57"
              cx="0"
              cy="0"
              r="14"
              style={{ fill: 'black', opacity: tooth11Diagnozis.pin ? 1 : 0 }}
            />
          </g>

          {tooth11Diagnozis.culttab && (
            <g className="stump" style={{ opacity: 1 }}>
              <path className="st47" d={TOP_OUTLINE_D} />
              <path className="st47" d={TOP_DENTIN_D} />
            </g>
          )}

          {!isProstheticOrApex && (
            <g className="hRoot hImplant hEmpty">
              <path className="st46" d={TOP_OUTLINE_D} />
            </g>
          )}

          <g
            className="tartar hImplant hEmpty"
            style={{ opacity: tooth11Diagnozis.tartar ? 1 : 0 }}
          >
            <path className="st61 level2" d={TOP_OUTLINE_D} />
            <path className="st61 level1" d={TOP_DENTIN_D} />
          </g>

          {!isProstheticOrApex && (
            <g className="header caries-filling hRoot hImplant hEmpty">
              <g onClick={() => setColordedPart(diagnozis, 'left')} className="caries-filling">
                <path
                  className="st7"
                  d="M-41 -13 C-28 -6 -17 2 -13 13 L-24 14 C-32 7 -40 0 -41 -13 Z"
                />
                <path
                  className={`st8 caries-left ${['caries', 'seal'].includes(diagnozis) ? 'caries-stroke' : ''} ${tooth11Diagnozis.caries_left ? 'caries-fill' : ''} ${tooth11Diagnozis.seal_left ? `seal-fill ${tooth11Diagnozis.seal_left_color || ''}` : ''}`}
                  d="M-41 -13 C-28 -6 -17 2 -13 13 L-24 14 C-32 7 -40 0 -41 -13 Z"
                />
              </g>

              <g onClick={() => setColordedPart(diagnozis, 'bottom')} className="caries-filling">
                <path
                  className="st7"
                  d="M-24 14 L-13 13 C-4 12 6 12 15 14 L24 15 L14 28 L0 34 L-14 28 Z"
                />
                <path
                  className={`st8 caries-bottom ${['caries', 'seal'].includes(diagnozis) ? 'caries-stroke' : ''} ${tooth11Diagnozis.caries_bottom ? 'caries-fill' : ''} ${tooth11Diagnozis.seal_bottom ? `seal-fill ${tooth11Diagnozis.seal_bottom_color || ''}` : ''}`}
                  d="M-24 14 L-13 13 C-4 12 6 12 15 14 L24 15 L14 28 L0 34 L-14 28 Z"
                />
              </g>

              <g onClick={() => setColordedPart(diagnozis, 'right')} className="caries-filling">
                <path className="st7" d="M15 14 C18 4 29 -6 43 -14 C43 -1 35 7 24 15 Z" />
                <path
                  className={`st8 caries-right ${['caries', 'seal'].includes(diagnozis) ? 'caries-stroke' : ''} ${tooth11Diagnozis.caries_right ? 'caries-fill' : ''} ${tooth11Diagnozis.seal_right ? `seal-fill ${tooth11Diagnozis.seal_right_color || ''}` : ''}`}
                  d="M15 14 C18 4 29 -6 43 -14 C43 -1 35 7 24 15 Z"
                />
              </g>

              <g onClick={() => setColordedPart(diagnozis, 'top')} className="caries-filling">
                <path
                  className="st7"
                  d="M-41 -13 C-37 -23 -21 -27 0 -27 C21 -27 37 -23 43 -14 C29 -6 18 4 15 14 C6 12 -4 12 -13 13 C-17 2 -28 -6 -41 -13 Z"
                />
                <path
                  className={`st8 caries-top ${['caries', 'seal'].includes(diagnozis) ? 'caries-stroke' : ''} ${tooth11Diagnozis.caries_top ? 'caries-fill' : ''} ${tooth11Diagnozis.seal_top ? `seal-fill ${tooth11Diagnozis.seal_top_color || ''}` : ''}`}
                  d="M-41 -13 C-37 -23 -21 -27 0 -27 C21 -27 37 -23 43 -14 C29 -6 18 4 15 14 C6 12 -4 12 -13 13 C-17 2 -28 -6 -41 -13 Z"
                />
              </g>

              <g className="with">
                <path
                  className="st54"
                  style={{
                    stroke: 'rgb(81, 79, 72)',
                    strokeWidth:
                      (tooth11Diagnozis.seal_left &&
                        !tooth11Diagnozis.seal_bottom &&
                        !tooth11Diagnozis.seal_center) ||
                      (!tooth11Diagnozis.seal_left && tooth11Diagnozis.seal_bottom)
                        ? 5
                        : 0,
                  }}
                  d="M-13 13 C-14 16 -17 20 -20 23"
                />
                <path
                  className="st54"
                  style={{
                    stroke: 'rgb(81, 79, 72)',
                    strokeWidth:
                      (tooth11Diagnozis.seal_left && !tooth11Diagnozis.seal_top) ||
                      (!tooth11Diagnozis.seal_left && tooth11Diagnozis.seal_top)
                        ? 5
                        : 0,
                  }}
                  d="M-13 13 C-19 8 -27 1 -35 -5"
                />
                <path
                  className="st54"
                  style={{
                    stroke: 'rgb(81, 79, 72)',
                    strokeWidth:
                      (tooth11Diagnozis.seal_left &&
                        tooth11Diagnozis.seal_top &&
                        !tooth11Diagnozis.seal_bottom) ||
                      (!tooth11Diagnozis.seal_left &&
                        !tooth11Diagnozis.seal_top &&
                        tooth11Diagnozis.seal_bottom) ||
                      (!tooth11Diagnozis.seal_left &&
                        !tooth11Diagnozis.seal_right &&
                        tooth11Diagnozis.seal_top &&
                        !tooth11Diagnozis.seal_bottom)
                        ? 5
                        : 0,
                  }}
                  d="M-13 13 C-5 12 6 12 15 14"
                />
                <path
                  className="st54"
                  style={{
                    stroke: 'rgb(81, 79, 72)',
                    strokeWidth:
                      (tooth11Diagnozis.seal_right && !tooth11Diagnozis.seal_top) ||
                      (!tooth11Diagnozis.seal_right && tooth11Diagnozis.seal_top)
                        ? 5
                        : 0,
                  }}
                  d="M15 14 C14 10 17 2 35 -7"
                />
                <path
                  className="st54"
                  style={{
                    stroke: 'rgb(81, 79, 72)',
                    strokeWidth:
                      (tooth11Diagnozis.seal_right && !tooth11Diagnozis.seal_bottom) ||
                      (!tooth11Diagnozis.seal_right && tooth11Diagnozis.seal_bottom)
                        ? 5
                        : 0,
                  }}
                  d="M15 14 L21 22"
                />
              </g>
            </g>
          )}

          <g className="hEmpty hImplant hRoot">
            <g
              className="vinir"
              style={{
                visibility: tooth11Diagnozis.vinir ? 'inherit' : 'hidden',
                opacity: tooth11Diagnozis.vinir ? 1 : 0,
              }}
            >
              <path className="st55" d={TOP_VINIR_D} />
            </g>
          </g>

          {hasCrown && (
            <g className="crown">
              <path className={crownClasses} d={TOP_OUTLINE_D} />
            </g>
          )}
        </g>

        {/* БОКОВОЙ ВИД */}
        <g
          className="common-view"
          transform={commonTransform}
          style={{
            visibility: tooth11Diagnozis.absent ? 'hidden' : 'inherit',
          }}
        >
          <g className="dentin">
            {!tooth11Diagnozis.implant && !tooth11Diagnozis.apex && !tooth11Diagnozis.shaper && (
              <>
                <path d={COMMON_CROWN_D} fill={CROWN_BASE_FILL} stroke="none" />
              </>
            )}
            {!isImplantLike && !tooth11Diagnozis.abutment && (
              <path
                className={`st10 change-color ${tooth11Diagnozis.change_color ? 'diagnoze' : ''}`}
                d={COMMON_ROOT_D}
                stroke="none"
              />
            )}
          </g>

          <g className="pulp">
            <path
              className={`pulp-channel ${tooth11Diagnozis.channel_class || ''} ${tooth11Diagnozis.pulpit ? 'pulpit' : ''} ${tooth11Diagnozis.periodontit ? 'periodontit' : ''}`}
              d="M5 38 L4 40 L-12 41 L-13 39 C-16 28 -18 16 -18 5 L-8 5 C-4 15 -1 26 5 38 Z"
            />
            <path
              className={`pulp-channel ${tooth11Diagnozis.channel_class || ''} ${tooth11Diagnozis.pulpit ? 'pulpit' : ''} ${tooth11Diagnozis.periodontit ? 'periodontit' : ''}`}
              d="M-8 5 L-18 5 C-18 -28 -22 -60 -26 -92 L-17 -92 C-13 -60 -9 -28 -8 5 Z"
            />
            <path
              className={`pulp-channel ${tooth11Diagnozis.channel_class || ''} ${tooth11Diagnozis.pulpit ? 'pulpit' : ''} ${tooth11Diagnozis.periodontit ? 'periodontit' : ''} top-sealed-part`}
              d="M-17 -92 L-26 -92 C-28 -122 -30 -152 -29 -174 L-24 -174 C-22 -146 -19 -119 -17 -92 Z"
            />
            <PeriodontitStage11 />
          </g>

          <g className="pin" style={{ opacity: tooth11Diagnozis.pin ? 1 : 0 }}>
            <path
              className="st57"
              d="M-27 -170 L-12 84 L17 80 L-1 -170 Z"
              style={{ fill: tooth11Diagnozis.pin ? '#dbd9d3' : 'none' }}
            />
          </g>

          {tooth11Diagnozis.culttab && (
            <g className="stump" style={{ opacity: 1 }}>
              <path className="st16" d="M-27 -170 L-22 -14 L-6 -14 L-22 -170 Z" />
              <path className="st15" d={COMMON_CROWN_D} />
            </g>
          )}

          {tooth11Diagnozis.abutment && (
            <g className="abutment" style={{ opacity: 1 }}>
              <path
                className="st30"
                d="M28 -5 C18 -18 0 -26 -21 -24 C-33 -21 -41 -12 -44 0 L-29 -49 L5 -51 Z"
              />
              <path className="st17" d={COMMON_CROWN_D} />
            </g>
          )}

          {(tooth11Diagnozis.abutment || isImplantLike) && (
            <g className="implant">
              <path
                className="st18"
                d="M14 -42 L-36 -37 C-38 -90 -40 -143 -39 -194 C-31 -201 -20 -202 -9 -195 C3 -144 9 -93 14 -42 Z"
              />
              <line className="st19" x1="16" y1="-60" x2="-40" y2="-48" />
              <line className="st19" x1="13" y1="-87" x2="-43" y2="-75" />
              <line className="st19" x1="9" y1="-114" x2="-47" y2="-102" />
              <line className="st19" x1="6" y1="-140" x2="-50" y2="-128" />
              <line className="st19" x1="4" y1="-166" x2="-52" y2="-154" />
            </g>
          )}

          {!isProstheticOrApex && (
            <g className="toutline">
              <path
                className="st46"
                d={COMMON_CROWN_D}
                fill="none"
                stroke={CROWN_OUTLINE_STROKE}
                strokeLinecap="round"
                strokeLinejoin="round"
              />
              <g className="labial-ridges" pointerEvents="none">
                {LABIAL_RIDGE_PATHS.map((d) => (
                  <path
                    key={d}
                    d={d}
                    fill="none"
                    stroke="#cbd5e1"
                    strokeWidth="0.65"
                    strokeLinecap="round"
                    vectorEffect="non-scaling-stroke"
                  />
                ))}
              </g>
            </g>
          )}

          {!tooth11Diagnozis.culttab && !tooth11Diagnozis.abutment && hasCervicalDiag && (
            <g className="wedge-shaped">
              <path
                className={`st7 ${tooth11Diagnozis?.cervical_caries ? 'cervical-caries' : ''}`}
                d={COMMON_CERVICAL_D}
              />
              <path
                className={`st60 ${tooth11Diagnozis?.wedge_shaped_defect ? 'shaped-defect-stroke' : ''} ${tooth11Diagnozis?.seal_cervical ? 'seal-cervical-stroke' : ''} ${tooth11Diagnozis.seal_cervical_color || ''}`}
                d={COMMON_CERVICAL_D}
              />
            </g>
          )}

          <g
            className="tartar hImplant hEmpty"
            style={{ opacity: tooth11Diagnozis.tartar ? 1 : 0 }}
          >
            <path className="st61 level2" d={COMMON_CERVICAL_D} />
            <path className="st61 level1" d={COMMON_CROWN_D} />
          </g>

          {!tooth11Diagnozis.culttab && !tooth11Diagnozis.abutment && !isImplantLike && (
            <g className="header caries-filling hRoot hImplant hEmpty">
              <g className="caries-filling" onClick={() => setColordedPart(diagnozis, 'left')}>
                <path
                  className="st58"
                  d="M-47 33 C-47 54 -45 72 -37 86 C-29 95 -18 98 -8 99 L-21 37 C-29 32 -38 28 -47 33 Z"
                />
                <path
                  className={`st8 target caries-left ${['caries', 'seal'].includes(diagnozis) ? 'caries-stroke' : ''} ${tooth11Diagnozis.caries_left ? 'caries-fill' : ''} ${tooth11Diagnozis.seal_left ? `seal-fill ${tooth11Diagnozis.seal_left_color || ''}` : ''}`}
                  d="M-47 33 C-47 54 -45 72 -37 86 C-29 95 -18 98 -8 99 L-21 37 C-29 32 -38 28 -47 33 Z"
                  style={{
                    fill: tooth11Diagnozis.caries_left
                      ? '#606c80'
                      : tooth11Diagnozis.seal_left
                        ? tooth11Diagnozis.seal_left_color
                        : 'transparent',
                  }}
                />
              </g>

              <g className="caries-filling" onClick={() => setColordedPart(diagnozis, 'right')}>
                <path className="st58" d="M32 98 L42 88 C46 69 45 46 36 26 L20 37 L32 98 Z" />
                <path
                  className={`st8 target caries-right ${['caries', 'seal'].includes(diagnozis) ? 'caries-stroke' : ''} ${tooth11Diagnozis.caries_right ? 'caries-fill' : ''} ${tooth11Diagnozis.seal_right ? `seal-fill ${tooth11Diagnozis.seal_right_color || ''}` : ''}`}
                  d="M32 98 L42 88 C46 69 45 46 36 26 L20 37 L32 98 Z"
                  style={{
                    fill: tooth11Diagnozis.caries_right
                      ? '#606c80'
                      : tooth11Diagnozis.seal_right
                        ? tooth11Diagnozis.seal_right_color
                        : 'transparent',
                  }}
                />
              </g>

              <g className="caries-filling" onClick={() => setColordedPart(diagnozis, 'top')}>
                <path
                  className="st58"
                  d="M-47 33 C-43 12 -32 -7 -16 -12 C5 -16 24 -9 36 26 L20 37 L32 98 L1 100 L-8 99 L-21 37 Z"
                />
                <path
                  className={`st8 target caries-top ${['caries', 'seal'].includes(diagnozis) ? 'caries-stroke' : ''} ${tooth11Diagnozis.caries_top ? 'caries-fill' : ''} ${tooth11Diagnozis.seal_top ? `seal-fill ${tooth11Diagnozis.seal_top_color || ''}` : ''}`}
                  d="M-47 33 C-43 12 -32 -7 -16 -12 C5 -16 24 -9 36 26 L20 37 L32 98 L1 100 L-8 99 L-21 37 Z"
                  style={{
                    fill: tooth11Diagnozis.caries_top
                      ? '#606c80'
                      : tooth11Diagnozis.seal_top
                        ? tooth11Diagnozis.seal_top_color
                        : 'transparent',
                  }}
                />
              </g>

              <g className="with">
                <path
                  className="st54"
                  style={{
                    stroke: 'rgb(81, 79, 72)',
                    strokeWidth:
                      (tooth11Diagnozis.seal_left &&
                        !tooth11Diagnozis.seal_top &&
                        !tooth11Diagnozis.seal_center) ||
                      (!tooth11Diagnozis.seal_left && tooth11Diagnozis.seal_top)
                        ? 5
                        : 0,
                  }}
                  d="M-22 49 L-12 94"
                />
                <path
                  className="st54"
                  style={{
                    stroke: 'rgb(81, 79, 72)',
                    strokeWidth:
                      (tooth11Diagnozis.seal_left && !tooth11Diagnozis.seal_top) ||
                      (!tooth11Diagnozis.seal_left &&
                        tooth11Diagnozis.seal_top &&
                        !tooth11Diagnozis.seal_center) ||
                      (!tooth11Diagnozis.seal_left &&
                        tooth11Diagnozis.seal_top &&
                        tooth11Diagnozis.seal_center)
                        ? 5
                        : 0,
                  }}
                  d="M-22 49 C-26 35 -29 29 -40 23"
                />
                <path
                  className="st54"
                  style={{
                    stroke: 'rgb(81, 79, 72)',
                    strokeWidth:
                      (tooth11Diagnozis.seal_right && !tooth11Diagnozis.seal_top) ||
                      (!tooth11Diagnozis.seal_right &&
                        !tooth11Diagnozis.seal_left &&
                        tooth11Diagnozis.seal_top &&
                        tooth11Diagnozis.seal_bottom) ||
                      (tooth11Diagnozis.seal_right &&
                        tooth11Diagnozis.seal_left &&
                        tooth11Diagnozis.seal_center &&
                        !tooth11Diagnozis.seal_top) ||
                      (!tooth11Diagnozis.seal_center &&
                        !tooth11Diagnozis.seal_bottom &&
                        tooth11Diagnozis.seal_top)
                        ? 5
                        : 0,
                  }}
                  d="M22 43 C20 31 17 25 28 17"
                />
                <path
                  className="st54"
                  style={{
                    stroke: 'rgb(81, 79, 72)',
                    strokeWidth:
                      (tooth11Diagnozis.seal_right && !tooth11Diagnozis.seal_top) ||
                      (!tooth11Diagnozis.seal_right &&
                        !tooth11Diagnozis.seal_left &&
                        tooth11Diagnozis.seal_top &&
                        tooth11Diagnozis.seal_bottom) ||
                      (tooth11Diagnozis.seal_right &&
                        tooth11Diagnozis.seal_left &&
                        tooth11Diagnozis.seal_center &&
                        !tooth11Diagnozis.seal_top) ||
                      (!tooth11Diagnozis.seal_center &&
                        !tooth11Diagnozis.seal_bottom &&
                        tooth11Diagnozis.seal_top)
                        ? 5
                        : 0,
                  }}
                  d="M22 43 L30 88"
                />
              </g>
            </g>
          )}

          <g className="hEmpty hImplant hRoot">
            <g
              className="vinir"
              style={{
                visibility: tooth11Diagnozis.vinir ? 'inherit' : 'hidden',
                opacity: tooth11Diagnozis.vinir ? 1 : 0,
              }}
            >
              <path
                className={`vinir-fill ${tooth11Diagnozis.vinir_color || ''}`}
                d="M-44 16 C-40 -5 -29 -16 -13 -16 C8 -16 25 -7 36 26 L20 37 L-21 37 Z"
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
