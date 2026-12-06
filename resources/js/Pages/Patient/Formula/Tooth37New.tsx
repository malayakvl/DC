import React from 'react';

interface Tooth37Props {
  className?: string | null;
  tDia?: Record<string, any>;
}

// Центральная вертикальная ось формулы (между 41 и 31)
const FORMULA_CENTER_X = 1049;
const LOCAL_WIDTH = 120;

// ============================================================================
// ПОЗИЦИОНИРОВАНИЕ, РАЗМЕР И СДВИГ (37-й зуб — зеркально от 47-го)
// ============================================================================
const TOOTH_X = FORMULA_CENTER_X * 2 - 325 - LOCAL_WIDTH; // зеркально от 300
const LABEL_X = FORMULA_CENTER_X * 2 - 472; // зеркально от 442
const LABEL_Y = 847; // было 842 — чуть ниже, вровень с линией подписей
const TOP_Y = 880;
const COMMON_Y = 1079;
const UNDERLAY_Y = 1015;

const TOOTH_TILT_DEG = -11; // противоположный знак угла наклона под дугу

const COMMON_SCALE_X = 1.5; // ширина бокового вида
const COMMON_SCALE_Y = 1.5; // высота бокового вида
const COMMON_OFFSET_X = -47; // зеркальный сдвиг бокового вида (px)
const COMMON_OFFSET_Y = -10; // вертикальный сдвиг бокового вида (px)

const TOP_SCALE = 1.5; // масштаб верхнего вида
const TOP_OFFSET_X = -95; // зеркальный сдвиг верхнего вида (px)
const TOP_OFFSET_Y = 30; // вертикальный сдвиг верхнего вида (px)

// Верхній оклюзійний вигляд (120x120)
const OCCLUSAL_CONTOUR =
  'M 26,18 C 38,9 51,14 60,12 C 69,14 82,9 94,18 C 106,29 104,47 108,60 C 104,73 106,91 94,102 C 82,111 69,106 60,108 C 51,106 38,111 26,102 C 14,91 16,73 12,60 C 16,47 14,29 26,18 Z';

const OCCLUSAL_INNER_FIELD =
  'M 34,28 C 44,21 53,24 60,23 C 67,24 76,21 86,28 C 95,38 93,50 96,60 C 93,70 95,82 86,92 C 76,99 67,96 60,97 C 53,96 44,99 34,92 C 25,82 27,70 24,60 C 27,50 25,38 34,28 Z';

const FISSURE_PATHS = [
  'M 29,60 C 40,56 49,64 60,60 C 71,56 80,64 91,60',
  'M 60,28 C 56,40 64,49 60,60 C 56,71 64,80 60,92',
  'M 45,59 C 42,52 39,48 36,46',
  'M 75,61 C 78,67 81,71 85,74',
  'M 60,71 C 65,73 69,77 72,82',
  'M 60,44 C 55,41 51,38 48,35',
];

const OCCLUSAL_ZONES: { key: string; d: string; className: string }[] = [
  {
    key: 'top',
    className: 'caries-top',
    d: 'M 34,28 C 44,21 53,24 60,23 C 67,24 76,21 86,28 L 75,41 C 66,38 54,38 45,41 Z',
  },
  {
    key: 'right',
    className: 'caries-right',
    d: 'M 86,28 C 95,38 93,50 96,60 C 93,70 95,82 86,92 L 75,78 C 78,66 78,54 75,41 Z',
  },
  {
    key: 'bottom',
    className: 'caries-bottom',
    d: 'M 86,92 C 76,99 67,96 60,97 C 53,96 44,99 34,92 L 45,78 C 54,82 66,82 75,78 Z',
  },
  {
    key: 'left',
    className: 'caries-left',
    d: 'M 34,92 C 25,82 27,70 24,60 C 27,50 25,38 34,28 L 45,41 C 42,54 42,66 45,78 Z',
  },
  {
    key: 'center',
    className: 'caries-center',
    d: 'M 45,41 C 54,38 66,38 75,41 C 78,54 78,66 75,78 C 66,82 54,82 45,78 C 42,66 42,54 45,41 Z',
  },
];

// Боковий вигляд (коронка + корені)
const PERIO_CROWN_CONTOUR =
  'M 19,20 C 28,9 45,10 55,16 C 58,21 62,21 65,16 C 75,10 92,9 101,20 C 110,33 108,52 103,67 L 97,82 C 76,91 44,91 23,82 L 17,67 C 12,52 10,33 19,20 Z';

const PERIO_ROOTS_CONTOUR =
  'M 23,80 L 28,162 C 30,178 39,184 45,178 C 50,172 53,142 59,110 C 65,142 69,172 75,177 C 81,182 89,176 92,158 L 97,80 Z';

