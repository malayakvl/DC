import type { ToothZone, ToothGeometry } from './tooth48';
const TOOTH_X = 210;
const LABEL_X = 247;
const LABEL_Y = 720;
const TOP_Y = 568; // плавнее спускаемся к 17 (589.5)
const COMMON_Y = 275; // убираем чрезмерный взлёт вверх относительно 17 (340)

const TOOTH_TILT_DEG = -6; // мягкий разворот дуги вместо -8

const COMMON_SCALE_X = 1.32;
const COMMON_SCALE_Y = 1.45; // было 1.7 — корень не уезжает так высоко
const COMMON_OFFSET_X = -6;
const COMMON_OFFSET_Y = 0;

const TOP_SCALE = 1.18;
const TOP_OFFSET_X = 0;
const TOP_OFFSET_Y = 0;

// Верхняя восьмёрка: небольшая вариабельная коронка с сердцевидной формой.
// Дистолингвальная часть намеренно редуцирована, а контур не повторяет нижние моляры.
const OCCLUSAL_CONTOUR =
  'M 25,27 C 34,17 47,15 57,24 C 63,18 73,16 82,21 C 92,27 98,39 97,50 C 101,61 98,72 91,81 C 86,90 77,96 67,94 C 61,98 53,97 46,93 C 36,90 29,82 25,72 C 20,62 18,39 25,27 Z';

// Неровная жевательная площадка оставляет эмалевый валик по краю.
const OCCLUSAL_INNER_FIELD =
  'M 32,34 C 40,27 48,27 57,33 C 63,27 71,27 78,31 C 86,36 90,45 88,53 C 92,61 89,69 84,76 C 79,82 71,87 65,84 C 60,89 54,88 48,84 C 41,82 35,76 32,69 C 28,61 27,42 32,34 Z';

const OCCLUSAL_ZONES: { key: ToothZone; d: string; className: string }[] = [
  {
    key: 'top',
    className: 'caries-top',
    d: 'M 34,28 C 44,21 53,24 60,23 C 67,24 76,21 86,28 L 75,41 C 66,38 54,38 45,41 Z',
  },
  {
    key: 'right',
    className: 'caries-right',
    d: 'M 86,28 C 95,38 93,50 96,60 C 93,70 95,82 86,92 L 75,78 C 78,66 78,54 75,41 Z',
  },
  {
    key: 'bottom',
    className: 'caries-bottom',
    d: 'M 86,92 C 76,99 67,96 60,97 C 53,96 44,99 34,92 L 45,78 C 54,82 66,82 75,78 Z',
  },
  {
    key: 'left',
    className: 'caries-left',
    d: 'M 34,92 C 25,82 27,70 24,60 C 27,50 25,38 34,28 L 45,41 C 42,54 42,66 45,78 Z',
  },
  {
    key: 'center',
    className: 'caries-center',
    d: 'M 45,41 C 54,38 66,38 75,41 C 78,54 78,66 75,78 C 66,82 54,82 45,78 C 42,66 42,54 45,41 Z',
  },
];

// Короткие добавочные бороздки расходятся от центральной ямки — характерная
// нерегулярность верхнего третьего моляра.
const FISSURE_PATHS = [
  'M 35,58 C 42,54 48,57 54,59 C 60,61 65,57 71,55 C 76,53 81,55 85,58',
  'M 54,59 C 52,51 54,43 50,37',
  'M 54,59 C 57,66 56,73 60,79',
  'M 71,55 C 72,48 75,43 78,39',
  'M 62,59 C 66,64 72,68 76,74',
];

// Щёчный силуэт верхней восьмёрки: компактная низкая коронка, менее правильная,
// чем у 17, с двумя сглаженными щёчными бугорками.
const LATERAL_CROWN_CONTOUR =
  'M 20,130 C 31,120 45,118 55,122 C 59,124 62,124 66,121 C 77,118 91,121 100,130 C 105,140 104,151 100,160 L 96,171 C 87,178 76,182 65,178 C 61,175 58,175 54,178 C 43,181 31,177 22,170 L 17,159 C 14,148 14,138 20,130 Z';

const CROWN_DISCOLORATION_CONTOUR =
  'M 25,135 C 35,127 47,126 55,130 C 59,132 62,132 66,129 C 76,126 87,128 95,135 L 97,157 C 92,167 78,172 65,169 C 61,167 59,167 55,169 C 42,172 28,168 22,157 Z';

