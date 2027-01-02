import axios from 'axios';

export type Id = number | string;
export type Option = { id: Id; name: string };
export type Currency = Option & { symbol: string };
export type Tax = Option & { rate: string | number };
export type Patient = Option & { medical_card_no?: string | null };
export type Material = Option & {
  articul?: string | null;
  retail_price: string | number | null;
  unit_id: Id;
  unit_name?: string | null;
  available_qty?: string;
  batches_count?: number | string;
};
export type Permissions = {
  view: boolean;
  create?: boolean;
  edit: boolean;
  delete: boolean;
  post: boolean;
};

export type Invoice = {
  id: Id | null;
  invoice_number: string | null;
  invoice_date: string;
  status: 'draft' | 'posted';
  store_id: Id | null;
  store_name?: string | null;
  patient_id: Id | null;
  patient_name?: string | null;
  currency_id: Id | null;
  tax_id: Id | null;
  tax_rate: string | number | null;
  comment: string | null;
  total_net: string;
  total_tax: string;
  total_amount: string;
  cost_amount: string;
  posted_at?: string | null;
};

export type Batch = {
  batch_id: Id;
  movement_id?: Id;
  qty: string;
  fact_qty: string;
  cost_amount: string;
  expiry_date?: string | null;
};

export type SavedRow = {
  id: Id;
  material_id: Id;
  material_name?: string | null;
  articul?: string | null;
  unit_id: Id;
  unit_name?: string | null;
  qty: string;
  fact_qty: string;
  price: string;
  discount_amount: string;
  net_amount: string;
  tax_amount: string;
  total: string;
  cost_amount: string;
  batches?: Batch[];
};

export type FormProps = {
  clinicData?: unknown;
  formData: Invoice;
  formRowData?: SavedRow[];
  storeData: Option[];
  currencyData: Currency[];
  taxData: Tax[];
  patientData?: Patient[];
  permissions: Permissions;
};

export type EditableRow = {
  key: string;
  material_id: Id;
  material_name: string;
  articul?: string | null;
  unit_name?: string | null;
  fact_qty: string;
  price: string;
  discount_amount: string;
  available_qty?: string;
};

export type PreviewRow = {
  material_id: Id;
  fact_qty: string;
  price: string;
  discount_amount: string;
  available_qty: string;
  shortage_qty: string;
  has_shortage: boolean;
  cost_amount: string | null;
  gross_profit: string | null;
  batches: Batch[];
};

export type Preview = {
  tax_rate: string;
  items: PreviewRow[];
  can_post: boolean;
  has_shortage: boolean;
  total_net: string;
  total_tax: string;
  total_amount: string;
  total_discount: string;
  cost_amount: string | null;
  gross_profit: string | null;
};

export type Header = {
  store_id: string;
  invoice_date: string;
  patient_id: string;
  currency_id: string;
  tax_id: string;
  comment: string;
};

export type Errors = Record<string, string[]>;

// Four routes are confirmed by route:list. Optional operations use only a
// registered named route from Ziggy; never guess a URL for missing routes.
export function registeredRoute(name: string, id?: Id): string | null {
  const root = globalThis as unknown as {
    route?: (name: string, params?: { id: Id }) => unknown;
    Ziggy?: { routes?: Record<string, { uri: string; parameters?: string[] }> };
  };
  if (typeof root.route === 'function') {
    try {
      const value = root.route(name, id == null ? undefined : { id });
      if (typeof value === 'string' && value) return value;
    } catch {
      /* Route is not registered/exposed. */
    }
  }
  const definition = root.Ziggy?.routes?.[name];
  if (!definition || typeof definition.uri !== 'string') return null;
  const uri = definition.uri.replace(
    /\{id\}/g,
    id == null ? '{id}' : encodeURIComponent(String(id))
  );
  if (uri.includes('{')) return null;
  return '/' + uri.replace(/^\/+/, '');
}

export const urls = {
  list: '/invoice-outgoing',
  create: '/invoice-outgoing/create',
  edit: (id: Id) => `/invoice-outgoing/edit/${id}`,
  update: '/invoice-outgoing/update',
  view: (id: Id) => registeredRoute('invoice.view', id),
  preview: (id: Id) => registeredRoute('invoice.preview', id),
  post: (id: Id) => registeredRoute('invoice.post', id),
  destroy: (id: Id) => registeredRoute('invoice.destroy', id),
  materials: () => registeredRoute('invoice.materials.search'),
  patients: () => registeredRoute('invoice.patients.search'),
  catalog: () => registeredRoute('material.findMaterial'),
};

