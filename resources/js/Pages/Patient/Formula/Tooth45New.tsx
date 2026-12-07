import React, { useState } from 'react';
import { useDispatch, useSelector } from 'react-redux';
import {
  setToothDiagnoze,
  setToothDiagnozeNew,
  setSelectedToothNumber,
  setChangeDia,
} from '../../../Redux/Formula';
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
import PeriodontitStage45 from './periodontit45';
import { excludeToothEffect } from '../../../Constants';

type ToothZone = 'top' | 'right' | 'bottom' | 'left' | 'center';

// ============================================================================
// ПОЗИЦИОНИРОВАНИЕ, РАЗМЕР И СДВИГ (45-й зуб)
// ============================================================================
// const TOOTH_X = 625;
// const LABEL_X = 665;
// const LABEL_Y = 817;
// const TOP_Y = 915;
// const COMMON_Y = 1154;
// const ARC_ANGLE = 7;
//
// const COMMON_SCALE_X = 1.5;
// const COMMON_SCALE_Y = 1.7;
// const COMMON_OFFSET_X = -40;
// const COMMON_OFFSET_Y = 10;
//
// const TOP_SCALE = 1.45;
// const TOP_OFFSET_X = 0;
// const TOP_OFFSET_Y = 10;
const TOOTH_X = 585; // нормальный шаг после 432 (+153)
const LABEL_X = 665;
const LABEL_Y = 817;
const TOP_Y = 912;
const COMMON_Y = 1138;
const ARC_ANGLE = 7;

const COMMON_SCALE_X = 1.48;
const COMMON_SCALE_Y = 1.65;
const COMMON_OFFSET_X = 0; // убираем искусственный сдвиг -40
const COMMON_OFFSET_Y = 10;

const TOP_SCALE = 1.45;
const TOP_OFFSET_X = 28; // плавный переход между 46 (+58) и 44 (+19)
const TOP_OFFSET_Y = 8;

const PREMOLAR_OCCLUSAL_CONTOUR =
  'M 28,24 C 37,15 50,15 58,20 C 63,22 67,21 72,18 C 82,16 93,24 97,35 C 101,46 97,58 93,67 C 91,79 84,90 74,97 C 65,103 55,104 46,99 C 35,95 27,86 23,76 C 19,66 20,54 21,44 C 21,35 23,28 28,24 Z';

const PREMOLAR_OCCLUSAL_INNER =
  'M 34,31 C 42,25 51,26 57,30 C 62,32 66,31 71,29 C 79,28 87,34 89,42 C 92,50 88,59 85,66 C 83,75 77,82 69,87 C 62,92 55,92 49,88 C 41,85 34,78 31,70 C 28,62 29,52 30,44 C 30,38 31,34 34,31 Z';

const PREMOLAR_FISSURES = [
  'M 60,34 C 57,42 60,51 60,59',
  'M 60,59 C 53,65 48,70 45,77',
  'M 60,59 C 67,64 73,69 76,76',
];

const OCCLUSAL_ZONES: { key: ToothZone; d: string; className: string }[] = [
  {
    key: 'top',
    className: 'caries-top',
    d: 'M 35,31 C 46,23 54,24 60,24 C 66,24 74,23 85,31 L 73,43 C 65,40 55,40 47,43 Z',
  },
  {
    key: 'right',
    className: 'caries-right',
    d: 'M 85,31 C 92,40 91,52 89,64 L 74,59 C 76,52 76,47 73,43 Z',
  },
  {
    key: 'bottom',
    className: 'caries-bottom',
    d: 'M 89,64 C 86,77 78,88 66,92 C 62,93 58,93 54,92 L 56,75 C 63,76 69,74 74,59 Z',
  },
  {
    key: 'left',
    className: 'caries-left',
    d: 'M 54,92 C 42,88 34,77 31,64 C 29,52 28,40 35,31 L 47,43 C 44,47 44,52 46,59 L 56,75 Z',
  },
  {
    key: 'center',
    className: 'caries-center',
    d: 'M 47,43 C 55,40 65,40 73,43 C 76,47 76,52 74,59 C 69,74 63,76 56,75 L 46,59 C 44,52 44,47 47,43 Z',
  },
];

