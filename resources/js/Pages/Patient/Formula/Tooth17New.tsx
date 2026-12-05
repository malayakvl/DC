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
const TOOTH_X = 393.5; // базовый центр X зуба
const LABEL_X = 381.5; // позиция подписи номера по X
const LABEL_Y = 708; // позиция подписи номера по Y
const TOP_Y = 589.5; // базовый центр Y верхнего вида
const COMMON_Y = 350; // базовый центр Y бокового вида
const UNDERLAY_Y = 430; // базовый центр Y подложки

const TOOTH_TILT_DEG = 0; // разворот под изгиб дуги (град.)

const COMMON_SCALE_X = 1; // ширина бокового вида
const COMMON_SCALE_Y = 1; // высота бокового вида
const COMMON_OFFSET_X = 0; // горизонтальный сдвиг бокового вида (px)
const COMMON_OFFSET_Y = 0; // вертикальный сдвиг бокового вида (px)

const TOP_SCALE = 1; // масштаб верхнего вида
const TOP_OFFSET_X = 0; // горизонтальный сдвиг верхнего вида (px)
const TOP_OFFSET_Y = 0; // вертикальный сдвиг верхнего вида (px)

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

// Внешний контур эмали сверху и внутренняя светло-жёлтая площадка
const TOP_OUTER_D =
  'M-51.5 -45.5C-25.5 -61.5 30.5 -61.5 56.5 -45.5C72.5 -23.5 72.5 24.5 56.5 46.5C30.5 62.5 -25.5 62.5 -51.5 46.5C-67.5 24.5 -67.5 -23.5 -51.5 -45.5Z';

const TOP_INNER_FIELD_D =
  'M-41.5 -35.5C-20.5 -48.5 24.5 -48.5 45.5 -35.5C58.5 -18.5 58.5 19.5 45.5 36.5C24.5 49.5 -20.5 49.5 -41.5 36.5C-54.5 19.5 -54.5 -18.5 -41.5 -35.5Z';

const TOP_ZONES_NEW: ZoneConfig[] = [
  {
    key: 'center',
    className: 'caries-center',
    d: 'M-21.5 -12C-8.5 -17.5 9.5 -17.5 21.5 -12C27 -6 27 6 21.5 12C9.5 17.5 -8.5 17.5 -21.5 12C-27 6 -27 -6 -21.5 -12Z',
  },
  {
    key: 'top',
    className: 'caries-top',
    d: 'M-41.5 -35.5C-20.5 -48.5 24.5 -48.5 45.5 -35.5L21.5 -12C9.5 -17.5 -8.5 -17.5 -21.5 -12L-41.5 -35.5Z',
  },
  {
    key: 'bottom',
    className: 'caries-bottom',
    d: 'M-41.5 36.5C-20.5 49.5 24.5 49.5 45.5 36.5L21.5 12C9.5 17.5 -8.5 17.5 -21.5 12L-41.5 36.5Z',
  },
  {
    key: 'left',
    className: 'caries-left target',
    d: 'M-41.5 -35.5C-54.5 -18.5 -54.5 19.5 -41.5 36.5L-21.5 12C-27 6 -27 -6 -21.5 -12L-41.5 -35.5Z',
  },
  {
    key: 'right',
    className: 'caries-right',
    d: 'M45.5 -35.5C58.5 -18.5 58.5 19.5 45.5 36.5L21.5 12C27 6 27 -6 21.5 -12L45.5 -35.5Z',
  },
];

// Плавные ветвящиеся фиссуры моляра
const FISSURE_PATHS_NEW = [
  'M-34 -3C-24 -8 -14 4 -2 -1C10 -6 20 5 33 1',
  'M-2 -31C-6 -19 4 -11 -2 -1C-8 9 3 19 -1 32',
  'M-13 -2C-18 -11 -23 -15 -29 -18',
  'M14 1C20 9 25 13 31 16',
  'M-1 10C7 14 12 20 15 27',
  'M-1 -12C-8 -16 -13 -21 -17 -26',
];

