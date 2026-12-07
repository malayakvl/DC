import React, { useState } from 'react';
import { useDispatch, useSelector } from 'react-redux';
import { setSelectedToothNumber, setToothDiagnozeNew } from '../../../Redux/Formula';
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
import { applyToothDiagnoze } from '../../../lib/toothDiagnosisHelper';
import { excludeToothEffect } from '../../../Constants';

type ToothZone = 'center' | 'top' | 'bottom' | 'left' | 'right';

// ============================================================================
// ПОЗИЦИОНИРОВАНИЕ, РАЗМЕР И СДВИГ (46-й зуб)
// ============================================================================
// const TOOTH_X = 403;
// const LABEL_X = 536;
// const LABEL_Y = 817;
// const TOP_Y = 882; // координата Х топ вью
// const COMMON_Y = 1125;
// const ARC_ANGLE = 10;
//
// const COMMON_SCALE_X = 1.6;
// const COMMON_SCALE_Y = 1.8;
// const COMMON_OFFSET_X = 37;
// const COMMON_OFFSET_Y = 25;
//
// const TOP_SCALE = 1.7;
// const TOP_OFFSET_X = 87;
// const TOP_OFFSET_Y = 45;
const TOOTH_X = 432; // плавный шаг после 285 (+147), как у LABEL_X
const LABEL_X = 536; // оставляем на месте (разница стабильно +104, как у 47)
const LABEL_Y = 817;
const TOP_Y = 895;
const COMMON_Y = 1118;
const ARC_ANGLE = 10;

const COMMON_SCALE_X = 1.58;
const COMMON_SCALE_Y = 1.72; // чуть меньше, чтобы корень не проваливался ниже 45
const COMMON_OFFSET_X = 8;
const COMMON_OFFSET_Y = 12;

const TOP_SCALE = 1.65;
const TOP_OFFSET_X = 58; // в едином ряду с 48 (+50) и 47 (+60)
const TOP_OFFSET_Y = 18; // поднимаем окклюзию 46 в одну линию с 47 и 45

const OCCLUSAL_CONTOUR =
  'M 19,26 C 27,17 40,14 51,17 C 58,20 64,19 70,16 C 80,15 90,20 96,29 C 101,37 101,47 98,56 C 102,66 100,78 94,87 C 88,96 80,100 70,101 C 62,104 57,102 52,105 C 43,105 33,101 25,94 C 18,87 19,76 15,66 C 18,55 14,38 19,26 Z';

const OCCLUSAL_INNER_FIELD =
  'M 28,33 C 36,25 45,24 53,27 C 59,30 65,29 71,26 C 79,26 87,30 91,37 C 95,44 94,52 92,59 C 95,67 93,76 87,83 C 81,90 74,93 67,93 C 60,96 56,94 51,97 C 44,96 36,93 30,87 C 25,81 26,72 23,64 C 26,55 24,41 28,33 Z';

const FISSURE_PATHS = [
  'M 26,60 C 34,55 41,61 48,59 C 55,56 60,63 66,59 C 73,55 80,62 88,59',
  'M 48,59 C 45,50 46,41 42,33',
  'M 66,59 C 67,49 66,40 71,31',
  'M 57,60 C 57,69 61,77 59,88',
  'M 48,59 C 47,66 43,72 38,78',
];

const OCCLUSAL_ZONES: { key: ToothZone; d: string; className: string }[] = [
  {
    key: 'top',
    className: 'caries-top',
    d: 'M 32,28 C 43,21 52,24 60,23 C 68,24 77,21 88,28 L 76,41 C 66,38 54,38 44,41 Z',
  },
  {
    key: 'right',
    className: 'caries-right',
    d: 'M 88,28 C 97,38 96,50 98,60 C 96,70 97,82 88,92 L 76,78 C 79,66 79,54 76,41 Z',
  },
  {
    key: 'bottom',
    className: 'caries-bottom',
    d: 'M 88,92 C 77,99 68,96 60,97 C 52,96 43,99 32,92 L 44,78 C 54,82 66,82 76,78 Z',
  },
  {
    key: 'left',
    className: 'caries-left',
    d: 'M 32,92 C 23,82 24,70 22,60 C 24,50 23,38 32,28 L 44,41 C 41,54 41,66 44,78 Z',
  },
  {
    key: 'center',
    className: 'caries-center',
    d: 'M 44,41 C 54,38 66,38 76,41 C 79,54 79,66 76,78 C 66,82 54,82 44,78 C 41,66 41,54 44,41 Z',
  },
];

const PERIO_CROWN_CONTOUR =
  'M 14,31 C 18,22 25,15 34,14 C 41,13 45,18 49,22 C 53,26 57,27 61,24 C 66,18 72,15 78,17 C 83,19 86,24 89,27 C 94,27 98,29 102,33 C 106,43 106,54 102,66 L 98,80 C 76,90 45,90 22,81 L 17,67 C 12,54 10,41 14,31 Z';

