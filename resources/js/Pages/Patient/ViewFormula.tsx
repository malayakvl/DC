import React from 'react';
import Formula from './FormulaNew';

export default function ViewFormula({ formulaData }: { formulaData: any }) {
  let data: unknown;
  try {
    data =
      typeof formulaData?.formula === 'string'
        ? JSON.parse(formulaData.formula)
        : formulaData?.formula;
  } catch {
    return <div role="alert">Не вдалося прочитати збережену зубну формулу.</div>;
  }
  if (!data || typeof data !== 'object' || Array.isArray(data)) {
    return <div>Зубна формула не заповнена.</div>;
  }
  return (
    <div className="py-0 w-full" id={`formula-view-${formulaData.id}`}>
      <Formula action="view" formulaData={data} formulaType={formulaData.formula_type} />
    </div>
  );
}