export const jsonOptions = { headers: { Accept: 'application/json' } };

export function getError(error: unknown, fallback: string): { message: string; errors: Errors } {
  if (axios.isAxiosError(error)) {
    const data = error.response?.data;
    if (data && typeof data === 'object') {
      const errors: Errors = {};
      if (data.errors && typeof data.errors === 'object') {
        Object.entries(data.errors).forEach(([key, value]) => {
          if (Array.isArray(value))
            errors[key] = value.filter((x): x is string => typeof x === 'string');
        });
      }
      return {
        message: typeof data.message === 'string' ? data.message : fallback,
        errors,
      };
    }
  }
  return { message: fallback, errors: {} };
}

export function formatDate(value?: string | null): string {
  return value ? String(value).slice(0, 10) : '';
}

export function headerFrom(invoice: Invoice): Header {
  return {
    store_id: String(invoice.store_id ?? ''),
    invoice_date: formatDate(invoice.invoice_date),
    patient_id: String(invoice.patient_id ?? ''),
    currency_id: String(invoice.currency_id ?? ''),
    tax_id: String(invoice.tax_id ?? ''),
    comment: invoice.comment ?? '',
  };
}

export function wholeQuantity(value: string | number): string {
  return String(value).replace(/\.0+$/, '');
}

export function moneyInput(value: string | number | null | undefined): string {
  if (value == null) return '';
  const text = String(value);
  const match = /^(\d+)(?:\.(\d+))?$/.exec(text);
  if (!match) return text;
  const fraction = match[2] ?? '';
  if (fraction.slice(2).replace(/0/g, '') !== '') return text;
  return match[1] + '.' + fraction.slice(0, 2).padEnd(2, '0');
}

export function rowFrom(item: SavedRow): EditableRow {
  return {
    key: `saved-${item.id}`,
    material_id: item.material_id,
    material_name: item.material_name ?? `#${item.material_id}`,
    articul: item.articul,
    unit_name: item.unit_name,
    fact_qty: wholeQuantity(item.fact_qty),
    price: moneyInput(item.price),
    discount_amount: moneyInput(item.discount_amount),
  };
}

export function payload(id: Id | null, header: Header, rows: EditableRow[]) {
  return {
    id,
    store_id: header.store_id,
    invoice_date: header.invoice_date,
    patient_id: header.patient_id || null,
    currency_id: header.currency_id || null,
    tax_id: header.tax_id,
    comment: header.comment === '' ? null : header.comment,
    items: rows.map((row) => ({
      material_id: row.material_id,
      fact_qty: row.fact_qty.trim(),
      price: row.price.trim(),
      discount_amount: row.discount_amount.trim() || '0',
    })),
  };
}

// Арифметика у копійках рядками, без float і без втрати точності
// для numeric(16,2). Джерело істини — серверний розрахунок.
const maxCents = '9999999999999999';
const clean = (s: string) => s.replace(/^0+(?=\d)/, '');

export function compareUnsigned(a: string, b: string): number {
  a = clean(a);
  b = clean(b);
  return a.length !== b.length ? Math.sign(a.length - b.length) : a === b ? 0 : a < b ? -1 : 1;
}

export function addUnsigned(a: string, b: string): string {
  let carry = 0;
  let result = '';
  for (let i = a.length - 1, j = b.length - 1; i >= 0 || j >= 0 || carry; i--, j--) {
    const n = (i >= 0 ? Number(a[i]) : 0) + (j >= 0 ? Number(b[j]) : 0) + carry;
    result = String(n % 10) + result;
    carry = Math.floor(n / 10);
  }
  return clean(result || '0');
}

function subtractUnsigned(a: string, b: string): string {
  let carry = 0;
  let result = '';
  for (let i = a.length - 1, j = b.length - 1; i >= 0; i--, j--) {
    let n = Number(a[i]) - (j >= 0 ? Number(b[j]) : 0) - carry;
    carry = n < 0 ? 1 : 0;
    if (n < 0) n += 10;
    result = String(n) + result;
  }
  return clean(result || '0');
}

function multiplySmall(a: string, b: number): string {
  let carry = 0;
  let result = '';
  for (let i = a.length - 1; i >= 0; i--) {
    const n = Number(a[i]) * b + carry;
    result = String(n % 10) + result;
    carry = Math.floor(n / 10);
  }
  return clean(String(carry) + result);
}

