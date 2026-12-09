import type { ToothZone, ToothGeometry } from './tooth48';
const TOOTH_X = 651;
const LABEL_X = 630;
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
  'M 12 35 C 19 16 40 10 57 17 C 76 8 101 14 112 30 C 125 48 119 76 108 91 C 94 109 76 102 61 108 C 43 113 22 103 12 88 C 1 73 2 49 12 35 Z';
const OCCLUSAL_INNER_FIELD =
  'M 23 40 C 30 25 43 24 58 28 C 76 20 95 25 103 39 C 111 54 106 75 97 86 C 84 96 72 92 60 97 C 44 101 29 92 22 81 C 14 67 15 51 23 40 Z';
const LATERAL_CROWN_CONTOUR =
  'M 12 174 C 15 155 30 143 49 144 C 70 140 96 145 108 161 C 121 176 122 199 108 215 C 98 230 87 235 76 224 C 68 216 63 218 56 226 C 43 239 32 225 22 218 C 8 207 6 189 12 174 Z';
const FUSED_ROOTS_CONTOUR =
  'M 20 158 C 25 130 13 99 5 65 C 0 45 0 29 8 29 C 17 29 23 48 34 73 C 43 94 47 107 51 102 C 55 94 49 61 50 33 C 50 17 54 7 61 9 C 70 11 69 34 70 58 C 71 79 73 99 79 101 C 86 102 94 75 102 52 C 109 32 117 27 122 35 C 128 45 117 80 111 105 C 105 129 101 145 108 161 Q 65 139 20 158 Z';
const ROOT_PULP_CONTOUR =
  'M 34 173 C 34 141 23 105 13 66 Q 7 44 8 34 Q 13 45 17 63 C 31 102 43 139 43 173 Z M 57 170 C 59 135 58 92 57 56 Q 57 25 61 14 Q 64 31 63 56 C 65 95 67 135 66 170 Z M 82 173 C 86 140 98 103 109 65 Q 115 45 120 38 Q 119 53 114 68 C 104 106 96 144 92 173 Z';
const CROWN_DISCOLORATION_CONTOUR =
  'M 23 178 C 29 160 44 156 60 158 C 79 153 96 161 104 176 C 112 191 106 205 96 213 Q 86 219 76 209 Q 64 201 54 213 Q 42 224 31 211 C 23 204 18 190 23 178 Z';
const PULP_CHAMBER_CONTOUR =
  'M 34 166 Q 46 158 58 166 Q 74 157 92 166 L 94 187 Q 85 196 76 187 Q 64 180 54 190 Q 43 196 33 185 Z';
const detailPath1 = 'M48 60 L72 60 M60 48 L60 72';
const detailPath2 =
  'M 12 35 C 19 16 40 10 57 17 C 76 8 101 14 112 30 C 125 48 119 76 108 91 C 94 109 76 102 61 108 C 43 113 22 103 12 88 C 1 73 2 49 12 35 Z M 23 40 C 30 25 43 24 58 28 C 76 20 95 25 103 39 C 111 54 106 75 97 86 C 84 96 72 92 60 97 C 44 101 29 92 22 81 C 14 67 15 51 23 40 Z';
const detailPath3 =
  'M 12 88 C 94 109 76 102 61 108 C 43 113 22 103 12 88 L 97 86 C 84 96 72 92 60 97 C 44 101 29 92 22 81 Z';
const detailPath4 = 'M 57 185 L 66 185 L 63 36 L 58 36 Z';
const detailPath5 = 'M 55 170 L 68 170 L 64 37 L 57 37 Z';
const detailPath6 =
  'M 12 174 C 15 155 30 143 49 144 C 70 140 96 145 108 161 C 121 176 122 199 108 215 C 98 230 87 235 76 224 C 68 216 63 218 56 226 C 43 239 32 225 22 218 C 8 207 6 189 12 174 Z';
