import type { ToothZone, ToothGeometry } from './tooth48';
const TOOTH_X = 737;
const LABEL_X = 720;
const LABEL_Y = 716;
const TOP_Y = 596;
const COMMON_Y = 345;
const TOOTH_TILT_DEG = 0;
const COMMON_SCALE_X = 0.65;
const COMMON_SCALE_Y = 0.65;
const COMMON_OFFSET_X = 0;
const COMMON_OFFSET_Y = 0;
const TOP_SCALE = 0.65;
const TOP_OFFSET_X = 0;
const TOP_OFFSET_Y = 0;
const OCCLUSAL_CONTOUR =
  'M 18 31 C 29 12 47 16 59 22 C 76 11 95 18 104 34 C 116 49 112 72 101 87 C 89 103 74 96 61 101 C 44 108 25 99 15 86 C 4 70 7 45 18 31 Z';
const OCCLUSAL_INNER_FIELD =
  'M 27 36 C 37 25 49 29 59 33 C 75 23 91 29 96 41 C 104 55 99 73 91 82 C 80 91 69 86 60 91 C 43 97 29 88 24 77 C 17 63 19 47 27 36 Z';
const LATERAL_CROWN_CONTOUR =
  'M 18 157 C 34 145 49 148 61 150 C 78 145 96 149 104 159 C 115 174 112 196 102 207 C 92 220 79 217 68 211 C 60 207 56 208 49 215 C 35 226 20 211 14 199 C 6 185 8 169 18 157 Z';
const FUSED_ROOTS_CONTOUR =
  'M 18 158 C 22 129 12 99 4 65 C -3 40 0 25 7 27 C 16 29 23 54 33 79 C 40 99 46 111 49 104 C 53 94 48 61 49 35 C 49 17 54 9 60 12 C 67 15 66 38 67 60 C 68 83 71 104 76 103 C 83 100 89 72 98 51 C 105 32 113 28 117 36 C 122 46 111 78 105 103 C 98 128 98 145 104 159 Q 60 145 18 158 Z';
const ROOT_PULP_CONTOUR =
  'M 32 170 C 31 137 20 98 10 62 Q 5 42 7 32 Q 12 45 15 60 C 27 98 40 138 40 170 Z M 55 169 C 56 132 55 91 55 55 Q 55 29 59 17 Q 62 33 61 55 C 62 93 64 132 63 169 Z M 80 170 C 84 136 95 98 105 62 Q 111 44 115 38 Q 114 52 110 65 C 100 102 92 139 88 170 Z';
const CROWN_DISCOLORATION_CONTOUR =
  'M 24 166 C 39 155 50 160 61 160 C 76 154 92 158 98 169 C 105 181 100 196 91 203 Q 79 210 67 201 Q 59 196 49 205 C 37 214 25 201 21 190 Q 17 177 24 166 Z';
const PULP_CHAMBER_CONTOUR =
  'M 32 164 Q 45 155 59 165 Q 73 155 88 164 L 91 183 Q 79 193 68 184 Q 59 178 49 187 Q 39 192 31 182 Z';
const detailPath1 = 'M48 60 L72 60 M60 48 L60 72';
const detailPath2 =
  'M 18 31 C 29 12 47 16 59 22 C 76 11 95 18 104 34 C 116 49 112 72 101 87 C 89 103 74 96 61 101 C 44 108 25 99 15 86 C 4 70 7 45 18 31 Z M 27 36 C 37 25 49 29 59 33 C 75 23 91 29 96 41 C 104 55 99 73 91 82 C 80 91 69 86 60 91 C 43 97 29 88 24 77 C 17 63 19 47 27 36 Z';
const detailPath3 =
  'M 15 86 C 25 99 44 108 61 101 C 74 96 89 103 101 87 L 91 82 C 80 91 69 86 60 91 C 43 97 29 88 24 77 Z';
const detailPath4 = 'M 55 183 L 63 183 L 61 36 L 56 36 Z';
const detailPath5 = 'M 53 169 L 66 169 L 62 37 L 55 37 Z';
const detailPath6 =
  'M 18 157 C 34 145 49 148 61 150 C 78 145 96 149 104 159 C 115 174 112 196 102 207 C 92 220 79 217 68 211 C 60 207 56 208 49 215 C 35 226 20 211 14 199 C 6 185 8 169 18 157 Z';
