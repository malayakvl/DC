import type { ToothZone, ToothGeometry } from './tooth48';
const TOOTH_X = 651.5;
const LABEL_X = 631.1;
const LABEL_Y = 720;
const TOP_Y = 595;
const COMMON_Y = 365;
const TOOTH_TILT_DEG = 0;
const COMMON_SCALE_X = 0.94;
const COMMON_SCALE_Y = 1.02;
const COMMON_OFFSET_X = 0;
const COMMON_OFFSET_Y = 10;
const TOP_SCALE = 0.98;
const TOP_OFFSET_X = 0;
const TOP_OFFSET_Y = 0;
type ZoneConfig = { key: ToothZone; className: string; d: string };
const OCCLUSAL_CONTOUR =
  'M27.0 26.0C38.0 13.0 52.0 10.0 60.0 17.0C69.0 10.0 83.0 13.0 94.0 26.0C106.0 42.0 105.0 70.0 94.0 88.0C83.0 102.0 69.0 107.0 60.0 107.0C51.0 107.0 37.0 102.0 26.0 88.0C15.0 70.0 14.0 42.0 27.0 26.0Z';
const OCCLUSAL_INNER_FIELD =
  'M35.0 34.0C44.0 24.0 54.0 22.0 60.0 28.0C67.0 22.0 77.0 24.0 86.0 34.0C95.0 46.0 94.0 67.0 85.0 80.0C76.0 91.0 66.0 94.0 60.0 94.0C54.0 94.0 44.0 91.0 35.0 80.0C26.0 67.0 25.0 46.0 35.0 34.0Z';
const OCCLUSAL_ZONES: ZoneConfig[] = [
  {
    key: 'center',
    className: 'caries-center',
    d: 'M49.0 52.0C56.0 48.0 65.0 48.0 72.0 52.0C77.0 57.0 77.0 64.0 72.0 68.0C65.0 72.0 56.0 72.0 49.0 68.0C44.0 64.0 44.0 57.0 49.0 52.0Z',
  },
  {
    key: 'top',
    className: 'caries-top',
    d: 'M36.0 32.0C50.0 23.0 71.0 23.0 85.0 32.0L72.0 52.0C65.0 48.0 56.0 48.0 49.0 52.0L36.0 32.0Z',
  },
  {
    key: 'bottom',
    className: 'caries-bottom',
    d: 'M35.0 81.0L49.0 68.0C56.0 72.0 65.0 72.0 72.0 68.0L85.0 81.0C76.0 93.0 66.0 95.0 60.0 95.0C54.0 95.0 44.0 93.0 35.0 81.0Z',
  },
  {
    key: 'left',
    className: 'caries-left target',
    d: 'M36.0 32.0L49.0 52.0C44.0 57.0 44.0 64.0 49.0 68.0L35.0 81.0C25.0 68.0 25.0 44.0 36.0 32.0Z',
  },
  {
    key: 'right',
    className: 'caries-right',
    d: 'M85.0 32.0C95.0 44.0 95.0 68.0 85.0 81.0L72.0 68.0C77.0 64.0 77.0 57.0 72.0 52.0L85.0 32.0Z',
  },
];
const FISSURE_PATHS = [
  'M40.0 61.0C47.0 57.0 54.0 58.0 60.0 61.0C66.0 58.0 73.0 57.0 80.0 61.0',
  'M60.0 61.0C57.0 53.0 59.0 46.0 64.0 40.0',
  'M60.0 61.0C63.0 69.0 60.0 76.0 55.0 82.0',
];
const LATERAL_CROWN_CONTOUR =
  'M19.0 172.0C23.0 156.0 35.0 147.0 47.0 150.0C53.0 153.0 56.0 153.0 60.0 149.0C65.0 153.0 68.0 153.0 74.0 150.0C86.0 147.0 97.0 156.0 101.0 172.0C106.0 194.0 103.0 222.0 91.0 240.0C81.0 254.0 69.0 259.0 60.0 259.0C51.0 259.0 39.0 254.0 29.0 240.0C17.0 222.0 14.0 194.0 19.0 172.0Z';
const FUSED_ROOTS_CONTOUR =
  'M21.0 168.0C24.0 127.0 35.0 71.0 49.0 35.0C54.0 21.0 64.0 19.0 71.0 32.0C85.0 67.0 97.0 124.0 101.0 168.0C79.0 153.0 43.0 153.0 21.0 168.0Z';
const CROWN_DISCOLORATION_CONTOUR =
  'M29.0 180.0C32.0 165.0 46.0 160.0 60.0 165.0C74.0 160.0 88.0 165.0 91.0 180.0C95.0 199.0 91.0 220.0 83.0 235.0C75.0 246.0 67.0 249.0 60.0 249.0C53.0 249.0 45.0 246.0 37.0 235.0C29.0 220.0 25.0 199.0 29.0 180.0Z';
