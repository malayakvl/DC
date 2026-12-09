import type { ToothZone, ToothGeometry } from './tooth48';

// ============================================================================
// ПОЗИЦИОНИРОВАНИЕ, РАЗМЕР И СДВИГ (83-й зуб)
// ============================================================================
const TOOTH_X = 850;
const LABEL_X = 850;
const LABEL_Y = 842;
const TOP_Y = 940;
const COMMON_Y = 1100;

const TOOTH_TILT_DEG = 2;

const COMMON_SCALE_X = 0.86; // ширина бокового вида (1 = базовый размер)
const COMMON_SCALE_Y = 0.86; // высота бокового вида
const COMMON_OFFSET_X = 0; // горизонтальный сдвиг бокового вида (px)
const COMMON_OFFSET_Y = 0; // вертикальный сдвиг бокового вида (px)

const TOP_SCALE = 0.86; // масштаб верхнего вида
const TOP_OFFSET_X = 0; // горизонтальный сдвиг верхнего вида (px)
const TOP_OFFSET_Y = 0; // вертикальный сдвиг верхнего вида (px)

const OCCLUSAL_CONTOUR =
  'M 60,20 C 69,20 75,32 82,42 C 92,55 96,65 86,76 C 78,86 68,96 59,96 C 48,96 37,86 29,76 C 19,65 25,53 35,41 C 44,30 49,20 60,20 Z';

const OCCLUSAL_INNER_FIELD =
  'M 60,30 C 67,30 72,40 78,48 C 86,59 87,65 79,73 C 72,81 65,87 59,87 C 51,87 43,80 36,73 C 28,65 33,56 41,47 C 49,37 53,30 60,30 Z';

const OCCLUSAL_ZONES: { key: ToothZone; d: string; className: string }[] = [
  {
    key: 'top',
    className: 'caries-top',
    d: 'M 60,20 C 69,20 75,32 82,42 L 60,59 L 35,41 C 44,30 49,20 60,20 Z',
  },
  { key: 'right', className: 'caries-right', d: 'M 82,42 C 92,55 96,65 86,76 L 60,59 Z' },
  {
    key: 'bottom',
    className: 'caries-bottom',
    d: 'M 86,76 C 78,86 68,96 59,96 C 48,96 37,86 29,76 L 60,59 Z',
  },
  { key: 'left', className: 'caries-left', d: 'M 29,76 C 19,65 25,53 35,41 L 60,59 Z' },
];

const FISSURE_PATHS: string[] = [];

const LATERAL_CROWN_CONTOUR =
  'M 60,12 C 66,12 71,23 80,32 C 90,42 94,52 90,64 C 85,77 71,91 60,94 C 48,93 35,80 29,65 C 24,52 29,42 40,31 C 49,22 54,12 60,12 Z';

const FUSED_ROOTS_CONTOUR =
  'M 37,79 C 40,105 39,130 42,153 C 45,180 48,203 55,209 C 61,214 66,207 69,196 C 76,170 76,144 78,120 C 79,104 82,90 83,79 Z';

const ROOT_PULP_CONTOUR =
  'M 56,72 Q 60,68 64,72 C 63,107 62,140 61,169 Q 60,193 57,203 Q 54,193 55,169 C 56,138 56,105 56,72 Z';

const CROWN_DISCOLORATION_CONTOUR =
  'M 60,24 C 65,24 70,33 77,40 C 85,49 86,57 82,66 C 76,77 66,84 60,85 C 52,84 42,76 36,65 C 32,56 35,48 44,39 C 51,31 55,24 60,24 Z';

const LATERAL_RIDGE_PATHS = ['M 60,26 Q 57,44 60,66'];

const LATERAL_ZONES: { key: ToothZone; d: string; className: string }[] = [
  {
    key: 'top',
    className: 'caries-top',
    d: 'M 60,12 C 66,12 71,23 80,32 L 60,45 L 40,31 C 49,22 54,12 60,12 Z',
  },
  {
    key: 'left',
    className: 'caries-left',
    d: 'M 40,31 L 60,45 L 60,94 C 48,93 35,80 29,65 C 24,52 29,42 40,31 Z',
  },
  {
    key: 'right',
    className: 'caries-right',
    d: 'M 80,32 C 90,42 94,52 90,64 C 85,77 71,91 60,94 L 60,45 Z',
  },
];
const PULP_CHAMBER_CONTOUR =
  'M 60,39 Q 64,43 67,52 Q 67,66 64,76 L 56,76 Q 52,62 53,52 Q 56,43 60,39 Z';