const PERIO_ROOTS_CONTOUR =
  'M 22,79 C 21,100 22,123 24,145 C 26,166 30,183 37,190 C 43,196 49,191 52,183 C 57,166 58,145 59,122 C 62,145 64,170 70,184 C 75,195 83,197 89,190 C 96,179 98,161 98,142 C 99,118 99,96 98,79 Z';

const ROOT_PULP_CONTOUR =
  'M 38,54 C 48,48 72,48 82,54 L 79,80 C 75,84 69,86 64,83 L 66,118 L 74,164 L 69,171 L 60,113 L 51,171 L 46,164 L 54,118 L 52,83 C 47,86 41,84 38,80 Z';

const BUCCAL_RIDGE_PATHS = [
  'M 35,16 C 38,29 38,42 40,58',
  'M 73,18 C 69,31 69,44 66,58',
  'M 21,67 C 42,78 78,78 99,67',
];

const PERIO_ZONES: { key: Exclude<ToothZone, 'top'>; d: string; className: string }[] = [
  {
    key: 'left',
    className: 'caries-left',
    d: 'M 15,26 C 10,38 10,54 14,68 L 31,61 C 28,48 28,35 32,25 Z',
  },
  {
    key: 'right',
    className: 'caries-right',
    d: 'M 103,28 C 110,40 110,55 106,69 L 89,61 C 92,48 92,36 88,26 Z',
  },
  {
    key: 'center',
    className: 'caries-center',
    d: 'M 32,25 C 48,20 72,20 88,26 L 89,61 C 70,67 50,67 31,61 Z',
  },
  {
    key: 'bottom',
    className: 'caries-bottom',
    d: 'M 14,68 C 36,80 84,80 106,69 L 101,81 C 77,90 43,90 19,81 Z',
  },
];

const underlayPathStyle: React.CSSProperties = {
  fill: 'none',
  stroke: '#99f6e4',
  strokeWidth: 2.5,
  strokeLinejoin: 'round',
  strokeLinecap: 'round',
  vectorEffect: 'non-scaling-stroke',
  pointerEvents: 'none',
};