const LATERAL_RIDGE_PATHS = [
  'M31.0 174.0C43.0 167.0 53.0 167.0 60.0 173.0',
  'M60.0 173.0C68.0 167.0 78.0 167.0 89.0 174.0',
];
const LATERAL_ZONES: ZoneConfig[] = [
  {
    key: 'center',
    className: 'caries-center',
    d: 'M48.0 197.0C56.0 192.0 65.0 192.0 73.0 197.0C78.0 203.0 78.0 216.0 73.0 222.0C65.0 227.0 56.0 227.0 48.0 222.0C43.0 216.0 43.0 203.0 48.0 197.0Z',
  },
  {
    key: 'top',
    className: 'caries-top',
    d: 'M28.0 181.0C31.0 167.0 47.0 163.0 60.0 163.0C73.0 163.0 89.0 167.0 92.0 181.0L73.0 197.0C65.0 192.0 56.0 192.0 48.0 197.0L28.0 181.0Z',
  },
  {
    key: 'bottom',
    className: 'caries-bottom',
    d: 'M36.0 235.0L48.0 222.0C56.0 227.0 65.0 227.0 73.0 222.0L84.0 235.0C74.0 246.0 67.0 249.0 60.0 249.0C53.0 249.0 46.0 246.0 36.0 235.0Z',
  },
  {
    key: 'left',
    className: 'caries-left target',
    d: 'M28.0 181.0L48.0 197.0C43.0 203.0 43.0 216.0 48.0 222.0L36.0 235.0C27.0 221.0 24.0 200.0 28.0 181.0Z',
  },
  {
    key: 'right',
    className: 'caries-right',
    d: 'M92.0 181.0C96.0 200.0 93.0 221.0 84.0 235.0L73.0 222.0C78.0 216.0 78.0 203.0 73.0 197.0L92.0 181.0Z',
  },
];
const ROOT_PULP_CONTOUR =
  'M58.0 23.0L57.5 35.0C59.0 67.0 59.0 115.0 58.0 167.0H62.0C62.5 115.0 62.5 67.0 61.0 35.0L61.5 23.0H58.0Z';
const PULP_CHAMBER_CONTOUR = 'M50.0 167.0H74.0L69.0 197.0H54.0L50.0 167.0Z';
const topTransform = `translate(${TOOTH_X + TOP_OFFSET_X}, ${TOP_Y + TOP_OFFSET_Y}) scale(${TOP_SCALE}) rotate(${TOOTH_TILT_DEG}) translate(-60,-60)`;
const commonTransform = `translate(${TOOTH_X + COMMON_OFFSET_X}, ${COMMON_Y + COMMON_OFFSET_Y}) scale(${COMMON_SCALE_X}, ${COMMON_SCALE_Y}) rotate(${TOOTH_TILT_DEG}) translate(-60,-155)`;
const detailPath1 = 'M48,60 L72,60 M60,48 L60,72 M51,51 L69,69 M69,51 L51,69';
const detailPath2 =
  'M24.0 19.0C44.0 7.0 77.0 7.0 97.0 19.0C110.0 36.0 110.0 73.0 97.0 91.0C83.0 107.0 69.0 111.0 60.0 111.0C51.0 111.0 37.0 107.0 23.0 91.0C10.0 73.0 10.0 36.0 24.0 19.0Z' +
  OCCLUSAL_CONTOUR;
const detailPath3 =
  'M28.0 24.0C46.0 13.0 75.0 13.0 93.0 24.0L85.0 32.0C71.0 23.0 50.0 23.0 36.0 32.0L28.0 24.0Z';
const detailPath4 = 'M58.0 63.0H62.0L61.0 193.0H59.0L58.0 63.0Z';
const detailPath5 = 'M58.0 53.0H62.0L61.0 167.0H59.0L58.0 53.0Z';
const detailPath6 = 'M24.0 165.0L45.0 153.0H79.0L99.0 165.0L94.0 191.0H29.0L24.0 165.0Z';
const detailPath7 = LATERAL_CROWN_CONTOUR;
const detailPath8 = 'M38.0 151.0H85.0L93.0 167.0H31.0L38.0 151.0Z';
const detailPath9 = 'M48.0 55.0C56.0 48.0 68.0 48.0 76.0 55.0L83.0 153.0H41.0L48.0 55.0Z';
const detailPath10 =
  'M22.0 167.0C43.0 154.0 78.0 154.0 100.0 167.0L97.0 173.0C77.0 161.0 45.0 161.0 25.0 173.0L22.0 167.0Z';
const detailPath11 =
  'M18.0 170.0C21.0 153.0 43.0 148.0 60.0 148.0C77.0 148.0 99.0 153.0 102.0 170.0L98.0 175.0C95.0 161.0 76.0 157.0 60.0 157.0C44.0 157.0 25.0 161.0 22.0 175.0L18.0 170.0Z';
export const tooth15Geometry: ToothGeometry = {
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
  rootApices: [{ x: 60, y: 24 }],
  canalDirection: 'up',
};
