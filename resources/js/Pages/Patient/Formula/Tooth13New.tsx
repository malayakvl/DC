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
import PeriodontitStage13 from './periodontit13';
import { excludeToothEffect } from '../../../Constants';

// ============================================================================
// ПЕРЕМЕННЫЕ ПОЗИЦИОНИРОВАНИЯ И МАСШТАБА (ЗУБ 13)
// ============================================================================
const TOOTH_X = 828.5;
const LABEL_X = 806.7852;
const LABEL_Y = 716.1968;
const TOP_Y = 596.5;
const COMMON_Y = 425;
const UNDERLAY_Y = 430;

const TOOTH_TILT_DEG = 0;

const COMMON_SCALE_X = 1;
const COMMON_SCALE_Y = 1;
const COMMON_OFFSET_X = 0;
const COMMON_OFFSET_Y = 0;

const TOP_SCALE = 1;
const TOP_OFFSET_X = 0;
const TOP_OFFSET_Y = 0;

// Цвета заливки и контуров в стиле нижнего референса
const CROWN_BASE_FILL = '#ffffff';
const TOP_INNER_FILL = '#fdf6e2';
const TOP_OUTER_STROKE = '#8f8f8f';
const CROWN_OUTLINE_STROKE = '#8f8f8f';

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

// Верхний вид клыка: слегка ромбовидный профиль с более выраженной средней
// лабиальной долей, а не симметричный овал резца.
const TOP_OUTLINE_POINTS: Pt[] = [
  [0, -37],
  [24, -31],
  [40, -11],
  [38, 14],
  [21, 33],
  [0, 40],
  [-22, 32],
  [-40, 12],
  [-39, -14],
  [-23, -32],
];

const TOP_DENTIN_POINTS: Pt[] = [
  [0, -29],
  [18, -24],
  [31, -9],
  [30, 10],
  [16, 25],
  [0, 31],
  [-17, 25],
  [-30, 9],
  [-30, -11],
  [-18, -24],
];

const TOP_VINIR_POINTS: Pt[] = [
  [0, -45],
  [28, -39],
  [46, -18],
  [44, 4],
  [25, -9],
  [0, -14],
  [-25, -9],
  [-44, 4],
  [-46, -18],
  [-28, -39],
];

// Боковой вид: массивная, выпуклая коронка и самая длинная одиночная корневая
// часть во фронтальной группе. Вершина смещена, чтобы скаты бугорка не были
// одинаковыми по длине.
const COMMON_FULL_POINTS: Pt[] = [
  [-37, -218],
  [-17, -216],
  [3, -160],
  [16, -92],
  [31, -24],
  [44, 22],
  [43, 56],
  [26, 76],
  [5, 96],
  [-19, 82],
  [-37, 58],
  [-44, 24],
  [-46, -40],
  [-44, -128],
];

const COMMON_CROWN_POINTS: Pt[] = [
  [-34, -25],
  [-8, -34],
  [17, -28],
  [34, -13],
  [42, 18],
  [41, 53],
  [24, 75],
  [5, 92],
  [-18, 79],
  [-35, 55],
  [-41, 21],
];

const COMMON_ROOT_POINTS: Pt[] = [
  [-37, -218],
  [-17, -216],
  [3, -160],
  [16, -92],
  [31, -24],
  [16, -29],
  [-8, -34],
  [-34, -25],
  [-43, -40],
  [-44, -128],
];

const COMMON_CERVICAL_POINTS: Pt[] = [
  [-34, -22],
  [-9, -31],
  [15, -26],
  [30, -12],
  [34, 4],
  [-35, 2],
];

const TOP_OUTLINE_D = buildSmoothClosedPath(TOP_OUTLINE_POINTS, 0.23);
const TOP_DENTIN_D = buildSmoothClosedPath(TOP_DENTIN_POINTS, 0.22);
const TOP_VINIR_D = buildSmoothClosedPath(TOP_VINIR_POINTS, 0.22);

const COMMON_FULL_D = buildSmoothClosedPath(COMMON_FULL_POINTS, 0.21);
const COMMON_CROWN_D = buildSmoothClosedPath(COMMON_CROWN_POINTS, 0.22);
const COMMON_ROOT_D = buildSmoothClosedPath(COMMON_ROOT_POINTS, 0.21);
const COMMON_CERVICAL_D = buildSmoothClosedPath(COMMON_CERVICAL_POINTS, 0.2);

