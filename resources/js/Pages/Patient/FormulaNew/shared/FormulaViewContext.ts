import { createContext, useContext } from 'react';

export type SavedFormula = Record<string, Record<string, any>>;
export type FormulaType = 'adult' | 'child';
export const FormulaViewContext = createContext<SavedFormula | null>(null);
export const FormulaTypeContext = createContext<FormulaType | null>(null);
export const useSavedFormula = () => useContext(FormulaViewContext);
export const useSavedFormulaType = () => useContext(FormulaTypeContext);