const PREMOLAR_CROWN_CONTOUR =
  'M 24,25 C 30,15 42,11 53,17 C 57,20 61,22 65,19 C 73,14 85,15 94,23 C 101,33 102,48 98,63 L 94,80 C 74,89 47,89 27,80 L 22,65 C 18,51 18,35 24,25 Z';

const PREMOLAR_ROOT_CONTOUR =
  'M 27,79 C 28,103 30,130 34,155 C 37,179 43,196 50,203 C 55,208 61,207 66,201 C 74,190 77,174 80,153 C 84,125 88,100 93,79 Z';

const ROOT_PULP_CONTOUR =
  'M 45,52 C 52,47 68,47 75,53 L 71,86 C 68,117 65,151 61,178 C 60,185 57,189 54,188 C 51,187 50,183 50,177 L 49,86 Z';

const PREMOLAR_RIDGE_PATHS = ['M 43,18 C 46,31 48,43 49,57', 'M 70,20 C 68,34 68,46 67,59'];

const PERIO_ZONES: { key: Exclude<ToothZone, 'top'>; d: string; className: string }[] = [
  {
    key: 'left',
    className: 'caries-left',
    d: 'M 23,22 C 17,34 17,52 21,67 L 36,61 C 34,48 34,35 37,25 Z',
  },
  {
    key: 'right',
    className: 'caries-right',
    d: 'M 97,22 C 103,34 103,52 99,67 L 84,61 C 86,48 86,35 83,25 Z',
  },
  {
    key: 'center',
    className: 'caries-center',
    d: 'M 37,25 C 50,20 70,20 83,25 L 84,61 C 68,66 52,66 36,61 Z',
  },
  {
    key: 'bottom',
    className: 'caries-bottom',
    d: 'M 21,67 C 41,78 79,78 99,67 L 94,82 C 74,90 46,90 26,82 Z',
  },
];

