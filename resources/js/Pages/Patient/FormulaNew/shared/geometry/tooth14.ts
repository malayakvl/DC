import type { ToothZone, ToothGeometry } from './tooth48';
const TOOTH_X = 738;
const LABEL_X = 717.8535;
const LABEL_Y = 720;
const TOP_Y = 596;
const COMMON_Y = 385;
const TOOTH_TILT_DEG = 0;
const COMMON_SCALE_X = 0.98;
const COMMON_SCALE_Y = 1.02;
const COMMON_OFFSET_X = 0;
const COMMON_OFFSET_Y = 0;
const TOP_SCALE = 1.0;
const TOP_OFFSET_X = 0;
const TOP_OFFSET_Y = 0;
type ZoneConfig = { key: ToothZone; className: string; d: string };
const OCCLUSAL_CONTOUR =
  'M 23.0 29.0 C 35.0 15.0 51.0 11.0 61.0 18.0 C 71.0 11.0 88.0 15.0 98.0 29.0 C 107.0 43.0 105.0 69.0 94.0 85.0 C 82.0 100.0 68.0 105.0 60.0 105.0 C 51.0 105.0 37.0 100.0 25.0 85.0 C 15.0 69.0 13.0 43.0 23.0 29.0 Z';
const OCCLUSAL_INNER_FIELD =
  'M 32.0 37.0 C 41.0 25.0 53.0 22.0 61.0 28.0 C 69.0 22.0 80.0 25.0 89.0 37.0 C 97.0 48.0 95.0 67.0 86.0 79.0 C 77.0 91.0 66.0 95.0 60.0 95.0 C 53.0 95.0 42.0 91.0 33.0 79.0 C 24.0 67.0 22.0 48.0 32.0 37.0 Z';
const OCCLUSAL_ZONES: ZoneConfig[] = [
  {
    key: 'center',
    className: 'caries-center',
    d: 'M 48.0 52.0 C 56.0 47.0 65.0 47.0 73.0 52.0 C 78.0 57.0 78.0 64.0 73.0 68.0 C 65.0 73.0 56.0 73.0 48.0 68.0 C 43.0 64.0 43.0 57.0 48.0 52.0 Z',
  },
  {
    key: 'top',
    className: 'caries-top',
    d: 'M 34.0 31.0 C 49.0 22.0 72.0 22.0 87.0 31.0 L 73.0 52.0 C 65.0 47.0 56.0 47.0 48.0 52.0 L 34.0 31.0 Z',
  },
  {
    key: 'bottom',
    className: 'caries-bottom',
    d: 'M 33.0 82.0 L 48.0 68.0 C 56.0 73.0 65.0 73.0 73.0 68.0 L 87.0 82.0 C 77.0 94.0 67.0 97.0 60.0 97.0 C 53.0 97.0 43.0 94.0 33.0 82.0 Z',
  },
  {
    key: 'left',
    className: 'caries-left target',
    d: 'M 34.0 31.0 L 48.0 52.0 C 43.0 57.0 43.0 64.0 48.0 68.0 L 33.0 82.0 C 23.0 69.0 23.0 43.0 34.0 31.0 Z',
  },
  {
    key: 'right',
    className: 'caries-right',
    d: 'M 87.0 31.0 C 97.0 43.0 97.0 69.0 87.0 82.0 L 73.0 68.0 C 78.0 64.0 78.0 57.0 73.0 52.0 L 87.0 31.0 Z',
  },
];
const FISSURE_PATHS = [
  'M 38.0 61.0 C 47.0 56.0 55.0 57.0 60.0 61.0 C 66.0 57.0 74.0 56.0 82.0 61.0',
  'M 60.0 61.0 C 57.0 53.0 60.0 46.0 66.0 39.0',
  'M 60.0 61.0 C 63.0 68.0 60.0 76.0 55.0 82.0',
];
const LATERAL_CROWN_CONTOUR =
  'M 16.0 172.0 C 18.0 155.0 32.0 144.0 47.0 145.0 C 56.0 142.0 63.0 149.0 68.0 150.0 C 80.0 145.0 96.0 152.0 103.0 172.0 C 108.0 194.0 105.0 223.0 92.0 242.0 C 80.0 257.0 69.0 261.0 60.0 261.0 C 51.0 261.0 39.0 257.0 27.0 242.0 C 14.0 223.0 11.0 194.0 16.0 172.0 Z';
const FUSED_ROOTS_CONTOUR =
  'M 18.0 168.0 C 20.0 128.0 28.0 72.0 42.0 34.0 C 48.0 21.0 55.0 22.0 58.0 35.0 C 60.0 59.0 59.0 83.0 58.0 105.0 H 62.0 C 61.0 83.0 60.0 59.0 62.0 35.0 C 65.0 22.0 72.0 21.0 78.0 34.0 C 92.0 72.0 100.0 128.0 103.0 168.0 C 79.0 153.0 42.0 153.0 18.0 168.0 Z';
const CROWN_DISCOLORATION_CONTOUR =
  'M 27.0 181.0 C 30.0 167.0 46.0 163.0 60.0 163.0 C 74.0 163.0 90.0 167.0 93.0 181.0 C 98.0 200.0 94.0 222.0 85.0 236.0 C 75.0 247.0 67.0 250.0 60.0 250.0 C 53.0 250.0 45.0 247.0 35.0 236.0 C 26.0 222.0 22.0 200.0 27.0 181.0 Z';
