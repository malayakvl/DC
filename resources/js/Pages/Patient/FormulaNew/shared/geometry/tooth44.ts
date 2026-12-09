import type { ToothZone, ToothGeometry } from './tooth48';

const TOOTH_X = 708;
const LABEL_X = 762;
const LABEL_Y = 817;
const TOP_Y = 924;
const COMMON_Y = 1138;
const TOOTH_TILT_DEG = 7;

const COMMON_SCALE_X = 1.24;
const COMMON_SCALE_Y = 1.68;
const COMMON_OFFSET_X = -16;
const COMMON_OFFSET_Y = 12;

const TOP_SCALE = 1.38;
const TOP_OFFSET_X = 18;
const TOP_OFFSET_Y = 0;

const OCCLUSAL_CONTOUR =
  'M 23,57 C 30,43 41,28 55,14 C 59,10 63,11 67,17 C 76,31 89,44 96,56 C 86,68 75,79 65,90 C 61,94 58,94 55,90 C 44,78 32,67 23,57 Z';

const OCCLUSAL_INNER_FIELD =
  'M 31,57 C 37,45 46,34 56,23 C 59,20 61,20 64,24 C 72,35 81,45 88,56 C 79,65 70,74 63,82 C 61,85 59,85 57,82 C 48,73 39,65 31,57 Z';

const FISSURE_PATHS = [
  'M 35,58 C 44,53 52,54 60,59 C 68,63 77,58 85,54',
  'M 60,59 C 57,48 58,37 60,27',
  'M 60,59 C 62,69 61,77 60,84',
];

const OCCLUSAL_ZONES: { key: ToothZone; d: string; className: string }[] = [
  {
    key: 'top',
    className: 'caries-top',
    d: 'M 37,31 C 46,24 54,25 60,25 C 66,25 74,24 83,31 L 72,42 C 65,40 55,40 48,42 Z',
  },
  {
    key: 'right',
    className: 'caries-right',
    d: 'M 83,31 C 90,39 90,51 88,61 L 74,58 C 75,51 75,46 72,42 Z',
  },
  {
    key: 'bottom',
    className: 'caries-bottom',
    d: 'M 88,61 C 86,74 78,86 66,91 C 62,92 58,92 54,91 L 56,75 C 63,76 68,74 74,58 Z',
  },
  {
    key: 'left',
    className: 'caries-left',
    d: 'M 37,31 L 48,42 C 45,46 45,51 46,58 L 32,61 C 30,51 30,39 37,31 Z',
  },
  {
    key: 'center',
    className: 'caries-center',
    d: 'M 48,42 C 55,40 65,40 72,42 C 75,46 75,51 74,58 C 68,74 63,76 56,75 L 46,58 C 45,51 45,46 48,42 Z',
  },
];

const LATERAL_CROWN_CONTOUR =
  'M 23,33 C 29,24 39,18 50,14 C 55,9 60,8 65,15 C 72,23 84,24 94,31 C 101,42 101,53 97,65 L 92,79 C 73,88 48,88 29,79 L 23,65 C 18,53 17,42 23,33 Z';

const FUSED_ROOTS_CONTOUR =
  'M 29,78 C 30,104 32,132 36,158 C 40,185 46,204 53,213 C 56,217 60,217 64,212 C 71,200 75,181 78,158 C 82,130 87,102 92,78 Z';

const ROOT_PULP_CONTOUR =
  'M 47,51 C 53,45 66,45 72,52 L 69,84 C 66,118 63,153 60,182 C 59,191 57,196 55,196 C 52,195 51,190 51,181 L 50,84 Z';

const LATERAL_RIDGE_PATHS = ['M 58,15 C 57,30 57,45 58,61', 'M 25,73 C 47,84 73,84 95,73'];

const LATERAL_ZONES: { key: Exclude<ToothZone, 'top'>; d: string; className: string }[] = [
  {
    key: 'left',
    className: 'caries-left',
    d: 'M 25,23 C 19,34 19,51 23,66 L 37,60 C 35,48 35,36 38,26 Z',
  },
  {
    key: 'right',
    className: 'caries-right',
    d: 'M 95,23 C 101,34 101,51 97,66 L 83,60 C 85,48 85,36 82,26 Z',
  },
  {
    key: 'center',
    className: 'caries-center',
    d: 'M 38,26 C 50,21 70,21 82,26 L 83,60 C 68,65 52,65 37,60 Z',
  },
  {
    key: 'bottom',
    className: 'caries-bottom',
    d: 'M 23,66 C 42,76 78,76 97,66 L 92,80 C 73,88 47,88 28,80 Z',
  },
];

const CROWN_DISCOLORATION_CONTOUR =
  'M 31,35 C 40,28 51,22 58,20 C 70,29 83,30 90,36 L 87,68 C 70,77 50,77 33,68 Z';
const PULP_CHAMBER_CONTOUR = 'M 47,51 C 53,45 66,45 72,52 L 69,84 L 50,84 Z';
const commonTransform = `translate(${TOOTH_X + COMMON_OFFSET_X}, ${COMMON_Y + COMMON_OFFSET_Y}) rotate(${TOOTH_TILT_DEG} 60 105) translate(60, 105) scale(${COMMON_SCALE_X}, ${COMMON_SCALE_Y}) translate(-60, -105)`;
const topTransform = `translate(${TOOTH_X + TOP_OFFSET_X}, ${TOP_Y + TOP_OFFSET_Y}) rotate(${TOOTH_TILT_DEG} 60 60) translate(60, 60) scale(${TOP_SCALE}) translate(-60, -60)`;
const detailPath1 = 'M 48,60 L 72,60 M 60,48 L 60,72 M 51,51 L 69,69 M 69,51 L 51,69';
const detailPath2 = OCCLUSAL_CONTOUR + ' ' + OCCLUSAL_INNER_FIELD;
const detailPath3 =
  'M 23,57 C 32,67 44,78 55,90 C 58,94 61,94 65,90 C 75,79 86,68 96,56 L 88,56 C 79,65 70,74 63,82 C 61,85 59,85 57,82 C 48,73 39,65 31,57 Z';
const detailPath4 = 'M 56,60 L 64,60 L 61,162 L 58,162 Z';
const detailPath5 = 'M 55,73 L 65,73 L 61,162 L 58,162 Z';
const detailPath6 = LATERAL_CROWN_CONTOUR;
const detailPath7 = LATERAL_CROWN_CONTOUR;
const detailPath8 = 'M 29,76 L 91,76 L 77,94 L 43,94 Z';
const detailPath9 = 'M 45,90 L 75,90 L 70,186 C 68,196 52,196 50,186 Z';
const detailPath10 = 'M 34,75 C 49,83 71,83 86,75 L 84,82 C 70,88 50,88 36,82 Z';
const detailPath11 = 'M 24,68 C 47,80 73,80 96,68 L 93,88 C 73,97 47,97 27,88 Z';
export const tooth44Geometry: ToothGeometry = {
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
  rootApices: [{ x: 58, y: 215 }],
  canalDirection: 'down' as 'down' | 'up',
};