const COMMON_ZONES_NEW: ZoneConfig[] = [
  {
    key: 'center',
    className: 'caries-center',
    d: 'M-17.5 42C-5.5 37 10.5 37 22.5 42C27.5 48 27.5 62 22.5 68C10.5 73 -5.5 73 -17.5 68C-22.5 62 -22.5 48 -17.5 42Z',
  },
  {
    key: 'top',
    className: 'caries-top',
    d: 'M-47.5 14C-19.5 2 24.5 2 52.5 14L22.5 42C10.5 37 -5.5 37 -17.5 42L-47.5 14Z',
  },
  {
    key: 'bottom',
    className: 'caries-bottom',
    d: 'M-47.5 96C-19.5 108 24.5 108 52.5 96L22.5 68C10.5 73 -5.5 73 -17.5 68L-47.5 96Z',
  },
  {
    key: 'left',
    className: 'caries-left target',
    d: 'M-47.5 14C-59.5 36 -59.5 74 -47.5 96L-17.5 68C-22.5 62 -22.5 48 -17.5 42L-47.5 14Z',
  },
  {
    key: 'right',
    className: 'caries-right',
    d: 'M52.5 14C64.5 36 64.5 74 52.5 96L22.5 68C27.5 62 27.5 48 22.5 42L52.5 14Z',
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

// Контур коронки с плавной жевательной выемкой снизу
const COMMON_CROWN_D =
  'M-54 12C-25 -4 31 -4 59 12C71 38 71 74 57 96C42 103 24 103 10 96C4 92 1 92 -5 96C-19 103 -38 103 -52 96C-66 74 -66 38 -54 12Z';

// Тёплое жёлтое пятно внутри коронки (как на эталоне)
const CROWN_WARM_PATCH_D =
  'M-46 24C-22 10 26 10 50 24C57 44 56 72 45 86C24 93 -20 93 -41 86C-52 72 -53 44 -46 24Z';

// Плавные корни верхнего моляра
const COMMON_ROOT_D =
  'M-51 11C-51 -39 -42 -95 -28 -125C-22 -136 -13 -135 -9 -123C-4 -97 -2 -57 -1 -13H4.5C5.5 -61 8 -109 17 -131C22 -141 31 -140 35 -128C42 -102 45 -57 46 -13H50C51 -55 53 -95 58 -117C63 -128 71 -126 74 -113C78 -85 69 -37 56 11C30 -3 -25 -3 -51 11Z';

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
      'st8',
      baseClass,
      ['caries', 'seal'].includes(diagnozis) ? 'caries-stroke' : '',
      tooth[`caries_${zone}`] ? 'caries-fill' : '',
      tooth[`seal_${zone}`] ? `seal-fill ${tooth[`seal_${zone}_color`] || ''}` : '',
    ]
      .filter(Boolean)
      .join(' ');

  const topTransform = `translate(${TOOTH_X + TOP_OFFSET_X}, ${TOP_Y + TOP_OFFSET_Y}) scale(${TOP_SCALE}) rotate(${TOOTH_TILT_DEG})`;
  const commonTransform = `translate(${TOOTH_X + COMMON_OFFSET_X}, ${COMMON_Y + COMMON_OFFSET_Y}) scale(${COMMON_SCALE_X}, ${COMMON_SCALE_Y}) rotate(${TOOTH_TILT_DEG})`;
  const underlayTransform = `translate(${TOOTH_X}, ${UNDERLAY_Y}) rotate(${TOOTH_TILT_DEG})`;

  return (
    <>
      <g id="17" className={`tooth-number-active ${teethType === 'child' ? 'hide-number' : ''}`}>
        <text
          transform={`matrix(1 0 0 1 ${LABEL_X} ${LABEL_Y})`}
          className={`st3 st4 st5 ${selectedTooth === 17 ? 'num-active' : ''}`}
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
          transform={underlayTransform}
          style={{ visibility: 'inherit' }}
        >
          <path
            className="st40"
            d="M-57.5 -210C-47.5 -224 -17.5 -226 2.5 -220C22.5 -226 52.5 -224 62.5 -210C74.5 -166 78.5 -98 70.5 -66C82.5 -38 82.5 4 64.5 26C74.5 56 74.5 102 62.5 114C78.5 138 78.5 184 62.5 210C34.5 228 -29.5 228 -57.5 210C-73.5 184 -73.5 138 -57.5 114C-69.5 102 -69.5 56 -59.5 26C-77.5 4 -77.5 -38 -65.5 -66C-73.5 -98 -69.5 -166 -57.5 -210Z"
          />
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
              <path className="st24 change-color apex" d={TOP_OUTER_D} fill="#ffffff" />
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

          <g className="tartar hImplant hEmpty" style={{ opacity: tooth.tartar ? 1 : 0 }}>
            <path
              className="st61 level2"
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
                  className={`st9 change-color ${tooth.change_color ? 'diagnoze' : ''}`}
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
            <g className="hEmpty hRoot hImplant pulpitis-pfilling">
              <path
                className={`st22 target ${tooth.channel_class || ''}`}
                d="M-16 12H20L12.5 42H-8.5L-16 12Z"
                style={{ opacity: 0.65 }}
              />
            </g>
            {/* Три корневых канала */}
            <g className="hEmpty hRoot hImplant pulpitis-pfilling">
              <path
                className={`st22 target top ${tooth.channel_class || ''} ${tooth.pulpit ? 'pulpit' : ''} ${tooth.periodontit ? 'periodontit' : ''}`}
                d="M-30 -116C-23 -92 -14 -44 -10 12H-6C-10 -44 -19 -92 -26 -118L-30 -116ZM18 -124C12 -92 8 -40 6 12H10C12 -40 16 -92 22 -122L18 -124ZM58 -108C52 -78 50 -34 48 12H52C54 -34 56 -78 62 -106L58 -108Z"
              />
            </g>
            {/* Апикальные / запломбированные сегменты трёх каналов */}
            <g className="hEmpty hRoot hImplant pulpitis-pfilling">
              <path
                className={`st22 part ${tooth.channel_class || ''} ${tooth.pulpit ? 'pulpit' : ''} ${tooth.periodontit ? 'periodontit' : ''} top-sealed-part`}
                d="M-33 -126L-29 -115L-25 -117L-29 -128L-33 -126ZM17 -134L16 -123L21 -122L22 -133L17 -134ZM57 -118L56 -107L61 -106L62 -117L57 -118Z"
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
