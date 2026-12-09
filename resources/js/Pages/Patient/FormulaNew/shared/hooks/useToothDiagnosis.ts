import { useSavedFormula, useSavedFormulaType } from '../FormulaViewContext';
import React, { useState } from 'react';
import { useDispatch, useSelector } from 'react-redux';
import { setSelectedToothNumber, setToothDiagnozeNew } from '@/Redux/Formula';
import {
  getDiagnosisSelector,
  getSealColor1Selector,
  getSealColor2Selector,
  getSealColor3Selector,
  getSubDiagnosisSelector,
  getTeethDiagnozisSelector,
  getSealServicalColorSelector,
  getVinirColorSelector,
  getCeramicCrownColorSelector,
  getCeramicMCrownColorSelector,
  getMetalicCrownColorSelector,
  getZirconiaCrownColorSelector,
  teethTypeSelector,
  allTeethAdultSelector,
  allTeethChildSelector,
  getActiveToothNumberSelector,
} from '@/Redux/Formula/selectors';
import { applyToothDiagnoze } from '@/lib/toothDiagnosisHelper';
import { excludeToothEffect } from '@/Constants';

import type { ToothZone } from '../geometry/tooth48';

export function useToothDiagnosis(number: number) {
  const saved = useSavedFormula();
  const savedType = useSavedFormulaType();
  const readOnly = saved !== null;
  const dispatch = useDispatch<any>();
  const [isHovered, setIsHovered] = useState(false);

  const diagnozis = useSelector((state: any) => (readOnly ? '' : getDiagnosisSelector(state)));
  const subDiagnozis = useSelector((state: any) =>
    readOnly
      ? (undefined as ReturnType<typeof getSubDiagnosisSelector>)
      : getSubDiagnosisSelector(state)
  );
  const editTeeth = useSelector((state: any) =>
    readOnly
      ? (undefined as ReturnType<typeof getTeethDiagnozisSelector>)
      : getTeethDiagnozisSelector(state)
  );
  const teethDiagnozis = saved ?? editTeeth;
  const tooth = teethDiagnozis?.[`tooth${number}`] || {};

  const sealColor1 = useSelector((state: any) =>
    readOnly
      ? (undefined as ReturnType<typeof getSealColor1Selector>)
      : getSealColor1Selector(state)
  );
  const sealColor2 = useSelector((state: any) =>
    readOnly
      ? (undefined as ReturnType<typeof getSealColor2Selector>)
      : getSealColor2Selector(state)
  );
  const sealColor3 = useSelector((state: any) =>
    readOnly
      ? (undefined as ReturnType<typeof getSealColor3Selector>)
      : getSealColor3Selector(state)
  );
  const wsDefectColor = useSelector((state: any) =>
    readOnly
      ? (undefined as ReturnType<typeof getSealServicalColorSelector>)
      : getSealServicalColorSelector(state)
  );
  const vinirColor = useSelector((state: any) =>
    readOnly
      ? (undefined as ReturnType<typeof getVinirColorSelector>)
      : getVinirColorSelector(state)
  );
  const ceramicCrownColor = useSelector((state: any) =>
    readOnly
      ? (undefined as ReturnType<typeof getCeramicCrownColorSelector>)
      : getCeramicCrownColorSelector(state)
  );
  const mceramicCrownColor = useSelector((state: any) =>
    readOnly
      ? (undefined as ReturnType<typeof getCeramicMCrownColorSelector>)
      : getCeramicMCrownColorSelector(state)
  );
  const metalicCrownColor = useSelector((state: any) =>
    readOnly
      ? (undefined as ReturnType<typeof getMetalicCrownColorSelector>)
      : getMetalicCrownColorSelector(state)
  );
  const zirconiaCrownColor = useSelector((state: any) =>
    readOnly
      ? (undefined as ReturnType<typeof getZirconiaCrownColorSelector>)
      : getZirconiaCrownColorSelector(state)
  );
  const editTeethType = useSelector((state: any) =>
    readOnly ? (undefined as ReturnType<typeof teethTypeSelector>) : teethTypeSelector(state)
  );
  const selectedTooth = useSelector((state: any) =>
    readOnly
      ? (undefined as ReturnType<typeof getActiveToothNumberSelector>)
      : getActiveToothNumberSelector(state)
  );
  const allAdult = useSelector((state: any) =>
    readOnly
      ? (undefined as ReturnType<typeof allTeethAdultSelector>)
      : allTeethAdultSelector(state)
  );
  const allChild = useSelector((state: any) =>
    readOnly
      ? (undefined as ReturnType<typeof allTeethChildSelector>)
      : allTeethChildSelector(state)
  );
  const isPrimary = number >= 51;
  const teethType = readOnly ? savedType : editTeethType;
  const allTeeth = readOnly ? true : isPrimary ? allChild : allAdult;
  const counterpart = isPrimary ? number - 40 : number % 10 <= 5 ? number + 40 : null;
  const counterpartKey = counterpart === null ? null : `tooth${counterpart}`;
  const counterpartTooth = counterpartKey ? teethDiagnozis?.[counterpartKey] : undefined;
  const modeMatches = isPrimary ? teethType === 'child' : teethType === 'adult';

  // Explicit opposite-group presence or absence overrides the default group.
  const visibleInView = modeMatches
    ? !(counterpartTooth?.show || counterpartTooth?.absent)
    : Boolean(tooth.show || tooth.absent);

  const commitTooth = (nextTooth: Record<string, any>) => {
    if (readOnly) return;
    const newData = {
      ...teethDiagnozis,
      [`tooth${number}`]: nextTooth,
    };
    if (nextTooth.show && counterpartKey && counterpartTooth?.show) {
      newData[counterpartKey] = { ...counterpartTooth, show: false };
    }
    dispatch(setToothDiagnozeNew(newData));
  };

  const handleZoneClick = (e: React.MouseEvent, zone: ToothZone) => {
    if (readOnly) return;
    if (!['caries', 'seal'].includes(diagnozis)) return;
    e.stopPropagation();
    dispatch(setSelectedToothNumber(number));

    if (diagnozis === 'caries') {
      const key = `caries_${zone}`;
      commitTooth({
        ...tooth,
        show: true,
        active: true,
        [key]: !tooth[key],
      });
      return;
    }

    if (diagnozis === 'seal') {
      const activeKey = `seal_${zone}`;
      const colorKey = `seal_${zone}_color`;
      const currentColor = tooth[colorKey];
      const palette = [sealColor1, sealColor2, sealColor3].filter(Boolean);
      const nextColor = palette.find((c) => c !== currentColor);

      if (nextColor) {
        commitTooth({
          ...tooth,
          show: true,
          active: true,
          [colorKey]: nextColor,
          [activeKey]: true,
        });
      } else {
        commitTooth({
          ...tooth,
          show: true,
          active: true,
          [activeKey]: !tooth[activeKey],
        });
      }
      return;
    }
  };

  const handleToothClick = () => {
    if (readOnly) return;
    dispatch(setSelectedToothNumber(number));

    if (diagnozis === 'absent' && tooth.absent) {
      commitTooth({ ...tooth, absent: false, show: true, active: true });
      return;
    }
    if (!diagnozis) {
      commitTooth({
        ...tooth,
        show: !tooth.show,
      });
      return;
    }

    const updatedTooth = applyToothDiagnoze({
      tooth,
      diagnoze: diagnozis,
      subdiagnoze: subDiagnozis,
      dispatch,
      vinirColor,
      ceramicCrownColor,
      mceramicCrownColor,
      metalicCrownColor,
      zirconiaCrownColor,
      wsDefectColor,
    });

    commitTooth(updatedTooth);
  };

  const handleHover = (hover: boolean) => {
    console.log('AAAA')
    if (readOnly) return;
    if (!hover) {
      console.log('here');
      setIsHovered(false);
      return;
    }
    if (!excludeToothEffect.includes(diagnozis) && modeMatches && !tooth.show) {
      setIsHovered(hover);
    }
  };

  return {
    readOnly,
    visibleInView,
    isPrimary,
    modeMatches,
    counterpartTooth,
    tooth,
    diagnozis,
    teethType,
    selectedTooth,
    allTeeth,
    isHovered,
    handleZoneClick,
    handleToothClick,
    handleHover,
  };
}
