import type { ToothZone, ToothGeometry } from './tooth48';

const TOOTH_X = 585;
const LABEL_X = 665;
const LABEL_Y = 817;
const TOP_Y = 912;
const COMMON_Y = 1138;
const TOOTH_TILT_DEG = 7;

const COMMON_SCALE_X = 1.48;
const COMMON_SCALE_Y = 1.65;
const COMMON_OFFSET_X = -4;
const COMMON_OFFSET_Y = 10;

const TOP_SCALE = 1.45;
const TOP_OFFSET_X = 32;
const TOP_OFFSET_Y = 8;

const OCCLUSAL_CONTOUR =
  'M 28,24 C 37,15 50,15 58,20 C 63,22 67,21 72,18 C 82,16 93,24 97,35 C 101,46 97,58 93,67 C 91,79 84,90 74,97 C 65,103 55,104 46,99 C 35,95 27,86 23,76 C 19,66 20,54 21,44 C 21,35 23,28 28,24 Z';

const OCCLUSAL_INNER_FIELD =
  'M 34,31 C 42,25 51,26 57,30 C 62,32 66,31 71,29 C 79,28 87,34 89,42 C 92,50 88,59 85,66 C 83,75 77,82 69,87 C 62,92 55,92 49,88 C 41,85 34,78 31,70 C 28,62 29,52 30,44 C 30,38 31,34 34,31 Z';

const FISSURE_PATHS = [
  'M 60,34 C 57,42 60,51 60,59',
  'M 60,59 C 53,65 48,70 45,77',
  'M 60,59 C 67,64 73,69 76,76',
];

const OCCLUSAL_ZONES: { key: ToothZone; d: string; className: string }[] = [
  {
    key: 'top',
    className: 'caries-top',
    d: 'M 35,31 C 46,23 54,24 60,24 C 66,24 74,23 85,31 L 73,43 C 65,40 55,40 47,43 Z',
  },
  {
    key: 'right',
    className: 'caries-right',
    d: 'M 85,31 C 92,40 91,52 89,64 L 74,59 C 76,52 76,47 73,43 Z',
  },
  {
    key: 'bottom',
    className: 'caries-bottom',
    d: 'M 89,64 C 86,77 78,88 66,92 C 62,93 58,93 54,92 L 56,75 C 63,76 69,74 74,59 Z',
  },
  {
    key: 'left',
    className: 'caries-left',
    d: 'M 54,92 C 42,88 34,77 31,64 C 29,52 28,40 35,31 L 47,43 C 44,47 44,52 46,59 L 56,75 Z',
  },
  {
    key: 'center',
    className: 'caries-center',
    d: 'M 47,43 C 55,40 65,40 73,43 C 76,47 76,52 74,59 C 69,74 63,76 56,75 L 46,59 C 44,52 44,47 47,43 Z',
  },
];

const LATERAL_CROWN_CONTOUR =
  'M 24,25 C 30,15 42,11 53,17 C 57,20 61,22 65,19 C 73,14 85,15 94,23 C 101,33 102,48 98,63 L 94,80 C 74,89 47,89 27,80 L 22,65 C 18,51 18,35 24,25 Z';

const FUSED_ROOTS_CONTOUR =
  'M 27,79 C 28,103 30,130 34,155 C 37,179 43,196 50,203 C 55,208 61,207 66,201 C 74,190 77,174 80,153 C 84,125 88,100 93,79 Z';

const ROOT_PULP_CONTOUR =
  'M 45,52 C 52,47 68,47 75,53 L 71,86 C 68,117 65,151 61,178 C 60,185 57,189 54,188 C 51,187 50,183 50,177 L 49,86 Z';

const LATERAL_RIDGE_PATHS = ['M 43,18 C 46,31 48,43 49,57', 'M 70,20 C 68,34 68,46 67,59'];