const detailPath7 =
  'M 24 166 C 39 155 50 160 61 160 C 76 154 92 158 98 169 C 105 181 100 196 91 203 Q 79 210 67 201 Q 59 196 49 205 C 37 214 25 201 21 190 Q 17 177 24 166 Z';
const detailPath8 = 'M 29 154 Q 60 145 94 154 L 78 136 L 44 136 Z';
const detailPath9 = 'M 42 145 L 78 145 L 73 52 Q 60 40 47 52 Z';
const detailPath10 = 'M 18 157 Q 60 143 104 159 L 108 167 Q 60 153 14 166 Z';
const detailPath11 = 'M 16 151 Q 60 137 106 153 L 110 168 Q 60 153 12 168 Z';
const OCCLUSAL_ZONES: { key: ToothZone; d: string; className: string }[] = [
  {
    key: 'top',
    d: 'M 18 31 C 29 12 47 16 59 22 C 76 11 95 18 104 34 L 78 43 Q 59 36 40 43 Z',
    className: 'caries-top',
  },
  {
    key: 'right',
    d: 'M 104 34 C 116 49 112 72 101 87 L 78 76 Q 85 60 78 43 Z',
    className: 'caries-right',
  },
  {
    key: 'bottom',
    d: 'M 101 87 C 89 103 74 96 61 101 C 44 108 25 99 15 86 L 40 76 Q 59 84 78 76 Z',
    className: 'caries-bottom',
  },
  { key: 'left', d: 'M 15 86 C 4 70 7 45 18 31 L 40 43 Q 33 60 40 76 Z', className: 'caries-left' },
  {
    key: 'center',
    d: 'M 40 43 Q 59 36 78 43 Q 85 60 78 76 Q 59 84 40 76 Q 33 60 40 43 Z',
    className: 'caries-center',
  },
];
const LATERAL_ZONES: { key: ToothZone; d: string; className: string }[] = [
  {
    key: 'bottom',
    d: 'M 18 157 C 34 145 49 148 61 150 C 78 145 96 149 104 159 L 82 169 Q 60 162 38 169 Z',
    className: 'caries-bottom',
  },
  {
    key: 'right',
    d: 'M 104 159 C 115 174 112 196 102 207 L 82 195 L 82 169 Z',
    className: 'caries-right',
  },
  {
    key: 'top',
    d: 'M 102 207 C 92 220 79 217 68 211 C 60 207 56 208 49 215 C 35 226 20 211 14 199 L 38 195 Q 60 202 82 195 Z',
    className: 'caries-top',
  },
  { key: 'left', d: 'M 14 199 C 6 185 8 169 18 157 L 38 169 L 38 195 Z', className: 'caries-left' },
  {
    key: 'center',
    d: 'M 38 169 Q 60 162 82 169 L 82 195 Q 60 202 38 195 Z',
    className: 'caries-center',
  },
];
const FISSURE_PATHS = [
  'M 26 51 Q 43 47 56 59 Q 75 65 96 50',
  'M 56 59 Q 61 44 59 33',
  'M 56 59 Q 50 77 60 91',
  'M 76 62 Q 84 70 88 78',
];
const LATERAL_RIDGE_PATHS: string[] = ['M 25 196 Q 39 207 50 198', 'M 68 197 Q 84 208 96 195'];
const commonTransform = `translate(${TOOTH_X + COMMON_OFFSET_X}, ${COMMON_Y + COMMON_OFFSET_Y}) rotate(${TOOTH_TILT_DEG}) scale(${COMMON_SCALE_X}, ${COMMON_SCALE_Y}) translate(-60,0)`;
const topTransform = `translate(${TOOTH_X + TOP_OFFSET_X}, ${TOP_Y + TOP_OFFSET_Y}) rotate(${TOOTH_TILT_DEG}) scale(${TOP_SCALE}) translate(-60,-60)`;
export const tooth54Geometry: ToothGeometry = {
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
    { x: 7, y: 28 },
    { x: 59, y: 13 },
    { x: 115, y: 36 },
  ],
  canalDirection: 'up' as 'down' | 'up',
};
