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
import PeriodontitStage12 from './periodontit12';
import { excludeToothEffect } from '../../../Constants';

// ============================================================================
// ПЕРЕМЕННЫЕ ПОЗИЦИОНИРОВАНИЯ И МАСШТАБА (ЗУБ 12)
// ============================================================================
// const TOOTH_X = 912.5;
// const LABEL_X = 889.209;
// const LABEL_Y = 720;
// const TOP_Y = 601.5;
// const COMMON_Y = 426;
// const UNDERLAY_Y = 431;
//
// const TOOTH_TILT_DEG = 0;
//
// const COMMON_SCALE_X = 1;
// const COMMON_SCALE_Y = 1;
// const COMMON_OFFSET_X = 0;
// const COMMON_OFFSET_Y = 0;
//
// const TOP_SCALE = 1;
// const TOP_OFFSET_X = 0;
// const TOP_OFFSET_Y = 0;
const TOOTH_X = 912.5;
const LABEL_X = 889.209;
const LABEL_Y = 720;
const TOP_Y = 601.5;
const COMMON_Y = 426;

const TOOTH_TILT_DEG = 0;

const COMMON_SCALE_X = 1.02;
const COMMON_SCALE_Y = 1.0;
const COMMON_OFFSET_X = 0;
const COMMON_OFFSET_Y = 0;

const TOP_SCALE = 1.02;
const TOP_OFFSET_X = 0;
const TOP_OFFSET_Y = 0;

const CROWN_BASE_FILL = '#ffffff';
const TOP_INNER_FILL = '#fdf6e2';
const CROWN_OUTLINE_STROKE = '#8f8f8f';

// ============================================================================
// МОДИФИЦИРОВАННАЯ ГЕОМЕТРИЯ ЗУБА 12 (ОТНОСИТЕЛЬНО ЦЕНТРА (0, 0))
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

// Верхний вид: боковой резец уже 11, но с более округлым периметром и мягко
// сглаженным дистальным участком.
const TOP_OUTLINE_PTS: Pt[] = [
  [0, -25],
  [20, -23],
  [33, -12],
  [31, 2],
  [18, 13],
  [10, 24],
  [0, 29],
  [-10, 24],
  [-18, 12],
  [-28, 1],
  [-32, -12],
  [-20, -23],
];

const TOP_DENTIN_PTS: Pt[] = [
  [0, -18],
  [15, -17],
  [26, -8],
  [24, 2],
  [14, 11],
  [8, 19],
  [0, 23],
  [-8, 19],
  [-14, 10],
  [-22, 1],
  [-26, -8],
  [-15, -17],
];

const TOP_VINIR_PTS: Pt[] = [
  [0, -26],
  [21, -24],
  [34, -13],
  [33, -7],
  [18, -15],
  [0, -17],
  [-18, -15],
  [-33, -7],
  [-34, -13],
  [-21, -24],
];

// Боковой вид: коронка меньше и круглее 11, а один корень относительно длинный
// и тонкий, с едва заметным смещением у верхушки.
const COMMON_CROWN_PTS: Pt[] = [
  [-28, -8],
  [-10, -13],
  [9, -11],
  [21, -4],
  [28, 35],
  [30, 66],
  [22, 79],
  [1, 83],
  [-19, 78],
  [-28, 59],
  [-30, 18],
];

const COMMON_ROOT_PTS: Pt[] = [
  [-23, -158],
  [-10, -160],
  [1, -110],
  [11, -55],
  [21, -4],
  [9, -11],
  [-10, -13],
  [-28, -8],
  [-33, -37],
  [-30, -101],
];

const COMMON_CERVICAL_PTS: Pt[] = [
  [-26, -8],
  [-7, -14],
  [11, -11],
  [20, -4],
  [21, 11],
  [-27, 11],
];

const TOP_OUTLINE_D = buildSmoothClosedPath(TOP_OUTLINE_PTS, 0.22);
const TOP_DENTIN_D = buildSmoothClosedPath(TOP_DENTIN_PTS, 0.22);
const TOP_VINIR_D = buildSmoothClosedPath(TOP_VINIR_PTS, 0.22);