const commonTransform = `translate(${TOOTH_X + COMMON_OFFSET_X}, ${COMMON_Y + COMMON_OFFSET_Y}) rotate(${TOOTH_TILT_DEG} 60 65) translate(60, 65) scale(${COMMON_SCALE_X}, ${COMMON_SCALE_Y}) translate(-60, -65)`;
const topTransform = `translate(${TOOTH_X + TOP_OFFSET_X}, ${TOP_Y + TOP_OFFSET_Y}) rotate(${TOOTH_TILT_DEG} 60 60) translate(60, 60) scale(${TOP_SCALE}) translate(-60, -60)`;

const detailPath1 = 'M 48,60 L 72,60 M 60,48 L 60,72 M 51,51 L 69,69 M 69,51 L 51,69';
const detailPath2 =
  'M 60,20 C 69,20 75,32 82,42 C 92,55 96,65 86,76 C 78,86 68,96 59,96 C 48,96 37,86 29,76 C 19,65 25,53 35,41 C 44,30 49,20 60,20 Z M 60,30 C 67,30 72,40 78,48 C 86,59 87,65 79,73 C 72,81 65,87 59,87 C 51,87 43,80 36,73 C 28,65 33,56 41,47 C 49,37 53,30 60,30 Z';
const detailPath3 =
  'M 86,76 C 78,86 68,96 59,96 C 48,96 37,86 29,76 L 36,73 C 43,80 51,87 59,87 C 65,87 72,81 79,73 Z';
const detailPath4 = 'M 57,57 L 63,57 L 60,168 L 56,168 Z';
const detailPath5 = 'M 55,76 L 65,76 L 60,168 L 56,168 Z';
const detailPath6 =
  'M 60,12 C 66,12 71,23 80,32 C 90,42 94,52 90,64 C 85,77 71,91 60,94 C 48,93 35,80 29,65 C 24,52 29,42 40,31 C 49,22 54,12 60,12 Z';
const detailPath7 =
  'M 60,24 C 65,24 70,33 77,40 C 85,49 86,57 82,66 C 76,77 66,84 60,85 C 52,84 42,76 36,65 C 32,56 35,48 44,39 C 51,31 55,24 60,24 Z';
const detailPath8 = 'M 40,78 Q 60,94 80,78 L 70,99 L 50,99 Z';
const detailPath9 = 'M 45,94 L 75,94 L 69,192 Q 60,206 51,192 Z';
const detailPath10 = 'M 36,76 Q 60,91 84,76 C 76,86 68,92 60,94 C 50,93 42,85 36,76 Z';
const detailPath11 = 'M 32,73 Q 60,92 88,73 L 83,88 Q 60,105 37,88 Z';
export const tooth83Geometry: ToothGeometry = {
  TOOTH_X,
  LABEL_X,
  LABEL_Y,
  TOP_Y,
  COMMON_Y,
  TOOTH_TILT_DEG,
  COMMON_SCALE_X,
  COMMON_SCALE_Y,
  COMMON_OFFSET_X,
  COMMON_OFFSET_Y,
  TOP_SCALE,
  TOP_OFFSET_X,
  TOP_OFFSET_Y,
  OCCLUSAL_CONTOUR,
  OCCLUSAL_INNER_FIELD,
  OCCLUSAL_ZONES,
  FISSURE_PATHS,
  LATERAL_CROWN_CONTOUR,
  FUSED_ROOTS_CONTOUR,
  ROOT_PULP_CONTOUR,
  CROWN_DISCOLORATION_CONTOUR,
  LATERAL_RIDGE_PATHS,
  LATERAL_ZONES,
  PULP_CHAMBER_CONTOUR,
  commonTransform,
  topTransform,
  detailPath1,
  detailPath2,
  detailPath3,
  detailPath4,
  detailPath5,
  detailPath6,
  detailPath7,
  detailPath8,
  detailPath9,
  detailPath10,
  detailPath11,
  rootApices: [{ x: 57, y: 207 }],
  canalDirection: 'down' as 'down' | 'up',
};