// Три корня верхней восьмёрки обычно сходятся рано; здесь они читаются как
// единый короткий конус с мягкими продольными долями.
const FUSED_ROOTS_CONTOUR =
  'M 24,128 C 25,107 27,86 31,65 C 34,44 39,27 47,18 C 51,14 55,17 57,28 C 59,18 65,14 69,20 C 75,31 78,49 80,65 C 85,84 90,106 96,128 Z';

// Общая пульповая камера и узкий канал в зоне слияния корней.
const ROOT_PULP_CONTOUR =
  'M 45,154 C 51,159 69,159 75,154 L 70,132 L 66,132 L 63,37 C 62,29 59,26 56,31 L 55,125 L 49,132 Z';

const LATERAL_RIDGE_PATHS = ['M 42,126 C 45,138 46,149 48,160', 'M 78,126 C 75,139 74,150 72,161'];

const LATERAL_ZONES: { key: ToothZone; d: string; className: string }[] = [
  {
    key: 'top',
    className: 'caries-top',
    d: 'M 18,128 C 38,118 82,118 102,128 L 96,142 C 76,134 44,134 24,142 Z',
  },
  {
    key: 'left',
    className: 'caries-left',
    d: 'M 18,128 L 24,142 C 22,152 24,162 28,170 L 16,164 C 13,153 14,140 18,128 Z',
  },
  {
    key: 'right',
    className: 'caries-right',
    d: 'M 102,128 C 106,140 107,153 104,164 L 92,170 C 96,162 98,152 96,142 Z',
  },
  {
    key: 'center',
    className: 'caries-center',
    d: 'M 24,142 C 44,134 76,134 96,142 L 92,170 C 74,176 46,176 28,170 Z',
  },
];

const PULP_CHAMBER_CONTOUR = 'M 45,154 C 51,159 69,159 75,154 L 70,132 L 49,132 Z';
const commonTransform = `translate(${TOOTH_X + COMMON_OFFSET_X}, ${COMMON_Y + COMMON_OFFSET_Y}) rotate(${TOOTH_TILT_DEG} 60 95) translate(60, 95) scale(${COMMON_SCALE_X}, ${COMMON_SCALE_Y}) translate(-60, -95)`;
const topTransform = `translate(${TOOTH_X + TOP_OFFSET_X}, ${TOP_Y + TOP_OFFSET_Y}) rotate(${TOOTH_TILT_DEG} 60 60) translate(60, 60) scale(${TOP_SCALE}) translate(-60, -60)`;
const detailPath1 = 'M 48,60 L 72,60 M 60,48 L 60,72 M 51,51 L 69,69 M 69,51 L 51,69';
const detailPath2 =
  'M 18,12 C 40,2 80,2 102,12 C 115,32 114,50 116,60 C 114,70 115,88 102,108 C 80,118 40,118 18,108 C 5,88 6,70 4,60 C 6,50 5,32 18,12 Z M 26,18 C 14,29 16,47 12,60 C 16,73 14,91 26,102 C 38,111 51,106 60,108 C 69,106 82,111 94,102 C 106,91 104,73 108,60 C 104,47 106,29 94,18 C 82,9 69,14 60,12 C 51,14 38,9 26,18 Z';
const detailPath3 = 'M 15,34 C 36,8 84,8 105,34 L 97,41 C 78,20 42,20 23,41 Z';
const detailPath4 = 'M 52,140 L 57,139 L 55,54 L 51,55 Z';
const detailPath5 = 'M 52,128 L 58,128 L 55,54 L 51,55 Z';
const detailPath6 = 'M 24,178 C 42,186 78,186 96,178 L 96,124 C 76,114 44,114 24,124 Z';
const detailPath7 = 'M 26,180 C 44,188 76,188 94,180 L 96,126 C 74,116 46,116 24,126 Z';
const detailPath8 = 'M 24,126 L 96,126 L 80,108 L 40,108 Z';
const detailPath9 = 'M 42,112 L 78,112 L 72,36 C 70,28 50,28 48,36 Z';
const detailPath10 = 'M 23,130 C 44,120 76,120 97,130 L 94,120 C 75,111 45,111 26,120 Z';
const detailPath11 = 'M 17,132 C 42,120 78,120 103,132 L 100,112 C 76,102 44,102 20,112 Z';
export const tooth18Geometry: ToothGeometry = {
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
  rootApices: [{ x: 59, y: 17 }],
  canalDirection: 'up',
};
