import type { ToothZone, ToothGeometry } from './tooth48';

// ============================================================================
// ПОЗИЦИОНИРОВАНИЕ, РАЗМЕР И СДВИГ (84-й зуб)
// ============================================================================
const TOOTH_X = 785;
const LABEL_X = 760;
const LABEL_Y = 842;
const TOP_Y = 940;
const COMMON_Y = 1100;

const TOOTH_TILT_DEG = 8;

const COMMON_SCALE_X = 0.86; // ширина бокового вида (1 = базовый размер)
const COMMON_SCALE_Y = 0.86; // высота бокового вида
const COMMON_OFFSET_X = -33; // горизонтальный сдвиг бокового вида (px)
const COMMON_OFFSET_Y = 0; // вертикальный сдвиг бокового вида (px)

const TOP_SCALE = 0.86; // масштаб верхнего вида
const TOP_OFFSET_X = -33; // горизонтальный сдвиг верхнего вида (px)
const TOP_OFFSET_Y = 0; // вертикальный сдвиг верхнего вида (px)

const OCCLUSAL_CONTOUR =
  'M 25,27 C 36,16 49,19 58,22 C 72,17 88,20 96,30 C 104,43 104,65 96,84 C 86,96 73,93 62,98 C 49,103 36,94 24,88 C 12,76 12,45 25,27 Z';

const OCCLUSAL_INNER_FIELD =
  'M 31,34 C 42,26 50,29 59,31 C 73,26 84,29 89,37 C 95,49 95,66 88,79 C 79,87 70,84 60,89 C 49,93 39,85 31,81 C 22,70 22,48 31,34 Z';

const OCCLUSAL_ZONES: { key: ToothZone; d: string; className: string }[] = [
  {
    key: 'top',
    className: 'caries-top',
    d: 'M 25,27 C 36,16 49,19 58,22 C 72,17 88,20 96,30 L 75,43 Q 60,38 45,43 Z',
  },
  {
    key: 'right',
    className: 'caries-right',
    d: 'M 96,30 C 104,43 104,65 96,84 L 75,75 Q 80,59 75,43 Z',
  },
  {
    key: 'bottom',
    className: 'caries-bottom',
    d: 'M 96,84 C 86,96 73,93 62,98 C 49,103 36,94 24,88 L 45,75 Q 60,82 75,75 Z',
  },
  {
    key: 'left',
    className: 'caries-left',
    d: 'M 24,88 C 12,76 12,45 25,27 L 45,43 Q 40,59 45,75 Z',
  },
  {
    key: 'center',
    className: 'caries-center',
    d: 'M 45,43 Q 60,38 75,43 Q 80,59 75,75 Q 60,82 45,75 Q 40,59 45,43 Z',
  },
];

const FISSURE_PATHS = [
  'M 30,56 Q 43,52 54,60 Q 66,65 87,55',
  'M 54,60 Q 58,46 56,34',
  'M 54,60 Q 60,73 59,86',
  'M 69,61 Q 78,68 82,75',
];

const LATERAL_CROWN_CONTOUR =
  'M 15,35 C 17,22 25,16 35,18 C 45,20 48,29 55,28 C 64,25 68,14 80,17 C 92,18 101,28 103,42 C 105,58 97,72 87,79 C 72,87 44,86 28,79 C 18,72 12,52 15,35 Z';

const FUSED_ROOTS_CONTOUR =
  'M 28,75 C 29,95 19,117 9,143 C 3,158 2,172 10,172 C 19,171 31,149 43,130 C 52,115 61,112 68,125 C 77,143 75,161 85,174 C 92,184 103,178 103,166 C 103,139 91,108 87,75 Z';

const ROOT_PULP_CONTOUR =
  'M 39,73 C 41,94 29,123 17,151 Q 12,164 10,168 Q 16,164 21,153 C 35,125 47,97 46,73 Z M 70,73 C 69,95 82,125 89,153 Q 94,169 95,174 Q 99,168 94,151 C 88,124 77,95 77,73 Z';

const CROWN_DISCOLORATION_CONTOUR =
  'M 26,43 C 35,35 45,37 55,41 C 65,38 75,32 88,40 C 95,47 93,62 85,70 C 71,78 45,77 32,70 C 25,64 23,51 26,43 Z';

