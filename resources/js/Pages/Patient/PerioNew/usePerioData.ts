import { useDispatch, useSelector } from 'react-redux';
import * as S from '../../../Redux/Formula/selectors';
import * as A from '../../../Redux/Formula';
import type { Jaw, Side, Metric, Measurement, Diagnosis, Surface } from './types';
import { measurement } from './perio.helpers';
export function usePerioData() {
  const dispatch = useDispatch<any>();
  const diagnosis = (useSelector(S.perioDiagnozisSelector) ?? {}) as Diagnosis;
  const statusChange = useSelector(S.getPerioStatusChangeSelector);
  const uvG = useSelector(S.getPerioYK1828VDataSelector),
    uvP = useSelector(S.getPerioZ1828VDataSelector);
  const uoG = useSelector(S.getPerioYK1828ODataSelector),
    uoP = useSelector(S.getPerioZ1828ODataSelector);
  const lvG = useSelector(S.getPerioYK4838VDataSelector),
    lvP = useSelector(S.getPerioZ4838VDataSelector);
  const loG = useSelector(S.getPerioYK4838ODataSelector),
    loP = useSelector(S.getPerioZ4838ODataSelector);
  const normalize = (a: unknown[]) => Array.from({ length: 48 }, (_, i) => measurement(a?.[i]));
  const data: Record<Jaw, Record<Side, Surface>> = {
    upper: {
      vest: { gm: normalize(uvG), ppd: normalize(uvP) },
      oral: { gm: normalize(uoG), ppd: normalize(uoP) },
    },
    lower: {
      vest: { gm: normalize(lvG), ppd: normalize(lvP) },
      oral: { gm: normalize(loG), ppd: normalize(loP) },
    },
  };
  const actions = {
    upper: {
      vest: { gm: A.setPerioYK1828VestData, ppd: A.setPerioZ1828VestData },
      oral: { gm: A.setPerioYK1828OralData, ppd: A.setPerioZ1828OralData },
    },
    lower: {
      vest: { gm: A.setPerioYK4838VestData, ppd: A.setPerioZ4838VestData },
      oral: { gm: A.setPerioYK4838OralData, ppd: A.setPerioZ4838OralData },
    },
  };
  return {
    data,
    diagnosis,
    update(jaw: Jaw, side: Side, metric: Metric, index: number, value: Measurement) {
      const next = [...data[jaw][side][metric]];
      next[index] = value;
      dispatch(actions[jaw][side][metric](next));
    },
    updateTooth(tooth: number, key: string, value: unknown) {
      const k = `tooth${tooth}`;
      dispatch(A.setPerioDiagnoze({ ...diagnosis, [k]: { ...diagnosis[k], [key]: value } }));
      if (key === 'status') dispatch(A.setPerioStatusChange(!statusChange));
    },
  };
}
