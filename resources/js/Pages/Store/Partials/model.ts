export type Id = number | string;
export type Decimal = number | string;
export type Status = 'draft' | 'posted';
export type Mode = 'create' | 'edit' | 'view';

export type Store = {
  id: Id;
  name: string;
  filial_id: Id | null;
  is_main?: boolean;
};

export type Permissions = {
  create?: boolean;
  view: boolean;
  edit: boolean;
  delete: boolean;
  post: boolean;
};

export type Material = {
  id: Id;
  name: string;
  articul: string | null;
  producer_name?: string | null;
  unit_name: string | null;
  fact_unit_name: string | null;
  weight?: Decimal | null;
  is_instrument: boolean;
  expected_uses?: Decimal | null;
  fact_qty_left?: Decimal | null;
  batches_count?: Decimal | null;
};

export type BatchSelection = {
  batch_id: Id;
  fact_qty: string;
};

export type MovementBatch = {
  batch_id: Id;
  fact_qty: Decimal;
  qty?: Decimal | null;
  uses_qty?: Decimal | null;
  cost_amount?: Decimal | null;
  expiry_date?: string | null;
};

export type AvailableBatch = {
  batch_id: Id;
  material_id: Id;
  arrived_at: string;
  expiry_date: string | null;
  qty_left: Decimal;
  fact_qty_left: Decimal;
  price_per_unit: Decimal;
  cost_left: Decimal;
  uses_total: Decimal | null;
  uses_left: Decimal | null;
  instrument_history_unknown: boolean;
};

export type ServerItem = {
  id: Id;
  material_id: Id;
  material_name: string | null;
  articul?: string | null;
  unit_name?: string | null;
  fact_unit_name?: string | null;
  weight?: Decimal | null;
  expected_uses?: Decimal | null;
  is_instrument: boolean;
  fact_qty: Decimal;
  qty: Decimal;
  cost_amount: Decimal;
  batches: MovementBatch[];
};

export type Row = {
  key: string;
  material: Material;
  fact_qty: string;
  batches: BatchSelection[];
  movementBatches: MovementBatch[];
  qty: Decimal | null;
  cost_amount: Decimal | null;
};

export type TransferData = {
  id: Id | null;
  store_from_id: Id | null;
  store_to_id: Id | null;
  store_from_name?: string;
  store_to_name?: string;
  transfer_number: string | null;
  transfer_date: string | null;
  status: Status;
  comment: string | null;
  posted_at?: string | null;
};

export type TransferProps = {
  storeFromData: Store[];
  storeToData: Store[];
  formData: TransferData;
  formRowData: ServerItem[];
  permissions: Permissions;
};

export type Header = { from: string; to: string; comment: string };
export type SelectionContext = {
  id?: Id;
  store_from_id: Id;
  store_to_id: Id;
};
export type Preview = {
  can_post: boolean;
  errors: Record<string, string[]> | string[];
  items: { material_id: Id; fact_qty: Decimal; batches: MovementBatch[] }[];
};

export const baseUrl = '/stock-transfer';

// Prefer the application's named routes when Ziggy is exposed globally.
// The direct paths follow the Inventory routing convention.
function namedPath(name: string, fallback: string, id?: Id): string {
  const routeFn = (globalThis as unknown as {
    route?: (name: string, params?: { id: Id }) => unknown;
  }).route;
  if (typeof routeFn === 'function') {
    try {
      const result = routeFn(name, id === undefined ? undefined : { id });
      if (typeof result === 'string' && result) return result;
    } catch {
      // Some installations do not expose this route through Ziggy.
    }
  }
  return fallback;
}

export const endpoints = {
  update: namedPath('stock-transfer.update', `${baseUrl}/update`),
  edit: (id: Id) => namedPath('stock-transfer.edit', `${baseUrl}/edit/${id}`, id),
  view: (id: Id) => namedPath('stock-transfer.view', `${baseUrl}/view/${id}`, id),
  preview: (id: Id) => namedPath('stock-transfer.preview', `${baseUrl}/preview/${id}`, id),
  post: (id: Id) => namedPath('stock-transfer.post', `${baseUrl}/post/${id}`, id),
  search: (id: Id) => namedPath('stock-transfer.materials.search', `${baseUrl}/${id}/materials/search`, id),
  batches: (id: Id) => namedPath('stock-transfer.batches', `${baseUrl}/${id}/batches`, id),
  searchSelection: namedPath('stock-transfer.selection.materials', `${baseUrl}/selection/materials/search`),
  selectionBatches: namedPath('stock-transfer.selection.batches', `${baseUrl}/selection/batches`),
  destroy: (id: Id) => namedPath('stock-transfer.destroy', `${baseUrl}/${id}`, id),
};

export const jsonHeaders = { Accept: 'application/json' };

