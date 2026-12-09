import type { ToothZone, ToothGeometry } from './tooth48';

const TOOTH_X = 954;
const LABEL_X = 995.49;
const LABEL_Y = 817;
const TOP_Y = 921;
const COMMON_Y = 1122;
const TOOTH_TILT_DEG = 1;

const COMMON_SCALE_X = 1.04;
const COMMON_SCALE_Y = 1.04;
const COMMON_OFFSET_X = -3;
const COMMON_OFFSET_Y = 0;

const TOP_SCALE = 1.06;
const TOP_OFFSET_X = 0;
const TOP_OFFSET_Y = 0;

const OCCLUSAL_CONTOUR =
  'M 60,36 C 67,36 73,40 79,47 C 85,54 92,58 93,63 C 94,68 90,72 83,75 C 75,78 68,79 60,79 C 52,79 45,78 37,75 C 30,72 26,68 27,63 C 28,58 35,54 41,47 C 47,40 53,36 60,36 Z';

const OCCLUSAL_INNER_FIELD =
  'M 60,44 C 66,44 70,47 75,52 C 79,57 83,60 84,63 C 85,66 82,69 77,71 C 71,73 66,74 60,74 C 54,74 49,73 43,71 C 38,69 35,66 36,63 C 37,60 41,57 45,52 C 50,47 54,44 60,44 Z';

const FISSURE_PATHS = [] as string[];

const OCCLUSAL_ZONES: { key: ToothZone; d: string; className: string }[] = [
  {
    key: 'top',
    className: 'caries-top',
    d: 'M 60,44 C 66,44 70,47 75,52 L 68,58 C 65,55.5 63,55 60,55 C 57,55 55,55.5 52,58 L 45,52 C 50,47 54,44 60,44 Z',
  },
  {
    key: 'right',
    className: 'caries-right',
    d: 'M 75,52 C 79,57 83,60 84,63 C 84.5,65 83.5,67 81,69 L 72,63.5 C 73,60.5 72.5,56.5 68,58 Z',
  },
  {
    key: 'left',
    className: 'caries-left',
    d: 'M 45,52 C 41,57 37,60 36,63 C 35.5,65 36.5,67 39,69 L 48,63.5 C 47,60.5 47.5,56.5 52,58 Z',
  },
  {
    key: 'bottom',
    className: 'caries-bottom',
    d: 'M 81,69 C 79,70 78,70.6 77,71 C 71,73 66,74 60,74 C 54,74 49,73 43,71 C 42,70.6 41,70 39,69 L 48,63.5 C 51,65.5 55,66 60,66 C 65,66 69,65.5 72,63.5 Z',
  },
  {
    key: 'center',
    className: 'caries-center',
    d: 'M 60,55 C 63,55 65,55.5 68,58 C 72.5,56.5 73,60.5 72,63.5 C 69,65.5 65,66 60,66 C 55,66 51,65.5 48,63.5 C 47,60.5 47.5,56.5 52,58 C 55,55.5 57,55 60,55 Z',
  },
];

const LATERAL_CROWN_CONTOUR =
  'M 32,4 C 46,4 66,4 89,4.5 C 92,5 94,7 94,10 C 95,26 94.5,43 92,59 C 90,72 86,85 82,96 C 79,105 75,112 67,116 C 59,120 49,120 42,115 C 36,111 33,105 31,98 C 28,83 27,65 28,46 C 28.5,32 29.5,18 32,4 Z';

const FUSED_ROOTS_CONTOUR =
  'M 31,98 C 33,105 36,111 42,115 C 49,120 59,120 67,116 C 75,112 79,105 82,96 C 80,116 77,145 74,176 C 71,203 68,224 63,236 C 60,242 56,244 52,243 C 48,242 46,237 45,228 C 43,204 41,175 39,148 C 36,127 33,110 31,98 Z';

const ROOT_PULP_CONTOUR = 'M 55,58 C 58,56 64,56 67,58 L 64,98 L 58,220 L 54,220 L 56,98 Z';

const LATERAL_RIDGE_PATHS = [] as string[];

const LATERAL_ZONES: { key: Exclude<ToothZone, 'top'>; d: string; className: string }[] = [
  {
    key: 'left',
    className: 'caries-left',
    d: 'M 32,4 L 47,4 C 46,25 44,54 40,78 C 38,85 35,90 30,93 C 28,76 27.5,56 28.5,36 C 29,24 30,13 32,4 Z',
  },
  {
    key: 'center',
    className: 'caries-center',
    d: 'M 47,4 L 75,4 C 74,28 73,56 72,82 C 71.5,91 72.5,96 76,101 C 73,109 69,114 62,117 C 54,120 45,118 39,112 C 34,107 31,101 30,93 C 35,90 38,85 40,78 C 44,54 46,25 47,4 Z',
  },
  {
    key: 'right',
    className: 'caries-right',
    d: 'M 75,4 L 89,4.5 C 92,5 94,7 94,10 C 95,27 94,47 91,68 C 89.5,80 87,91 83,101 C 79,96 77.5,91 78,82 C 79,56 80,28 75,4 Z',
  },
];

const CROWN_DISCOLORATION_CONTOUR =
  'M 37,12 L 86,12 C 89,35 86,70 77,97 C 71,111 54,117 44,107 C 34,95 31,55 37,12 Z';
const PULP_CHAMBER_CONTOUR = 'M 55,58 C 58,56 64,56 67,58 L 64,98 L 56,98 Z';
const commonTransform = `translate(${TOOTH_X + COMMON_OFFSET_X}, ${COMMON_Y + COMMON_OFFSET_Y}) rotate(${TOOTH_TILT_DEG} 60 125) translate(60, 125) scale(${COMMON_SCALE_X}, ${COMMON_SCALE_Y}) translate(-60, -125)`;
const topTransform = `translate(${TOOTH_X + TOP_OFFSET_X}, ${TOP_Y + TOP_OFFSET_Y}) rotate(${TOOTH_TILT_DEG} 60 60) translate(60, 60) scale(${TOP_SCALE}) translate(-60, -60)`;
const detailPath1 = 'M 52,60 L 68,60 M 60,52 L 60,68';
const detailPath2 = OCCLUSAL_CONTOUR + ' ' + OCCLUSAL_INNER_FIELD;
const detailPath3 = OCCLUSAL_CONTOUR;
const detailPath4 = 'M 56,64 L 65,64 L 59,188 L 55,188 Z';
const detailPath5 = 'M 55,96 L 66,96 L 59,188 L 55,188 Z';
const detailPath6 = LATERAL_CROWN_CONTOUR;
const detailPath7 = LATERAL_CROWN_CONTOUR;
const detailPath8 = 'M 31,96 L 82,96 L 70,116 L 44,116 Z';
const detailPath9 = 'M 44,114 L 72,114 L 65,226 C 63,236 51,236 49,226 Z';
const detailPath10 = 'M 36,93 C 49,101 65,101 78,93 L 76,102 C 64,109 48,109 37,100 Z';
const detailPath11 = 'M 28,84 C 47,96 67,96 86,84 L 83,108 C 65,119 47,119 30,106 Z';
export const tooth41Geometry: ToothGeometry = {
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
  rootApices: [{ x: 54, y: 243 }],
  canalDirection: 'down' as 'down' | 'up',
};