const LATERAL_RIDGE_PATHS = ['M 27,33 Q 39,27 51,37', 'M 60,35 Q 76,25 89,34'];

const LATERAL_ZONES: { key: ToothZone; d: string; className: string }[] = [
  {
    key: 'left',
    className: 'caries-left',
    d: 'M 15,35 C 17,22 25,16 35,18 L 40,40 L 38,68 L 28,79 C 18,72 12,52 15,35 Z',
  },
  {
    key: 'top',
    className: 'caries-top',
    d: 'M 35,18 C 45,20 48,29 55,28 C 64,25 68,14 80,17 L 76,40 Q 58,48 40,40 Z',
  },
  {
    key: 'right',
    className: 'caries-right',
    d: 'M 80,17 C 92,18 101,28 103,42 C 105,58 97,72 87,79 L 78,68 L 76,40 Z',
  },
  { key: 'center', className: 'caries-center', d: 'M 40,40 Q 58,48 76,40 L 78,68 Q 58,75 38,68 Z' },
  {
    key: 'bottom',
    className: 'caries-bottom',
    d: 'M 28,79 L 38,68 Q 58,75 78,68 L 87,79 C 72,87 44,86 28,79 Z',
  },
];
const PULP_CHAMBER_CONTOUR = 'M 39,62 Q 46,52 55,60 Q 66,52 77,60 L 77,76 Q 58,83 39,76 Z';

const commonTransform = `translate(${TOOTH_X + COMMON_OFFSET_X}, ${COMMON_Y + COMMON_OFFSET_Y}) rotate(${TOOTH_TILT_DEG} 60 65) translate(60, 65) scale(${COMMON_SCALE_X}, ${COMMON_SCALE_Y}) translate(-60, -65)`;
const topTransform = `translate(${TOOTH_X + TOP_OFFSET_X}, ${TOP_Y + TOP_OFFSET_Y}) rotate(${TOOTH_TILT_DEG} 60 60) translate(60, 60) scale(${TOP_SCALE}) translate(-60, -60)`;

const detailPath1 = 'M 48,60 L 72,60 M 60,48 L 60,72 M 51,51 L 69,69 M 69,51 L 51,69';
const detailPath2 =
  'M 21,23 C 36,11 49,15 58,18 C 72,13 91,16 100,27 C 110,43 110,67 100,88 C 88,102 74,98 63,103 C 49,108 33,99 20,92 C 7,77 7,43 21,23 Z M 25,27 C 36,16 49,19 58,22 C 72,17 88,20 96,30 C 104,43 104,65 96,84 C 86,96 73,93 62,98 C 49,103 36,94 24,88 C 12,76 12,45 25,27 Z';
const detailPath3 =
  'M 24,88 C 36,94 49,103 62,98 C 73,93 86,96 96,84 L 88,79 C 79,87 70,84 60,89 C 49,93 39,85 31,81 Z';
const detailPath4 = 'M 39,67 L 46,69 Q 37,112 19,151 L 15,149 Q 32,108 39,67 Z';
const detailPath5 = 'M 39,73 L 46,73 Q 37,112 19,151 L 15,149 Q 32,108 39,73 Z';
const detailPath6 =
  'M 15,35 C 17,22 25,16 35,18 C 45,20 48,29 55,28 C 64,25 68,14 80,17 C 92,18 101,28 103,42 C 105,58 97,72 87,79 C 72,87 44,86 28,79 C 18,72 12,52 15,35 Z';
const detailPath7 = 'M 30,38 Q 58,29 87,38 L 87,76 Q 58,87 28,76 Z';
const detailPath8 = 'M 28,76 Q 58,87 87,76 L 76,94 L 44,94 Z';
const detailPath9 = 'M 42,90 L 78,90 L 72,166 C 70,174 50,174 48,166 Z';
const detailPath10 = 'M 23,72 Q 58,86 94,72 L 87,79 C 72,87 44,86 28,79 Z';
const detailPath11 = 'M 20,70 Q 58,85 98,70 L 92,87 Q 58,99 25,87 Z';
export const tooth84Geometry: ToothGeometry = {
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
  rootApices: [
    { x: 10, y: 169 },
    { x: 95, y: 174 },
  ],
  canalDirection: 'down' as 'down' | 'up',
};