export const headerFrom = (data: TransferData): Header => ({
  from: String(data.store_from_id ?? ''),
  to: String(data.store_to_id ?? ''),
  comment: data.comment ?? '',
});

export function rowsFrom(items: ServerItem[], posted: boolean): Row[] {
  return items.map(item => ({
    key: `row-${item.id}`,
    material: {
      id: item.material_id,
      name: item.material_name ?? `#${item.material_id}`,
      articul: item.articul ?? null,
      unit_name: item.unit_name ?? null,
      fact_unit_name: item.fact_unit_name ?? null,
      weight: item.weight ?? null,
      expected_uses: item.expected_uses ?? null,
      is_instrument: !!item.is_instrument,
    },
    fact_qty: String(item.fact_qty),
    batches: posted ? [] : (item.batches ?? []).map(b => ({
      batch_id: b.batch_id,
      fact_qty: String(b.fact_qty),
    })),
    movementBatches: posted ? item.batches ?? [] : [],
    qty: posted ? item.qty : null,
    cost_amount: posted ? item.cost_amount : null,
  }));
}

export const normalizeQty = (value: string) => value.trim().replace(',', '.');

// Exact 4-decimal units. The backend's 8+4 digit limit fits safely
// in a JavaScript integer; no floating-point stock accounting.
export function quantityUnits(value: string | number): number | null {
  const normalized = normalizeQty(String(value));
  if (!/^\d{1,8}(?:\.\d{1,4})?$/.test(normalized)) return null;
  const [whole, fraction = ''] = normalized.split('.');
  return Number(whole) * 10000 + Number(fraction.padEnd(4, '0'));
}

export function validQuantity(value: string, instrument: boolean): boolean {
  const units = quantityUnits(value);
  return units !== null && units > 0 && (!instrument || units % 10000 === 0);
}

export function selectedUnits(batches: BatchSelection[]): number | null {
  let total = 0;
  for (const batch of batches) {
    const amount = quantityUnits(batch.fact_qty);
    if (amount === null || amount <= 0) return null;
    total += amount;
    if (!Number.isSafeInteger(total)) return null;
  }
  return total;
}

export function unitsText(value: number): string {
  return (value / 10000).toLocaleString('uk-UA', { maximumFractionDigits: 4 });
}

export const qty = (value: Decimal | null | undefined) =>
  value == null ? '—' : Number(value).toLocaleString('uk-UA', { maximumFractionDigits: 4 });

export const money = (value: Decimal | null | undefined) =>
  value == null ? '—' : Number(value).toLocaleString('uk-UA', {
    minimumFractionDigits: 2,
    maximumFractionDigits: 2,
  });

export const date = (value: string | null | undefined) => {
  if (!value) return '—';
  const match = value.match(/^(\d{4})-(\d{2})-(\d{2})(?:[ T](\d{2}:\d{2}))?/);
  return match ? `${match[3]}.${match[2]}.${match[1]}${match[4] ? ' ' + match[4] : ''}` : value;
};

export function payload(header: Header, rows: Row[]) {
  return {
    store_from_id: header.from,
    store_to_id: header.to,
    comment: header.comment.trim() || null,
    items: rows.map(row => ({
      material_id: row.material.id,
      fact_qty: normalizeQty(row.fact_qty),
      batches: row.batches.map(batch => ({
        batch_id: batch.batch_id,
        fact_qty: normalizeQty(batch.fact_qty),
      })),
    })),
  };
}

export function formFingerprint(header: Header, rows: Row[]): string {
  return JSON.stringify(payload(header, rows));
}

export function validateRows(rows: Row[]): string[] {
  const errors: string[] = [];

  rows.forEach((row, index) => {
    const label = `${index + 1}. ${row.material.name}`;
    if (!validQuantity(row.fact_qty, row.material.is_instrument)) {
      errors.push(`${label}: ${row.material.is_instrument ? 'вкажіть цілу додатну кількість інструментів.' : 'вкажіть додатну кількість (до 4 знаків після коми).'}`);
      return;
    }
    if (row.batches.length) {
      const seen = new Set(row.batches.map(b => String(b.batch_id)));
      if (seen.size !== row.batches.length ||
          row.batches.some(b => !validQuantity(b.fact_qty, row.material.is_instrument) || (row.material.is_instrument && quantityUnits(b.fact_qty) !== 10000)) ||
          selectedUnits(row.batches) !== quantityUnits(row.fact_qty)) {
        errors.push(`${label}: перевірте вибрані партії та їх кількість.`);
      }
    }
  });

  return errors;
}

export function messageList(value: unknown): string[] {
  if (typeof value === 'string' && value.trim()) return [value];
  if (Array.isArray(value)) return value.flatMap(messageList);
  if (value && typeof value === 'object') {
    return Object.values(value).flatMap(messageList);
  }
  return [];
}
