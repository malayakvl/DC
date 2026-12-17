import { useState } from 'react';
import type { ActRow, ActComponent, ActCalculatedRow } from '../types';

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

// Keep an exact anchor in units of 0.0001 to avoid cumulative rounding.
export function scaleQuantity(value: string, from: number, to: number): string {
  if (!/^\d{1,8}(\.\d{1,4})?$/.test(value) || !Number.isSafeInteger(from) || from < 1) return value;
  const [whole, fraction = ''] = value.split('.');
  const units = BigInt(whole + fraction.padEnd(4, '0'));
  const divisor = BigInt(from);
  const scaled = (units * BigInt(to) + divisor / BigInt(2)) / divisor;
  const text = scaled.toString().padStart(5, '0');
  return `${text.slice(0, -4)}.${text.slice(-4)}`;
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
    updateRow(rowId, { pricing_id: pricingId, service_name: name, quantity: 1, components: components.map(c => ({ ...c, base_quantity: c.base_quantity ?? c.quantity })) });
  }

  function clearService(rowId: string, search = '') {
    updateRow(rowId, { pricing_id: null, service_name: search, quantity: 1, components: [] });
  }

  function setServiceQuantity(rowId: string, quantity: number, calculated?: ActCalculatedRow) {
    if (!Number.isInteger(quantity) || quantity < 1 || quantity > 99999999) return;
    setRows(current => current.map(row => {
      if (row.row_id !== rowId || row.quantity === quantity) return row;
      const components = row.components.map(c => {
        const base = c.base_quantity !== undefined ? c.base_quantity
          : calculated?.components.find(item => item.material_id === c.material_id)?.base_quantity;
        if (base === undefined) return c;
        if (base === null) return { ...c, base_quantity: null };
        const anchor = c.scale_anchor ?? { quantity: c.quantity, serviceQuantity: row.quantity };
        return { ...c, base_quantity: base, scale_anchor: anchor,
          quantity: scaleQuantity(anchor.quantity, anchor.serviceQuantity, quantity) };
      });
      // Never silently treat unknown origins as additional materials.
      if (components.some(c => c.base_quantity === undefined)) return row;
      return { ...row, quantity, components };
    }));
  }

  function addComponent(rowId: string, component: ActComponent) {
    setRows(current => current.map(row => {
      if (row.row_id !== rowId || row.pricing_id === null || row.components.some(c => c.material_id === component.material_id)) return row;
      return { ...row, components: [...row.components, { ...component, base_quantity: null }] };
    }));
  }

  function updateComponent(rowId: string, materialId: number, patch: Partial<Omit<ActComponent, 'material_id'>>) {
    setRows(current => current.map(row => row.row_id !== rowId ? row : {
      ...row,
      components: row.components.map(c => c.material_id === materialId ? { ...c, ...patch, ...(patch.quantity !== undefined && patch.quantity !== c.quantity ? { scale_anchor: undefined } : {}) } : c),
    }));
  }

  function removeComponent(rowId: string, materialId: number) {
    setRows(current => current.map(row => row.row_id !== rowId ? row : {
      ...row, components: row.components.filter(c => c.material_id !== materialId),
    }));
  }

  return { rows, replaceRows, addRow, removeRow, updateRow, selectService, clearService, setServiceQuantity, addComponent, updateComponent, removeComponent };
}
