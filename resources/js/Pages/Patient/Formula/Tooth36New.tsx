import React from 'react';

interface Tooth36Props {
  className?: string | null;
  tDia?: Record<string, any>;
}

// Центральная вертикальная ось формулы (между 41 и 31)
const FORMULA_CENTER_X = 1049;
const LOCAL_WIDTH = 120;

// ============================================================================
// ПОЗИЦИОНИРОВАНИЕ, РАЗМЕР И СДВИГ (36-й зуб — зеркально от 46-го)
// ============================================================================
const TOOTH_X = FORMULA_CENTER_X * 2 - 420 - LOCAL_WIDTH; // зеркально от 403
const LABEL_X = FORMULA_CENTER_X * 2 - 596; // зеркально от 596
const LABEL_Y = 847; // было 842 — чуть ниже, вровень с линией подписей
const TOP_Y = 882;
const COMMON_Y = 1095;
const ARC_ANGLE = -10;

const COMMON_SCALE_X = 1.3; // ширина бокового вида (1 = базовый размер)
const COMMON_SCALE_Y = 1.5; // высота бокового вида
const COMMON_OFFSET_X = -82; // зеркальный сдвиг бокового вида (px)
const COMMON_OFFSET_Y = 20; // вертикальный сдвиг бокового вида (px)

const TOP_SCALE = 1.3; // масштаб верхнего вида
const TOP_OFFSET_X = -135; // зеркальный сдвиг верхнего вида (px)
const TOP_OFFSET_Y = 35; // вертикальный сдвиг верхнего вида (px)

// Верхний окклюзионный вид нижнего моляра (сетка 120x120)
const OCCLUSAL_CONTOUR =
  'M 24,18 C 37,9 51,13 60,12 C 69,13 83,9 96,18 C 108,29 107,47 109,60 C 107,73 108,91 96,102 C 83,111 69,107 60,108 C 51,107 37,111 24,102 C 12,91 13,73 11,60 C 13,47 12,29 24,18 Z';

const OCCLUSAL_INNER_FIELD =
  'M 32,28 C 43,21 52,24 60,23 C 68,24 77,21 88,28 C 97,38 96,50 98,60 C 96,70 97,82 88,92 C 77,99 68,96 60,97 C 52,96 43,99 32,92 C 23,82 24,70 22,60 C 24,50 23,38 32,28 Z';

// Три основные бороздки с естественными изгибами и ответвлениями
const FISSURE_PATHS = [
  'M 25,54 C 33,55 37,65 45,64 C 52,63 55,58 61,59',
  'M 61,59 C 68,61 73,68 79,68 C 85,68 89,61 95,56',
  'M 61,59 C 60,67 57,72 58,79 C 59,85 58,90 58,95',
  'M 61,59 C 62,51 64,46 62,40 C 60,34 60,29 59,24',
  'M 79,68 C 81,74 84,79 84,87',
];

const OCCLUSAL_ZONES: { key: string; d: string }[] = [
  {
    key: 'top',
    d: 'M 32,28 C 43,21 52,24 60,23 C 68,24 77,21 88,28 L 76,41 C 66,38 54,38 44,41 Z',
  },
  {
    key: 'right',
    d: 'M 88,28 C 97,38 96,50 98,60 C 96,70 97,82 88,92 L 76,78 C 79,66 79,54 76,41 Z',
  },
  {
    key: 'bottom',
    d: 'M 88,92 C 77,99 68,96 60,97 C 52,96 43,99 32,92 L 44,78 C 54,82 66,82 76,78 Z',
  },
  {
    key: 'left',
    d: 'M 32,92 C 23,82 24,70 22,60 C 24,50 23,38 32,28 L 44,41 C 41,54 41,66 44,78 Z',
  },
  {
    key: 'center',
    d: 'M 44,41 C 54,38 66,38 76,41 C 79,54 79,66 76,78 C 66,82 54,82 44,78 C 41,66 41,54 44,41 Z',
  },
];

// Боковой вид нижнего моляра (сетка 120x190): неглубокие надрезы на коронке + два корня
const PERIO_CROWN_CONTOUR =
  'M 15,26 C 21,14 33,9 46,11 L 49,17 L 48,22 L 50,26 L 65,19 C 75,13 87,14 95,20 L 92,26 L 93,31 L 103,28 C 110,40 110,55 106,69 L 101,81 C 77,90 43,90 19,81 L 14,68 C 10,54 10,38 15,26 Z';

const PERIO_ROOTS_CONTOUR =
  'M 19,79 L 25,163 C 27,181 38,186 44,178 C 50,170 52,126 60,126 C 68,126 72,167 79,177 C 86,186 95,181 96,163 L 101,79 Z';

const PERIO_ZONES: { key: string; d: string }[] = [
  {
    key: 'left',
    d: 'M 15,26 C 10,38 10,54 14,68 L 31,61 C 28,48 28,35 32,25 Z',
  },
  {
    key: 'right',
    d: 'M 103,28 C 110,40 110,55 106,69 L 89,61 C 92,48 92,36 88,26 Z',
  },
  {
    key: 'center',
    d: 'M 32,25 C 48,20 72,20 88,26 L 89,61 C 70,67 50,67 31,61 Z',
  },
  {
    key: 'bottom',
    d: 'M 14,68 C 36,80 84,80 106,69 L 101,81 C 77,90 43,90 19,81 Z',
  },
];

