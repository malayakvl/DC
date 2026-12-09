import JawBoneLayer from './shared/components/JawBoneLayer';
import React from 'react';
import { useSelector } from 'react-redux';
import MaxilaryLeft from './MaxilaryLeft';
import MaxilaryRight from './MaxilaryRight';
import Tooth48 from './Tooth48New';
import Tooth47 from './Tooth47New';
import Tooth46 from './Tooth46New';
import Tooth45 from './Tooth45New';
import Tooth44 from './Tooth44New';
import Tooth43 from './Tooth43New';
import Tooth42 from './Tooth42New';
import Tooth41 from './Tooth41New';
import Tooth38 from './Tooth38New';
import Tooth37 from './Tooth37New';
import Tooth36 from './Tooth36New';
import Tooth35 from './Tooth35New';
import Tooth34 from './Tooth34New';
import Tooth33 from './Tooth33New';
import Tooth32 from './Tooth32New';
import Tooth31 from './Tooth31New';
import Tooth18 from './Tooth18New';
import Tooth17 from './Tooth17New';
import Tooth16 from './Tooth16New';
import Tooth15 from './Tooth15New';
import Tooth14 from './Tooth14New';
import Tooth13 from './Tooth13New';
import Tooth12 from './Tooth12New';
import Tooth11 from './Tooth11New';
import Tooth85 from './Tooth85New';
import Tooth84 from './Tooth84New';
import BoneR from './BoneR';
import BoneRR from './BoneRR';
import BoneL from './BoneL';
import BoneLL from './BoneLL';
import Tooth83 from './Tooth83New';
import Tooth82 from './Tooth82New';
import Tooth81 from './Tooth81New';
import Tooth71 from './Tooth71New';
import Tooth72 from './Tooth72New';
import Tooth73 from './Tooth73New';
import Tooth74 from './Tooth74New';
import Tooth75 from './Tooth75New';
import Tooth28 from './Tooth28New';
import Tooth27 from './Tooth27New';
import Tooth26 from './Tooth26New';
import Tooth25 from './Tooth25New';
import Tooth65New from './Tooth65New';
import Tooth24 from './Tooth24New';
import Tooth64New from './Tooth64New';
import Tooth23 from './Tooth23New';
import Tooth63New from './Tooth63New';
import Tooth22 from './Tooth22New';
import Tooth62New from './Tooth62New';
import Tooth21 from './Tooth21New';
import Tooth61New from './Tooth61New';
import Tooth51 from './Tooth51New';
import Tooth52 from './Tooth52New';
import Tooth53 from './Tooth53New';
import Tooth54 from './Tooth54New';
import Tooth55 from './Tooth55New';
import { getActiveToothNumberSelector } from '@/Redux/Formula/selectors';
import FormulaDiagnozis from '../Partials/FormulaDiagnozis';
import {
  FormulaViewContext,
  FormulaTypeContext,
  useSavedFormula,
} from './shared/FormulaViewContext';

export default function Formula({
  formulaData,
  action,
  formulaType,
}: {
  formulaData: any;
  action: any;
  formulaType?: string;
}) {
  console.log('View formula action', action);
  if (action === 'view') {
    if (formulaType !== 'adult' && formulaType !== 'child') {
      return <div role="alert">Не визначено тип зубної формули.</div>;
    }
    return (
      <FormulaTypeContext.Provider value={formulaType}>
        <FormulaViewContext.Provider value={formulaData ?? {}}>
          <FormulaDrawing />
        </FormulaViewContext.Provider>
      </FormulaTypeContext.Provider>
    );
  }
  return <FormulaDrawing />;
}