const COMMON_CROWN_D = buildSmoothClosedPath(COMMON_CROWN_PTS, 0.23);
const COMMON_ROOT_D = buildSmoothClosedPath(COMMON_ROOT_PTS, 0.21);
const COMMON_CERVICAL_D = buildSmoothClosedPath(COMMON_CERVICAL_PTS, 0.2);

const LABIAL_RIDGE_PATHS = ['M-16 -2C-19 19 -19 45 -16 66', 'M15 -2C19 18 20 45 17 66'];

type ToothZone = 'center' | 'top' | 'bottom' | 'left' | 'right';

export default function Tooth12() {
  const dispatch = useDispatch<any>();
  const [isHovered, setIsHovered] = useState(false);

  const diagnozis = useSelector(getDiagnosisSelector);
  const subDiagnozis = useSelector(getSubDiagnosisSelector);
  const teethDiagnozis = useSelector(getTeethDiagnozisSelector);
  const tooth = teethDiagnozis.tooth12;
  const tooth12Diagnozis = teethDiagnozis.tooth12;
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

  const updateTooth12 = (patch: Record<string, any>) => {
    dispatch(
      setToothDiagnoze({
        ...teethDiagnozis,
        tooth12: {
          ...tooth12Diagnozis,
          ...patch,
        },
      })
    );
  };

  const setColordedPart = (currentDiagnozis: any, toothPart: ToothZone) => {
    if (currentDiagnozis === 'caries') {
      const key = `caries_${toothPart}`;
      updateTooth12({ [key]: !tooth12Diagnozis[key] });
      return;
    }

    if (currentDiagnozis === 'seal') {
      const activeKey = `seal_${toothPart}`;
      const colorKey = `seal_${toothPart}_color`;
      const currentColor = tooth12Diagnozis[colorKey];
      const palette = [sealColor1, sealColor2, sealColor3].filter(Boolean);
      const nextColor = palette.find((c) => c !== currentColor);

      if (nextColor) {
        updateTooth12({ [colorKey]: nextColor, [activeKey]: true });
      } else {
        updateTooth12({ [activeKey]: !tooth12Diagnozis[activeKey] });
      }
      return;
    }

    if (currentDiagnozis === 'wedge_shaped_defect') {
      if (tooth12Diagnozis.wedge_shaped_defect_color !== wsDefectColor && wsDefectColor !== '') {
        updateTooth12({ wedge_shaped_defect_color: wsDefectColor });
      } else {
        updateTooth12({
          wedge_shaped_defect_color: !tooth12Diagnozis.wedge_shaped_defect_color,
        });
      }
    }
  };

  const handleHover = (hover: boolean) => {
    if (
      !excludeToothEffect.includes(diagnozis) &&
      teethType === 'adult' &&
      !tooth12Diagnozis.show
    ) {
      setIsHovered(hover);
    }
  };

  const isActive = ((tooth12Diagnozis.show || allTeeth) && !tooth12Diagnozis.absent) || isHovered;

  const hasCrown =
    tooth12Diagnozis.temporary_crown ||
    tooth12Diagnozis.ceramic_crown ||
    tooth12Diagnozis.mceramic_crown ||
    tooth12Diagnozis.metalic_crown ||
    tooth12Diagnozis.zirconia_crown;

  const isImplantLike = tooth12Diagnozis.implant || tooth12Diagnozis.shaper;
  const isProstheticOrApex =
    tooth12Diagnozis.culttab ||
    tooth12Diagnozis.abutment ||
    tooth12Diagnozis.implant ||
    tooth12Diagnozis.shaper ||
    tooth12Diagnozis.apex;

  const crownClasses = [
    'st46',
    'target',
    'temporary-crown',
    'crown-fill',
    diagnozis,
    tooth12Diagnozis.ceramic_crown_color,
    tooth12Diagnozis.mceramic_crown_color,
    tooth12Diagnozis.metalic_crown_color,
    tooth12Diagnozis.zirconia_crown_color,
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

  const hasCervicalDiag =
    Boolean(tooth12Diagnozis?.cervical_caries) ||
    Boolean(tooth12Diagnozis?.wedge_shaped_defect) ||
    Boolean(tooth12Diagnozis?.seal_cervical);

  const topTransform = `translate(${TOOTH_X + TOP_OFFSET_X}, ${TOP_Y + TOP_OFFSET_Y}) scale(${TOP_SCALE}) rotate(${TOOTH_TILT_DEG})`;
  const commonTransform = `translate(${TOOTH_X + COMMON_OFFSET_X}, ${COMMON_Y + COMMON_OFFSET_Y}) scale(${COMMON_SCALE_X}, ${COMMON_SCALE_Y}) rotate(${TOOTH_TILT_DEG})`;

  return (
    <>
      <g id="12" className={`tooth-number-active ${teethType === 'child' ? 'hide-number' : ''}`}>
        <text
          transform={`matrix(1 0 0 1 ${LABEL_X} ${LABEL_Y})`}
          className={`st3 st4 st5 ${selectedTooth === 12 ? 'num-active' : ''}`}
        >
          12
        </text>
      </g>

      <g
        id="TH-12"
        className={`f-tooth-init ${isActive ? 'f-tooth-active' : ''} ${teethType}`}
        onClick={() => {
          const nextShow = !excludeToothEffect.includes(diagnozis)
            ? !tooth12Diagnozis.show
            : tooth12Diagnozis.show;
          const nextState = {
            ...teethDiagnozis,
            tooth12: { ...tooth12Diagnozis, show: nextShow },
            ...(teethDiagnozis.tooth52
              ? { tooth52: { ...teethDiagnozis.tooth52, show: false } }
              : {}),
          };

          dispatch(setSelectedToothNumber(12));
          dispatch(setChangeDia(Math.random()));

          if (diagnozis) {
            const tDiaData = setupDiagnoze(
              12,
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
        <g className={`underlay ${selectedTooth === 12 ? 'selected' : ''}`} pointerEvents="none">
          <defs>
            <mask
              id="underlay-top-mask-12"
              maskUnits="userSpaceOnUse"
              x="-60"
              y="-60"
              width="120"
              height="120"
              style={{ maskType: 'luminance' }}
            >
              <rect x="-60" y="-60" width="120" height="120" fill="white" />
              <path d={TOP_OUTLINE_D} style={{ fill: 'black', stroke: 'none' }} />
            </mask>
            <mask
              id="underlay-common-mask-12"
              maskUnits="userSpaceOnUse"
              x="-70"
              y="-200"
              width="140"
              height="320"
              style={{ maskType: 'luminance' }}
            >
              <rect x="-70" y="-200" width="140" height="320" fill="white" />
              <path d={COMMON_CROWN_D} style={{ fill: 'black', stroke: 'none' }} />
              <path d={COMMON_ROOT_D} style={{ fill: 'black', stroke: 'none' }} />
            </mask>
          </defs>
          <g transform={topTransform} mask="url(#underlay-top-mask-12)">
            <path d={TOP_OUTLINE_D} />
          </g>
          <g transform={commonTransform} mask="url(#underlay-common-mask-12)">
            <path d={COMMON_CROWN_D} />
            <path d={COMMON_ROOT_D} />
          </g>
        </g>

        {/* ВЕРХНИЙ ВИД */}
        <g
          className="top-view"
          transform={topTransform}
          style={{
            visibility: tooth12Diagnozis.absent ? 'hidden' : 'inherit',
          }}
        >
          <g className="dentin">
            {!tooth12Diagnozis.culttab && !isImplantLike && (
              <path
                className={`st24 ${tooth12Diagnozis.apex ? 'apex' : ''}`}
                d={TOP_DENTIN_D}
                fill={TOP_INNER_FILL}
              />
            )}
            {(tooth12Diagnozis.apex || tooth12Diagnozis.change_color) && (
              <path
                className={`st24 change-color ${tooth12Diagnozis.change_color ? 'diagnoze-opacity' : ''} ${tooth12Diagnozis.apex ? 'apex' : ''}`}
                d={TOP_DENTIN_D}
                fill={TOP_INNER_FILL}
              />
            )}
          </g>

          {tooth12Diagnozis.apex && (
            <g className="pulp">
              <g className="pulpitis-pfilling">
                <path
                  className="pulp-channel"
                  d="M-5.5 0 C-5.5 2 -2 5 0 6.5 C2.5 5 6 2 6 0 C6 -2.2 3.5 -2.5 0 -2.5 C-3.5 -2.5 -5.5 -1.5 -5.5 0 Z"
                />
              </g>
            </g>
          )}

          {isImplantLike && (
            <g className="implant">
              <circle className="st48" cx="0" cy="0" r="19.5" />
              <g className="st27">
                <mask id="implant_12_v2" className="st49">
                  <circle className="st50 st51" cx="0" cy="0" r="15.5" />
                  <circle className="st52" cx="0" cy="0" r="12.5" />
                </mask>
                <circle className="st50 st51" cx="0" cy="0" r="15.5" />
              </g>
            </g>
          )}

          {tooth12Diagnozis.abutment && (
            <g className="abutment" style={{ opacity: 1 }}>
              <path className="st47" d={TOP_OUTLINE_D} />
              <path className="st47" d={TOP_DENTIN_D} />
              <circle className="st45" cx="0" cy="0" r="12.5" />
            </g>
          )}

          <g className="pin" style={{ opacity: tooth12Diagnozis.pin ? 1 : 0 }}>
            <circle
              className="st57"
              cx="0"
              cy="0"
              r="12"
              style={{ fill: 'black', opacity: tooth12Diagnozis.pin ? 1 : 0 }}
            />
          </g>

          {tooth12Diagnozis.culttab && (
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
            style={{ opacity: tooth12Diagnozis.tartar ? 1 : 0 }}
          >
            <path className="st61 level2" d={TOP_OUTLINE_D} />
            <path className="st61 level1" d={TOP_DENTIN_D} />
          </g>

          {!isProstheticOrApex && (
            <g className="header caries-filling hRoot hImplant hEmpty">
              <g onClick={() => setColordedPart(diagnozis, 'left')} className="caries-filling">
                <path
                  className="st7"
                  d="M-31 -11 C-21 -5 -13 2 -10 11 L-18 12 C-24 6 -30 0 -31 -11 Z"
                />
                <path
                  className={`st8 caries-left ${['caries', 'seal'].includes(diagnozis) ? 'caries-stroke' : ''} ${tooth12Diagnozis.caries_left ? 'caries-fill' : ''} ${tooth12Diagnozis.seal_left ? `seal-fill ${tooth12Diagnozis.seal_left_color || ''}` : ''}`}
                  d="M-31 -11 C-21 -5 -13 2 -10 11 L-18 12 C-24 6 -30 0 -31 -11 Z"
                />
              </g>

              <g onClick={() => setColordedPart(diagnozis, 'bottom')} className="caries-filling">
                <path
                  className="st7"
                  d="M-18 12 L-10 11 C-3 10 5 10 12 12 L18 13 L11 24 L0 29 L-11 24 Z"
                />
                <path
                  className={`st8 caries-bottom ${['caries', 'seal'].includes(diagnozis) ? 'caries-stroke' : ''} ${tooth12Diagnozis.caries_bottom ? 'caries-fill' : ''} ${tooth12Diagnozis.seal_bottom ? `seal-fill ${tooth12Diagnozis.seal_bottom_color || ''}` : ''}`}
                  d="M-18 12 L-10 11 C-3 10 5 10 12 12 L18 13 L11 24 L0 29 L-11 24 Z"
                />
              </g>

              <g onClick={() => setColordedPart(diagnozis, 'right')} className="caries-filling">
                <path className="st7" d="M12 12 C14 3 22 -5 32 -12 C32 -1 26 6 18 13 Z" />
                <path
                  className={`st8 caries-right ${['caries', 'seal'].includes(diagnozis) ? 'caries-stroke' : ''} ${tooth12Diagnozis.caries_right ? 'caries-fill' : ''} ${tooth12Diagnozis.seal_right ? `seal-fill ${tooth12Diagnozis.seal_right_color || ''}` : ''}`}
                  d="M12 12 C14 3 22 -5 32 -12 C32 -1 26 6 18 13 Z"
                />
              </g>

              <g onClick={() => setColordedPart(diagnozis, 'top')} className="caries-filling">
                <path
                  className="st7"
                  d="M-31 -11 C-28 -19 -16 -23 0 -23 C16 -23 28 -19 32 -12 C22 -5 14 3 12 12 C5 10 -3 10 -10 11 C-13 2 -21 -5 -31 -11 Z"
                />
                <path
                  className={`st8 caries-top ${['caries', 'seal'].includes(diagnozis) ? 'caries-stroke' : ''} ${tooth12Diagnozis.caries_top ? 'caries-fill' : ''} ${tooth12Diagnozis.seal_top ? `seal-fill ${tooth12Diagnozis.seal_top_color || ''}` : ''}`}
                  d="M-31 -11 C-28 -19 -16 -23 0 -23 C16 -23 28 -19 32 -12 C22 -5 14 3 12 12 C5 10 -3 10 -10 11 C-13 2 -21 -5 -31 -11 Z"
                />
              </g>

              <g className="with">
                <path
                  className="st54"
                  style={{
                    stroke: 'rgb(81, 79, 72)',
                    strokeWidth:
                      (tooth12Diagnozis.seal_left &&
                        !tooth12Diagnozis.seal_bottom &&
                        !tooth12Diagnozis.seal_center) ||
                      (!tooth12Diagnozis.seal_left && tooth12Diagnozis.seal_bottom)
                        ? 5
                        : 0,
                  }}
                  d="M-10 11 C-11 13 -13 16 -15 19"
                />
                <path
                  className="st54"
                  style={{
                    stroke: 'rgb(81, 79, 72)',
                    strokeWidth:
                      (tooth12Diagnozis.seal_left && !tooth12Diagnozis.seal_top) ||
                      (!tooth12Diagnozis.seal_left && tooth12Diagnozis.seal_top)
                        ? 5
                        : 0,
                  }}
                  d="M-10 11 C-14 7 -20 1 -26 -4"
                />
                <path
                  className="st54"
                  style={{
                    stroke: 'rgb(81, 79, 72)',
                    strokeWidth:
                      (tooth12Diagnozis.seal_left &&
                        tooth12Diagnozis.seal_top &&
                        !tooth12Diagnozis.seal_bottom) ||
                      (!tooth12Diagnozis.seal_left &&
                        !tooth12Diagnozis.seal_top &&
                        tooth12Diagnozis.seal_bottom) ||
                      (!tooth12Diagnozis.seal_left &&
                        !tooth12Diagnozis.seal_right &&
                        tooth12Diagnozis.seal_top &&
                        !tooth12Diagnozis.seal_bottom)
                        ? 5
                        : 0,
                  }}
                  d="M-10 11 C-4 10 5 10 12 12"
                />
                <path
                  className="st54"
                  style={{
                    stroke: 'rgb(81, 79, 72)',
                    strokeWidth:
                      (tooth12Diagnozis.seal_right && !tooth12Diagnozis.seal_top) ||
                      (!tooth12Diagnozis.seal_right && tooth12Diagnozis.seal_top)
                        ? 5
                        : 0,
                  }}
                  d="M12 12 C11 9 13 2 26 -6"
                />
                <path
                  className="st54"
                  style={{
                    stroke: 'rgb(81, 79, 72)',
                    strokeWidth:
                      (tooth12Diagnozis.seal_right && !tooth12Diagnozis.seal_bottom) ||
                      (!tooth12Diagnozis.seal_right && tooth12Diagnozis.seal_bottom)
                        ? 5
                        : 0,
                  }}
                  d="M12 12 L16 18"
                />
              </g>
            </g>
          )}

          <g className="hEmpty hImplant hRoot">
            <g
              className="vinir"
              style={{
                visibility: tooth12Diagnozis.vinir ? 'inherit' : 'hidden',
                opacity: tooth12Diagnozis.vinir ? 1 : 0,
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
            visibility: tooth12Diagnozis.absent ? 'hidden' : 'inherit',
          }}
        >
          <g className="dentin">
            {!tooth12Diagnozis.implant && !tooth12Diagnozis.apex && !tooth12Diagnozis.shaper && (
              <>
                <path d={COMMON_CROWN_D} fill={CROWN_BASE_FILL} stroke="none" />
              </>
            )}
            {!isImplantLike && !tooth12Diagnozis.abutment && (
              <path
                className={`st10 change-color ${tooth12Diagnozis.change_color ? 'diagnoze' : ''}`}
                d={COMMON_ROOT_D}
                stroke="none"
              />
            )}
          </g>

          <g className="pulp">
            <path
              className={`pulp-channel ${tooth12Diagnozis.channel_class || ''} ${tooth12Diagnozis.pulpit ? 'pulpit' : ''} ${tooth12Diagnozis.periodontit ? 'periodontit' : ''}`}
              d="M4 32 L3 34 L-9 35 L-10 33 C-12 24 -14 14 -14 4 L-6 4 C-3 13 -1 22 4 32 Z"
            />
            <path
              className={`pulp-channel ${tooth12Diagnozis.channel_class || ''} ${tooth12Diagnozis.pulpit ? 'pulpit' : ''} ${tooth12Diagnozis.periodontit ? 'periodontit' : ''}`}
              d="M-6 4 L-14 4 C-14 -24 -17 -52 -20 -80 L-13 -80 C-10 -52 -7 -24 -6 4 Z"
            />
            <path
              className={`pulp-channel ${tooth12Diagnozis.channel_class || ''} ${tooth12Diagnozis.pulpit ? 'pulpit' : ''} ${tooth12Diagnozis.periodontit ? 'periodontit' : ''} top-sealed-part`}
              d="M-13 -80 L-20 -80 C-22 -106 -24 -132 -23 -152 L-19 -152 C-17 -128 -15 -104 -13 -80 Z"
            />
            <PeriodontitStage12 />
          </g>

          <g className="pin" style={{ opacity: tooth12Diagnozis.pin ? 1 : 0 }}>
            <path
              className="st57"
              d="M-21 -148 L-9 72 L13 69 L-1 -148 Z"
              style={{ fill: tooth12Diagnozis.pin ? '#dbd9d3' : 'none' }}
            />
          </g>

          {tooth12Diagnozis.culttab && (
            <g className="stump" style={{ opacity: 1 }}>
              <path className="st16" d="M-21 -148 L-17 -12 L-5 -12 L-17 -148 Z" />
              <path className="st15" d={COMMON_CROWN_D} />
            </g>
          )}

          {tooth12Diagnozis.abutment && (
            <g className="abutment" style={{ opacity: 1 }}>
              <path
                className="st30"
                d="M21 -4 C14 -15 0 -22 -16 -20 C-25 -18 -31 -10 -33 0 L-22 -42 L4 -44 Z"
              />
              <path className="st17" d={COMMON_CROWN_D} />
            </g>
          )}

          {(tooth12Diagnozis.abutment || isImplantLike) && (
            <g className="implant">
              <path
                className="st18"
                d="M11 -36 L-27 -32 C-29 -78 -31 -124 -30 -168 C-24 -174 -15 -175 -7 -169 C2 -125 7 -80 11 -36 Z"
              />
              <line className="st19" x1="12" y1="-52" x2="-31" y2="-42" />
              <line className="st19" x1="10" y1="-75" x2="-33" y2="-65" />
              <line className="st19" x1="7" y1="-98" x2="-36" y2="-88" />
              <line className="st19" x1="5" y1="-121" x2="-38" y2="-111" />
              <line className="st19" x1="3" y1="-144" x2="-40" y2="-134" />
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
                    strokeWidth="0.6"
                    strokeLinecap="round"
                    vectorEffect="non-scaling-stroke"
                  />
                ))}
              </g>
            </g>
          )}

          {!tooth12Diagnozis.culttab && !tooth12Diagnozis.abutment && hasCervicalDiag && (
            <g className="wedge-shaped">
              <path
                className={`st7 ${tooth12Diagnozis?.cervical_caries ? 'cervical-caries' : ''}`}
                d={COMMON_CERVICAL_D}
              />
              <path
                className={`st60 ${tooth12Diagnozis?.wedge_shaped_defect ? 'shaped-defect-stroke' : ''} ${tooth12Diagnozis?.seal_cervical ? 'seal-cervical-stroke' : ''} ${tooth12Diagnozis.seal_cervical_color || ''}`}
                d={COMMON_CERVICAL_D}
              />
            </g>
          )}

          <g
            className="tartar hImplant hEmpty"
            style={{ opacity: tooth12Diagnozis.tartar ? 1 : 0 }}
          >
            <path className="st61 level2" d={COMMON_CERVICAL_D} />
            <path className="st61 level1" d={COMMON_CROWN_D} />
          </g>

          {!tooth12Diagnozis.culttab && !tooth12Diagnozis.abutment && !isImplantLike && (
            <g className="header caries-filling hRoot hImplant hEmpty">
              <g className="caries-filling" onClick={() => setColordedPart(diagnozis, 'left')}>
                <path
                  className="st58"
                  d="M-35 28 C-35 46 -34 62 -28 74 C-22 82 -14 84 -6 85 L-16 32 C-22 28 -29 24 -35 28 Z"
                />
                <path
                  className={`st8 target caries-left ${['caries', 'seal'].includes(diagnozis) ? 'caries-stroke' : ''} ${tooth12Diagnozis.caries_left ? 'caries-fill' : ''} ${tooth12Diagnozis.seal_left ? `seal-fill ${tooth12Diagnozis.seal_left_color || ''}` : ''}`}
                  d="M-35 28 C-35 46 -34 62 -28 74 C-22 82 -14 84 -6 85 L-16 32 C-22 28 -29 24 -35 28 Z"
                  style={{
                    fill: tooth12Diagnozis.caries_left
                      ? '#606c80'
                      : tooth12Diagnozis.seal_left
                        ? tooth12Diagnozis.seal_left_color
                        : 'transparent',
                  }}
                />
              </g>

              <g className="caries-filling" onClick={() => setColordedPart(diagnozis, 'right')}>
                <path className="st58" d="M24 84 L32 76 C35 60 34 40 27 22 L15 32 L24 84 Z" />
                <path
                  className={`st8 target caries-right ${['caries', 'seal'].includes(diagnozis) ? 'caries-stroke' : ''} ${tooth12Diagnozis.caries_right ? 'caries-fill' : ''} ${tooth12Diagnozis.seal_right ? `seal-fill ${tooth12Diagnozis.seal_right_color || ''}` : ''}`}
                  d="M24 84 L32 76 C35 60 34 40 27 22 L15 32 L24 84 Z"
                  style={{
                    fill: tooth12Diagnozis.caries_right
                      ? '#606c80'
                      : tooth12Diagnozis.seal_right
                        ? tooth12Diagnozis.seal_right_color
                        : 'transparent',
                  }}
                />
              </g>

              <g className="caries-filling" onClick={() => setColordedPart(diagnozis, 'top')}>
                <path
                  className="st58"
                  d="M-35 28 C-32 10 -24 -6 -12 -10 C4 -14 18 -8 27 22 L15 32 L24 84 L1 86 L-6 85 L-16 32 Z"
                />
                <path
                  className={`st8 target caries-top ${['caries', 'seal'].includes(diagnozis) ? 'caries-stroke' : ''} ${tooth12Diagnozis.caries_top ? 'caries-fill' : ''} ${tooth12Diagnozis.seal_top ? `seal-fill ${tooth12Diagnozis.seal_top_color || ''}` : ''}`}
                  d="M-35 28 C-32 10 -24 -6 -12 -10 C4 -14 18 -8 27 22 L15 32 L24 84 L1 86 L-6 85 L-16 32 Z"
                  style={{
                    fill: tooth12Diagnozis.caries_top
                      ? '#606c80'
                      : tooth12Diagnozis.seal_top
                        ? tooth12Diagnozis.seal_top_color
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
                      (tooth12Diagnozis.seal_left &&
                        !tooth12Diagnozis.seal_bottom &&
                        !tooth12Diagnozis.seal_center) ||
                      (!tooth12Diagnozis.seal_left && tooth12Diagnozis.seal_bottom)
                        ? 5
                        : 0,
                  }}
                  d="M-10 11 C-11 13 -13 16 -15 19"
                />
                <path
                  className="st54"
                  style={{
                    stroke: 'rgb(81, 79, 72)',
                    strokeWidth:
                      (tooth12Diagnozis.seal_left && !tooth12Diagnozis.seal_top) ||
                      (!tooth12Diagnozis.seal_left && tooth12Diagnozis.seal_top)
                        ? 5
                        : 0,
                  }}
                  d="M-10 11 C-14 7 -20 1 -26 -4"
                />
                <path
                  className="st54"
                  style={{
                    stroke: 'rgb(81, 79, 72)',
                    strokeWidth:
                      (tooth12Diagnozis.seal_left &&
                        tooth12Diagnozis.seal_top &&
                        !tooth12Diagnozis.seal_bottom) ||
                      (!tooth12Diagnozis.seal_left &&
                        !tooth12Diagnozis.seal_top &&
                        tooth12Diagnozis.seal_bottom) ||
                      (!tooth12Diagnozis.seal_left &&
                        !tooth12Diagnozis.seal_right &&
                        tooth12Diagnozis.seal_top &&
                        !tooth12Diagnozis.seal_bottom)
                        ? 5
                        : 0,
                  }}
                  d="M-10 11 C-4 10 5 10 12 12"
                />
                <path
                  className="st54"
                  style={{
                    stroke: 'rgb(81, 79, 72)',
                    strokeWidth:
                      (tooth12Diagnozis.seal_right && !tooth12Diagnozis.seal_top) ||
                      (!tooth12Diagnozis.seal_right && tooth12Diagnozis.seal_top)
                        ? 5
                        : 0,
                  }}
                  d="M12 12 C11 9 13 2 26 -6"
                />
                <path
                  className="st54"
                  style={{
                    stroke: 'rgb(81, 79, 72)',
                    strokeWidth:
                      (tooth12Diagnozis.seal_right && !tooth12Diagnozis.seal_bottom) ||
                      (!tooth12Diagnozis.seal_right && tooth12Diagnozis.seal_bottom)
                        ? 5
                        : 0,
                  }}
                  d="M12 12 L16 18"
                />
              </g>
            </g>
          )}

          <g className="hEmpty hImplant hRoot">
            <g
              className="vinir"
              style={{
                visibility: tooth12Diagnozis.vinir ? 'inherit' : 'hidden',
                opacity: tooth12Diagnozis.vinir ? 1 : 0,
              }}
            >
              <path
                className={`vinir-fill ${tooth12Diagnozis.vinir_color || ''}`}
                d="M-33 14 C-30 -4 -22 -14 -10 -14 C6 -14 19 -6 27 22 L15 32 L-16 32 Z"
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