const LABIAL_RIDGE_PATH = 'M1 -26C5 5 6 42 5 75';

type ToothZone = 'center' | 'top' | 'bottom' | 'left' | 'right';

export default function Tooth13() {
  const dispatch = useDispatch<any>();
  const [isHovered, setIsHovered] = useState(false);

  const diagnozis = useSelector(getDiagnosisSelector);
  const subDiagnozis = useSelector(getSubDiagnosisSelector);
  const teethDiagnozis = useSelector(getTeethDiagnozisSelector);
  const tooth13Diagnozis = teethDiagnozis.tooth13;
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

  const updateTooth13 = (patch: Record<string, any>) => {
    dispatch(
      setToothDiagnoze({
        ...teethDiagnozis,
        tooth13: {
          ...tooth13Diagnozis,
          ...patch,
        },
      })
    );
  };

  const setColordedPart = (currentDiagnozis: any, toothPart: ToothZone) => {
    if (currentDiagnozis === 'caries') {
      const key = `caries_${toothPart}`;
      updateTooth13({ [key]: !tooth13Diagnozis[key] });
      return;
    }

    if (currentDiagnozis === 'seal') {
      const activeKey = `seal_${toothPart}`;
      const colorKey = `seal_${toothPart}_color`;
      const currentColor = tooth13Diagnozis[colorKey];
      const palette = [sealColor1, sealColor2, sealColor3].filter(Boolean);
      const nextColor = palette.find((c) => c !== currentColor);

      if (nextColor) {
        updateTooth13({ [colorKey]: nextColor, [activeKey]: true });
      } else {
        updateTooth13({ [activeKey]: !tooth13Diagnozis[activeKey] });
      }
      return;
    }

    if (currentDiagnozis === 'wedge_shaped_defect') {
      if (tooth13Diagnozis.wedge_shaped_defect_color !== wsDefectColor && wsDefectColor !== '') {
        updateTooth13({ wedge_shaped_defect_color: wsDefectColor });
      } else {
        updateTooth13({
          wedge_shaped_defect_color: !tooth13Diagnozis.wedge_shaped_defect_color,
        });
      }
    }
  };

  const handleHover = (hover: boolean) => {
    if (
      !excludeToothEffect.includes(diagnozis) &&
      teethType === 'adult' &&
      !tooth13Diagnozis.show
    ) {
      setIsHovered(hover);
    }
  };

  const isActive = ((tooth13Diagnozis.show || allTeeth) && !tooth13Diagnozis.absent) || isHovered;

  const hasCrown =
    tooth13Diagnozis.temporary_crown ||
    tooth13Diagnozis.ceramic_crown ||
    tooth13Diagnozis.mceramic_crown ||
    tooth13Diagnozis.metalic_crown ||
    tooth13Diagnozis.zirconia_crown;

  const isImplantLike = tooth13Diagnozis.implant || tooth13Diagnozis.shaper;
  const isProstheticOrApex =
    tooth13Diagnozis.culttab ||
    tooth13Diagnozis.abutment ||
    tooth13Diagnozis.implant ||
    tooth13Diagnozis.shaper ||
    tooth13Diagnozis.apex;

  const crownClasses = [
    'st46',
    'target',
    'temporary-crown',
    'crown-fill',
    diagnozis,
    tooth13Diagnozis.ceramic_crown_color,
    tooth13Diagnozis.mceramic_crown_color,
    tooth13Diagnozis.metalic_crown_color,
    tooth13Diagnozis.zirconia_crown_color,
  ]
    .filter(Boolean)
    .join(' ');

  const topTransform = `translate(${TOOTH_X + TOP_OFFSET_X}, ${TOP_Y + TOP_OFFSET_Y}) scale(${TOP_SCALE}) rotate(${TOOTH_TILT_DEG})`;
  const commonTransform = `translate(${TOOTH_X + COMMON_OFFSET_X}, ${COMMON_Y + COMMON_OFFSET_Y}) scale(${COMMON_SCALE_X}, ${COMMON_SCALE_Y}) rotate(${TOOTH_TILT_DEG})`;
  const underlayTransform = `translate(${TOOTH_X}, ${UNDERLAY_Y}) rotate(${TOOTH_TILT_DEG})`;

  return (
    <>
      <g id="13" className={`tooth-number-active ${teethType === 'child' ? 'hide-number' : ''}`}>
        <text
          transform={`matrix(1 0 0 1 ${LABEL_X} ${LABEL_Y})`}
          className={`st3 st4 st5 ${selectedTooth === 13 ? 'num-active' : ''}`}
        >
          13
        </text>
      </g>

      <g
        id="TH-13"
        className={`f-tooth-init ${isActive ? 'f-tooth-active' : ''} ${teethType}`}
        onClick={() => {
          const nextShow = !excludeToothEffect.includes(diagnozis)
            ? !tooth13Diagnozis.show
            : tooth13Diagnozis.show;
          const nextState = {
            ...teethDiagnozis,
            tooth13: { ...tooth13Diagnozis, show: nextShow },
            ...(teethDiagnozis.tooth53
              ? { tooth53: { ...teethDiagnozis.tooth53, show: false } }
              : {}),
          };

          dispatch(setSelectedToothNumber(13));
          dispatch(setChangeDia(Math.random()));

          if (diagnozis) {
            const tDiaData = setupDiagnoze(
              13,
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
          className={`underlay ${selectedTooth === 13 ? 'selected' : ''}`}
          transform={underlayTransform}
          style={{ visibility: 'inherit' }}
        >
          <path className="st40" d={COMMON_FULL_D} />
        </g>

        {/* ВЕРХНИЙ ВИД */}
        <g
          className="top-view"
          transform={topTransform}
          style={{
            visibility: tooth13Diagnozis.absent ? 'hidden' : 'inherit',
          }}
        >
          <g className="dentin">
            {!tooth13Diagnozis.culttab && !isImplantLike && (
              <path
                className={`st24 ${tooth13Diagnozis.apex ? 'apex' : ''}`}
                d={TOP_DENTIN_D}
                fill={TOP_INNER_FILL}
              />
            )}
            {(tooth13Diagnozis.apex || tooth13Diagnozis.change_color) && (
              <path
                className={`st24 change-color ${tooth13Diagnozis.change_color ? 'diagnoze-opacity' : ''} ${tooth13Diagnozis.apex ? 'apex' : ''}`}
                d={TOP_DENTIN_D}
                fill={TOP_INNER_FILL}
              />
            )}
          </g>

          {tooth13Diagnozis.apex && (
            <g className="pulp">
              <g className="pulpitis-pfilling">
                <ellipse
                  className="st22 target"
                  cx="0"
                  cy="1"
                  rx="7.5"
                  ry="10.5"
                  style={{ fill: '#e80808' }}
                />
              </g>
            </g>
          )}

          {isImplantLike && (
            <g className="implant">
              <circle className="st48" cx="0" cy="0" r="26.5" />
              <circle className="st47" cx="0" cy="0" r="18" />
              <circle className="st45" cx="0" cy="0" r="8.5" />
            </g>
          )}

          {tooth13Diagnozis.abutment && (
            <g className="abutment" style={{ opacity: 1 }}>
              <path className="st47" d={TOP_DENTIN_D} />
              <ellipse className="st47" cx="0" cy="0" rx="21" ry="17" />
              <circle className="st45" cx="0" cy="0" r="11.5" />
            </g>
          )}

          <g className="pin" style={{ opacity: tooth13Diagnozis.pin ? 1 : 0 }}>
            <circle
              className="st57"
              cx="0"
              cy="0"
              r="11.5"
              style={{ fill: 'black', opacity: tooth13Diagnozis.pin ? 1 : 0 }}
            />
          </g>

          {tooth13Diagnozis.culttab && (
            <g className="stump" style={{ opacity: 1 }}>
              <path className="st47" d={TOP_DENTIN_D} />
              <ellipse className="st47" cx="0" cy="0" rx="20" ry="16" />
            </g>
          )}

          {!isProstheticOrApex && (
            <g className="hRoot hImplant hEmpty">
              <path className="st46" d={TOP_OUTLINE_D} stroke={TOP_OUTER_STROKE} />
            </g>
          )}

          <g
            className="tartar hImplant hEmpty"
            style={{ opacity: tooth13Diagnozis.tartar ? 1 : 0 }}
          >
            <path className="st61 level2" d={TOP_OUTLINE_D} />
            <path className="st61 level1" d={TOP_DENTIN_D} />
          </g>

          {!isProstheticOrApex && (
            <g className="header caries-filling hRoot hImplant hEmpty">
              <g onClick={() => setColordedPart(diagnozis, 'left')} className="caries-filling">
                <path
                  className="st7"
                  d="M-37 -12 C-24 -8 -14 0 -13 11 L-34 22 C-39 12 -40 0 -37 -12 Z"
                />
                <path
                  className={`st8 caries-left ${['caries', 'seal'].includes(diagnozis) ? 'caries-stroke' : ''} ${tooth13Diagnozis.caries_left ? 'caries-fill' : ''} ${tooth13Diagnozis.seal_left ? `seal-fill ${tooth13Diagnozis.seal_left_color || ''}` : ''}`}
                  d="M-37 -12 C-24 -8 -14 0 -13 11 L-34 22 C-39 12 -40 0 -37 -12 Z"
                />
              </g>

              <g onClick={() => setColordedPart(diagnozis, 'bottom')} className="caries-filling">
                <path
                  className="st7"
                  d="M-34 22 L-13 11 C-4 10 5 10 14 12 L24 31 C10 38 -14 38 -34 22 Z"
                />
                <path
                  className={`st8 caries-bottom ${['caries', 'seal'].includes(diagnozis) ? 'caries-stroke' : ''} ${tooth13Diagnozis.caries_bottom ? 'caries-fill' : ''} ${tooth13Diagnozis.seal_bottom ? `seal-fill ${tooth13Diagnozis.seal_bottom_color || ''}` : ''}`}
                  d="M-34 22 L-13 11 C-4 10 5 10 14 12 L24 31 C10 38 -14 38 -34 22 Z"
                />
              </g>

              <g onClick={() => setColordedPart(diagnozis, 'right')} className="caries-filling">
                <path className="st7" d="M14 12 C16 1 25 -8 37 -12 C40 0 39 13 34 23 L24 31 Z" />
                <path
                  className={`st8 caries-right ${['caries', 'seal'].includes(diagnozis) ? 'caries-stroke' : ''} ${tooth13Diagnozis.caries_right ? 'caries-fill' : ''} ${tooth13Diagnozis.seal_right ? `seal-fill ${tooth13Diagnozis.seal_right_color || ''}` : ''}`}
                  d="M14 12 C16 1 25 -8 37 -12 C40 0 39 13 34 23 L24 31 Z"
                />
              </g>

              <g onClick={() => setColordedPart(diagnozis, 'top')} className="caries-filling">
                <path
                  className="st7"
                  d="M-37 -12 C-33 -26 -18 -35 0 -35 C18 -35 33 -26 37 -12 C25 -8 16 1 14 12 C5 10 -4 10 -13 11 C-14 0 -24 -8 -37 -12 Z"
                />
                <path
                  className={`st8 caries-top ${['caries', 'seal'].includes(diagnozis) ? 'caries-stroke' : ''} ${tooth13Diagnozis.caries_top ? 'caries-fill' : ''} ${tooth13Diagnozis.seal_top ? `seal-fill ${tooth13Diagnozis.seal_top_color || ''}` : ''}`}
                  d="M-37 -12 C-33 -26 -18 -35 0 -35 C18 -35 33 -26 37 -12 C25 -8 16 1 14 12 C5 10 -4 10 -13 11 C-14 0 -24 -8 -37 -12 Z"
                />
              </g>
            </g>
          )}

          <g className="hEmpty hImplant hRoot">
            <g
              className="vinir"
              style={{
                visibility: tooth13Diagnozis.vinir ? 'inherit' : 'hidden',
                opacity: tooth13Diagnozis.vinir ? 1 : 0,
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

          {!isProstheticOrApex && (
            <g className={`fissure ${tooth13Diagnozis.fissure ? 'diagnoze' : ''}`}>
              <path className="st3 fissure" d="M-15 6 Q0 2 15 6" fill="none" />
            </g>
          )}
        </g>

        {/* БОКОВОЙ ВИД */}
        <g
          className="common-view"
          transform={commonTransform}
          style={{
            visibility: tooth13Diagnozis.absent ? 'hidden' : 'inherit',
          }}
        >
          <g className="dentin">
            {!tooth13Diagnozis.implant && !tooth13Diagnozis.apex && !tooth13Diagnozis.shaper && (
              <>
                <path d={COMMON_CROWN_D} fill={CROWN_BASE_FILL} stroke="none" />
              </>
            )}
            {!isImplantLike && !tooth13Diagnozis.abutment && (
              <path
                className={`st10 change-color ${tooth13Diagnozis.change_color ? 'diagnoze' : ''}`}
                d={COMMON_ROOT_D}
                stroke="none"
              />
            )}
          </g>

          <g className="pulp">
            <path
              className={`st22 target top ${tooth13Diagnozis.channel_class || ''} ${tooth13Diagnozis.pulpit ? 'pulpit' : ''} ${tooth13Diagnozis.periodontit ? 'periodontit' : ''}`}
              d="M-18 -24 C-14 -10 -12 8 -6 22 L0 22 C3 8 2 -10 -4 -24 Z"
            />
            <path
              className={`st22 target top ${tooth13Diagnozis.channel_class || ''} ${tooth13Diagnozis.pulpit ? 'pulpit' : ''} ${tooth13Diagnozis.periodontit ? 'periodontit' : ''}`}
              d="M-24 -122 L-18 -24 L-4 -24 L-16 -122 Z"
            />
            <path
              className={`st22 target part ${tooth13Diagnozis.channel_class || ''} ${tooth13Diagnozis.pulpit ? 'pulpit' : ''} ${tooth13Diagnozis.periodontit ? 'periodontit' : ''} top-sealed-part`}
              d="M-36 -212 L-24 -122 L-16 -122 L-30 -212 Z"
            />
            <PeriodontitStage13 />
          </g>

          <g className="pin" style={{ opacity: tooth13Diagnozis.pin ? 1 : 0 }}>
            <path
              className="st57"
              d="M-25 -134 L-19 -134 L-14 58 L-22 58 Z"
              style={{ fill: tooth13Diagnozis.pin ? '#dbd9d3' : 'none' }}
            />
          </g>

          {tooth13Diagnozis.culttab && (
            <g className="stump" style={{ opacity: 1 }}>
              <path className="st16" d="M-24 -134 L-18 -134 L-16 -24 L-26 -24 Z" />
              <path className="st15" d={COMMON_CROWN_D} />
            </g>
          )}

          {tooth13Diagnozis.abutment && (
            <g className="abutment" style={{ opacity: 1 }}>
              <path className="st30" d="M-36 -22 L-16 -46 L14 -44 L31 -12 L8 -28 L-18 -30 Z" />
              <path className="st17" d={COMMON_CROWN_D} />
            </g>
          )}

          {(tooth13Diagnozis.abutment || isImplantLike) && (
            <g className="implant">
              <path className="st18" d="M-44 -198 L-14 -202 L14 -44 L-34 -38 Z" />
              <line className="st19" x1="-42" y1="-172" x2="-10" y2="-176" />
              <line className="st19" x1="-40" y1="-142" x2="-5" y2="-146" />
              <line className="st19" x1="-38" y1="-112" x2="0" y2="-116" />
              <line className="st19" x1="-36" y1="-82" x2="6" y2="-86" />
              <line className="st19" x1="-35" y1="-54" x2="11" y2="-58" />
            </g>
          )}

          {!isProstheticOrApex && (
            <g className="toutline">
              <path className="st46" d={COMMON_CROWN_D} fill="none" stroke={CROWN_OUTLINE_STROKE} />
              <path
                className="labial-ridge"
                d={LABIAL_RIDGE_PATH}
                fill="none"
                stroke="#cbd5e1"
                strokeWidth="0.85"
                strokeLinecap="round"
                pointerEvents="none"
                vectorEffect="non-scaling-stroke"
              />
            </g>
          )}

          {!tooth13Diagnozis.culttab && !tooth13Diagnozis.abutment && (
            <g className="wedge-shaped">
              <path
                className={`st7 ${tooth13Diagnozis?.cervical_caries ? 'cervical-caries' : ''}`}
                d={COMMON_CERVICAL_D}
              />
              <path
                className={`st60 ${tooth13Diagnozis?.wedge_shaped_defect ? 'shaped-defect-stroke' : ''} ${tooth13Diagnozis?.seal_cervical ? 'seal-cervical-stroke' : ''} ${tooth13Diagnozis.seal_cervical_color || ''}`}
                d={COMMON_CERVICAL_D}
              />
            </g>
          )}

          <g
            className="tartar hImplant hEmpty"
            style={{ opacity: tooth13Diagnozis.tartar ? 1 : 0 }}
          >
            <path className="st61 level2" d={COMMON_CERVICAL_D} />
            <path className="st61 level1" d={COMMON_CROWN_D} />
          </g>

          {!tooth13Diagnozis.culttab && !tooth13Diagnozis.abutment && !isImplantLike && (
            <g className="header caries-filling hRoot hImplant hEmpty">
              <g className="caries-filling" onClick={() => setColordedPart(diagnozis, 'left')}>
                <path className="st58" d="M-41 18 L-23 26 L-19 82 C-31 72 -40 48 -41 18 Z" />
                <path
                  className={`st8 target caries-left ${['caries', 'seal'].includes(diagnozis) ? 'caries-stroke' : ''} ${tooth13Diagnozis.caries_left ? 'caries-fill' : ''} ${tooth13Diagnozis.seal_left ? `seal-fill ${tooth13Diagnozis.seal_left_color || ''}` : ''}`}
                  d="M-41 18 L-23 26 L-19 82 C-31 72 -40 48 -41 18 Z"
                  style={{
                    fill: tooth13Diagnozis.caries_left
                      ? '#606c80'
                      : tooth13Diagnozis.seal_left
                        ? tooth13Diagnozis.seal_left_color
                        : 'transparent',
                  }}
                />
              </g>

              <g
                className="caries-filling hoho"
                onClick={() => setColordedPart(diagnozis, 'right')}
              >
                <path className="st58" d="M24 26 L41 18 C42 46 35 68 23 78 L19 72 Z" />
                <path
                  className={`st8 target caries-right ${['caries', 'seal'].includes(diagnozis) ? 'caries-stroke' : ''} ${tooth13Diagnozis.caries_right ? 'caries-fill' : ''} ${tooth13Diagnozis.seal_right ? `seal-fill ${tooth13Diagnozis.seal_right_color || ''}` : ''}`}
                  d="M24 26 L41 18 C42 46 35 68 23 78 L19 72 Z"
                  style={{
                    fill: tooth13Diagnozis.caries_right
                      ? '#606c80'
                      : tooth13Diagnozis.seal_right
                        ? tooth13Diagnozis.seal_right_color
                        : 'transparent',
                  }}
                />
              </g>

              <g className="caries-filling" onClick={() => setColordedPart(diagnozis, 'top')}>
                <path className="st58" d="M-23 26 L24 26 L23 78 L1 91 L-19 82 Z" />
                <path
                  className={`st8 target caries-top ${['caries', 'seal'].includes(diagnozis) ? 'caries-stroke' : ''} ${tooth13Diagnozis.caries_top ? 'caries-fill' : ''} ${tooth13Diagnozis.seal_top ? `seal-fill ${tooth13Diagnozis.seal_top_color || ''}` : ''}`}
                  d="M-23 26 L24 26 L23 78 L1 91 L-19 82 Z"
                  style={{
                    fill: tooth13Diagnozis.caries_top
                      ? '#606c80'
                      : tooth13Diagnozis.seal_top
                        ? tooth13Diagnozis.seal_top_color
                        : 'transparent',
                  }}
                />
              </g>
            </g>
          )}

          <g className="hEmpty hImplant hRoot">
            <g
              className="vinir"
              style={{
                visibility: tooth13Diagnozis.vinir ? 'inherit' : 'hidden',
                opacity: tooth13Diagnozis.vinir ? 1 : 0,
              }}
            >
              <path
                className={`vinir-fill ${tooth13Diagnozis.vinir_color || ''}`}
                d="M-35 -22 C-12 -32 16 -30 33 -14 L42 18 L24 26 L1 32 L-23 26 L-41 18 Z"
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
