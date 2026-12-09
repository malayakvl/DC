import type { ToothZone, ToothGeometry } from './tooth48';

const TOOTH_X = 888;
const LABEL_X = 929;
const LABEL_Y = 817;
const TOP_Y = 923;
const COMMON_Y = 1122;
const TOOTH_TILT_DEG = 2;

const COMMON_SCALE_X = 1.04;
const COMMON_SCALE_Y = 1.04;
const COMMON_OFFSET_X = -7;
const COMMON_OFFSET_Y = 0;

const TOP_SCALE = 1.06;
const TOP_OFFSET_X = -4;
const TOP_OFFSET_Y = 0;

const OCCLUSAL_CONTOUR =
  'M 60,36 C 67,36 74,40 81,47 C 87,53 93,57 94,62 C 95,67 91,71 84,74 C 76,77 68,78 60,78 C 52,78 44,77 36,74 C 29,71 25,67 26,62 C 27,57 33,53 39,47 C 46,40 53,36 60,36 Z';

const OCCLUSAL_INNER_FIELD =
  'M 60,44 C 66,44 71,47 76,52 C 80,56 84,59 85,62 C 86,65 83,68 78,70 C 72,72 66,73 60,73 C 54,73 48,72 42,70 C 37,68 34,65 35,62 C 36,59 40,56 44,52 C 49,47 54,44 60,44 Z';

const FISSURE_PATHS = [] as string[];

const OCCLUSAL_ZONES: { key: ToothZone; d: string; className: string }[] = [
  {
    key: 'top',
    className: 'caries-top',
    d: 'M 60,44 C 66,44 71,47 76,52 L 69,58 C 66,55.5 63,55 60,55 C 57,55 54,55.5 51,58 L 44,52 C 49,47 54,44 60,44 Z',
  },
  {
    key: 'right',
    className: 'caries-right',
    d: 'M 76,52 C 80,56 84,59 85,62 C 86,65 83,68 78,70 L 73,63 C 74,60 73.5,56 69,58 Z',
  },
  {
    key: 'bottom',
    className: 'caries-bottom',
    d: 'M 78,70 C 72,72 66,73 60,73 C 54,73 48,72 42,70 C 37,68 34,65 35,62 L 47,63 C 51,65 55,65.5 60,65.5 C 65,65.5 69,65 73,63 Z',
  },
  {
    key: 'left',
    className: 'caries-left',
    d: 'M 44,52 C 40,56 36,59 35,62 C 34,65 37,68 42,70 L 47,63 C 46,60 46.5,56 51,58 Z',
  },
  {
    key: 'center',
    className: 'caries-center',
    d: 'M 51,58 C 54,55.5 57,55 60,55 C 63,55 66,55.5 69,58 C 73.5,56 74,60 73,63 C 69,65 65,65.5 60,65.5 C 55,65.5 51,65 47,63 C 46,60 46.5,56 51,58 Z',
  },
];

const LATERAL_CROWN_CONTOUR =
  'M 31,4 C 45,4 65,4 88,4.5 C 91,5 93,7 93,10 C 94,25 93.5,42 91,58 C 89,71 85,84 81,95 C 78,104 74,111 66,115 C 58,119 48,119 41,114 C 35,110 32,104 30,97 C 27,82 26,64 27,45 C 27.5,31 28.5,17 31,4 Z';

const FUSED_ROOTS_CONTOUR =
  'M 30,97 C 32,104 35,110 41,114 C 48,119 58,119 66,115 C 74,111 78,104 81,95 C 79,115 76,145 73,178 C 70,206 67,228 62,240 C 59,246 55,248 51,247 C 47,246 45,241 44,232 C 42,208 40,178 38,150 C 35,128 32,110 30,97 Z';

const ROOT_PULP_CONTOUR = 'M 54,58 C 57,56 63,56 66,58 L 63,98 L 57,224 L 53,224 L 55,98 Z';

const LATERAL_RIDGE_PATHS = [] as string[];

const LATERAL_ZONES: { key: Exclude<ToothZone, 'top'>; d: string; className: string }[] = [
  {
    key: 'left',
    className: 'caries-left',
    d: 'M 31,4 L 46,4 C 45,25 43,54 39,78 C 37,85 34,90 29,93 C 27,76 26.5,56 27.5,36 C 28,24 29,13 31,4 Z',
  },
  {
    key: 'center',
    className: 'caries-center',
    d: 'M 46,4 L 74,4 C 73,28 72,56 71,82 C 70.5,91 71.5,96 75,101 C 72,109 68,114 61,117 C 53,120 44,118 38,112 C 33,107 30,101 29,93 C 34,90 37,85 39,78 C 43,54 45,25 46,4 Z',
  },
  {
    key: 'right',
    className: 'caries-right',
    d: 'M 74,4 L 88,4.5 C 91,5 93,7 93,10 C 94,27 93,47 90,68 C 88.5,80 86,91 82,101 C 78,96 76.5,91 77,82 C 78,56 79,28 74,4 Z',
  },
];

const CROWN_DISCOLORATION_CONTOUR =
  'M 36,12 L 85,12 C 88,35 85,70 76,96 C 70,110 53,116 43,106 C 33,94 30,55 36,12 Z';
const PULP_CHAMBER_CONTOUR = 'M 54,58 C 57,56 63,56 66,58 L 63,98 L 55,98 Z';
const commonTransform = `translate(${TOOTH_X + COMMON_OFFSET_X}, ${COMMON_Y + COMMON_OFFSET_Y}) rotate(${TOOTH_TILT_DEG} 60 125) translate(60, 125) scale(${COMMON_SCALE_X}, ${COMMON_SCALE_Y}) translate(-60, -125)`;
const topTransform = `translate(${TOOTH_X + TOP_OFFSET_X}, ${TOP_Y + TOP_OFFSET_Y}) rotate(${TOOTH_TILT_DEG} 60 60) translate(60, 60) scale(${TOP_SCALE}) translate(-60, -60)`;
const detailPath1 = 'M 52,60 L 68,60 M 60,52 L 60,68';
const detailPath2 = OCCLUSAL_CONTOUR + ' ' + OCCLUSAL_INNER_FIELD;
const detailPath3 = OCCLUSAL_CONTOUR;
const detailPath4 = 'M 55,64 L 64,64 L 58,192 L 54,192 Z';
const detailPath5 = 'M 54,96 L 65,96 L 58,192 L 54,192 Z';
const detailPath6 = LATERAL_CROWN_CONTOUR;
const detailPath7 = LATERAL_CROWN_CONTOUR;
const detailPath8 = 'M 30,96 L 81,96 L 69,116 L 43,116 Z';
const detailPath9 = 'M 43,114 L 71,114 L 64,230 C 62,240 50,240 48,230 Z';
const detailPath10 = 'M 35,93 C 48,101 64,101 77,93 L 75,102 C 63,109 47,109 36,100 Z';
const detailPath11 = 'M 27,84 C 46,96 66,96 85,84 L 82,108 C 64,119 46,119 29,106 Z';
export const tooth42Geometry: ToothGeometry = {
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
  rootApices: [{ x: 53, y: 247 }],
  canalDirection: 'down' as 'down' | 'up',
};