const detailPath7 =
  'M 23 178 C 29 160 44 156 60 158 C 79 153 96 161 104 176 C 112 191 106 205 96 213 Q 86 219 76 209 Q 64 201 54 213 Q 42 224 31 211 C 23 204 18 190 23 178 Z';
const detailPath8 = 'M 30 158 Q 64 140 98 155 L 80 137 L 44 137 Z';
const detailPath9 = 'M 42 145 L 78 145 L 73 52 Q 60 40 47 52 Z';
const detailPath10 = 'M 20 159 Q 64 139 108 161 L 112 170 Q 64 151 16 170 Z';
const detailPath11 = 'M 17 151 Q 64 133 111 154 L 115 171 Q 64 151 13 171 Z';
const OCCLUSAL_ZONES: { key: ToothZone; d: string; className: string }[] = [
  {
    key: 'top',
    d: 'M 12 35 C 19 16 40 10 57 17 C 76 8 101 14 112 30 L 79 43 Q 60 36 40 43 Z',
    className: 'caries-top',
  },
  {
    key: 'right',
    d: 'M 112 30 C 125 48 119 76 108 91 L 79 77 Q 86 60 79 43 Z',
    className: 'caries-right',
  },
  {
    key: 'bottom',
    d: 'M 108 91 C 94 109 76 102 61 108 C 43 113 22 103 12 88 L 40 77 Q 60 85 79 77 Z',
    className: 'caries-bottom',
  },
  { key: 'left', d: 'M 12 88 C 1 73 2 49 12 35 L 40 43 Q 33 60 40 77 Z', className: 'caries-left' },
  {
    key: 'center',
    d: 'M 40 43 Q 60 36 79 43 Q 86 60 79 77 Q 60 85 40 77 Q 33 60 40 43 Z',
    className: 'caries-center',
  },
];
const LATERAL_ZONES: { key: ToothZone; d: string; className: string }[] = [
  { key: 'left', d: 'M 22 218 C 8 207 6 189 12 174 L 38 172 L 38 201 Z', className: 'caries-left' },
  {
    key: 'bottom',
    d: 'M 12 174 C 15 155 30 143 49 144 C 70 140 96 145 108 161 L 83 172 Q 60 165 38 172 Z',
    className: 'caries-bottom',
  },
  {
    key: 'right',
    d: 'M 108 161 C 121 176 122 199 108 215 L 83 201 L 83 172 Z',
    className: 'caries-right',
  },
  {
    key: 'top',
    d: 'M 108 215 C 98 230 87 235 76 224 C 68 216 63 218 56 226 C 43 239 32 225 22 218 L 38 201 Q 60 207 83 201 Z',
    className: 'caries-top',
  },
  {
    key: 'center',
    d: 'M 38 172 Q 60 165 83 172 L 83 201 Q 60 207 38 201 Z',
    className: 'caries-center',
  },
];
const FISSURE_PATHS = [
  'M 24 55 Q 44 49 58 62 Q 75 66 102 53',
  'M 58 62 Q 62 45 58 29',
  'M 58 62 Q 55 79 60 96',
  'M 77 63 Q 86 72 91 81',
];
const LATERAL_RIDGE_PATHS: string[] = ['M 25 205 Q 39 216 53 205', 'M 72 205 Q 88 218 101 204'];
const commonTransform = `translate(${TOOTH_X + COMMON_OFFSET_X}, ${COMMON_Y + COMMON_OFFSET_Y}) rotate(${TOOTH_TILT_DEG}) scale(${COMMON_SCALE_X}, ${COMMON_SCALE_Y}) translate(-60,0)`;
const topTransform = `translate(${TOOTH_X + TOP_OFFSET_X}, ${TOP_Y + TOP_OFFSET_Y}) rotate(${TOOTH_TILT_DEG}) scale(${TOP_SCALE}) translate(-60,-60)`;
export const tooth55Geometry: ToothGeometry = {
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
    { x: 8, y: 30 },
    { x: 61, y: 10 },
    { x: 121, y: 35 },
  ],
  canalDirection: 'up' as 'down' | 'up',
};
