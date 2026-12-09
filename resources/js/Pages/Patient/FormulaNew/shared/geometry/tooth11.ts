import type { ToothZone, ToothGeometry } from './tooth48';
const TOOTH_X = 998.5;
const LABEL_X = 981.6768;
const LABEL_Y = 720;
const TOP_Y = 604.5;
const COMMON_Y = 432;

const TOOTH_TILT_DEG = 0;

const COMMON_SCALE_X = 1.05;
const COMMON_SCALE_Y = 1.0;
const COMMON_OFFSET_X = -5;
const COMMON_OFFSET_Y = 0;

const TOP_SCALE = 1.02;
const TOP_OFFSET_X = 0;
const TOP_OFFSET_Y = 0;

type ZoneConfig = { key: ToothZone; className: string; d: string };
const OCCLUSAL_CONTOUR =
  'M 60  30  C 71.88  29.78  77.32  28.92  87  32  C 96.68  35.08  100.7  37.62  104  44  C 107.3  50.38  105.74  53.96  102  61  C 98.26  68.04  92.94  69.62  87  76  C 81.06  82.38  80.94  85.82  75  90  C 69.06  94.18  66.6  95.22  60  95  C 53.4  94.78  50.94  93.62  45  89  C 39.06  84.38  38.72  80.38  33  74  C 27.28  67.62  22.3  66.38  19  60  C 15.7  53.62  14.92  50.94  18  45  C 21.08  39.06  23.76  36.3  33  33  C 42.24  29.7  48.12  30.22  60  30  Z';
const OCCLUSAL_INNER_FIELD =
  'M 60  38  C 68.8  37.78  72.52  37.36  80  40  C 87.48  42.64  91.58  44.94  94  50  C 96.42  55.06  94.3  58.16  91  63  C 87.7  67.84  83.62  67.82  79  72  C 74.38  76.18  74.18  78.7  70  82  C 65.82  85.3  64.4  87  60  87  C 55.6  87  54.18  85.52  50  82  C 45.82  78.48  45.4  75.62  41  71  C 36.6  66.38  32.86  65.62  30  61  C 27.14  56.38  25.8  54.4  28  50  C 30.2  45.6  32.96  43.64  40  41  C 47.04  38.36  51.2  38.22  60  38  Z';
const LATERAL_CROWN_CONTOUR =
  'M 20  202  C 26  194.8  36.4  196.6  47  196  C 57.6  195.4  64.6  197.2  73  199  C 81.4  200.8  83.4  194.6  89  205  C 94.6  215.4  98  234.4  101  251  C 104  267.6  104.6  278.2  104  288  C 103.4  297.8  106.2  296.8  98  300  C 89.8  303.2  76.6  304  63  304  C 49.4  304  38.6  304  30  300  C 21.4  296  22.6  297.6  20  284  C 17.4  270.4  17  248.4  17  232  C 17  215.6  14  209.2  20  202  Z';
const FUSED_ROOTS_CONTOUR =
  'M 36  23  C 42.09  8.09  45.91  8.82  52  21  C 58.09  33.18  59.75  55.17  65  81  C 70.25  106.83  71.75  118.17  77  144  C 82.25  169.83  90.84  192.45  90  204  C 89.16  215.55  82.03  200.68  73  199  C 63.97  197.32  58.13  195.37  47  196  C 35.87  196.63  26.3  208.09  20  202  C 13.7  195.91  16.37  190.1  17  167  C 17.63  143.9  19.01  122.24  23  92  C 26.99  61.76  29.91  37.91  36  23  Z';
const ROOT_PULP_CONTOUR =
  'M52  215  L42  215  C42  182  38  150  34  118  C32  88  30  58  31  36  L36  36  C38  64  41  91  43  118  C47  150  51  182  52  215  Z';
const PULP_CHAMBER_CONTOUR =
  'M65  248  L64  250  L48  251  L47  249  C44  238  42  226  42  215  L52  215  C56  225  59  236  65  248  Z';
const CROWN_DISCOLORATION_CONTOUR =
  'M28  210  Q56  198  82  213  C92  238  99  277  91  292  Q60  305  32  291  C24  270  23  233  28  210  Z';
const detailPath1 = 'M52 60 L68 60 M60 52 L60 68';
const detailPath2 =
  'M 60  30  C 71.88  29.78  77.32  28.92  87  32  C 96.68  35.08  100.7  37.62  104  44  C 107.3  50.38  105.74  53.96  102  61  C 98.26  68.04  92.94  69.62  87  76  C 81.06  82.38  80.94  85.82  75  90  C 69.06  94.18  66.6  95.22  60  95  C 53.4  94.78  50.94  93.62  45  89  C 39.06  84.38  38.72  80.38  33  74  C 27.28  67.62  22.3  66.38  19  60  C 15.7  53.62  14.92  50.94  18  45  C 21.08  39.06  23.76  36.3  33  33  C 42.24  29.7  48.12  30.22  60  30  Z M 60  38  C 68.8  37.78  72.52  37.36  80  40  C 87.48  42.64  91.58  44.94  94  50  C 96.42  55.06  94.3  58.16  91  63  C 87.7  67.84  83.62  67.82  79  72  C 74.38  76.18  74.18  78.7  70  82  C 65.82  85.3  64.4  87  60  87  C 55.6  87  54.18  85.52  50  82  C 45.82  78.48  45.4  75.62  41  71  C 36.6  66.38  32.86  65.62  30  61  C 27.14  56.38  25.8  54.4  28  50  C 30.2  45.6  32.96  43.64  40  41  C 47.04  38.36  51.2  38.22  60  38  Z';
