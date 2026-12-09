import { useSavedFormula } from '../FormulaViewContext';
import { useDispatch, useSelector } from 'react-redux';
import { setChangeDia, setSelectedToothNumber, setToothDiagnoze } from '@/Redux/Formula';
import {
  allTeethAdultSelector,
  getDiagnosisSelector,
  getSubDiagnosisSelector,
  getTeethDiagnozisSelector,
  getSealServicalColorSelector,
  getVinirColorSelector,
  getCeramicCrownColorSelector,
  getCeramicMCrownColorSelector,
  getMetalicCrownColorSelector,
  getZirconiaCrownColorSelector,
} from '@/Redux/Formula/selectors';
import setupDiagnoze from '@/lib/tFunctions';
import { excludeToothEffect } from '@/Constants';
import type { BoneStage } from '../geometry/boneGeometry';

export function useBoneDiagnosis(number: number) {
  const saved = useSavedFormula();
  const readOnly = saved !== null;
  const dispatch = useDispatch<any>();
  const diagnosis = useSelector((state: any) =>
    readOnly ? (undefined as ReturnType<typeof getDiagnosisSelector>) : getDiagnosisSelector(state)
  );
  const sub = useSelector((state: any) =>
    readOnly
      ? (undefined as ReturnType<typeof getSubDiagnosisSelector>)
      : getSubDiagnosisSelector(state)
  );
  const editTeeth = useSelector((state: any) =>
    readOnly
      ? (undefined as ReturnType<typeof getTeethDiagnozisSelector>)
      : getTeethDiagnozisSelector(state)
  );
  const all = useSelector((state: any) =>
    readOnly
      ? (undefined as ReturnType<typeof allTeethAdultSelector>)
      : allTeethAdultSelector(state)
  );
  const teeth = saved ?? editTeeth;
  const tooth = teeth?.[`tooth${number}`] ?? {};
  const cervical = useSelector((state: any) =>
    readOnly
      ? (undefined as ReturnType<typeof getSealServicalColorSelector>)
      : getSealServicalColorSelector(state)
  );
  const veneer = useSelector((state: any) =>
    readOnly
      ? (undefined as ReturnType<typeof getVinirColorSelector>)
      : getVinirColorSelector(state)
  );
  const ceramic = useSelector((state: any) =>
    readOnly
      ? (undefined as ReturnType<typeof getCeramicCrownColorSelector>)
      : getCeramicCrownColorSelector(state)
  );
  const mceramic = useSelector((state: any) =>
    readOnly
      ? (undefined as ReturnType<typeof getCeramicMCrownColorSelector>)
      : getCeramicMCrownColorSelector(state)
  );
  const metal = useSelector((state: any) =>
    readOnly
      ? (undefined as ReturnType<typeof getMetalicCrownColorSelector>)
      : getMetalicCrownColorSelector(state)
  );
  const zirconia = useSelector((state: any) =>
    readOnly
      ? (undefined as ReturnType<typeof getZirconiaCrownColorSelector>)
      : getZirconiaCrownColorSelector(state)
  );
  const stage: BoneStage | null =
    tooth.parodontit && ['pst1', 'pst2', 'pst3'].includes(tooth.parodontit_stage)
      ? (tooth.parodontit_stage as BoneStage)
      : tooth.paradont_health
        ? 'healthy'
        : null;
  const canEdit = Boolean(!readOnly && diagnosis && excludeToothEffect.includes(diagnosis));
  const hover = (on: boolean) => {
    if (readOnly) return;
    if (!on || (!tooth.active && !all))
      document.getElementById(String(number))?.classList.toggle('tooth-number-hover', on);
  };
  const click = () => {
    if (!canEdit) return;
    dispatch(setSelectedToothNumber(number));
    dispatch(setChangeDia(Math.random()));
    dispatch(
      setToothDiagnoze(
        setupDiagnoze(
          number,
          diagnosis,
          sub,
          teeth,
          dispatch,
          veneer,
          ceramic,
          mceramic,
          metal,
          zirconia,
          cervical
        )
      )
    );
  };
  return {
    readOnly,
    stage,
    canEdit,
    hover,
    click,
    gumWidth: tooth.significantly_gums ? 9 : tooth.inflamed_gums ? 5 : 2,
  };
}
