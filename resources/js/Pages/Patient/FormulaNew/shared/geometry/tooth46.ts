import type { ToothZone, ToothGeometry } from './tooth48';

const TOOTH_X = 432; // плавный шаг после 285 (+147), как у LABEL_X
const LABEL_X = 536; // оставляем на месте (разница стабильно +104, как у 47)
const LABEL_Y = 817;
const TOP_Y = 895;
const COMMON_Y = 1118;
const TOOTH_TILT_DEG = 10;

const COMMON_SCALE_X = 1.58;
const COMMON_SCALE_Y = 1.72; // чуть меньше, чтобы корень не проваливался ниже 45
const COMMON_OFFSET_X = 8;
const COMMON_OFFSET_Y = 12;

const TOP_SCALE = 1.65;
const TOP_OFFSET_X = 58; // в едином ряду с 48 (+50) и 47 (+60)
const TOP_OFFSET_Y = 18; // поднимаем окклюзию 46 в одну линию с 47 и 45

const OCCLUSAL_CONTOUR =
  'M 19,26 C 27,17 40,14 51,17 C 58,20 64,19 70,16 C 80,15 90,20 96,29 C 101,37 101,47 98,56 C 102,66 100,78 94,87 C 88,96 80,100 70,101 C 62,104 57,102 52,105 C 43,105 33,101 25,94 C 18,87 19,76 15,66 C 18,55 14,38 19,26 Z';

const OCCLUSAL_INNER_FIELD =
  'M 28,33 C 36,25 45,24 53,27 C 59,30 65,29 71,26 C 79,26 87,30 91,37 C 95,44 94,52 92,59 C 95,67 93,76 87,83 C 81,90 74,93 67,93 C 60,96 56,94 51,97 C 44,96 36,93 30,87 C 25,81 26,72 23,64 C 26,55 24,41 28,33 Z';

const FISSURE_PATHS = [
  'M 26,60 C 34,55 41,61 48,59 C 55,56 60,63 66,59 C 73,55 80,62 88,59',
  'M 48,59 C 45,50 46,41 42,33',
  'M 66,59 C 67,49 66,40 71,31',
  'M 57,60 C 57,69 61,77 59,88',
  'M 48,59 C 47,66 43,72 38,78',
];

const OCCLUSAL_ZONES: { key: ToothZone; d: string; className: string }[] = [
  {
    key: 'top',
    className: 'caries-top',
    d: 'M 32,28 C 43,21 52,24 60,23 C 68,24 77,21 88,28 L 76,41 C 66,38 54,38 44,41 Z',
  },
  {
    key: 'right',
    className: 'caries-right',
    d: 'M 88,28 C 97,38 96,50 98,60 C 96,70 97,82 88,92 L 76,78 C 79,66 79,54 76,41 Z',
  },
  {
    key: 'bottom',
    className: 'caries-bottom',
    d: 'M 88,92 C 77,99 68,96 60,97 C 52,96 43,99 32,92 L 44,78 C 54,82 66,82 76,78 Z',
  },
  {
    key: 'left',
    className: 'caries-left',
    d: 'M 32,92 C 23,82 24,70 22,60 C 24,50 23,38 32,28 L 44,41 C 41,54 41,66 44,78 Z',
  },
  {
    key: 'center',
    className: 'caries-center',
    d: 'M 44,41 C 54,38 66,38 76,41 C 79,54 79,66 76,78 C 66,82 54,82 44,78 C 41,66 41,54 44,41 Z',
  },
];

const LATERAL_CROWN_CONTOUR =
  'M 14,31 C 18,22 25,15 34,14 C 41,13 45,18 49,22 C 53,26 57,27 61,24 C 66,18 72,15 78,17 C 83,19 86,24 89,27 C 94,27 98,29 102,33 C 106,43 106,54 102,66 L 98,80 C 76,90 45,90 22,81 L 17,67 C 12,54 10,41 14,31 Z';

const FUSED_ROOTS_CONTOUR =
  'M 22,79 C 21,100 22,123 24,145 C 26,166 30,183 37,190 C 43,196 49,191 52,183 C 57,166 58,145 59,122 C 62,145 64,170 70,184 C 75,195 83,197 89,190 C 96,179 98,161 98,142 C 99,118 99,96 98,79 Z';