const detailPath3 =
  'M 60  29  C 72.32  28.78  78.1  27.92  88  31  C 97.9  34.08  101.48  38.6  105  43  C 108.52  47.4  108.84  51.22  104  51  C 99.16  50.78  92.68  44.2  83  42  C 73.32  39.8  70.12  41  60  41  C 49.88  41  46.46  39.8  37  42  C 27.54  44.2  21.62  50.56  17  51  C 12.38  51.44  12.7  48.18  16  44  C 19.3  39.82  22.32  35.3  32  32  C 41.68  28.7  47.68  29.22  60  29  Z';
const detailPath4 = 'M33  40  L48  294  L77  290  L59  40  Z';
const detailPath5 = 'M33  40  L38  196  L54  196  L38  40  Z';
const detailPath6 =
  'M 20  202  C 26  194.8  36.4  196.6  47  196  C 57.6  195.4  64.6  197.2  73  199  C 81.4  200.8  83.4  194.6  89  205  C 94.6  215.4  98  234.4  101  251  C 104  267.6  104.6  278.2  104  288  C 103.4  297.8  106.2  296.8  98  300  C 89.8  303.2  76.6  304  63  304  C 49.4  304  38.6  304  30  300  C 21.4  296  22.6  297.6  20  284  C 17.4  270.4  17  248.4  17  232  C 17  215.6  14  209.2  20  202  Z';
const detailPath7 =
  'M 20  202  C 26  194.8  36.4  196.6  47  196  C 57.6  195.4  64.6  197.2  73  199  C 81.4  200.8  83.4  194.6  89  205  C 94.6  215.4  98  234.4  101  251  C 104  267.6  104.6  278.2  104  288  C 103.4  297.8  106.2  296.8  98  300  C 89.8  303.2  76.6  304  63  304  C 49.4  304  38.6  304  30  300  C 21.4  296  22.6  297.6  20  284  C 17.4  270.4  17  248.4  17  232  C 17  215.6  14  209.2  20  202  Z';
const detailPath8 =
  'M88  205  C78  192  60  184  39  186  C27  189  19  198  16  210  L31  161  L65  159  Z';
const detailPath9 =
  'M74  168  L24  173  C22  120  20  67  21  16  C29  9  40  8  51  15  C63  66  69  117  74  168  Z';
const detailPath10 =
  'M 24  201  C 29.6  195.4  40.8  195.6  51  195  C 61.2  194.4  67.6  196  75  198  C 82.4  200  85.2  200  88  205  C 90.8  210  102  219.4  89  223  C 76  226.6  36  227.4  23  223  C 10  218.6  18.4  206.6  24  201  Z';
const detailPath11 =
  'M 24  201  C 29.6  195.4  40.8  195.6  51  195  C 61.2  194.4  67.6  196  75  198  C 82.4  200  85.2  200  88  205  C 90.8  210  102  219.4  89  223  C 76  226.6  36  227.4  23  223  C 10  218.6  18.4  206.6  24  201  Z';
const OCCLUSAL_ZONES: ZoneConfig[] = [
  {
    key: 'left',
    className: 'caries-left',
    d: 'M19  47  C32  54  43  62  47  73  L36  74  C28  67  20  60  19  47  Z',
  },
  {
    key: 'bottom',
    className: 'caries-bottom',
    d: 'M36  74  L47  73  C56  72  66  72  75  74  L84  75  L74  88  L60  94  L46  88  Z',
  },
  {
    key: 'right',
    className: 'caries-right',
    d: 'M75  74  C78  64  89  54  103  46  C103  59  95  67  84  75  Z',
  },
  {
    key: 'top',
    className: 'caries-top',
    d: 'M19  47  C23  37  39  33  60  33  C81  33  97  37  103  46  C89  54  78  64  75  74  C66  72  56  72  47  73  C43  62  32  54  19  47  Z',
  },
];
const LATERAL_ZONES: ZoneConfig[] = [
  {
    key: 'left',
    className: 'caries-left',
    d: 'M13  243  C13  264  15  282  23  296  C31  305  42  308  52  309  L39  247  C31  242  22  238  13  243  Z',
  },
  {
    key: 'right',
    className: 'caries-right',
    d: 'M92  308  L102  298  C106  279  105  256  96  236  L80  247  L92  308  Z',
  },
  {
    key: 'top',
    className: 'caries-top',
    d: 'M13  243  C17  222  28  203  44  198  C65  194  84  201  96  236  L80  247  L92  308  L61  310  L52  309  L39  247  Z',
  },
];
const FISSURE_PATHS: string[] = [];
const LATERAL_RIDGE_PATHS = [
  'M36  208 C33  234  33  264  37  287',
  'M66  204 C63  236  63  268  65  301',
  'M87  209 C91  234  92  261  88  285',
];
const topTransform = `translate(${TOOTH_X}, ${TOP_Y}) scale(${TOP_SCALE}) translate(-60,-60)`;
const commonTransform = `translate(${TOOTH_X + COMMON_OFFSET_X}, ${COMMON_Y + COMMON_OFFSET_Y}) scale(${COMMON_SCALE_X}, ${COMMON_SCALE_Y}) translate(-60,-210)`;
export const tooth11Geometry: ToothGeometry = {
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
  rootApices: [{ x: 44, y: 19 }],
  canalDirection: 'up',
};
