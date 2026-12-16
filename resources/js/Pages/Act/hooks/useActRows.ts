import { useState } from 'react';
import type { ActRow, ActComponent } from '../types';

let nextRowId = 0;
export function emptyActRow(): ActRow {
  return {
    row_id: `row-${Date.now()}-${++nextRowId}`,
    pricing_id: null,
    service_name: '',
    quantity: 1,
    components: [],
  };
}

export function useActRows(initialRows: readonly ActRow[] = []) {
  const [rows, setRows] = useState<ActRow[]>(() =>
    initialRows.length ? initialRows.map(row => ({ ...row, components: row.components.map(c => ({ ...c })) })) : [emptyActRow()]
  );

  function replaceRows(next: readonly ActRow[]) {
    setRows(next.length ? next.map(row => ({ ...row, components: row.components.map(c => ({ ...c })) })) : [emptyActRow()]);
  }

  function addRow() {
    const row = emptyActRow();
    setRows(current => [...current, row]);
  }

  function removeRow(rowId: string) {
    const fallback = emptyActRow();
    setRows(current => {
      const next = current.filter(row => row.row_id !== rowId);
      return next.length ? next : [fallback];
    });
  }

  function updateRow(rowId: string, patch: Partial<Omit<ActRow, 'row_id'>>) {
    setRows(current => current.map(row => row.row_id === rowId ? { ...row, ...patch } : row));
  }

  function selectService(rowId: string, pricingId: number, name: string, components: readonly ActComponent[]) {
    updateRow(rowId, { pricing_id: pricingId, service_name: name, quantity: 1, components: components.map(c => ({ ...c })) });
  }

  function clearService(rowId: string, search = '') {
    updateRow(rowId, { pricing_id: null, service_name: search, quantity: 1, components: [] });
  }

  function setServiceQuantity(rowId: string, quantity: number) {
    if (!Number.isInteger(quantity) || quantity < 1 || quantity > 99999999) return;
    // Component quantities are totals for the row; do not implicitly rescale them.
    updateRow(rowId, { quantity });
  }

  function addComponent(rowId: string, component: ActComponent) {
    setRows(current => current.map(row => {
      if (row.row_id !== rowId || row.pricing_id === null || row.components.some(c => c.material_id === component.material_id)) return row;
      return { ...row, components: [...row.components, { ...component }] };
    }));
  }

  function updateComponent(rowId: string, materialId: number, patch: Partial<Omit<ActComponent, 'material_id'>>) {
    setRows(current => current.map(row => row.row_id !== rowId ? row : {
      ...row,
      components: row.components.map(c => c.material_id === materialId ? { ...c, ...patch } : c),
    }));
  }

  function removeComponent(rowId: string, materialId: number) {
    setRows(current => current.map(row => row.row_id !== rowId ? row : {
      ...row, components: row.components.filter(c => c.material_id !== materialId),
    }));
  }

  return { rows, replaceRows, addRow, removeRow, updateRow, selectService, clearService, setServiceQuantity, addComponent, updateComponent, removeComponent };
}