const LATERAL_ZONES: { key: Exclude<ToothZone, 'top'>; d: string; className: string }[] = [
  {
    key: 'left',
    className: 'caries-left',
    d: 'M 23,22 C 17,34 17,52 21,67 L 36,61 C 34,48 34,35 37,25 Z',
  },
  {
    key: 'right',
    className: 'caries-right',
    d: 'M 97,22 C 103,34 103,52 99,67 L 84,61 C 86,48 86,35 83,25 Z',
  },
  {
    key: 'center',
    className: 'caries-center',
    d: 'M 37,25 C 50,20 70,20 83,25 L 84,61 C 68,66 52,66 36,61 Z',
  },
  {
    key: 'bottom',
    className: 'caries-bottom',
    d: 'M 21,67 C 41,78 79,78 99,67 L 94,82 C 74,90 46,90 26,82 Z',
  },
];

const CROWN_DISCOLORATION_CONTOUR =
  'M 31,34 C 40,28 51,29 60,32 C 70,28 83,29 90,35 L 88,67 C 70,76 50,76 32,67 Z';
const PULP_CHAMBER_CONTOUR = 'M 45,52 C 52,47 68,47 75,53 L 71,86 L 49,86 Z';
const commonTransform = `translate(${TOOTH_X + COMMON_OFFSET_X}, ${COMMON_Y + COMMON_OFFSET_Y}) rotate(${TOOTH_TILT_DEG} 60 105) translate(60, 105) scale(${COMMON_SCALE_X}, ${COMMON_SCALE_Y}) translate(-60, -105)`;
const topTransform = `translate(${TOOTH_X + TOP_OFFSET_X}, ${TOP_Y + TOP_OFFSET_Y}) rotate(${TOOTH_TILT_DEG} 60 60) translate(60, 60) scale(${TOP_SCALE}) translate(-60, -60)`;
const detailPath1 = 'M 48,60 L 72,60 M 60,48 L 60,72 M 51,51 L 69,69 M 69,51 L 51,69';
const detailPath2 =
  'M 28,24 C 37,15 50,15 58,20 C 63,22 67,21 72,18 C 82,16 93,24 97,35 C 101,46 97,58 93,67 C 91,79 84,90 74,97 C 65,103 55,104 46,99 C 35,95 27,86 23,76 C 19,66 20,54 21,44 C 21,35 23,28 28,24 Z M 34,31 C 42,25 51,26 57,30 C 62,32 66,31 71,29 C 79,28 87,34 89,42 C 92,50 88,59 85,66 C 83,75 77,82 69,87 C 62,92 55,92 49,88 C 41,85 34,78 31,70 C 28,62 29,52 30,44 C 30,38 31,34 34,31 Z';
const detailPath3 =
  'M 23,76 C 27,86 35,95 46,99 C 55,104 65,103 74,97 C 84,90 91,79 93,67 L 85,66 C 83,75 77,82 69,87 C 62,92 55,92 49,88 C 41,85 34,78 31,70 Z';
const detailPath4 = 'M 56,60 L 64,60 L 61,158 L 58,158 Z';
const detailPath5 = 'M 55,74 L 65,74 L 61,158 L 58,158 Z';
const detailPath6 = LATERAL_CROWN_CONTOUR;
const detailPath7 = LATERAL_CROWN_CONTOUR;
const detailPath8 = 'M 27,78 L 93,78 L 78,96 L 42,96 Z';
const detailPath9 = 'M 44,92 L 76,92 L 71,182 C 69,192 51,192 49,182 Z';
const detailPath10 = 'M 32,77 C 48,85 72,85 88,77 L 86,84 C 71,90 49,90 34,84 Z';
const detailPath11 = 'M 22,70 C 46,82 74,82 98,70 L 95,90 C 74,99 46,99 25,90 Z';
export const tooth45Geometry: ToothGeometry = {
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
  rootApices: [{ x: 57, y: 205 }],
  canalDirection: 'down' as 'down' | 'up',
};