const LATERAL_RIDGE_PATHS = [
  'M 31.0 175.0 C 42.0 167.0 53.0 167.0 61.0 173.0',
  'M 61.0 173.0 C 70.0 166.0 80.0 168.0 90.0 176.0',
];
const LATERAL_ZONES: ZoneConfig[] = [
  {
    key: 'center',
    className: 'caries-center',
    d: 'M 47.0 197.0 C 56.0 192.0 65.0 192.0 74.0 197.0 C 79.0 203.0 79.0 216.0 74.0 222.0 C 65.0 227.0 56.0 227.0 47.0 222.0 C 42.0 216.0 42.0 203.0 47.0 197.0 Z',
  },
  {
    key: 'top',
    className: 'caries-top',
    d: 'M 26.0 181.0 C 29.0 167.0 46.0 163.0 60.0 163.0 C 74.0 163.0 91.0 167.0 94.0 181.0 L 74.0 197.0 C 65.0 192.0 56.0 192.0 47.0 197.0 L 26.0 181.0 Z',
  },
  {
    key: 'bottom',
    className: 'caries-bottom',
    d: 'M 35.0 236.0 L 47.0 222.0 C 56.0 227.0 65.0 227.0 74.0 222.0 L 85.0 236.0 C 75.0 247.0 67.0 250.0 60.0 250.0 C 53.0 250.0 45.0 247.0 35.0 236.0 Z',
  },
  {
    key: 'left',
    className: 'caries-left target',
    d: 'M 26.0 181.0 L 47.0 197.0 C 42.0 203.0 42.0 216.0 47.0 222.0 L 35.0 236.0 C 25.0 222.0 22.0 200.0 26.0 181.0 Z',
  },
  {
    key: 'right',
    className: 'caries-right',
    d: 'M 94.0 181.0 C 98.0 200.0 95.0 222.0 85.0 236.0 L 74.0 222.0 C 79.0 216.0 79.0 203.0 74.0 197.0 L 94.0 181.0 Z',
  },
];
const ROOT_PULP_CONTOUR =
  'M 47.5 23.0 L 47.0 34.0 C 49.5 69.0 51.0 115.0 52.5 167.0 H 56.0 C 54.5 115.0 53.0 69.0 50.5 34.0 L 51.0 23.0 Z M 69.5 23.0 L 70.0 34.0 C 67.5 69.0 65.5 115.0 64.0 167.0 H 67.5 C 69.0 115.0 71.0 69.0 73.5 34.0 L 73.0 23.0 Z';
const PULP_CHAMBER_CONTOUR = 'M 49.0 167.0 H 75.0 L 70.0 197.0 H 54.0 L 49.0 167.0 Z';
const topTransform = `translate(${TOOTH_X + TOP_OFFSET_X}, ${TOP_Y + TOP_OFFSET_Y}) scale(${TOP_SCALE}) rotate(${TOOTH_TILT_DEG}) translate(-60,-60)`;
const commonTransform = `translate(${TOOTH_X + COMMON_OFFSET_X}, ${COMMON_Y + COMMON_OFFSET_Y}) scale(${COMMON_SCALE_X}, ${COMMON_SCALE_Y}) rotate(${TOOTH_TILT_DEG}) translate(-60,-155)`;
const detailPath1 = 'M48,60 L72,60 M60,48 L60,72 M51,51 L69,69 M69,51 L51,69';
const detailPath2 =
  'M24.0 19.0C44.0 7.0 77.0 7.0 97.0 19.0C110.0 36.0 110.0 73.0 97.0 91.0C83.0 107.0 69.0 111.0 60.0 111.0C51.0 111.0 37.0 107.0 23.0 91.0C10.0 73.0 10.0 36.0 24.0 19.0Z' +
  OCCLUSAL_CONTOUR;
const detailPath3 =
  'M28.0 24.0C46.0 13.0 75.0 13.0 93.0 24.0L85.0 32.0C71.0 23.0 50.0 23.0 36.0 32.0L28.0 24.0Z';
const detailPath4 =
  'M 49.5 61.0 H 53.0 L 54.0 193.0 H 50.5 L 49.5 61.0 Z M 66.5 61.0 H 70.0 L 69.5 193.0 H 66.0 L 66.5 61.0 Z';
const detailPath5 = 'M 58.0 51.0 H 62.0 L 61.0 167.0 H 59.0 L 58.0 51.0 Z';
const detailPath6 =
  'M 22.0 165.0 L 44.0 153.0 H 80.0 L 101.0 165.0 L 96.0 191.0 H 28.0 L 22.0 165.0 Z';
const detailPath7 = LATERAL_CROWN_CONTOUR;
const detailPath8 = 'M 37.0 151.0 H 86.0 L 94.0 167.0 H 30.0 L 37.0 151.0 Z';
const detailPath9 = 'M 47.0 53.0 C 56.0 46.0 68.0 46.0 77.0 53.0 L 84.0 153.0 H 40.0 L 47.0 53.0 Z';
const detailPath10 =
  'M 20.0 167.0 C 42.0 154.0 79.0 154.0 102.0 167.0 L 99.0 173.0 C 78.0 161.0 44.0 161.0 23.0 173.0 L 20.0 167.0 Z';
const detailPath11 =
  'M 16.0 170.0 C 19.0 153.0 42.0 148.0 60.0 148.0 C 78.0 148.0 101.0 153.0 104.0 170.0 L 100.0 175.0 C 97.0 161.0 77.0 157.0 60.0 157.0 C 43.0 157.0 23.0 161.0 20.0 175.0 L 16.0 170.0 Z';
export const tooth14Geometry: ToothGeometry = {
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
    { x: 49, y: 26 },
    { x: 71, y: 26 },
  ],
  canalDirection: 'up',
};
