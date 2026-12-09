import type { ToothZone, ToothGeometry } from './tooth48';
const TOOTH_X = 1000,
  LABEL_X = 980,
  LABEL_Y = 716,
  TOP_Y = 596,
  COMMON_Y = 365;
const TOOTH_TILT_DEG = 0,
  COMMON_SCALE_X = 0.65,
  COMMON_SCALE_Y = 0.65,
  COMMON_OFFSET_X = 0,
  COMMON_OFFSET_Y = 0,
  TOP_SCALE = 0.65,
  TOP_OFFSET_X = 0,
  TOP_OFFSET_Y = 0;
const a = 'Q 60 22 100 36',
  b = 'Q 112 53 90 72',
  c = 'Q 60 99 30 72',
  d = 'Q 8 53 20 36';
const OCCLUSAL_CONTOUR = `M 20 36 ${a} ${b} ${c} ${d} Z`;
const OCCLUSAL_INNER_FIELD = 'M 31 40 Q 60 32 89 40 Q 97 53 81 65 Q 60 85 39 65 Q 23 53 31 40 Z';
const OCCLUSAL_ZONES: { key: ToothZone; d: string; className: string }[] = (
  [
    ['top', `M 20 36 ${a} L 60 55 Z`],
    ['right', `M 100 36 ${b} L 60 55 Z`],
    ['bottom', `M 90 72 ${c} L 60 55 Z`],
    ['left', `M 30 72 ${d} L 60 55 Z`],
  ] as const
).map(([key, d]) => ({ key, d, className: `caries-${key}` }));
const LATERAL_CROWN_CONTOUR =
  'M 28 137 Q 60 122 92 137 C 99 150 105 174 103 190 Q 102 197 90 198 L 28 198 Q 15 197 16 187 C 16 168 22 147 28 137 Z';
const FUSED_ROOTS_CONTOUR =
  'M 28 137 C 35 109 38 63 46 32 Q 51 11 59 10 Q 67 10 71 34 C 78 70 82 111 92 137 Q 60 122 28 137 Z';
const ROOT_PULP_CONTOUR = 'M 59 16 C 55 48 53 95 53 135 L 66 135 C 64 91 63 46 59 16 Z';
const CROWN_DISCOLORATION_CONTOUR =
  'M 36 143 Q 60 133 84 143 Q 94 165 94 185 Q 94 189 85 190 L 34 190 Q 25 189 26 181 Q 27 158 36 143 Z';
const PULP_CHAMBER_CONTOUR =
  'M 53 133 Q 60 130 66 133 Q 74 149 72 167 Q 60 181 48 167 Q 46 149 53 133 Z';
const LATERAL_ZONES: { key: ToothZone; d: string; className: string }[] = (
  [
    [
      'left',
      'M 28 137 Q 44 129.5 60 129.5 L 43 160 L 39 198 L 28 198 Q 15 197 16 187 C 16 168 22 147 28 137 Z',
    ],
    [
      'right',
      'M 60 129.5 Q 76 129.5 92 137 C 99 150 105 174 103 190 Q 102 197 90 198 L 81 198 L 77 160 Z',
    ],
    ['top', 'M 60 129.5 L 77 160 L 81 198 L 39 198 L 43 160 Z'],
  ] as const
).map(([key, d]) => ({ key, d, className: `caries-${key}` }));
const FISSURE_PATHS: string[] = [],
  LATERAL_RIDGE_PATHS = ['M 43 145 Q 38 165 39 184', 'M 77 145 Q 82 165 81 184'];
const detailPath1 = 'M48 60 L72 60 M60 48 L60 72',
  detailPath2 = `${OCCLUSAL_CONTOUR} ${OCCLUSAL_INNER_FIELD}`,
  detailPath3 = `M 20 36 ${a} L 89 40 Q 60 32 31 40 Z`;
const detailPath4 = 'M 56 36 L 63 36 L 65 168 L 54 168 Z',
  detailPath5 = 'M 55 36 L 64 36 L 66 137 L 53 137 Z',
  detailPath6 = LATERAL_CROWN_CONTOUR,
  detailPath7 = CROWN_DISCOLORATION_CONTOUR,
  detailPath8 = 'M 28 137 Q 60 122 92 137 L 76 117 L 44 117 Z',
  detailPath9 = 'M 42 130 L 78 130 L 73 44 Q 60 32 47 44 Z',
  detailPath10 = 'M 28 137 Q 60 122 92 137 L 96 146 Q 60 132 24 146 Z',
  detailPath11 = 'M 26 133 Q 60 117 94 133 L 97 147 Q 60 132 23 147 Z';
const commonTransform = `translate(${TOOTH_X + COMMON_OFFSET_X}, ${COMMON_Y + COMMON_OFFSET_Y}) rotate(${TOOTH_TILT_DEG}) scale(${COMMON_SCALE_X}, ${COMMON_SCALE_Y}) translate(-60,0)`;
const topTransform = `translate(${TOOTH_X + TOP_OFFSET_X}, ${TOP_Y + TOP_OFFSET_Y}) rotate(${TOOTH_TILT_DEG}) scale(${TOP_SCALE}) translate(-60,-60)`;
export const tooth51Geometry: ToothGeometry = {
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
  rootApices: [{ x: 59, y: 10 }],
  canalDirection: 'up',
};