const ROOT_PULP_CONTOUR =
  'M 38,54 C 48,48 72,48 82,54 L 79,80 C 75,84 69,86 64,83 L 66,118 L 74,164 L 69,171 L 60,113 L 51,171 L 46,164 L 54,118 L 52,83 C 47,86 41,84 38,80 Z';

const LATERAL_RIDGE_PATHS = [
  'M 35,16 C 38,29 38,42 40,58',
  'M 73,18 C 69,31 69,44 66,58',
  'M 21,67 C 42,78 78,78 99,67',
];

const LATERAL_ZONES: { key: Exclude<ToothZone, 'top'>; d: string; className: string }[] = [
  {
    key: 'left',
    className: 'caries-left',
    d: 'M 15,26 C 10,38 10,54 14,68 L 31,61 C 28,48 28,35 32,25 Z',
  },
  {
    key: 'right',
    className: 'caries-right',
    d: 'M 103,28 C 110,40 110,55 106,69 L 89,61 C 92,48 92,36 88,26 Z',
  },
  {
    key: 'center',
    className: 'caries-center',
    d: 'M 32,25 C 48,20 72,20 88,26 L 89,61 C 70,67 50,67 31,61 Z',
  },
  {
    key: 'bottom',
    className: 'caries-bottom',
    d: 'M 14,68 C 36,80 84,80 106,69 L 101,81 C 77,90 43,90 19,81 Z',
  },
];

const CROWN_DISCOLORATION_CONTOUR =
  'M 25,38 C 36,30 49,32 60,35 C 71,32 85,30 95,38 L 92,69 C 74,79 46,79 28,69 Z';
const PULP_CHAMBER_CONTOUR =
  'M 38,54 C 48,48 72,48 82,54 L 79,80 C 75,84 69,86 64,83 L 52,83 C 47,86 41,84 38,80 Z';
const commonTransform = `translate(${TOOTH_X + COMMON_OFFSET_X}, ${COMMON_Y + COMMON_OFFSET_Y}) rotate(${TOOTH_TILT_DEG} 60 95) translate(60, 95) scale(${COMMON_SCALE_X}, ${COMMON_SCALE_Y}) translate(-60, -95)`;
const topTransform = `translate(${TOOTH_X + TOP_OFFSET_X}, ${TOP_Y + TOP_OFFSET_Y}) rotate(${TOOTH_TILT_DEG} 60 60) translate(60, 60) scale(${TOP_SCALE}) translate(-60, -60)`;
const detailPath1 = 'M 48,60 L 72,60 M 60,48 L 60,72 M 51,51 L 69,69 M 69,51 L 51,69';
const detailPath2 =
  'M 18,12 C 40,2 80,2 102,12 C 115,32 114,50 116,60 C 114,70 115,88 102,108 C 80,118 40,118 18,108 C 5,88 6,70 4,60 C 6,50 5,32 18,12 Z M 26,18 C 14,29 16,47 12,60 C 16,73 14,91 26,102 C 38,111 51,106 60,108 C 69,106 82,111 94,102 C 106,91 104,73 108,60 C 104,47 106,29 94,18 C 82,9 69,14 60,12 C 51,14 38,9 26,18 Z';
const detailPath3 = 'M 15,86 C 36,112 84,112 105,86 L 97,79 C 78,100 42,100 23,79 Z';
const detailPath4 = 'M 47,64 L 53,65 L 46,148 L 41,147 Z';
const detailPath5 = 'M 47,76 L 55,76 L 46,148 L 41,147 Z';
const detailPath6 = LATERAL_CROWN_CONTOUR;
const detailPath7 = LATERAL_CROWN_CONTOUR;
const detailPath8 = 'M 22,78 L 98,78 L 81,96 L 39,96 Z';
const detailPath9 = 'M 41,92 L 79,92 L 73,170 C 71,178 49,178 47,170 Z';
const detailPath10 = 'M 21,72 C 42,82 78,82 99,72 L 96,82 C 77,91 43,91 24,82 Z';
const detailPath11 = 'M 15,70 C 41,82 79,82 105,70 L 102,90 C 77,100 43,100 18,90 Z';
export const tooth46Geometry: ToothGeometry = {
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
    { x: 43, y: 193 },
    { x: 82, y: 194 },
  ],
  canalDirection: 'down' as 'down' | 'up',
};
