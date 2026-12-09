import type { ToothZone, ToothGeometry } from './tooth48';

// ============================================================================
// ПОЗИЦИОНИРОВАНИЕ, РАЗМЕР И СДВИГ (47-й зуб)
// ============================================================================

const TOOTH_X = 285;
const LABEL_X = 389;
const LABEL_Y = 817;
const TOP_Y = 890;
const COMMON_Y = 1099;

const TOOTH_TILT_DEG = 11;

const COMMON_SCALE_X = 1.6;
const COMMON_SCALE_Y = 1.6;
const COMMON_OFFSET_X = 8;
const COMMON_OFFSET_Y = 10;

// виравнивание и масштаб вид сверху
const TOP_SCALE = 1.7;
const TOP_OFFSET_X = 60;
const TOP_OFFSET_Y = 20;

const OCCLUSAL_CONTOUR =
  'M 24,24 C 32,18 43,18 51,20 C 57,22 63,22 69,20 C 78,18 88,20 95,27 L 98,53 C 100,61 99,73 94,82 C 89,90 81,95 71,96 C 65,98 59,98 53,96 C 43,98 33,95 26,88 L 20,67 C 18,58 19,43 20,34 C 20,30 21,27 24,24 Z';

const OCCLUSAL_INNER_FIELD =
  'M 31,31 C 38,27 46,27 52,29 C 57,31 63,31 68,29 C 76,27 84,29 89,35 L 91,54 C 93,61 91,70 87,77 C 82,83 75,87 68,87 C 63,89 57,89 52,87 C 44,89 36,86 31,81 L 27,64 C 26,57 27,45 27,38 C 27,35 29,33 31,31 Z';

const FISSURE_PATHS = [
  'M 31,59 C 40,57 49,60 60,60 C 71,60 80,57 89,59',
  'M 60,31 C 58,41 61,50 60,60 C 59,70 62,79 60,89',
];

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

const LATERAL_CROWN_CONTOUR =
  'M 18,26 C 24,16 38,13 50,17 C 56,21 63,21 69,17 C 81,13 95,16 101,26 C 106,38 105,53 101,66 L 96,80 C 75,89 45,89 24,80 L 19,67 C 15,53 13,38 18,26 Z';

const FUSED_ROOTS_CONTOUR =
  'M 24,79 C 25,99 27,120 29,140 C 31,159 34,175 40,182 C 45,188 50,185 54,177 C 58,164 59,143 60,119 C 62,143 64,165 68,177 C 72,187 78,190 83,184 C 90,176 92,160 93,141 C 95,119 96,98 96,79 Z';

const ROOT_PULP_CONTOUR =
  'M 40,53 C 49,48 71,48 80,53 L 77,80 C 73,84 68,85 63,82 L 66,153 L 62,161 L 59,111 L 55,161 L 51,153 L 54,82 C 49,85 44,84 40,80 Z';

const LATERAL_RIDGE_PATHS = [
  'M 41,18 C 43,31 43,43 45,57',
  'M 77,18 C 75,31 75,43 74,57',
  'M 23,67 C 45,77 75,77 97,67',
];

const LATERAL_ZONES: { key: Exclude<ToothZone, 'top'>; d: string; className: string }[] = [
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


// New inner crown field, aligned to the existing 47 crown.
const CROWN_DISCOLORATION_CONTOUR =
  'M 25,38 C 36,30 49,32 60,35 C 71,32 85,30 95,38 L 92,69 C 74,79 46,79 28,69 Z';
const PULP_CHAMBER_CONTOUR =
  'M 40,53 C 49,48 71,48 80,53 L 77,80 C 73,84 68,85 63,82 L 54,82 C 49,85 44,84 40,80 Z';
const commonTransform = `translate(${TOOTH_X + COMMON_OFFSET_X}, ${COMMON_Y + COMMON_OFFSET_Y}) rotate(${TOOTH_TILT_DEG} 60 98) translate(60, 98) scale(${COMMON_SCALE_X}, ${COMMON_SCALE_Y}) translate(-60, -98)`;
const topTransform = `translate(${TOOTH_X + TOP_OFFSET_X}, ${TOP_Y + TOP_OFFSET_Y}) rotate(${TOOTH_TILT_DEG} 60 60) translate(60, 60) scale(${TOP_SCALE}) translate(-60, -60)`;
const detailPath1 = 'M 48,60 L 72,60 M 60,48 L 60,72 M 51,51 L 69,69 M 69,51 L 51,69';
const detailPath2 =
  'M 18,12 C 40,2 80,2 102,12 C 115,32 114,50 116,60 C 114,70 115,88 102,108 C 80,118 40,118 18,108 C 5,88 6,70 4,60 C 6,50 5,32 18,12 Z M 26,18 C 14,29 16,47 12,60 C 16,73 14,91 26,102 C 38,111 51,106 60,108 C 69,106 82,111 94,102 C 106,91 104,73 108,60 C 104,47 106,29 94,18 C 82,9 69,14 60,12 C 51,14 38,9 26,18 Z';
const detailPath3 = 'M 15,86 C 36,112 84,112 105,86 L 97,79 C 78,100 42,100 23,79 Z';
const detailPath4 = 'M 47,64 L 53,65 L 46,146 L 41,145 Z';
const detailPath5 = 'M 47,76 L 55,76 L 46,146 L 41,145 Z';
const detailPath6 = LATERAL_CROWN_CONTOUR;
const detailPath7 = LATERAL_CROWN_CONTOUR;
const detailPath8 = 'M 24,78 L 96,78 L 80,96 L 40,96 Z';
const detailPath9 = 'M 42,92 L 78,92 L 72,168 C 70,176 50,176 48,168 Z';
const detailPath10 = 'M 23,72 C 44,82 76,82 97,72 L 94,82 C 75,91 45,91 26,82 Z';
const detailPath11 = 'M 17,70 C 42,82 78,82 103,70 L 100,90 C 76,100 44,100 20,90 Z';
export const tooth47Geometry: ToothGeometry = {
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
    { x: 46, y: 185 },
    { x: 77, y: 187 },
  ],
  canalDirection: 'down' as 'down' | 'up',
};