const PERIO_ZONES: { key: string; d: string; className: string }[] = [
  {
    key: 'left',
    className: 'caries-left',
    d: 'M 19,20 C 12,33 12,52 17,67 L 33,61 C 30,48 30,34 34,24 Z',
  },
  {
    key: 'right',
    className: 'caries-right',
    d: 'M 101,20 C 108,33 108,52 103,67 L 87,61 C 90,48 90,34 86,24 Z',
  },
  {
    key: 'center',
    className: 'caries-center',
    d: 'M 34,24 C 48,19 72,19 86,24 L 87,61 C 69,67 51,67 33,61 Z',
  },
  {
    key: 'bottom',
    className: 'caries-bottom',
    d: 'M 17,67 C 38,79 82,79 103,67 L 97,82 C 76,91 44,91 23,82 Z',
  },
];

export default function Tooth37({ className = '', tDia = {} }: Tooth37Props) {
  const tooth = tDia || {};
  const isAbsent = tooth.status === 'absent';
  const isImplant = tooth.status === 'implant';
  const isMiddlePart = tooth.status === 'middlepart';
  const hasCrown = Boolean(tooth.status && tooth.status !== 'exist' && !isAbsent);
  const perioLevel = Number(tooth.periodontitisLevel || 0);

  const commonTransform = `translate(${TOOTH_X + COMMON_OFFSET_X}, ${COMMON_Y + COMMON_OFFSET_Y}) rotate(${TOOTH_TILT_DEG} 60 98) translate(60, 98) scale(${-COMMON_SCALE_X}, ${COMMON_SCALE_Y}) translate(-60, -98)`;
  const topTransform = `translate(${TOOTH_X + TOP_OFFSET_X}, ${TOP_Y + TOP_OFFSET_Y}) rotate(${TOOTH_TILT_DEG} 60 60) translate(60, 60) scale(${-TOP_SCALE}, ${TOP_SCALE}) translate(-60, -60)`;

  return (
    <>
      <g id="37" className="df-tooth-text" data-number="37">
        <text transform={`matrix(1 0 0 1 ${LABEL_X} ${LABEL_Y})`} className="st3 st4 st5">
          37
        </text>
      </g>

      <g className={`df-tooth-perio ${className || ''}`.trim()} data-number="37">
        {/* ВЕРХІВКА (ОКЛЮЗІЙНИЙ ВИГЛЯД) */}
        <g
          className="top-view"
          transform={topTransform}
          style={{ visibility: isAbsent ? 'hidden' : 'inherit' }}
        >
          {!isImplant && !isMiddlePart && (
            <>
              <path
                className="st46"
                d={OCCLUSAL_CONTOUR}
                fill="#ffffff"
                stroke="#8c939d"
                strokeWidth="1.4"
              />
              <path d={OCCLUSAL_INNER_FIELD} fill="#fffbeb" stroke="#e5e7eb" strokeWidth="0.8" />
            </>
          )}

          {isImplant && (
            <g className="implant">
              <circle className="st48" cx="60" cy="60" r="28" />
              <circle className="st50 st51" cx="60" cy="60" r="18" />
              <path
                className="st52"
                d="M 48,60 L 72,60 M 60,48 L 60,72 M 51,51 L 69,69 M 69,51 L 51,69"
              />
            </g>
          )}

          <g className="header caries-filling">
            {OCCLUSAL_ZONES.map(({ key, d, className: zoneClass }) => (
              <g key={key} className="caries-filling" data-position={`37_${key}`}>
                <path className="st58" d={d} />
                <path className={`st8 target ${zoneClass}`} d={d} />
              </g>
            ))}
          </g>

          {hasCrown && (
            <g className="crown">
              <path
                className={`st46 target temporary-crown crown-fill ${tooth.color || 'blue'}`}
                d={OCCLUSAL_CONTOUR}
              />
            </g>
          )}

          {!isImplant && !isMiddlePart && (
            <g className="fissures" style={{ pointerEvents: 'none' }}>
              {FISSURE_PATHS.map((d, idx) => (
                <path
                  key={idx}
                  className={`fissure1 ${tooth.fissure ? 'diagnoze' : ''}`}
                  d={d}
                  fill="none"
                  stroke={tooth.fissure ? '#475569' : '#cbd5e1'}
                  strokeWidth={tooth.fissure ? '2.2' : '0.85'}
                  strokeLinecap="round"
                  strokeLinejoin="round"
                  vectorEffect="non-scaling-stroke"
                />
              ))}
            </g>
          )}
        </g>

        {/* БОКОВИЙ ВИД (КОРОНКА + КОРЕНІ) */}
        <g
          id="TH_37"
          className="common-view"
          transform={commonTransform}
          style={{ visibility: isAbsent ? 'hidden' : 'inherit' }}
        >
          <g className="underlay" transform={`translate(0, ${UNDERLAY_Y - COMMON_Y})`}>
            <path
              className="st40"
              d="M 18,12 C 42,-2 78,-2 102,12 C 116,24 118,52 112,80 C 107,104 114,132 115,158 C 116,184 96,196 60,196 C 24,196 6,184 8,156 C 10,128 13,104 8,80 C 2,52 4,24 18,12 Z"
            />
          </g>

          <g className="dentin">
            <path className="st9" d={PERIO_CROWN_CONTOUR} fill="#ffffff" />
            {!isImplant && !isMiddlePart && (
              <path className="st10" d={PERIO_ROOTS_CONTOUR} fill="#fde68a" />
            )}
          </g>

          <g className="pulp">
            <path
              className="st22 target"
              d="M 40,52 C 49,46 71,46 80,52 L 77,86 L 68,86 L 75,162 L 70,163 L 59,98 L 48,163 L 43,162 L 51,86 L 42,86 Z"
              fill="transparent"
            />

            <g
              className="level periodontitis"
              data-level="1"
              data-position="37"
              style={{ visibility: perioLevel === 1 ? 'inherit' : 'hidden' }}
            >
              <circle className="st42" cx="44" cy="175" r="7" />
              <circle className="st42" cx="76" cy="175" r="7" />
            </g>
            <g
              className="level periodontitis"
              data-level="2"
              data-position="37"
              style={{ visibility: perioLevel === 2 ? 'inherit' : 'hidden' }}
            >
              <circle className="st42" cx="44" cy="176" r="13" />
              <circle className="st42" cx="76" cy="176" r="13" />
            </g>
            <g
              className="level periodontitis"
              data-level="3"
              data-position="37"
              style={{ visibility: perioLevel === 3 ? 'inherit' : 'hidden' }}
            >
              <circle className="st42" cx="44" cy="177" r="20" />
              <circle className="st42" cx="76" cy="177" r="20" />
            </g>
          </g>

          <g className="pin" style={{ visibility: tooth.pin ? 'inherit' : 'hidden' }}>
            <path className="st57" d="M 47,64 L 53,65 L 46,146 L 41,145 Z" fill="#dbd9d3" />
          </g>

          <g className="stump" style={{ visibility: tooth.stump ? 'inherit' : 'hidden' }}>
            <path className="st14" d="M 47,76 L 55,76 L 46,146 L 41,145 Z" />
            <path className="st15" d={PERIO_CROWN_CONTOUR} />
          </g>

          <g className="abutment" style={{ visibility: tooth.abutment ? 'inherit' : 'hidden' }}>
            <path className="st17" d={PERIO_CROWN_CONTOUR} />
            <path className="st16" d="M 24,78 L 96,78 L 80,96 L 40,96 Z" />
          </g>

          <g className="shaper" style={{ visibility: tooth.shaper ? 'inherit' : 'hidden' }}>
            <path className="st44" d="M 38,54 C 48,48 72,48 82,54 L 78,84 L 42,84 Z" />
          </g>

          <g className="implant" style={{ visibility: isImplant ? 'inherit' : 'hidden' }}>
            <path className="st18" d="M 42,92 L 78,92 L 72,168 C 70,176 50,176 48,168 Z" />
            <line className="st19" x1="41" y1="106" x2="79" y2="112" />
            <line className="st19" x1="42" y1="122" x2="78" y2="128" />
            <line className="st19" x1="44" y1="138" x2="76" y2="144" />
            <line className="st19" x1="46" y1="154" x2="74" y2="160" />
          </g>

          <g className="toutline">
            <path
              className="st46"
              d={PERIO_CROWN_CONTOUR}
              fill="#ffffff"
              stroke="#8c939d"
              strokeWidth="1.4"
            />
          </g>

          <g className="wedge-shaped">
            <path
              className="st7 st59"
              d="M 23,72 C 44,82 76,82 97,72 L 94,82 C 75,91 45,91 26,82 Z"
            />
            <path
              className="st7 target"
              d="M 23,72 C 44,82 76,82 97,72 L 94,82 C 75,91 45,91 26,82 Z"
            />
            <path
              className="st60 target stroke"
              d="M 23,72 C 44,82 76,82 97,72 L 94,82 C 75,91 45,91 26,82 Z"
            />
          </g>

          <g className="tartar" style={{ visibility: tooth.tartar ? 'inherit' : 'hidden' }}>
            <path
              className="st61 level2"
              d="M 17,70 C 42,82 78,82 103,70 L 100,90 C 76,100 44,100 20,90 Z"
            />
            <path
              className="st61 level1"
              d="M 19,73 C 43,84 77,84 101,73 L 98,87 C 75,96 45,96 22,87 Z"
            />
          </g>

          <g className="header caries-filling">
            {PERIO_ZONES.map(({ key, d, className: zoneClass }) => (
              <g key={key} className="caries-filling" data-position={`37_${key}`}>
                <path className="st58" d={d} />
                <path className={`st8 target ${zoneClass}`} d={d} />
              </g>
            ))}
          </g>

          <g className="vinir" style={{ visibility: tooth.vinir ? 'inherit' : 'hidden' }}>
            <path className="st55" d={PERIO_CROWN_CONTOUR} />
          </g>

          <g
            className="crown"
            style={{
              visibility: hasCrown ? 'inherit' : 'hidden',
              opacity: hasCrown ? 1 : 0,
            }}
          >
            <path
              className={`st46 target temporary-crown crown-fill ${tooth.color || 'blue'}`}
              d={PERIO_CROWN_CONTOUR}
            />
          </g>
        </g>
      </g>
    </>
  );
}
