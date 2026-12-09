import type { ToothZone, ToothGeometry } from './tooth48';

const TOOTH_X = 801;
const LABEL_X = 852;
const LABEL_Y = 817;
const TOP_Y = 928;
const COMMON_Y = 1134;
const TOOTH_TILT_DEG = 5.5;

const COMMON_SCALE_X = 1.22;
const COMMON_SCALE_Y = 1.45;
const COMMON_OFFSET_X = -6;
const COMMON_OFFSET_Y = 0;

const TOP_SCALE = 1.26;
const TOP_OFFSET_X = 15;
const TOP_OFFSET_Y = 0;

const OCCLUSAL_CONTOUR =
  'M 60,17 C 69,18 78,29 84,43 C 90,57 89,72 82,85 C 76,95 68,100 60,101 C 52,100 44,95 38,85 C 31,72 30,57 36,43 C 42,29 51,18 60,17 Z';

const OCCLUSAL_INNER_FIELD =
  'M 60,27 C 67,28 74,36 78,47 C 82,57 81,69 76,78 C 72,86 66,91 60,92 C 54,91 48,86 44,78 C 39,69 38,57 42,47 C 46,36 53,28 60,27 Z';

const FISSURE_PATHS = ['M 60,38 C 65,48 67,58 65,68', 'M 60,38 C 55,48 53,58 55,68'];

const OCCLUSAL_ZONES: { key: ToothZone; d: string; className: string }[] = [
  {
    key: 'top',
    className: 'caries-top',
    d: 'M 60,24 C 67,24 74,32 79,44 L 69,49 C 66,42 63,39 60,39 Z M 60,24 C 53,24 46,32 41,44 L 51,49 C 54,42 57,39 60,39 Z',
  },
  {
    key: 'right',
    className: 'caries-right',
    d: 'M 79,44 C 84,55 85,68 80,79 L 70,71 C 73,63 73,55 69,49 Z',
  },
  {
    key: 'bottom',
    className: 'caries-bottom',
    d: 'M 80,79 C 75,89 68,94 60,94 L 60,77 C 64,77 67,75 70,71 Z M 40,79 C 45,89 52,94 60,94 L 60,77 C 56,77 53,75 50,71 Z',
  },
  {
    key: 'center',
    className: 'caries-center',
    d: 'M 60,39 C 63,39 66,42 69,49 C 73,55 73,63 70,71 C 67,75 64,77 60,77 Z M 60,39 C 57,39 54,42 51,49 C 47,55 47,63 50,71 C 53,75 56,77 60,77 Z',
  },
  {
    key: 'left',
    className: 'caries-left',
    d: 'M 41,44 C 36,55 35,68 40,79 L 50,71 C 47,63 47,55 51,49 Z',
  },
];

const LATERAL_CROWN_CONTOUR =
  'M 27,45 C 31,31 40,20 52,13 C 57,10 61,11 65,16 C 75,26 87,34 93,47 C 97,58 96,69 92,79 L 88,86 C 71,92 49,92 32,86 L 27,79 C 22,68 21,56 27,45 Z';

const FUSED_ROOTS_CONTOUR =
  'M 32,84 C 32,106 33,129 35,152 C 37,179 40,204 48,220 C 51,226 55,230 59,229 C 64,228 67,222 69,213 C 74,190 76,164 78,139 C 80,116 84,99 88,84 Z';

const ROOT_PULP_CONTOUR =
  'M 52,47 C 56,43 64,43 68,47 L 66,85 C 64,119 63,159 61,196 C 60,211 59,216 57,216 C 55,215 54,210 54,197 L 53,85 Z';

const LATERAL_RIDGE_PATHS = ['M 58,16 C 57,31 59,48 59,71', 'M 27,79 C 48,88 72,88 92,79'];

const LATERAL_ZONES: { key: Exclude<ToothZone, 'top'>; d: string; className: string }[] = [
  {
    key: 'left',
    className: 'caries-left',
    d: 'M 21,42 C 17,54 18,67 23,79 L 36,72 C 33,61 33,49 37,38 Z',
  },
  {
    key: 'right',
    className: 'caries-right',
    d: 'M 98,44 C 102,55 103,68 97,79 L 84,72 C 87,61 87,49 82,38 Z',
  },
  {
    key: 'center',
    className: 'caries-center',
    d: 'M 37,38 C 48,27 71,27 82,38 L 84,72 C 68,77 52,77 36,72 Z',
  },
  {
    key: 'bottom',
    className: 'caries-bottom',
    d: 'M 23,79 C 43,88 77,88 97,79 L 92,87 C 72,94 48,94 28,87 Z',
  },
];

const CROWN_DISCOLORATION_CONTOUR =
  'M 34,45 C 39,31 51,21 58,19 C 70,28 82,37 86,49 L 83,76 C 69,85 51,85 37,76 Z';
const PULP_CHAMBER_CONTOUR = 'M 52,47 C 56,43 64,43 68,47 L 66,85 L 53,85 Z';
const commonTransform = `translate(${TOOTH_X + COMMON_OFFSET_X}, ${COMMON_Y + COMMON_OFFSET_Y}) rotate(${TOOTH_TILT_DEG} 60 110) translate(60, 110) scale(${COMMON_SCALE_X}, ${COMMON_SCALE_Y}) translate(-60, -110)`;
const topTransform = `translate(${TOOTH_X + TOP_OFFSET_X}, ${TOP_Y + TOP_OFFSET_Y}) rotate(${TOOTH_TILT_DEG} 60 60) translate(60, 60) scale(${TOP_SCALE}) translate(-60, -60)`;
const detailPath1 = 'M 48,60 L 72,60 M 60,48 L 60,72 M 51,51 L 69,69 M 69,51 L 51,69';
const detailPath2 = OCCLUSAL_CONTOUR + ' ' + OCCLUSAL_INNER_FIELD;
const detailPath3 =
  'M 36,43 C 30,57 31,72 38,85 C 44,95 52,100 60,101 C 68,100 76,95 82,85 C 89,72 90,57 84,43 L 78,47 C 82,57 81,69 76,78 C 72,86 66,91 60,92 C 54,91 48,86 44,78 C 39,69 38,57 42,47 Z';
const detailPath4 = 'M 56,56 L 64,56 L 61,176 L 58,176 Z';
const detailPath5 = 'M 55,74 L 65,74 L 61,176 L 58,176 Z';
const detailPath6 = LATERAL_CROWN_CONTOUR;
const detailPath7 = LATERAL_CROWN_CONTOUR;
const detailPath8 = 'M 28,80 L 92,80 L 77,98 L 43,98 Z';
const detailPath9 = 'M 45,94 L 75,94 L 70,202 C 68,212 52,212 50,202 Z';
const detailPath10 = 'M 33,79 C 49,87 71,87 87,79 L 85,86 C 70,92 50,92 35,86 Z';
const detailPath11 = 'M 23,72 C 46,84 74,84 97,72 L 94,92 C 74,101 46,101 26,92 Z';
export const tooth43Geometry: ToothGeometry = {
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
  rootApices: [{ x: 58, y: 229 }],
  canalDirection: 'down' as 'down' | 'up',
};
