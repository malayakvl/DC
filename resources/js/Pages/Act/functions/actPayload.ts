import type { ActFields, ActRow, ActRowInput, ActPreviewPayload, ActSavePayload } from '../types';

function positiveId(value: number | string, field: string): number {
  const id = Number(value);
  if (!Number.isSafeInteger(id) || id < 1) throw new Error(`Некоректне поле: ${field}`);
  return id;
}
function optionalId(value: number | string | null, field: string): number | null {
  return value === null || value === '' ? null : positiveId(value, field);
}
function decimal(value: string, pattern: RegExp, positive: boolean): string {
  if (!pattern.test(value) || (positive && !/[1-9]/.test(value))) {
    throw new Error('Некоректна кількість або націнка матеріалу.');
  }
  return value;
}
export function serializeActRows(rows: readonly ActRow[]): ActRowInput[] {
  const ids = new Set<string>();
  const result = rows.filter(row => row.pricing_id !== null).map(row => {
    if (!row.row_id.trim() || row.row_id.length > 64 || ids.has(row.row_id)) {
      throw new Error('Некоректний або повторний ідентифікатор рядка.');
    }
    ids.add(row.row_id);
    if (!Number.isInteger(row.quantity) || row.quantity < 1 || row.quantity > 99999999) {
      throw new Error('Некоректна кількість послуг.');
    }
    const materials = new Set<number>();
    return {
      row_id: row.row_id,
      pricing_id: positiveId(row.pricing_id!, 'pricing_id'),
      quantity: row.quantity,
      components: row.components.map(component => {
        const material_id = positiveId(component.material_id, 'material_id');
        if (materials.has(material_id)) throw new Error('Матеріал вже присутній у рядку.');
        materials.add(material_id);
        const brokenIds = component.broken_batch_ids ?? [];
        if (!Array.isArray(brokenIds) || brokenIds.some(id => !Number.isSafeInteger(id) || id < 1)) {
          throw new Error('Некоректний ідентифікатор партії зламаного інструмента.');
        }
        if (new Set(brokenIds).size !== brokenIds.length) {
          throw new Error('Партія зламаного інструмента повторюється.');
        }
        return {
          material_id,
          ...(brokenIds.length ? { broken_batch_ids: [...brokenIds] } : {}),
          quantity: decimal(component.quantity, /^\d{1,8}(\.\d{1,4})?$/, true),
          ...(component.mark_up === undefined ? {} : {
            mark_up: decimal(component.mark_up, /^\d{1,6}(\.\d{1,4})?$/, false),
          }),
        };
      }),
    };
  });
  if (!result.length) throw new Error('Додайте хоча б одну послугу.');
  return result;
}
function dateTime(value: string): string {
  if (!/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/.test(value)) {
    throw new Error('Некоректний формат дати акта.');
  }
  return value;
}
export function buildActPreviewPayload(actDate: string, rows: readonly ActRow[]): ActPreviewPayload {
  return { act_date: dateTime(actDate).slice(0, 10), rows: serializeActRows(rows) };
}
export function buildActSavePayload(fields: ActFields, rows: readonly ActRow[]): ActSavePayload {
  if (fields.status !== 'draft' && fields.status !== 'posted') throw new Error('Некоректний статус акта.');
  return {
    act_date: dateTime(fields.act_date),
    patient_id: positiveId(fields.patient_id, 'patient_id'),
    doctor_id: optionalId(fields.doctor_id, 'doctor_id'),
    visit_id: optionalId(fields.visit_id, 'visit_id'),
    status: fields.status,
    rows: serializeActRows(rows),
  };
}
