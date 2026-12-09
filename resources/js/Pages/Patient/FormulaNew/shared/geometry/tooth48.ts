export type ToothZone = 'center' | 'top' | 'bottom' | 'left' | 'right';

// ============================================================================
// ПОЗИЦИОНИРОВАНИЕ, РАЗМЕР И СДВИГ (48-й зуб)
// ============================================================================
const TOOTH_X = 155;
const LABEL_X = 255;
const LABEL_Y = 817;
const TOP_Y = 875;
const COMMON_Y = 1035;

const TOOTH_TILT_DEG = 11;

const COMMON_SCALE_X = 1.6; // ширина бокового вида (1 = базовый размер)
const COMMON_SCALE_Y = 1.45; // высота бокового вида
const COMMON_OFFSET_X = 10; // горизонтальный сдвиг бокового вида (px)
const COMMON_OFFSET_Y = 29; // вертикальный сдвиг бокового вида (px)

const TOP_SCALE = 1.45; // масштаб верхнего вида
const TOP_OFFSET_X = 50; // горизонтальный сдвиг верхнего вида (px)
const TOP_OFFSET_Y = 10; // вертикальный сдвиг верхнего вида (px)

const OCCLUSAL_CONTOUR =
  'M 23,27 C 31,17 43,13 54,16 C 63,13 78,15 88,22 C 99,30 102,43 100,55 C 104,67 101,81 92,92 C 83,103 69,107 57,104 C 46,108 32,104 23,95 C 15,87 16,73 13,62 C 16,51 14,38 23,27 Z';

const OCCLUSAL_INNER_FIELD =
  'M 30,33 C 38,25 47,24 55,27 C 63,24 75,26 83,32 C 91,39 92,49 90,59 C 94,69 90,79 83,86 C 76,94 65,96 57,93 C 48,97 37,93 30,85 C 24,78 26,69 23,61 C 26,51 23,40 30,33 Z';

const OCCLUSAL_ZONES: { key: ToothZone; d: string; className: string }[] = [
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

const FISSURE_PATHS = [
  'M 27,58 C 34,55 39,58 44,61 C 49,64 53,62 57,59 C 62,57 66,59 70,62 C 76,66 82,62 87,57',
  'M 55,30 C 52,38 57,44 55,50 C 53,55 54,58 57,59',
  'M 57,59 C 60,67 56,74 59,81 C 60,85 60,88 59,91',
  'M 44,61 C 41,56 37,52 33,49',
  'M 70,62 C 76,65 80,69 82,74',
  'M 57,59 C 62,54 66,49 67,43',
];

const LATERAL_CROWN_CONTOUR =
  'M 17,26 C 23,16 34,11 44,14 C 51,17 55,22 59,20 C 65,16 70,12 78,13 C 87,14 94,18 99,25 C 104,33 105,43 102,52 C 101,61 98,68 94,76 L 90,82 C 73,90 49,89 28,82 L 21,75 C 16,66 13,57 14,48 C 14,39 12,32 17,26 Z';

const FUSED_ROOTS_CONTOUR =
  'M 27,79 C 28,98 29,116 31,133 C 33,153 35,169 40,178 C 45,187 52,188 57,180 C 61,174 62,162 63,149 C 65,163 67,175 72,181 C 78,187 85,183 88,174 C 92,161 91,141 92,122 L 94,79 Z';

const ROOT_PULP_CONTOUR =
  'M 38,52 C 47,47 72,47 81,52 L 78,76 C 74,81 68,83 63,81 L 66,143 C 68,158 67,170 64,175 L 60,176 L 58,114 L 54,176 L 49,175 C 46,169 46,158 48,144 L 53,81 C 47,83 42,81 38,76 Z';

const CROWN_DISCOLORATION_CONTOUR =
  'M 24,44 C 34,37 48,36 60,38 C 72,36 86,37 96,44 L 93,71 C 82,76 69,75 60,72 C 51,75 38,76 27,71 Z';

const LATERAL_RIDGE_PATHS = [
  'M 25,35 C 35,30 45,31 54,36',
  'M 62,35 C 71,29 82,31 91,36',
  'M 54,36 C 57,40 60,41 64,36',
];

const LATERAL_ZONES: { key: ToothZone; d: string; className: string }[] = [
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
const PULP_CHAMBER_CONTOUR =
  'M 38,52 C 47,47 72,47 81,52 L 78,76 C 74,81 68,83 63,81 L 53,81 C 47,83 42,81 38,76 Z';

const commonTransform = `translate(${TOOTH_X + COMMON_OFFSET_X}, ${COMMON_Y + COMMON_OFFSET_Y}) rotate(${TOOTH_TILT_DEG} 60 65) translate(60, 65) scale(${COMMON_SCALE_X}, ${COMMON_SCALE_Y}) translate(-60, -65)`;
const topTransform = `translate(${TOOTH_X + TOP_OFFSET_X}, ${TOP_Y + TOP_OFFSET_Y}) rotate(${TOOTH_TILT_DEG} 60 60) translate(60, 60) scale(${TOP_SCALE}) translate(-60, -60)`;

const detailPath1 = 'M 48,60 L 72,60 M 60,48 L 60,72 M 51,51 L 69,69 M 69,51 L 51,69';
const detailPath2 =
  'M 18,12 C 40,2 80,2 102,12 C 115,32 114,50 116,60 C 114,70 115,88 102,108 C 80,118 40,118 18,108 C 5,88 6,70 4,60 C 6,50 5,32 18,12 Z M 26,18 C 14,29 16,47 12,60 C 16,73 14,91 26,102 C 38,111 51,106 60,108 C 69,106 82,111 94,102 C 106,91 104,73 108,60 C 104,47 106,29 94,18 C 82,9 69,14 60,12 C 51,14 38,9 26,18 Z';
const detailPath3 = 'M 15,86 C 36,112 84,112 105,86 L 97,79 C 78,100 42,100 23,79 Z';
const detailPath4 = 'M 46,64 L 52,65 L 45,144 L 40,143 Z';
const detailPath5 = 'M 46,76 L 54,76 L 45,144 L 40,143 Z';
const detailPath6 = 'M 24,22 C 42,14 78,14 96,22 L 97,78 C 76,88 44,88 23,78 Z';
const detailPath7 = 'M 26,20 C 44,12 76,12 94,20 L 96,76 C 74,86 46,86 24,76 Z';
const detailPath8 = 'M 24,76 L 96,76 L 80,94 L 40,94 Z';
const detailPath9 = 'M 42,90 L 78,90 L 72,166 C 70,174 50,174 48,166 Z';
const detailPath10 = 'M 23,72 C 44,82 76,82 97,72 L 94,82 C 75,91 45,91 26,82 Z';
const detailPath11 = 'M 17,70 C 42,82 78,82 103,70 L 100,90 C 76,100 44,100 20,90 Z';
export const tooth48Geometry = {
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
    { x: 49, y: 181 },
    { x: 80, y: 181 },
  ],
  canalDirection: 'down' as 'down' | 'up',
};
export type ToothGeometry = typeof tooth48Geometry;