export default function Tooth45New() {
  const dispatch = useDispatch<any>();
  const [isHovered, setIsHovered] = useState(false);

  const diagnozis = useSelector(getDiagnosisSelector);
  const subDiagnozis = useSelector(getSubDiagnosisSelector);
  const teethDiagnozis = useSelector(getTeethDiagnozisSelector);
  const tooth45Diagnozis = teethDiagnozis?.tooth45 || {};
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

  const commitTooth45 = (nextTooth45: Record<string, any>) => {
    dispatch(
      setToothDiagnozeNew({
        ...teethDiagnozis,
        tooth45: nextTooth45,
      })
    );
  };

  const setColordedPart = (e: React.MouseEvent, diag: string, toothPart: ToothZone) => {
    e.stopPropagation();
    dispatch(setSelectedToothNumber(45));

    if (diag === 'caries') {
      const cariesKey = `caries_${toothPart}`;
      commitTooth45({
        ...tooth45Diagnozis,
        show: true,
        active: true,
        [cariesKey]: !tooth45Diagnozis[cariesKey],
      });
      return;
    }

    if (diag === 'seal') {
      const activeKey = `seal_${toothPart}`;
      const colorKey = `seal_${toothPart}_color`;
      const palette = [sealColor1, sealColor2, sealColor3].filter(Boolean);
      const currentColor = tooth45Diagnozis[colorKey];
      const nextColor = palette.find((c) => c !== currentColor);

      if (nextColor) {
        commitTooth45({
          ...tooth45Diagnozis,
          show: true,
          active: true,
          [colorKey]: nextColor,
          [activeKey]: true,
        });
      } else {
        commitTooth45({
          ...tooth45Diagnozis,
          show: true,
          active: true,
          [activeKey]: !tooth45Diagnozis[activeKey],
        });
      }
      return;
    }

    if (diag === 'wedge_shaped_defect') {
      const nextColor =
        wsDefectColor && tooth45Diagnozis.wedge_shaped_defect_color !== wsDefectColor
          ? wsDefectColor
          : !tooth45Diagnozis.wedge_shaped_defect_color;

      commitTooth45({
        ...tooth45Diagnozis,
        show: true,
        active: true,
        wedge_shaped_defect_color: nextColor,
      });
    }
  };

  const showHideTopCommonView = (type: 'over' | 'leave') => {
    if (excludeToothEffect.includes(diagnozis)) return;

    const el45 = document.getElementById('TH-45');
    const el85 = document.getElementById('TH-85');
    if (!el45) return;

    if (type === 'over') {
      if (teethType === 'adult' && !tooth45Diagnozis.show) {
        el85?.classList.remove('f-tooth-active');
        el45.classList.add('f-tooth-active');
      }
      if (teethType === 'child' && tooth45Diagnozis.show) {
        el85?.classList.add('f-tooth-active');
        el45.classList.remove('f-tooth-active');
      }
    }

    if (type === 'leave') {
      if (teethType === 'adult' && !tooth45Diagnozis.show) {
        el45.classList.remove('f-tooth-active');
        if (teethDiagnozis?.tooth85?.show) {
          el85?.classList.add('f-tooth-active');
        }
      }
      if (teethType === 'child' && tooth45Diagnozis.show) {
        el85?.classList.remove('f-tooth-active');
        el45.classList.add('f-tooth-active');
      }
    }
  };

  const handleToothClick = () => {
    const nextTeeth = {
      ...teethDiagnozis,
      tooth45: { ...tooth45Diagnozis },
      ...(teethDiagnozis?.tooth85 ? { tooth85: { ...teethDiagnozis.tooth85 } } : {}),
    };

    if (excludeToothEffect.indexOf(diagnozis) < 0) {
      nextTeeth.tooth45.show = !nextTeeth.tooth45.show;
      if (nextTeeth.tooth85) {
        nextTeeth.tooth85.show = false;
      }
    }

    dispatch(setSelectedToothNumber(45));
    dispatch(setChangeDia(Math.random()));

    if (diagnozis) {
      const tDiaData = setupDiagnoze(
        45,
        diagnozis,
        subDiagnozis,
        nextTeeth,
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

    dispatch(setToothDiagnoze(nextTeeth));
  };

  const handleHover = (hover: boolean) => {
    if (
      !excludeToothEffect.includes(diagnozis) &&
      teethType === 'adult' &&
      !tooth45Diagnozis.show
    ) {
      setIsHovered(hover);
    }
  };

  const isAbsent = Boolean(tooth45Diagnozis.absent);
  const isImplant = Boolean(tooth45Diagnozis.implant);
  const isShaper = Boolean(tooth45Diagnozis.shaper);
  const isAbutment = Boolean(tooth45Diagnozis.abutment);
  const isStump = Boolean(tooth45Diagnozis.culttab);
  const hasCrown = Boolean(
    tooth45Diagnozis.temporary_crown ||
    tooth45Diagnozis.ceramic_crown ||
    tooth45Diagnozis.mceramic_crown ||
    tooth45Diagnozis.metalic_crown ||
    tooth45Diagnozis.zirconia_crown
  );
  const activeCrownColor =
    tooth45Diagnozis.ceramic_crown_color ||
    tooth45Diagnozis.mceramic_crown_color ||
    tooth45Diagnozis.metalic_crown_color ||
    tooth45Diagnozis.zirconia_crown_color ||
    '';

  const isActive = ((tooth45Diagnozis.show || allTeeth) && !isAbsent) || isHovered;

  const getZoneClassName = (zone: ToothZone, baseClass: string) => {
    const hasCaries = Boolean(tooth45Diagnozis[`caries_${zone}`]);
    const hasSeal = Boolean(tooth45Diagnozis[`seal_${zone}`]);
    const sealColor = tooth45Diagnozis[`seal_${zone}_color`] || '';
    return [
      'caries-shape',
      baseClass,
      ['caries', 'seal'].includes(diagnozis) ? 'caries-stroke' : '',
      hasCaries ? 'caries-fill' : '',
      hasSeal ? `seal-fill ${sealColor}` : '',
    ]
      .filter(Boolean)
      .join(' ');
  };

  const topTransform = `translate(${TOOTH_X + TOP_OFFSET_X}, ${TOP_Y + TOP_OFFSET_Y}) rotate(${ARC_ANGLE} 60 60) translate(60, 60) scale(${TOP_SCALE}) translate(-60, -60)`;
  const commonTransform = `translate(${TOOTH_X + COMMON_OFFSET_X}, ${COMMON_Y + COMMON_OFFSET_Y}) rotate(${ARC_ANGLE} 60 105) translate(60, 105) scale(${COMMON_SCALE_X}, ${COMMON_SCALE_Y}) translate(-60, -105)`;

  return (
    <>
      <g id="45" className={`tooth-number-active ${teethType === 'child' ? 'hide-number' : ''}`}>
        <text
          transform={`matrix(1 0 0 1 ${LABEL_X} ${LABEL_Y})`}
          className={`st3 st4 st5 ${selectedTooth === 45 ? 'num-active' : ''}`}
        >
          45
        </text>
      </g>

      <g
        id="TH-45"
        className={`f-tooth-init ${isActive ? 'f-tooth-active' : ''} ${teethType}`}
        onClick={handleToothClick}
        onMouseEnter={() => handleHover(true)}
        onMouseLeave={() => handleHover(false)}
      >
        <g className={`underlay ${selectedTooth === 45 ? 'selected' : ''}`} pointerEvents="none">
          <defs>
            <mask
              id="underlay-top-mask-45"
              maskUnits="userSpaceOnUse"
              x="-50"
              y="-50"
              width="220"
              height="320"
              style={{ maskType: 'luminance' }}
            >
              <rect x="-50" y="-50" width="220" height="320" fill="white" />
              <path d={PREMOLAR_OCCLUSAL_CONTOUR} style={{ fill: 'black', stroke: 'none' }} />
            </mask>
            <mask
              id="underlay-common-mask-45"
              maskUnits="userSpaceOnUse"
              x="-50"
              y="-50"
              width="220"
              height="320"
              style={{ maskType: 'luminance' }}
            >
              <rect x="-50" y="-50" width="220" height="320" fill="white" />
              <path d={PREMOLAR_CROWN_CONTOUR} style={{ fill: 'black', stroke: 'none' }} />
              <path d={PREMOLAR_ROOT_CONTOUR} style={{ fill: 'black', stroke: 'none' }} />
            </mask>
          </defs>
          <g transform={topTransform} mask="url(#underlay-top-mask-45)">
            <path d={PREMOLAR_OCCLUSAL_CONTOUR} />
          </g>
          <g transform={commonTransform} mask="url(#underlay-common-mask-45)">
            <path d={PREMOLAR_CROWN_CONTOUR} />
            <path d={PREMOLAR_ROOT_CONTOUR} />
          </g>
        </g>

        <g
          className="top-view"
          transform={topTransform}
          style={{ visibility: isAbsent ? 'hidden' : 'inherit' }}
          onMouseOver={() => showHideTopCommonView('over')}
          onMouseLeave={() => showHideTopCommonView('leave')}
        >
          {!isImplant && !isShaper && !isStump && (
            <>
              <path
                className={`stroke-t-color ${tooth45Diagnozis.change_color ? 'diagnoze-opacity' : ''}`}
                d={PREMOLAR_OCCLUSAL_CONTOUR}
                fill="#ffffff"
                stroke="#c3cad5"
                strokeWidth="1.4"
              />
              <path
                d={PREMOLAR_OCCLUSAL_INNER}
                fill="#fffbeb"
                stroke="#e5e7eb"
                strokeWidth="0.8"
                className={tooth45Diagnozis.change_color ? 'change-color-dia' : ''}
              />
            </>
          )}

          {tooth45Diagnozis.apex && (
            <circle cx="60" cy="60" r="10" fill="#e80808" fillOpacity="0.85" />
          )}

          {(isImplant || isShaper) && (
            <g className={isImplant ? 'implant' : 'shaper'}>
              <circle cx="60" cy="60" r="24" fill="#e5e7eb" stroke="#6b7280" strokeWidth="1.4" />
              <circle cx="60" cy="60" r="12" fill="#d1d5db" stroke="#4b5563" strokeWidth="1.2" />
              <circle cx="60" cy="60" r="5" fill="#4b5563" />
            </g>
          )}

          {isAbutment && (
            <g className="abutment">
              <circle cx="60" cy="60" r="26" fill="#e5e7eb" stroke="#6b7280" strokeWidth="1.3" />
              <circle cx="60" cy="60" r="11" fill="#6b7280" />
            </g>
          )}

          {tooth45Diagnozis.pin && (
            <g className="pin">
              <circle cx="60" cy="60" r="10" fill="#111827" />
            </g>
          )}

          {isStump && (
            <g className="stump">
              <circle cx="60" cy="60" r="24" fill="#e2e8f0" stroke="#64748b" strokeWidth="1.3" />
            </g>
          )}

          {tooth45Diagnozis.tartar && (
            <path
              d={PREMOLAR_OCCLUSAL_CONTOUR}
              fill="none"
              stroke="#eab308"
              strokeWidth="4"
              strokeOpacity="0.6"
            />
          )}

          {!isImplant && !isShaper && !isStump && !isAbutment && (
            <g className="header caries-filling">
              {OCCLUSAL_ZONES.map(({ key, d, className }) => (
                <path
                  key={key}
                  className={getZoneClassName(key, className)}
                  d={d}
                  onClick={(e) => setColordedPart(e, diagnozis, key)}
                />
              ))}
            </g>
          )}

          {tooth45Diagnozis.vinir && (
            <g className="vinir">
              <path
                className={`vinir-fill ${vinirColor || ''}`}
                d={PREMOLAR_OCCLUSAL_CONTOUR}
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
                d={PREMOLAR_OCCLUSAL_CONTOUR}
                fillOpacity="0.45"
                stroke="#2563eb"
                strokeWidth="1.5"
              />
            </g>
          )}

          {!isImplant && !isShaper && !isStump && !isAbutment && (
            <g className="fissures" style={{ pointerEvents: 'none' }}>
              {PREMOLAR_FISSURES.map((d, idx) => (
                <path
                  key={idx}
                  className={`fissure1 ${tooth45Diagnozis.fissure ? 'diagnoze' : ''}`}
                  d={d}
                  fill="none"
                  stroke={tooth45Diagnozis.fissure ? '#475569' : '#cbd5e1'}
                  strokeWidth={tooth45Diagnozis.fissure ? '2.2' : '0.85'}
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
          style={{ visibility: isAbsent ? 'hidden' : 'inherit' }}
          onMouseOver={() => showHideTopCommonView('over')}
          onMouseLeave={() => showHideTopCommonView('leave')}
        >
          <g className="dentin">
            {!isImplant && !isShaper && (
              <path
                className={`stroke-t-color ${tooth45Diagnozis.change_color ? 'diagnoze' : ''}`}
                d={PREMOLAR_CROWN_CONTOUR}
                fill="#ffffff"
                fillOpacity={tooth45Diagnozis.change_color ? 0.5 : 1}
                stroke="#c3cad5"
              />
            )}
            {!isImplant && !isAbutment && !isShaper && (
              <path
                className={`change-color ${tooth45Diagnozis.change_color ? 'change-color-dia' : ''}`}
                d={PREMOLAR_ROOT_CONTOUR}
                fill="#fde68a"
              />
            )}
          </g>

          <g className="pulp">
            {!isImplant && !isShaper && (
              <path
                className={`target top ${tooth45Diagnozis.channel_class || ''} ${
                  tooth45Diagnozis.pulpit ? 'pulpit' : ''
                } ${tooth45Diagnozis.periodontit ? 'periodontit' : ''}`}
                d={ROOT_PULP_CONTOUR}
                fill="white"
              />
            )}
            <PeriodontitStage45 />
          </g>

          <g
            className="pin"
            style={{
              visibility: tooth45Diagnozis.pin ? 'inherit' : 'hidden',
              opacity: tooth45Diagnozis.pin ? 1 : 0,
            }}
          >
            <path
              d="M 56,60 L 64,60 L 61,158 L 58,158 Z"
              fill={tooth45Diagnozis.pin ? '#dbd9d3' : 'none'}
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
            <path d="M 55,74 L 65,74 L 61,158 L 58,158 Z" fill="#94a3b8" />
            <path d={PREMOLAR_CROWN_CONTOUR} fill="#e2e8f0" stroke="#64748b" strokeWidth="1.2" />
          </g>

          <g
            className="abutment hEmpty hIntact hRoot"
            style={{
              visibility: isAbutment ? 'inherit' : 'hidden',
              opacity: isAbutment ? 1 : 0,
            }}
          >
            <path d={PREMOLAR_CROWN_CONTOUR} fill="#e5e7eb" stroke="#6b7280" strokeWidth="1.2" />
            <path
              d="M 27,78 L 93,78 L 78,96 L 42,96 Z"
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
            <path d="M 45,54 C 53,48 67,48 75,54 L 72,84 L 48,84 Z" fill="#cbd5e1" />
          </g>

          <g
            className="implant"
            style={{
              visibility: isAbutment || isImplant || isShaper ? 'inherit' : 'hidden',
            }}
          >
            <path
              d="M 44,92 L 76,92 L 71,182 C 69,192 51,192 49,182 Z"
              fill="#d1d5db"
              stroke="#4b5563"
              strokeWidth="1.4"
            />
            {[108, 126, 144, 162].map((y, idx) => (
              <line
                key={idx}
                x1="43"
                y1={y}
                x2="77"
                y2={y + 6}
                stroke="#4b5563"
                strokeWidth="1.5"
              />
            ))}
          </g>

          {!isStump && !isAbutment && !isImplant && !isShaper && (
            <g className="toutline">
              <path d={PREMOLAR_CROWN_CONTOUR} fill="none" stroke="#c3cad5" strokeWidth="1.4" />
              <g className="cusp-ridges" pointerEvents="none">
                {PREMOLAR_RIDGE_PATHS.map((d) => (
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

          {!isStump && !isAbutment && (
            <g className="wedge-shaped">
              <path
                d="M 24,72 C 46,84 74,84 96,72 L 92,86 C 72,94 48,94 28,86 Z"
                fill="transparent"
              />
              <path
                className={tooth45Diagnozis.cervical_caries ? 'cervical-caries' : ''}
                d="M 32,77 C 48,85 72,85 88,77 L 86,84 C 71,90 49,90 34,84 Z"
                fill="transparent"
              />
              <path
                className={[
                  tooth45Diagnozis.wedge_shaped_defect ? 'shaped-defect-stroke' : '',
                  tooth45Diagnozis.seal_cervical ? 'seal-cervical-stroke' : '',
                  tooth45Diagnozis.seal_cervical_color || '',
                ]
                  .filter(Boolean)
                  .join(' ')}
                d="M 32,77 C 48,85 72,85 88,77 L 86,84 C 71,90 49,90 34,84 Z"
                fill="none"
              />
            </g>
          )}

          <g
            className="tartar"
            style={{
              visibility: tooth45Diagnozis.tartar ? 'inherit' : 'hidden',
              opacity: tooth45Diagnozis.tartar ? 1 : 0,
            }}
          >
            <path
              d="M 22,70 C 46,82 74,82 98,70 L 95,90 C 74,99 46,99 25,90 Z"
              fill="#eab308"
              fillOpacity="0.65"
            />
          </g>

          {!isStump && !isAbutment && !isImplant && !isShaper && (
            <g className="header caries-filling">
              {PERIO_ZONES.map(({ key, d, className }) => (
                <path
                  key={key}
                  className={getZoneClassName(key, className)}
                  d={d}
                  onClick={(e) => setColordedPart(e, diagnozis, key)}
                />
              ))}
            </g>
          )}

          <g
            className="vinir"
            style={{
              visibility: tooth45Diagnozis.vinir ? 'inherit' : 'hidden',
              opacity: tooth45Diagnozis.vinir ? 1 : 0,
            }}
          >
            <path
              className={`vinir-fill ${vinirColor || ''}`}
              d={PREMOLAR_CROWN_CONTOUR}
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
              d={PREMOLAR_CROWN_CONTOUR}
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