function rateOf(value: string | number | null | undefined): number | null {
  if (value == null) return null;
  const text = String(value);
  if (!/^(?:0|7|20)(?:\.0+)?$/.test(text)) return null;
  return Number(text);
}

function moneyCents(value: string): string | null {
  const text = value.trim();
  if (!/^\d{1,14}(?:\.\d{1,2})?$/.test(text)) return null;
  const [integer, decimals = ''] = text.split('.');
  return clean(integer + decimals.padEnd(2, '0'));
}

function quantityInt(value: string): number | null {
  const text = value.trim();
  if (!/^\d{1,8}(?:\.0{1,4})?$/.test(text)) return null;
  const number = Number(text);
  return number > 0 ? number : null;
}

function centsToMoney(cents: string): string {
  const padded = clean(cents).padStart(3, '0');
  return `${padded.slice(0, -2)}.${padded.slice(-2)}`;
}

function roundedPercent(cents: string, rate: number): string {
  const product = multiplySmall(cents, rate).padStart(3, '0');
  const integer = clean(product.slice(0, -2));
  return Number(product.slice(-2)) >= 50 ? addUnsigned(integer, '1') : integer;
}

export function moneyDifference(a: string, b: string): string | null {
  const aa = moneyCents(a);
  const bb = moneyCents(b);
  if (aa == null || bb == null) return null;
  return compareUnsigned(aa, bb) >= 0
    ? centsToMoney(subtractUnsigned(aa, bb))
    : '-' + centsToMoney(subtractUnsigned(bb, aa));
}

export function quantityStep(value: string, delta: -1 | 1): string {
  const quantity = quantityInt(value) ?? 1;
  return String(Math.max(1, Math.min(99999999, quantity + delta)));
}

export type LineTotals = { net: string; tax: string; total: string; discount: string };

export function calculateLine(
  row: Pick<EditableRow, 'fact_qty' | 'price' | 'discount_amount'>,
  taxRate: string | number | null | undefined
): LineTotals | null {
  const quantity = quantityInt(row.fact_qty);
  const price = moneyCents(row.price);
  const discount = moneyCents(row.discount_amount.trim() || '0');
  const rate = rateOf(taxRate);
  if (quantity == null || price == null || discount == null || rate == null) return null;
  const gross = multiplySmall(price, quantity);
  if (compareUnsigned(gross, maxCents) > 0 || compareUnsigned(discount, gross) > 0) return null;
  const net = subtractUnsigned(gross, discount);
  const tax = roundedPercent(net, rate);
  const total = addUnsigned(net, tax);
  if (compareUnsigned(total, maxCents) > 0) return null;
  return {
    net: centsToMoney(net),
    tax: centsToMoney(tax),
    total: centsToMoney(total),
    discount: centsToMoney(discount),
  };
}

export function calculateTotals(
  rows: EditableRow[],
  rate: string | number | null | undefined
): LineTotals | null {
  if (rateOf(rate) == null) return null;
  const sum = { net: '0', tax: '0', total: '0', discount: '0' };
  for (const row of rows) {
    const line = calculateLine(row, rate);
    if (!line) return null;
    for (const field of ['net', 'tax', 'total', 'discount'] as const) {
      sum[field] = addUnsigned(sum[field], moneyCents(line[field])!);
      if (compareUnsigned(sum[field], maxCents) > 0) return null;
    }
  }
  return {
    net: centsToMoney(sum.net),
    tax: centsToMoney(sum.tax),
    total: centsToMoney(sum.total),
    discount: centsToMoney(sum.discount),
  };
}

export function matchesPreview(
  rows: EditableRow[],
  rate: string | number | null | undefined,
  result: Preview
): boolean {
  if (
    rateOf(rate) !== rateOf(result.tax_rate) ||
    !Array.isArray(result.items) ||
    rows.length !== result.items.length
  )
    return false;
  const totals = calculateTotals(rows, rate);
  if (
    !totals ||
    totals.net !== result.total_net ||
    totals.tax !== result.total_tax ||
    totals.total !== result.total_amount ||
    totals.discount !== result.total_discount
  )
    return false;
  return rows.every((row, index) => {
    const saved = result.items[index];
    return (
      String(row.material_id) === String(saved.material_id) &&
      quantityInt(row.fact_qty) === quantityInt(String(saved.fact_qty)) &&
      moneyCents(row.price) === moneyCents(String(saved.price)) &&
      moneyCents(row.discount_amount.trim() || '0') === moneyCents(String(saved.discount_amount))
    );
  });
}
