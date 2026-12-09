import type { ToothZone, ToothGeometry } from './tooth48';
const TOOTH_X = 828;
const LABEL_X = 805;
const LABEL_Y = 716;
const TOP_Y = 596;
const COMMON_Y = 320;
const TOOTH_TILT_DEG = 0;
const COMMON_SCALE_X = 0.65;
const COMMON_SCALE_Y = 0.65;
const COMMON_OFFSET_X = 0;
const COMMON_OFFSET_Y = 0;
const TOP_SCALE = 0.65;
const TOP_OFFSET_X = 0;
const TOP_OFFSET_Y = 0;
const OCCLUSAL_CONTOUR =
  'M 15 55 Q 15 32 38 18 Q 59 3 80 20 Q 105 37 105 56 Q 104 74 83 91 Q 61 114 40 94 Q 15 75 15 55 Z';
const OCCLUSAL_INNER_FIELD =
  'M 25 55 Q 25 36 43 28 Q 59 15 76 29 Q 94 39 95 56 Q 94 70 77 84 Q 61 101 45 85 Q 25 70 25 55 Z';
const LATERAL_CROWN_CONTOUR =
  'M 20 158 Q 31 142 56 143 Q 80 142 94 158 Q 108 181 91 198 Q 75 211 62 224 Q 58 228 54 223 Q 40 210 25 195 Q 12 178 20 158 Z';
const FUSED_ROOTS_CONTOUR =
  'M 20 158 C 22 125 17 86 22 49 C 24 25 28 10 35 10 C 44 10 49 34 57 63 C 67 101 82 139 94 158 Q 80 142 56 143 Q 31 142 20 158 Z';
const ROOT_PULP_CONTOUR =
  'M 35 16 C 38 45 45 79 53 108 Q 60 132 65 153 L 53 153 Q 48 128 43 108 C 37 77 33 43 35 16 Z';
const CROWN_DISCOLORATION_CONTOUR =
  'M 28 162 Q 39 151 56 152 Q 77 151 86 163 Q 97 180 83 192 L 58 215 L 32 190 Q 21 177 28 162 Z';
const PULP_CHAMBER_CONTOUR =
  'M 53 151 Q 59 148 65 151 Q 73 174 64 192 Q 59 204 54 193 Q 45 174 53 151 Z';
const detailPath1 = 'M48 60 L72 60 M60 48 L60 72';
const detailPath2 =
  'M 15 55 Q 15 32 38 18 Q 59 3 80 20 Q 105 37 105 56 Q 104 74 83 91 Q 61 114 40 94 Q 15 75 15 55 Z M 25 55 Q 25 36 43 28 Q 59 15 76 29 Q 94 39 95 56 Q 94 70 77 84 Q 61 101 45 85 Q 25 70 25 55 Z';
const detailPath3 =
  'M 15 55 Q 15 32 38 18 Q 59 3 80 20 Q 105 37 105 56 L 95 56 Q 94 39 76 29 Q 59 15 43 28 Q 25 36 25 55 Z';
const detailPath4 = 'M 40 52 L 46 52 L 64 192 L 55 192 Z';
const detailPath5 = 'M 39 45 L 46 45 L 66 158 L 53 158 Z';
const detailPath6 =
  'M 20 158 Q 31 142 56 143 Q 80 142 94 158 Q 108 181 91 198 Q 75 211 62 224 Q 58 228 54 223 Q 40 210 25 195 Q 12 178 20 158 Z';
const detailPath7 =
  'M 28 162 Q 39 151 56 152 Q 77 151 86 163 Q 97 180 83 192 L 58 215 L 32 190 Q 21 177 28 162 Z';
const detailPath8 = 'M 25 158 Q 56 135 91 158 L 75 132 L 39 132 Z';
const detailPath9 = 'M 42 145 L 78 145 L 73 52 Q 60 40 47 52 Z';
const detailPath10 =
  'M 20 158 Q 31 142 56 143 Q 80 142 94 158 L 97 166 Q 78 150 56 151 Q 33 150 17 166 Z';
const detailPath11 =
  'M 18 153 Q 31 137 56 138 Q 80 137 96 153 L 99 166 Q 78 150 56 151 Q 33 150 15 166 Z';
const OCCLUSAL_ZONES: { key: ToothZone; d: string; className: string }[] = [
  {
    key: 'top',
    d: 'M 15 55 Q 15 32 38 18 Q 59 3 80 20 Q 105 37 105 56 L 60 57 Z',
    className: 'caries-top',
  },
  { key: 'right', d: 'M 105 56 Q 104 74 83 91 L 60 57 Z', className: 'caries-right' },
  { key: 'bottom', d: 'M 83 91 Q 61 114 40 94 L 60 57 Z', className: 'caries-bottom' },
  { key: 'left', d: 'M 40 94 Q 15 75 15 55 L 60 57 Z', className: 'caries-left' },
];
const LATERAL_ZONES: { key: ToothZone; d: string; className: string }[] = [
  {
    key: 'left',
    d: 'M 20 158 Q 31 142 56 143 L 43 180 L 54 223 Q 40 210 25 195 Q 12 178 20 158 Z',
    className: 'caries-left',
  },
  {
    key: 'right',
    d: 'M 56 143 Q 80 142 94 158 Q 108 181 91 198 Q 75 211 62 224 L 73 180 Z',
    className: 'caries-right',
  },
  {
    key: 'top',
    d: 'M 56 143 L 73 180 L 62 224 Q 58 228 54 223 L 43 180 Z',
    className: 'caries-top',
  },
];
const FISSURE_PATHS = [] as string[];
const LATERAL_RIDGE_PATHS: string[] = ['M 56 157 Q 53 177 58 205'];
const commonTransform = `translate(${TOOTH_X + COMMON_OFFSET_X}, ${COMMON_Y + COMMON_OFFSET_Y}) rotate(${TOOTH_TILT_DEG}) scale(${COMMON_SCALE_X}, ${COMMON_SCALE_Y}) translate(-60,0)`;
const topTransform = `translate(${TOOTH_X + TOP_OFFSET_X}, ${TOP_Y + TOP_OFFSET_Y}) rotate(${TOOTH_TILT_DEG}) scale(${TOP_SCALE}) translate(-60,-60)`;
export const tooth53Geometry: ToothGeometry = {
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
  rootApices: [{ x: 35, y: 10 }],
  canalDirection: 'up' as 'down' | 'up',
};
