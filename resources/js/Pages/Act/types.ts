export type Decimal = string;
export type ActStatus = 'draft' | 'posted';
export interface ActComponentInput {
  material_id: number;
  quantity: Decimal;
  mark_up?: Decimal;
  broken_batch_ids?: number[];
}
export interface ActRowInput {
  row_id: string;
  pricing_id: number;
  quantity: number;
  components: ActComponentInput[];
}
export interface ActComponent extends ActComponentInput {
  material_name: string;
  // undefined = origin not yet known; null = additional material.
  base_quantity?: Decimal | null;
  scale_anchor?: { quantity: Decimal; serviceQuantity: number };
}
export interface ActRow {
  row_id: string;
  pricing_id: number | null;
  service_name: string;
  quantity: number;
  components: ActComponent[];
}
export interface ActFields {
  act_date: string;
  patient_id: number | string;
  doctor_id: number | string | null;
  visit_id: number | string | null;
  status: ActStatus;
}
export interface ActPreviewPayload {
  act_date: string;
  rows: ActRowInput[];
}
export interface ActSavePayload extends ActPreviewPayload {
  patient_id: number;
  doctor_id: number | null;
  visit_id: number | null;
  status: ActStatus;
}
export interface ActTotals {
  service_amount: Decimal;
  materials_cost: Decimal;
  materials_amount: Decimal;
  materials_margin: Decimal;
  gross_revenue: Decimal;
  gross_margin: Decimal;
  loss_amount: Decimal;
  margin_after_losses: Decimal;
  total: Decimal;
}
export interface ActInstrumentWriteOff {
  batch_id: number;
  material_id: number;
  uses_qty: Decimal;
  cost_amount: Decimal;
  loss_amount: Decimal;
  operation: 'write_off';
}
export interface ActWriteOffBatch {
  batch_id: number;
  arrived_at: string;
  uses_total: Decimal;
  uses_left: Decimal;
  fact_qty_left: Decimal;
  cost_left: Decimal;
}

export interface ActCalculatedComponent {
  material_id: number;
  material_name: string;
  quantity: Decimal;
  required_qty: Decimal;
  available_qty: Decimal;
  shortage_qty: Decimal;
  raw_cost: Decimal;
  average_unit_cost: Decimal;
  base_quantity: Decimal | null;
  mark_up: Decimal;
  unit_price: Decimal;
  materials_amount: Decimal;
  materials_margin: Decimal;
  has_shortage: boolean;
  is_instrument: boolean;
  unit_id: number | null;
  expected_uses: number | string | null;
  batches?: unknown[];
  write_off_batches?: ActWriteOffBatch[];
  broken_batch_ids: number[];
  write_offs: ActInstrumentWriteOff[];
  loss_amount: Decimal;
}
export interface ActCalculatedRow extends ActTotals {
  row_id: string;
  pricing_id: number;
  service_name: string;
  quantity: Decimal;
  base_price: Decimal;
  has_shortage: boolean;
  components: ActCalculatedComponent[];
}
export interface ActDeficit {
  row_id: string;
  pricing_id: number;
  material_id: number;
  material_name: string;
  required_qty: Decimal;
  available_qty: Decimal;
  shortage_qty: Decimal;
  is_instrument: boolean;
}
export interface ActPreviewResult {
  store_id: number;
  act_date: string;
  has_shortage: boolean;
  can_post: boolean;
  rows: ActCalculatedRow[];
  deficits: ActDeficit[];
  totals: ActTotals;
}
