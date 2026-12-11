import React from 'react';
import Tooth28 from './Tooth28';
import Tooth27 from './Tooth27';
import Tooth26 from './Tooth26';
import Tooth25 from './Tooth25';
import Tooth24 from './Tooth24';
import Tooth23 from './Tooth23';
import Tooth22 from './Tooth22';
import Tooth21 from './Tooth21';
import Tooth11 from './Tooth11';
import Tooth12 from './Tooth12';
import Tooth13 from './Tooth13';
import Tooth14 from './Tooth14';
import Tooth15 from './Tooth15';
import Tooth16 from './Tooth16';
import Tooth17 from './Tooth17';
import Tooth18 from './Tooth18';

export default function FormulaPerio1828View({ pDia }) {
  return (
    <section className="f-prerio">
      <svg
        version="1.1"
        xmlns="http://www.w3.org/2000/svg"
        xmlnsXlink="http://www.w3.org/1999/xlink"
        x="0px"
        y="0px"
        viewBox="0 0 2085 1602.9"
        xmlSpace="preserve"
        width={'100%'}
      >
        <Tooth28 tDia={pDia.tooth28} />
        <Tooth27 tDia={pDia.tooth27} />
        <Tooth26 tDia={pDia.tooth26} />
        <Tooth25 tDia={pDia.tooth25} />
        <Tooth24 tDia={pDia.tooth24} />
        <Tooth23 tDia={pDia.tooth23} />
        <Tooth22 tDia={pDia.tooth22} />
        <Tooth21 tDia={pDia.tooth21} />
        <Tooth11 tDia={pDia.tooth11} />
        <Tooth12 tDia={pDia.tooth12} />
        <Tooth13 tDia={pDia.tooth13} />
        <Tooth14 tDia={pDia.tooth14} />
        <Tooth15 tDia={pDia.tooth15} />
        <Tooth16 tDia={pDia.tooth16} />
        <Tooth17 tDia={pDia.tooth17} />
        <Tooth18 tDia={pDia.tooth18} />

        <Tooth18 className={'bottom'} tDia={pDia.tooth18} />
        <Tooth17 className={'bottom'} tDia={pDia.tooth17} />
        <Tooth16 className={'bottom'} tDia={pDia.tooth16} />
        <Tooth15 className={'bottom'} tDia={pDia.tooth15} />
        <Tooth14 className={'bottom'} tDia={pDia.tooth14} />
        <Tooth13 className={'bottom'} tDia={pDia.tooth13} />
        <Tooth12 className={'bottom'} tDia={pDia.tooth12} />
        <Tooth11 className={'bottom'} tDia={pDia.tooth11} />
        <Tooth21 className={'bottom'} tDia={pDia.tooth21} />
        <Tooth22 className={'bottom'} tDia={pDia.tooth22} />
        <Tooth23 className={'bottom'} tDia={pDia.tooth23} />
        <Tooth24 className={'bottom'} tDia={pDia.tooth24} />
        <Tooth25 className={'bottom'} tDia={pDia.tooth25} />
        <Tooth26 className={'bottom'} tDia={pDia.tooth26} />
        <Tooth27 className={'bottom'} tDia={pDia.tooth27} />
        <Tooth28 className={'bottom'} tDia={pDia.tooth28} />
      </svg>
    </section>
  );
}