function FormulaDrawing() {
  const saved = useSavedFormula();
  const readOnly = saved !== null;
  const activeNumber = useSelector((state: any) =>
    readOnly ? null : getActiveToothNumberSelector(state)
  );
  return (
    <>
      <section>
        <svg
          style={readOnly ? { pointerEvents: 'none' } : undefined}
          version="1.1"
          xmlns="http://www.w3.org/2000/svg"
          xmlnsXlink="http://www.w3.org/1999/xlink"
          x="0px"
          y="0px"
          viewBox="0 0 2085 1602.9"
          xmlSpace="preserve"
        >
          <MaxilaryLeft />
          <MaxilaryRight />
          <g id="line">
            <polygon
              id="line_1_"
              className="st37"
              points="2045.7,755.2 1050,755.2 1050,127 1047.9,127 1047.9,755.2 47.9,755.2 47.9,757.4
                            1047.9,757.4 1047.9,1516.5 1050,1516.5 1050,757.4 2045.7,757.4"
            />
          </g>
          <JawBoneLayer jaw="lower" />
          <BoneR />
          <BoneL />
          <JawBoneLayer jaw="upper" />
          <BoneLL />
          <BoneRR />

          <Tooth48 />
          <Tooth47 />
          <Tooth46 />
          <Tooth45 />
          <Tooth85 />
          <Tooth44 />
          <Tooth84 />
          <Tooth43 />
          <Tooth83 />
          <Tooth42 />
          <Tooth82 />
          <Tooth41 />
          <Tooth81 />
          <Tooth31 />
          <Tooth71 />
          <Tooth32 />
          <Tooth72 />
          <Tooth33 />
          <Tooth73 />
          <Tooth34 />
          <Tooth74 />
          <Tooth35 />
          <Tooth75 />
          <Tooth36 />
          <Tooth37 />
          <Tooth38 />

          <Tooth28 />
          <Tooth27 />
          <Tooth26 />
          <Tooth25 />
          <Tooth65New />
          <Tooth24 />
          <Tooth64New />
          <Tooth23 />
          <Tooth63New />
          <Tooth22 />
          <Tooth62New />
          <Tooth21 />
          <Tooth61New />
          <Tooth11 />
          <Tooth51 />
          <Tooth12 />
          <Tooth52 />
          <Tooth13 />
          <Tooth53 />
          <Tooth14 />
          <Tooth54 />
          <Tooth15 />
          <Tooth55 />
          <Tooth16 />
          <Tooth17 />
          <Tooth18 />
          {!readOnly && (
            <g className="pointers">
              <path
                className="st35 st_pointers"
                d="M864.9,773l-4.3-15.9h18.7l-9.3,34.7 L864.9,773"
                id="pointer_83"
                style={{ opacity: activeNumber == 83 ? 1 : 0 }}
              />
              <path
                className="st35 st_pointers"
                d="M772.4,773l-4.3-15.9h18.7l-9.3,34.7 L772.4,773"
                id="pointer_84"
                style={{ opacity: activeNumber == 84 ? 1 : 0 }}
              />
              <path
                className="st35 st_pointers"
                d="M676.9,773l-4.3-15.9h18.7l-9.3,34.7 L676.9,773"
                id="pointer_85"
                style={{ opacity: activeNumber == 85 ? 1 : 0 }}
              />
              <path
                className="st35 st_pointers"
                d="M267.3,739.2l5.1-18.8l9.3,34.7H263L267.3,739.2"
                id="pointer_18"
                style={{ opacity: activeNumber == 18 ? 1 : 0 }}
              />
              <path
                className="st_pointers"
                d="M267.9,773l-4.3-15.9h18.7l-7.3,34.7 L267.9,773"
                id="pointer_48"
                style={{ opacity: activeNumber == 48 ? 1 : 0 }}
              />
              <path
                className="st35 st_pointers"
                d="M404.3,773l-4.3-15.9h18.7l-9.3,34.7 L404.3,773"
                id="pointer_47"
                style={{ opacity: activeNumber == 47 ? 1 : 0 }}
              />
              <path
                className="st35 st_pointers"
                d="M562.1,773l-4.3-15.9h18.7l-9.3,34.7 L562.1,773"
                id="pointer_46"
                style={{ opacity: activeNumber == 46 ? 1 : 0 }}
              />
              <path
                className="st35 st_pointers"
                d="M676.9,773l-4.3-15.9h18.7l-9.3,34.7 L676.9,773"
                id="pointer_45"
                style={{ opacity: activeNumber == 45 ? 1 : 0 }}
              />
              <path
                className="st35 st_pointers"
                d="M772.4,773l-4.3-15.9h18.7l-9.3,34.7 L772.4,773"
                id="pointer_44"
                style={{ opacity: activeNumber == 44 ? 1 : 0 }}
              />
              <path
                className="st35 st_pointers"
                d="M864.9,773l-4.3-15.9h18.7l-9.3,34.7 L864.9,773"
                id="pointer_43"
                style={{ opacity: activeNumber == 43 ? 1 : 0 }}
              />
              <path
                className="st35 st_pointers"
                d="M948.6,773l-4.3-15.9H963l-9.3,34.7 L948.6,773"
                id="pointer_42"
                style={{
                  opacity: activeNumber == 42 || activeNumber == 82 ? 1 : 0,
                }}
              />
              <path
                className="st35 st_pointers"
                d="M1007.3,773l-4.3-15.9h18.7l-9.3,34.7 L1007.3,773"
                id="pointer_41"
                style={{
                  opacity: activeNumber == 41 || activeNumber == 81 ? 1 : 0,
                }}
              />
              <path
                className="st35 st_pointers"
                d="M1831.3,773l-5.1,18.8l-9.3-34.7h18.7 L1831.3,773"
                id="pointer_38"
                style={{ opacity: activeNumber == 38 ? 1 : 0 }}
              />
              <path
                className="st35 st_pointers"
                d="M1694.9,773l-5.1,18.8l-9.3-34.7h18.7 L1694.9,773"
                id="pointer_37"
                style={{ opacity: activeNumber == 37 ? 1 : 0 }}
              />
              <path
                className="st35 st_pointers"
                d="M1537.1,773l-5.1,18.8l-9.3-34.7h18.7 L1537.1,773"
                id="pointer_36"
                style={{ opacity: activeNumber == 36 ? 1 : 0 }}
              />
              <path
                className="st35 st_pointers"
                d="M1422.2,773l-5.1,18.8l-9.3-34.7h18.7 L1422.2,773"
                id="pointer_35"
                style={{
                  opacity: activeNumber == 35 || activeNumber == 75 ? 1 : 0,
                }}
              />
              <path
                className="st35 st_pointers"
                d="M1326.7,773l-5.1,18.8l-9.3-34.7h18.7 L1326.7,773"
                id="pointer_34"
                style={{
                  opacity: activeNumber == 34 || activeNumber == 74 ? 1 : 0,
                }}
              />
              <path
                className="st35 st_pointers"
                d="M1234.3,773l-5.1,18.8l-9.3-34.7h18.7 L1234.3,773"
                id="pointer_33"
                style={{
                  opacity: activeNumber == 33 || activeNumber == 73 ? 1 : 0,
                }}
              />
              <path
                className="st35 st_pointers"
                d="M1150.6,773l-5.1,18.8l-9.3-34.7h18.7 L1150.6,773"
                id="pointer_32"
                style={{
                  opacity: activeNumber == 32 || activeNumber == 72 ? 1 : 0,
                }}
              />
              <path
                className="st35 st_pointers"
                d="M1091.9,773l-5.1,18.8l-9.3-34.7h18.7 L1091.9,773"
                id="pointer_31"
                style={{
                  opacity: activeNumber == 31 || activeNumber == 71 ? 1 : 0,
                }}
              />
              <path
                className="st35 st_pointers"
                d="M384.7,739.2l5.1-18.8l9.3,34.7h-18.7 L384.7,739.2"
                id="pointer_17"
                style={{ opacity: activeNumber == 17 ? 1 : 0 }}
              />
              <path
                className="st35 st_pointers"
                d="M527.7,739.2l5.1-18.8l9.3,34.7h-18.7 L527.7,739.2"
                id="pointer_16"
                style={{ opacity: activeNumber == 16 ? 1 : 0 }}
              />
              <path
                className="st35 st_pointers"
                d="M656.4,739.2l5.1-18.8l9.3,34.7h-18.7 L656.4,739.2"
                id="pointer_15"
                style={{
                  opacity: activeNumber == 15 || activeNumber == 55 ? 1 : 0,
                }}
              />
              <path
                className="st35 st_pointers"
                d="M734,739.2l5.1-18.8l9.3,34.7h-18.7 L734,739.2"
                id="pointer_14"
                style={{
                  opacity: activeNumber == 14 || activeNumber == 54 ? 1 : 0,
                }}
              />
              <path
                className="st35 st_pointers"
                d="M827.9,739.2l5.1-18.8l9.3,34.7h-18.7 L827.9,739.2"
                id="pointer_13"
                style={{
                  opacity: activeNumber == 13 || activeNumber == 53 ? 1 : 0,
                }}
              />
              <path
                className="st35 st_pointers"
                d="M907.6,739.2l5.1-18.8l9.3,34.7h-18.7 L907.6,739.2"
                id="pointer_12"
                style={{
                  opacity: activeNumber == 12 || activeNumber == 52 ? 1 : 0,
                }}
              />
              <path
                className="st35 st_pointers"
                d="M998.5,739.2l5.1-18.8l9.3,34.7h-18.7 L998.5,739.2"
                id="pointer_11"
                style={{
                  opacity: activeNumber == 11 || activeNumber == 51 ? 1 : 0,
                }}
              />
              <path
                className="st35 st_pointers"
                d="M1831.2,739.2l4.3,15.9h-18.7l9.3-34.7 L1831.2,739.2"
                id="pointer_28"
                style={{ opacity: activeNumber == 28 ? 1 : 0 }}
              />
              <path
                className="st35 st_pointers"
                d="M1713.8,739.2l4.3,15.9h-18.7l9.3-34.7 L1713.8,739.2"
                id="pointer_27"
                style={{ opacity: activeNumber == 27 ? 1 : 0 }}
              />
              <path
                className="st35 st_pointers"
                d="M1570.8,739.2l4.3,15.9h-18.7l9.3-34.7 L1570.8,739.2"
                id="pointer_26"
                style={{ opacity: activeNumber == 26 ? 1 : 0 }}
              />
              <path
                className="st35 st_pointers"
                d="M1442.1,739.2l4.3,15.9h-18.7l9.3-34.7 L1442.1,739.2"
                id="pointer_25"
                style={{
                  opacity: activeNumber == 25 || activeNumber == 65 ? 1 : 0,
                }}
              />
              <path
                className="st35 st_pointers"
                d="M1364.5,739.2l4.3,15.9h-18.7l9.3-34.7 L1364.5,739.2"
                id="pointer_24"
                style={{
                  opacity: activeNumber == 24 || activeNumber == 64 ? 1 : 0,
                }}
              />
              <path
                className="st35 st_pointers"
                d="M1270.6,739.2l4.3,15.9h-18.7l9.3-34.7 L1270.6,739.2"
                id="pointer_23"
                style={{
                  opacity: activeNumber == 23 || activeNumber == 63 ? 1 : 0,
                }}
              />
              <path
                className="st35 st_pointers"
                d="M1190.9,739.2l4.3,15.9h-18.7l9.3-34.7 L1190.9,739.2"
                id="pointer_22"
                style={{
                  opacity: activeNumber == 22 || activeNumber == 62 ? 1 : 0,
                }}
              />
              <path
                className="st35 st_pointers"
                d="M1100,739.2l4.3,15.9h-18.7l9.3-34.7 L1100,739.2"
                id="pointer_21"
                style={{
                  opacity: activeNumber == 21 || activeNumber == 61 ? 1 : 0,
                }}
              />
            </g>
          )}
        </svg>
      </section>
      {!readOnly && (
        <section className="selected-diagnozis">
          <FormulaDiagnozis />
        </section>
      )}
    </>
  );
}
