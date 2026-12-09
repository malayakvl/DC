import type { ToothZone, ToothGeometry } from './tooth48';

// ============================================================================
// ПОЗИЦИОНИРОВАНИЕ, РАЗМЕР И СДВИГ (82-й зуб)
// ============================================================================
const TOOTH_X = 915;
const LABEL_X = 930;
const LABEL_Y = 842;
const TOP_Y = 940;
const COMMON_Y = 1100;

const TOOTH_TILT_DEG = 0;

const COMMON_SCALE_X = 0.86; // ширина бокового вида (1 = базовый размер)
const COMMON_SCALE_Y = 0.86; // высота бокового вида
const COMMON_OFFSET_X = 0; // горизонтальный сдвиг бокового вида (px)
const COMMON_OFFSET_Y = 0; // вертикальный сдвиг бокового вида (px)

const TOP_SCALE = 0.86; // масштаб верхнего вида
const TOP_OFFSET_X = 0; // горизонтальный сдвиг верхнего вида (px)
const TOP_OFFSET_Y = 0; // вертикальный сдвиг верхнего вида (px)

const OCCLUSAL_CONTOUR =
  'M 60,33 C 68,33 73,42 81,49 C 89,56 96,61 93,70 C 89,81 72,85 60,85 C 45,85 29,81 27,71 C 24,63 33,55 41,47 C 49,39 52,33 60,33 Z';

const OCCLUSAL_INNER_FIELD =
  'M 60,42 C 66,42 71,49 77,55 C 84,61 87,65 84,70 C 79,77 69,78 60,78 C 49,78 37,76 35,70 C 32,65 40,58 47,51 C 53,45 55,42 60,42 Z';

const OCCLUSAL_ZONES: { key: ToothZone; d: string; className: string }[] = [
  {
    key: 'top',
    className: 'caries-top',
    d: 'M 60,42 C 66,42 71,49 77,55 L 60,63 L 47,51 C 53,45 55,42 60,42 Z',
  },
  {
    key: 'right',
    className: 'caries-right',
    d: 'M 77,55 C 84,61 87,65 84,70 C 79,77 69,78 60,78 L 60,63 Z',
  },
  { key: 'bottom', className: 'caries-bottom', d: 'M 60,78 C 49,78 37,76 35,70 L 60,63 Z' },
  { key: 'left', className: 'caries-left', d: 'M 35,70 C 32,65 40,58 47,51 L 60,63 Z' },
];

const FISSURE_PATHS: string[] = [];

const LATERAL_CROWN_CONTOUR =
  'M 32,14 Q 60,12 87,14 Q 91,15 90,20 C 91,43 88,65 82,79 C 77,94 70,101 59,101 C 46,101 37,94 33,80 C 27,60 26,37 28,20 Q 28,15 32,14 Z';

const FUSED_ROOTS_CONTOUR =
  'M 33,80 C 37,94 46,101 59,101 C 70,101 77,94 82,79 C 78,110 74,145 68,173 C 64,195 58,211 51,211 C 44,211 43,198 42,181 C 40,150 38,113 33,80 Z';

const ROOT_PULP_CONTOUR =
  'M 55,78 L 65,78 C 62,112 59,145 55,174 Q 52,195 51,205 Q 49,195 50,174 C 51,145 54,111 55,78 Z';

const CROWN_DISCOLORATION_CONTOUR =
  'M 37,23 Q 60,21 81,23 C 83,44 79,70 73,83 Q 60,101 45,86 C 35,74 32,44 37,23 Z';

const LATERAL_RIDGE_PATHS = ['M 47,20 Q 46,58 39,75', 'M 73,20 Q 73,58 79,75'];

const LATERAL_ZONES: { key: ToothZone; d: string; className: string }[] = [
  {
    key: 'left',
    className: 'caries-left',
    d: 'M 32,14 L 47,13 C 46,43 43,67 33,80 C 27,60 26,37 28,20 Q 28,15 32,14 Z',
  },
  {
    key: 'center',
    className: 'caries-center',
    d: 'M 47,13 Q 60,12 73,13 C 73,44 75,66 82,79 C 77,94 70,101 59,101 C 46,101 37,94 33,80 C 43,67 46,43 47,13 Z',
  },
  {
    key: 'right',
    className: 'caries-right',
    d: 'M 73,13 L 87,14 Q 91,15 90,20 C 91,43 88,65 82,79 C 75,66 73,44 73,13 Z',
  },
];
const PULP_CHAMBER_CONTOUR = 'M 54,49 Q 60,46 67,49 L 65,78 L 55,78 Z';

const commonTransform = `translate(${TOOTH_X + COMMON_OFFSET_X}, ${COMMON_Y + COMMON_OFFSET_Y}) rotate(${TOOTH_TILT_DEG} 60 65) translate(60, 65) scale(${COMMON_SCALE_X}, ${COMMON_SCALE_Y}) translate(-60, -65)`;
const topTransform = `translate(${TOOTH_X + TOP_OFFSET_X}, ${TOP_Y + TOP_OFFSET_Y}) rotate(${TOOTH_TILT_DEG} 60 60) translate(60, 60) scale(${TOP_SCALE}) translate(-60, -60)`;

const detailPath1 = 'M 48,60 L 72,60 M 60,48 L 60,72 M 51,51 L 69,69 M 69,51 L 51,69';
const detailPath2 = OCCLUSAL_CONTOUR + ' ' + OCCLUSAL_INNER_FIELD;
const detailPath3 = OCCLUSAL_CONTOUR;
const detailPath4 = 'M 55,55 L 64,55 L 55,177 L 51,177 Z';
const detailPath5 = 'M 54,81 L 65,81 L 55,177 L 51,177 Z';
const detailPath6 = LATERAL_CROWN_CONTOUR;
const detailPath7 = CROWN_DISCOLORATION_CONTOUR;
const detailPath8 = 'M 33,80 Q 59,105 82,79 L 70,108 L 46,108 Z';
const detailPath9 = 'M 43,101 L 73,101 L 62,193 Q 52,208 45,193 Z';
const detailPath10 = 'M 35,79 Q 59,98 80,79 L 76,89 Q 59,108 39,89 Z';
const detailPath11 = 'M 30,75 Q 59,98 85,75 L 79,95 Q 59,113 35,95 Z';
export const tooth82Geometry: ToothGeometry = {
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
  rootApices: [{ x: 51, y: 211 }],
  canalDirection: 'down' as 'down' | 'up',
};