export default function Tooth46New() {
  const dispatch = useDispatch<any>();
  const [isHovered, setIsHovered] = useState(false);

  const diagnozis = useSelector(getDiagnosisSelector);
  const subDiagnozis = useSelector(getSubDiagnosisSelector);
  const teethDiagnozis = useSelector(getTeethDiagnozisSelector);
  const tooth = teethDiagnozis?.tooth46 || {};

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

  const commitTooth46 = (nextTooth46: Record<string, any>) => {
    dispatch(
      setToothDiagnozeNew({
        ...teethDiagnozis,
        tooth46: nextTooth46,
      })
    );
  };

  const handleZoneClick = (e: React.MouseEvent, zone: ToothZone) => {
    e.stopPropagation();
    dispatch(setSelectedToothNumber(46));

    if (diagnozis === 'caries') {
      const key = `caries_${zone}`;
      commitTooth46({
        ...tooth,
        show: true,
        active: true,
        [key]: !tooth[key],
      });
      return;
    }

    if (diagnozis === 'seal') {
      const activeKey = `seal_${zone}`;
      const colorKey = `seal_${zone}_color`;
      const currentColor = tooth[colorKey];
      const palette = [sealColor1, sealColor2, sealColor3].filter(Boolean);
      const nextColor = palette.find((c) => c !== currentColor);

      if (nextColor) {
        commitTooth46({
          ...tooth,
          show: true,
          active: true,
          [colorKey]: nextColor,
          [activeKey]: true,
        });
      } else {
        commitTooth46({
          ...tooth,
          show: true,
          active: true,
          [activeKey]: !tooth[activeKey],
        });
      }
      return;
    }

    if (diagnozis === 'wedge_shaped_defect') {
      const nextColor =
        tooth.wedge_shaped_defect_color !== wsDefectColor && wsDefectColor !== ''
          ? wsDefectColor
          : !tooth.wedge_shaped_defect_color;

      commitTooth46({
        ...tooth,
        show: true,
        active: true,
        wedge_shaped_defect_color: nextColor,
      });
    }
  };

  const handleToothClick = () => {
    dispatch(setSelectedToothNumber(46));

    if (!diagnozis) {
      commitTooth46({
        ...tooth,
        show: !tooth.show,
      });
      return;
    }

    const updatedTooth46 = applyToothDiagnoze({
      tooth,
      diagnoze: diagnozis,
      subdiagnoze: subDiagnozis,
      dispatch,
      vinirColor,
      ceramicCrownColor,
      mceramicCrownColor,
      metalicCrownColor,
      zirconiaCrownColor,
      wsDefectColor,
    });

    commitTooth46(updatedTooth46);
  };

  const handleHover = (hover: boolean) => {
    if (!excludeToothEffect.includes(diagnozis) && teethType === 'adult' && !tooth.show) {
      setIsHovered(hover);
    }
  };

  const isAbsent = Boolean(tooth.absent);
  const isProstheticOrApex = Boolean(
    tooth.culttab || tooth.abutment || tooth.implant || tooth.shaper || tooth.apex
  );
  const hasCrown = Boolean(
    tooth.temporary_crown ||
    tooth.ceramic_crown ||
    tooth.mceramic_crown ||
    tooth.metalic_crown ||
    tooth.zirconia_crown
  );
  const isImplantLike = tooth.implant || tooth.shaper;
  const perioLevel = Number(tooth.periodontitisLevel || tooth.periodontitis_level || 0);
  const isActive = ((tooth.show || allTeeth) && !isAbsent) || isHovered;

  const crownClasses = [
    tooth.temporary_crown ? 'temporary-crown' : '',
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

  const topTransform = `translate(${TOOTH_X + TOP_OFFSET_X}, ${TOP_Y + TOP_OFFSET_Y}) rotate(${ARC_ANGLE} 60 60) translate(60, 60) scale(${TOP_SCALE}) translate(-60, -60)`;
  const commonTransform = `translate(${TOOTH_X + COMMON_OFFSET_X}, ${COMMON_Y + COMMON_OFFSET_Y}) rotate(${ARC_ANGLE} 60 95) translate(60, 95) scale(${COMMON_SCALE_X}, ${COMMON_SCALE_Y}) translate(-60, -95)`;

  return (
    <>
      <g id="46" className={`tooth-number-active ${teethType === 'child' ? 'hide-number' : ''}`}>
        <text
          transform={`matrix(1 0 0 1 ${LABEL_X} ${LABEL_Y})`}
          className={`st3 st4 st5 ${selectedTooth === 46 ? 'num-active' : ''}`}
        >
          46
        </text>
      </g>

      <g
        id="TH-46"
        className={`f-tooth-init ${isActive ? 'f-tooth-active' : ''} ${teethType}`}
        onClick={handleToothClick}
        onMouseEnter={() => handleHover(true)}
        onMouseLeave={() => handleHover(false)}
      >
        <g className={`underlay ${selectedTooth === 46 ? 'selected' : ''}`} pointerEvents="none">
          <defs>
            <mask
              id="underlay-top-mask-46"
              maskUnits="userSpaceOnUse"
              x="-50"
              y="-50"
              width="220"
              height="320"
              style={{ maskType: 'luminance' }}
            >
              <rect x="-50" y="-50" width="220" height="320" fill="white" />
              <path d={OCCLUSAL_CONTOUR} style={{ fill: 'black', stroke: 'none' }} />
            </mask>

            <mask
              id="underlay-common-mask-46"
              maskUnits="userSpaceOnUse"
              x="-50"
              y="-50"
              width="220"
              height="320"
              style={{ maskType: 'luminance' }}
            >
              <rect x="-50" y="-50" width="220" height="320" fill="white" />
              <path d={PERIO_CROWN_CONTOUR} style={{ fill: 'black', stroke: 'none' }} />
              <path d={PERIO_ROOTS_CONTOUR} style={{ fill: 'black', stroke: 'none' }} />
            </mask>
          </defs>

          <g transform={topTransform} mask="url(#underlay-top-mask-46)">
            <path d={OCCLUSAL_CONTOUR} />
          </g>

          <g transform={commonTransform} mask="url(#underlay-common-mask-46)">
            <path d={PERIO_CROWN_CONTOUR} />
            <path d={PERIO_ROOTS_CONTOUR} />
          </g>
        </g>
        <g
          className="top-view"
          transform={topTransform}
          style={{ visibility: isAbsent ? 'hidden' : 'inherit' }}
        >
          {!isProstheticOrApex && (
            <>
              <path
                className={`stroke-t-color ${tooth.change_color ? 'diagnoze-opacity' : ''}`}
                d={OCCLUSAL_CONTOUR}
                fill="#ffffff"
                strokeWidth="1.4"
              />
              <path
                d={OCCLUSAL_INNER_FIELD}
                fill="#fffbeb"
                stroke="#e5e7eb"
                strokeWidth="0.8"
                className={tooth.change_color ? 'change-color-dia' : ''}
              />
            </>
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
                  stroke={tooth.fissure ? '#475569' : '#c3cad5'}
                  strokeWidth={tooth.fissure ? '2.2' : '1.05'}
                  strokeLinecap="round"
                  strokeLinejoin="round"
                  vectorEffect="non-scaling-stroke"
                />
              ))}
            </g>
          )}
        </g>

        <g
          id="TH_46"
          className="common-view"
          transform={commonTransform}
          style={{ visibility: isAbsent ? 'hidden' : 'inherit' }}
        >
          <g className="dentin">
            {!isProstheticOrApex && (
              <path
                d={PERIO_CROWN_CONTOUR}
                fill="#ffffff"
                fillOpacity={tooth.change_color ? 0.5 : 1}
              />
            )}
            {!isImplantLike && !tooth.abutment && (
              <path
                d={PERIO_ROOTS_CONTOUR}
                fill="#fdde88"
                className={tooth.change_color ? 'change-color-dia' : ''}
              />
            )}
          </g>

          <g className="pulp">
            {!isImplantLike && !tooth.abutment && (
              <path
                className={`pulp-channel ${tooth.channel_class || ''} ${tooth.pulpit ? 'pulpit' : ''} ${tooth.periodontit ? 'periodontit' : ''}`}
                d={ROOT_PULP_CONTOUR}
              />
            )}

            {[1, 2, 3].map((level) => {
              const radius = level === 1 ? 7 : level === 2 ? 13 : 20;
              return (
                <g
                  key={level}
                  className="level periodontitis"
                  data-level={level}
                  data-position="46"
                  style={{ visibility: perioLevel === level ? 'inherit' : 'hidden' }}
                >
                  <circle cx="43" cy="176" r={radius} fill="#ef4444" fillOpacity="0.35" />
                  <circle cx="78" cy="176" r={radius} fill="#ef4444" fillOpacity="0.35" />
                </g>
              );
            })}
          </g>

          <g className="pin" style={{ visibility: tooth.pin ? 'inherit' : 'hidden' }}>
            <path d="M 47,64 L 53,65 L 46,148 L 41,147 Z" fill="#cbd5e1" />
          </g>

          <g className="stump" style={{ visibility: tooth.culttab ? 'inherit' : 'hidden' }}>
            <path d="M 47,76 L 55,76 L 46,148 L 41,147 Z" fill="#94a3b8" />
            <path d={PERIO_CROWN_CONTOUR} fill="#e2e8f0" stroke="#64748b" strokeWidth="1.2" />
          </g>

          <g className="abutment" style={{ visibility: tooth.abutment ? 'inherit' : 'hidden' }}>
            <path d={PERIO_CROWN_CONTOUR} fill="#e5e7eb" stroke="#6b7280" strokeWidth="1.2" />
            <path
              d="M 22,78 L 98,78 L 81,96 L 39,96 Z"
              fill="#d1d5db"
              stroke="#4b5563"
              strokeWidth="1.2"
            />
          </g>

          <g className="shaper" style={{ visibility: tooth.shaper ? 'inherit' : 'hidden' }}>
            <path d="M 38,54 C 48,48 72,48 82,54 L 78,84 L 42,84 Z" fill="#cbd5e1" />
          </g>

          <g className="implant" style={{ visibility: isImplantLike ? 'inherit' : 'hidden' }}>
            <path
              d="M 41,92 L 79,92 L 73,170 C 71,178 49,178 47,170 Z"
              fill="#d1d5db"
              stroke="#4b5563"
              strokeWidth="1.4"
            />
            {[106, 122, 138, 154].map((y, idx) => (
              <line
                key={idx}
                x1="40"
                y1={y}
                x2="80"
                y2={y + 6}
                stroke="#4b5563"
                strokeWidth="1.5"
              />
            ))}
          </g>

          {!isProstheticOrApex && (
            <g className="toutline">
              <path d={PERIO_CROWN_CONTOUR} fill="none" className="stroke-t-color" />
              <g className="cusp-ridges" pointerEvents="none">
                {BUCCAL_RIDGE_PATHS.map((d) => (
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
                d="M 21,72 C 42,82 78,82 99,72 L 96,82 C 77,91 43,91 24,82 Z"
              />
            </g>
          )}

          <g className="tartar" style={{ visibility: tooth.tartar ? 'inherit' : 'hidden' }}>
            <path
              d="M 15,70 C 41,82 79,82 105,70 L 102,90 C 77,100 43,100 18,90 Z"
              fill="#eab308"
              fillOpacity="0.65"
            />
          </g>

          {!isProstheticOrApex && (
            <g className="header caries-filling">
              {PERIO_ZONES.map(({ key, d, className }) => (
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
              <path className={`vinir-fill ${tooth.vinir_color || ''}`} d={PERIO_CROWN_CONTOUR} />
            </g>
          )}

          {hasCrown && (
            <g className="crown">
              <path className={crownClasses} d={PERIO_CROWN_CONTOUR} />
            </g>
          )}
        </g>
      </g>
    </>
  );
}