export default function Tooth36({ className = '', tDia = {} }: Tooth36Props) {
  const tooth = tDia || {};
  const isAbsent = tooth.status === 'absent';
  const isImplant = tooth.status === 'implant';
  const isMiddlePart = tooth.status === 'middlepart';
  const hasCrown = Boolean(tooth.status && tooth.status !== 'exist' && !isAbsent);
  const perioLevel = Number(tooth.periodontitisLevel || 0);

  const topTransform = `translate(${TOOTH_X + TOP_OFFSET_X}, ${TOP_Y + TOP_OFFSET_Y}) rotate(${ARC_ANGLE} 60 60) translate(60, 60) scale(${-TOP_SCALE}, ${TOP_SCALE}) translate(-60, -60)`;
  const commonTransform = `translate(${TOOTH_X + COMMON_OFFSET_X}, ${COMMON_Y + COMMON_OFFSET_Y}) rotate(${ARC_ANGLE} 60 95) translate(60, 95) scale(${-COMMON_SCALE_X}, ${COMMON_SCALE_Y}) translate(-60, -95)`;

  return (
    <>
      <g id="36" className="df-tooth-text" data-number="36">
        <text transform={`matrix(1 0 0 1 ${LABEL_X} ${LABEL_Y})`} className="st3 st4 st5">
          36
        </text>
      </g>

      <g className={`df-tooth-perio ${className || ''}`.trim()} data-number="36">
        {/* ВЕРХНИЙ ОККЛЮЗИОННЫЙ ВИД */}
        <g
          className="top-view"
          transform={topTransform}
          style={{ visibility: isAbsent ? 'hidden' : 'inherit' }}
        >
          {!isImplant && !isMiddlePart && (
            <>
              <path d={OCCLUSAL_CONTOUR} fill="#ffffff" stroke="#8c939d" strokeWidth="1.4" />
              <path d={OCCLUSAL_INNER_FIELD} fill="#fffbeb" stroke="#e5e7eb" strokeWidth="0.8" />
            </>
          )}

          {isImplant && (
            <g className="implant">
              <circle cx="60" cy="60" r="28" fill="#e5e7eb" stroke="#6b7280" strokeWidth="1.4" />
              <circle cx="60" cy="60" r="16" fill="#d1d5db" stroke="#4b5563" strokeWidth="1.2" />
              <circle cx="60" cy="60" r="6" fill="#4b5563" />
            </g>
          )}

          <g className="header caries-filling">
            {OCCLUSAL_ZONES.map(({ key, d }) => (
              <g key={key} className="caries-filling" data-position={`36_${key}`}>
                <path d={d} fill="transparent" />
                <path className="target" d={d} fill="transparent" />
              </g>
            ))}
          </g>

          {hasCrown && (
            <g className="crown">
              <path
                className={`target temporary-crown crown-fill ${tooth.color || 'blue'}`}
                d={OCCLUSAL_CONTOUR}
                fillOpacity="0.45"
                stroke="#2563eb"
                strokeWidth="1.5"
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
                  stroke={tooth.fissure ? '#475569' : '#94a3b8'}
                  strokeWidth={tooth.fissure ? '2.2' : '1.05'}
                  strokeLinecap="round"
                  strokeLinejoin="round"
                  vectorEffect="non-scaling-stroke"
                />
              ))}
            </g>
          )}
        </g>

        {/* БОКОВОЙ ВИД (КОРОНКА + КОРНИ) */}
        <g
          id="TH_36"
          className="common-view"
          transform={commonTransform}
          style={{ visibility: isAbsent ? 'hidden' : 'inherit' }}
        >
          <g className="dentin">
            <path d={PERIO_CROWN_CONTOUR} fill="#ffffff" />
            {!isImplant && !isMiddlePart && <path d={PERIO_ROOTS_CONTOUR} fill="#fde68a" />}
          </g>

          <g className="pulp">
            {!isImplant && !isMiddlePart && (
              <path
                className="target"
                d="M 40,56 C 50,50 70,50 80,56 L 77,86 L 69,86 L 78,163 L 73,164 L 60,114 L 47,164 L 42,163 L 51,86 L 43,86 Z"
                fill="transparent"
              />
            )}

            {[1, 2, 3].map((level) => {
              const radius = level === 1 ? 7 : level === 2 ? 13 : 20;
              return (
                <g
                  key={level}
                  className="level periodontitis"
                  data-level={level}
                  data-position="36"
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

          <g className="stump" style={{ visibility: tooth.stump ? 'inherit' : 'hidden' }}>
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

          <g className="implant" style={{ visibility: isImplant ? 'inherit' : 'hidden' }}>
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

          <g className="toutline">
            <path d={PERIO_CROWN_CONTOUR} fill="none" stroke="#8c939d" strokeWidth="1.4" />
          </g>

          <g className="tartar" style={{ visibility: tooth.tartar ? 'inherit' : 'hidden' }}>
            <path
              d="M 15,70 C 41,82 79,82 105,70 L 102,90 C 77,100 43,100 18,90 Z"
              fill="#eab308"
              fillOpacity="0.65"
            />
          </g>

          <g className="header caries-filling">
            {PERIO_ZONES.map(({ key, d }) => (
              <g key={key} className="caries-filling" data-position={`36_${key}`}>
                <path d={d} fill="transparent" />
                <path className="target" d={d} fill="transparent" />
              </g>
            ))}
          </g>

          <g className="vinir" style={{ visibility: tooth.vinir ? 'inherit' : 'hidden' }}>
            <path d={PERIO_CROWN_CONTOUR} fill="#f8fafc" stroke="#94a3b8" strokeWidth="1.4" />
          </g>

          <g
            className="crown"
            style={{
              visibility: hasCrown ? 'inherit' : 'hidden',
              opacity: hasCrown ? 1 : 0,
            }}
          >
            <path
              className={`target temporary-crown crown-fill ${tooth.color || 'blue'}`}
              d={PERIO_CROWN_CONTOUR}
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
