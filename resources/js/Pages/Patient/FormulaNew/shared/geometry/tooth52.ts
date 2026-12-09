import type { ToothZone, ToothGeometry } from './tooth48';
const TOOTH_X = 913;
const LABEL_X = 890;
const LABEL_Y = 716;
const TOP_Y = 596;
const COMMON_Y = 365;
const TOOTH_TILT_DEG = 0;
const COMMON_SCALE_X = 0.65;
const COMMON_SCALE_Y = 0.65;
const COMMON_OFFSET_X = 0;
const COMMON_OFFSET_Y = 0;
const TOP_SCALE = 0.65;
const TOP_OFFSET_X = 0;
const TOP_OFFSET_Y = 0;
const OCCLUSAL_CONTOUR =
  'M 23 42 Q 37 24 60 25 Q 85 24 97 43 Q 104 58 88 72 Q 72 90 60 91 Q 43 89 29 72 Q 15 58 23 42 Z';
const OCCLUSAL_INNER_FIELD =
  'M 33 45 Q 43 34 60 35 Q 78 34 87 46 Q 92 57 81 66 Q 68 80 60 81 Q 48 79 37 66 Q 25 56 33 45 Z';
const LATERAL_CROWN_CONTOUR =
  'M 30 139 Q 44 128 60 129 Q 78 128 90 139 Q 99 158 96 183 Q 94 193 81 194 Q 56 199 33 192 Q 22 189 23 177 Q 23 153 30 139 Z';
const FUSED_ROOTS_CONTOUR =
  'M 30 139 C 34 107 30 67 37 34 Q 42 12 49 12 Q 56 12 60 35 C 68 73 78 113 90 139 Q 78 128 60 129 Q 44 128 30 139 Z';
const ROOT_PULP_CONTOUR =
  'M 49 18 C 49 48 55 91 60 112 Q 63 125 65 138 L 55 138 Q 53 125 51 112 C 46 82 45 42 49 18 Z';
const CROWN_DISCOLORATION_CONTOUR =
  'M 37 143 Q 47 137 60 137 Q 75 136 83 144 Q 90 160 87 180 Q 86 185 78 186 Q 56 190 39 184 Q 30 181 32 170 Q 32 153 37 143 Z';
const PULP_CHAMBER_CONTOUR =
  'M 55 136 Q 60 133 65 136 Q 72 151 67 169 Q 64 177 60 175 Q 54 171 51 159 Q 50 146 55 136 Z';
const detailPath1 = 'M48 60 L72 60 M60 48 L60 72';
const detailPath2 =
  'M 23 42 Q 37 24 60 25 Q 85 24 97 43 Q 104 58 88 72 Q 72 90 60 91 Q 43 89 29 72 Q 15 58 23 42 Z M 33 45 Q 43 34 60 35 Q 78 34 87 46 Q 92 57 81 66 Q 68 80 60 81 Q 48 79 37 66 Q 25 56 33 45 Z';
const detailPath3 = 'M 23 42 Q 37 24 60 25 Q 85 24 97 43 L 87 46 Q 78 34 60 35 Q 43 34 33 45 Z';
const detailPath4 = 'M 48 39 L 54 39 L 65 169 L 57 169 Z';
const detailPath5 = 'M 48 39 L 54 39 L 65 139 L 55 139 Z';
const detailPath6 =
  'M 30 139 Q 44 128 60 129 Q 78 128 90 139 Q 99 158 96 183 Q 94 193 81 194 Q 56 199 33 192 Q 22 189 23 177 Q 23 153 30 139 Z';
const detailPath7 =
  'M 37 143 Q 47 137 60 137 Q 75 136 83 144 Q 90 160 87 180 Q 86 185 78 186 Q 56 190 39 184 Q 30 181 32 170 Q 32 153 37 143 Z';
const detailPath8 = 'M 30 139 Q 60 118 90 139 L 75 117 L 43 117 Z';
const detailPath9 = 'M 42 130 L 78 130 L 73 44 Q 60 32 47 44 Z';
const detailPath10 =
  'M 30 139 Q 44 128 60 129 Q 78 128 90 139 L 93 147 Q 77 136 60 137 Q 44 136 27 147 Z';
const detailPath11 =
  'M 28 135 Q 44 123 60 124 Q 78 123 92 135 L 94 147 Q 77 136 60 137 Q 44 136 26 147 Z';
const OCCLUSAL_ZONES: { key: ToothZone; d: string; className: string }[] = [
  { key: 'top', d: 'M 23 42 Q 37 24 60 25 Q 85 24 97 43 L 60 56 Z', className: 'caries-top' },
  { key: 'right', d: 'M 97 43 Q 104 58 88 72 L 60 56 Z', className: 'caries-right' },
  { key: 'bottom', d: 'M 88 72 Q 72 90 60 91 Q 43 89 29 72 L 60 56 Z', className: 'caries-bottom' },
  { key: 'left', d: 'M 29 72 Q 15 58 23 42 L 60 56 Z', className: 'caries-left' },
];
const LATERAL_ZONES: { key: ToothZone; d: string; className: string }[] = [
  {
    key: 'left',
    d: 'M 30 139 Q 44 128 60 129 L 45 160 L 44 194 Q 38 193 33 192 Q 22 189 23 177 Q 23 153 30 139 Z',
    className: 'caries-left',
  },
  {
    key: 'right',
    d: 'M 60 129 Q 78 128 90 139 Q 99 158 96 183 Q 94 193 81 194 L 76 160 Z',
    className: 'caries-right',
  },
  {
    key: 'top',
    d: 'M 60 129 L 76 160 L 81 194 Q 60 199 44 194 L 45 160 Z',
    className: 'caries-top',
  },
];
const FISSURE_PATHS = [] as string[];
const LATERAL_RIDGE_PATHS: string[] = ['M 60 142 Q 57 160 60 181'];
const commonTransform = `translate(${TOOTH_X + COMMON_OFFSET_X}, ${COMMON_Y + COMMON_OFFSET_Y}) rotate(${TOOTH_TILT_DEG}) scale(${COMMON_SCALE_X}, ${COMMON_SCALE_Y}) translate(-60,0)`;
const topTransform = `translate(${TOOTH_X + TOP_OFFSET_X}, ${TOP_Y + TOP_OFFSET_Y}) rotate(${TOOTH_TILT_DEG}) scale(${TOP_SCALE}) translate(-60,-60)`;
export const tooth52Geometry: ToothGeometry = {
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
  rootApices: [{ x: 49, y: 12 }],
  canalDirection: 'up' as 'down' | 'up',
};
