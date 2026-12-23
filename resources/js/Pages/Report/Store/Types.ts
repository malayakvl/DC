export interface StoreOption {
  id: number;
  name: string;
  filial_id: number | null;
  is_main: boolean;
}

export interface CategoryOption {
  id: number;
  name: string;
  parent_id: number | null;
}

export interface BalanceFilters {
  store_id: number | null;
  category_id: number | null;
  search: string;
  is_instrument: boolean | null;
  hide_zero: boolean;
  as_of: string | null;
  page: number;
  per_page: number;
}

export interface BalanceRow {
  store_id: number;
  material_id: number;
  material_name: string;
  category_id: number | null;
  category_name: string | null;
  is_instrument: boolean;

  qty: number;
  fact_qty: number;

  unit_name: string | null;
  weight_unit_name: string | null;

  uses_left: number;
  cost_left: number;
  batches_count: number;
}

export interface BalanceSummary {
  materials_count: number;
  cost_total: number;
  batches_count: number;
  instruments_count: number;
  zero_balance_count: number;
}

export interface ReportPagination {
  current_page: number;
  per_page: number;
  total: number;
  last_page: number;
}

export interface BalanceReport {
  data: BalanceRow[];
  summary: BalanceSummary;
  pagination: ReportPagination;
}

export interface BalancePageProps {
  stores: StoreOption[];
  categories: CategoryOption[];
  report: BalanceReport;
  filters: BalanceFilters;
}

export interface SupplierOption {
  id: number;
  name: string;
}

export type BatchExpiryStatus = 'expired' | 'expiring' | 'valid' | 'no_expiry';

export interface BatchesFilters extends BalanceFilters {
  supplier_id: number | null;
  expiry_status: BatchExpiryStatus | null;
}

export interface BatchRow {
  batch_id: number;
  store_id: number;
  material_id: number;
  material_name: string;

  category_id: number | null;
  category_name: string | null;

  is_instrument: boolean;
  is_active: boolean;

  arrived_at: string;
  expiry_date: string | null;
  expiry_status: BatchExpiryStatus;
  days_until_expiry: number | null;

  supplier_id: number | null;
  supplier_name: string | null;

  invoice_id: number | null;
  source_type: string | null;
  source_id: number | null;
  source_item_id: number | null;
  parent_batch_id: number | null;

  qty: number;
  qty_left: number;

  unit_name: string | null;
  unit_short_name: string | null;

  fact_qty: number;
  fact_qty_left: number;

  weight_unit_name: string | null;
  weight_unit_short_name: string | null;

  uses_total: number;
  uses_left: number;

  price_per_unit: number;
  cost_total: number;
  cost_left: number;
}

export interface BatchesSummary {
  batches_count: number;
  materials_count: number;

  active_batches_count: number;
  zero_batches_count: number;
  instrument_batches_count: number;

  expired_batches_count: number;
  expiring_batches_count: number;
  no_expiry_batches_count: number;

  initial_cost_total: number;
  cost_total: number;
  expired_cost_total: number;
  expiring_cost_total: number;
}

export interface BatchesReport {
  data: BatchRow[];
  summary: BatchesSummary;
  report_date: string;
  pagination: ReportPagination;
}

export interface BatchesPageProps {
  stores: StoreOption[];
  categories: CategoryOption[];
  suppliers: SupplierOption[];

  report: BatchesReport;
  filters: BatchesFilters;
}

// --------------------------------------------------
// Warehouse turnover
// --------------------------------------------------

export interface ReportPeriod {
  date_from: string;
  date_to: string;
}

export interface TurnoverFilters extends ReportPeriod {
  store_id: number | null;
  category_id: number | null;
  search: string;
  is_instrument: boolean | null;
  hide_inactive: boolean;
  page: number;
  per_page: number;
}

export interface TurnoverRow {
  store_id: number;
  material_id: number;
  material_name: string;

  category_id: number | null;
  category_name: string | null;

  is_instrument: boolean;

  unit_name: string | null;
  unit_short_name: string | null;

  weight_unit_name: string | null;
  weight_unit_short_name: string | null;

  // Package quantity
  opening_qty: number;
  income_qty: number;
  outcome_qty: number;
  closing_qty: number;

  // Actual quantity
  opening_fact_qty: number;
  income_fact_qty: number;
  outcome_fact_qty: number;
  closing_fact_qty: number;

  // Instrument resource
  opening_uses: number;
  income_uses: number;
  outcome_uses: number;
  closing_uses: number;

  // Cost
  opening_cost: number;
  income_cost: number;
  outcome_cost: number;
  closing_cost: number;

  // Activity flags
  has_movements: boolean;
  has_opening_balance: boolean;
  has_closing_balance: boolean;
}

export interface TurnoverSummary {
  materials_count: number;

  instruments_count: number;
  consumables_count: number;

  materials_with_movements_count: number;
  materials_without_movements_count: number;

  opening_balance_count: number;
  closing_balance_count: number;

  opening_cost: number;
  income_cost: number;
  outcome_cost: number;
  closing_cost: number;
}

export interface TurnoverReport {
  data: TurnoverRow[];
  summary: TurnoverSummary;
  period: ReportPeriod;
  pagination: ReportPagination;
}

export interface TurnoverPageProps {
  stores: StoreOption[];
  categories: CategoryOption[];

  report: TurnoverReport;
  filters: TurnoverFilters;
}

// --------------------------------------------------
// Warehouse turnover details
// --------------------------------------------------

export interface TurnoverDetailsFilters extends ReportPeriod {
  store_id: number;
  material_id: number;
  page: number;
  per_page: number;
}

export type MovementDirection = 1 | -1;

export interface TurnoverMovementRow {
  movement_id: number;

  store_id: number;
  material_id: number;
  batch_id: number;

  movement_date: string;

  document_type: string | null;
  document_id: number | null;
  act_item_id: number | null;

  direction: MovementDirection;

  // Movement values are unsigned.
  qty: number;
  fact_qty: number;
  uses_qty: number;

  price_per_unit: number;
  cost_amount: number;

  // Running balances calculated by PostgreSQL.
  running_qty: number;
  running_fact_qty: number;
  running_uses: number;
  running_cost: number;
}

export interface TurnoverDetailsSummary {
  movements_count: number;
  income_movements_count: number;
  outcome_movements_count: number;

  income_cost: number;
  outcome_cost: number;
}

export interface TurnoverDetailsReport {
  data: TurnoverMovementRow[];
  summary: TurnoverDetailsSummary;

  store_id: number;
  material_id: number;

  period: ReportPeriod;
  pagination: ReportPagination;
}

// --------------------------------------------------
// Instrument resource
// --------------------------------------------------

export type InstrumentResourceStatus =
  | 'new'
  | 'working'
  | 'low_resource'
  | 'fully_depreciated'
  | 'depleted'
  | 'unknown';

export interface InstrumentResourceFilters {
  store_id: number | null;
  category_id: number | null;
  search: string;
  resource_status: InstrumentResourceStatus | null;
  hide_zero: boolean;
  as_of: string | null;
  page: number;
  per_page: number;
}

export interface InstrumentResourceMetrics {
  qty_left: number;
  fact_qty_left: number;
  uses_total: number;
  uses_consumed: number;
  uses_written_off: number;
  uses_left: number;
  cost_total: number;
  consumed_cost: number;
  written_off_cost: number;
  cost_left: number;
}

export interface InstrumentResourceBatchCounts {
  batches_count: number;
  active_batches_count: number;
  new_batches_count: number;
  working_batches_count: number;
  low_resource_batches_count: number;
  fully_depreciated_batches_count: number;
  depleted_batches_count: number;
  unknown_batches_count: number;
}

export interface InstrumentResourceRow
  extends InstrumentResourceMetrics, InstrumentResourceBatchCounts {
  store_id: number;
  material_id: number;
  material_name: string;
  category_id: number | null;
  category_name: string | null;
  qty: number;
  fact_qty: number;
  resource_left_percent: number | null;
  active_resource_left_percent: number | null;
  min_active_resource_percent: number | null;
}

export interface InstrumentResourceSummary
  extends InstrumentResourceMetrics, InstrumentResourceBatchCounts {
  materials_count: number;
}

export interface InstrumentResourceReport {
  data: InstrumentResourceRow[];
  summary: InstrumentResourceSummary;
  report_date: string;
  pagination: ReportPagination;
}

export interface InstrumentResourcePageProps {
  stores: StoreOption[];
  categories: CategoryOption[];
  report: InstrumentResourceReport;
  filters: InstrumentResourceFilters;
}

// --------------------------------------------------
// Instrument resource details
// --------------------------------------------------

export interface InstrumentResourceDetailsFilters {
  store_id: number;
  material_id: number;
  as_of: string | null;
  page: number;
  per_page: number;
}

export interface InstrumentResourceBatchRow extends InstrumentResourceMetrics {
  store_id: number;
  material_id: number;
  material_name: string;
  category_id: number | null;
  category_name: string | null;
  batch_id: number;
  arrived_at: string;
  qty: number;
  fact_qty: number;
  resource_left_percent: number | null;
  resource_status: InstrumentResourceStatus;
  is_active: boolean;
}

export interface InstrumentResourceDetailsSummary
  extends InstrumentResourceMetrics, InstrumentResourceBatchCounts {
  qty: number;
  fact_qty: number;
}

export interface InstrumentResourceDetailsReport {
  data: InstrumentResourceBatchRow[];
  summary: InstrumentResourceDetailsSummary;
  store_id: number;
  material_id: number;
  report_date: string;
  pagination: ReportPagination;
}

// --------------------------------------------------
// Warehouse losses
// --------------------------------------------------

export type LossType =
  'instrument_breakage' | 'expired' | 'damaged' | 'lost' | 'inventory_shortage' | 'other';

export interface LossesFilters extends ReportPeriod {
  store_id: number | null;
  category_id: number | null;
  search: string;
  loss_type: LossType | null;
  is_instrument: boolean | null;
  page: number;
  per_page: number;
}

export interface LossesMaterialIdentity {
  store_id: number;
  material_id: number;
  material_name: string;
  category_id: number | null;
  category_name: string | null;
  is_instrument: boolean;
  unit_name: string | null;
  unit_short_name: string | null;
  weight_unit_name: string | null;
  weight_unit_short_name: string | null;
}

export interface LossesQuantities {
  qty: number;
  fact_qty: number;
  uses_qty: number;
}

export interface LossesCounts {
  operations_count: number;
  documents_count: number;
  batches_count: number;
}

export interface LossesDetailsSummary extends LossesCounts, LossesQuantities {
  loss_amount: number;
  first_loss_at: string | null;
  last_loss_at: string | null;
}

export interface LossesRow extends LossesMaterialIdentity, LossesDetailsSummary {}

export interface LossesSummary extends LossesCounts {
  materials_count: number;
  instruments_qty: number;
  uses_qty: number;
  loss_amount: number;
  instrument_loss_amount: number;
  material_loss_amount: number;
}

export interface LossesReport extends ReportPeriod {
  data: LossesRow[];
  summary: LossesSummary;
  pagination: ReportPagination;
}

export interface LossesPageProps {
  stores: StoreOption[];
  categories: CategoryOption[];
  report: LossesReport;
  filters: LossesFilters;
}

export interface LossesDetailsFilters extends ReportPeriod {
  store_id: number;
  material_id: number;
  loss_type: LossType | null;
  is_instrument: boolean | null;
  page: number;
  per_page: number;
}

export interface LossesMovementRow extends LossesMaterialIdentity, LossesQuantities {
  movement_id: number;
  batch_id: number;
  loss_type: LossType;
  cost_amount: number;
  document_type: string | null;
  document_id: number | null;
  act_item_id: number | null;
  created_at: string;
}

export interface LossesDetailsReport extends ReportPeriod {
  data: LossesMovementRow[];
  summary: LossesDetailsSummary;
  store_id: number;
  material_id: number;
  pagination: ReportPagination;
}

// --------------------------------------------------
// Critical stock
// --------------------------------------------------

export type CriticalStockStatus =
  'out_of_stock' | 'critical' | 'reorder' | 'insufficient_data' | 'sufficient';

export interface CriticalStockFilters {
  store_id: number | null;
  category_id: number | null;
  search: string;
  status: CriticalStockStatus | null;
  is_instrument: boolean | null;
  page: number;
  per_page: number;
}

export interface CriticalStockRow {
  material_id: number;
  material_name: string;
  category_id: number | null;
  is_instrument: boolean;

  unit_name: string | null;
  weight_unit_name: string | null;

  // Physical stock
  qty: number;
  fact_qty: number;
  uses_left: number;

  // Available stock (excluding expired batches)
  available_qty: number;
  available_fact_qty: number;
  available_uses_left: number;

  // Manual thresholds
  min_qty: number | null;
  min_fact_qty: number | null;
  min_uses_left: number | null;

  // Monitoring parameters
  analysis_days: number;
  lead_time_days: number;
  safety_days: number;

  // Consumption and losses
  period_consumption: number;
  period_losses: number;
  avg_daily_consumption: number;
  avg_daily_losses: number;

  // Forecast
  forecast_stock: number;
  reorder_point: number | null;
  days_remaining: number | null;
  estimated_stockout_date: string | null;
  recommended_order_date: string | null;

  status: CriticalStockStatus;
}

export interface CriticalStockSummary {
  total: number;
  out_of_stock: number;
  critical: number;
  reorder: number;
  insufficient_data: number;
  sufficient: number;
}

export interface CriticalStockReport {
  data: CriticalStockRow[];
  summary: CriticalStockSummary;
  pagination: ReportPagination;
}

export interface CriticalStockPageProps {
  stores: StoreOption[];
  categories: CategoryOption[];
  report: CriticalStockReport;
  filters: CriticalStockFilters;
}

// --------------------------------------------------
// Store material monitoring settings
// --------------------------------------------------

export type MonitoringMode = 'automatic' | 'custom' | 'excluded';

export type MonitoringDecimal = number | string;

export interface StoreMaterialSettingValues {
  min_qty: MonitoringDecimal | null;
  min_fact_qty: MonitoringDecimal | null;
  min_uses_left: MonitoringDecimal | null;

  is_monitored: boolean;

  analysis_days: number;
  lead_time_days: number;
  safety_days: number;
}

// Saved database record

export interface StoreMaterialSettingRecord extends StoreMaterialSettingValues {
  id: number;
  store_id: number;
  material_id: number;

  created_at: string | null;
  updated_at: string | null;
}

// Settings list row

export interface StoreMaterialSettingRow extends StoreMaterialSettingValues {
  id: number | null;

  store_id: number;
  material_id: number;
  material_name: string;
  category_id: number | null;

  is_instrument: boolean;
  monitoring_mode: MonitoringMode;

  created_at: string | null;
  updated_at: string | null;
}

// Settings list filters

export interface StoreMaterialSettingFilters {
  search: string;
  material_id?: number | null;
  category_id: number | null;
  is_instrument: boolean | null;
  monitoring_mode: MonitoringMode | null;
  page: number;
  per_page: number;
}

// Settings summary

export interface StoreMaterialSettingSummary {
  total: number;
  automatic: number;
  custom: number;
  excluded: number;
}

// GET response

export interface StoreMaterialSettingReport {
  data: StoreMaterialSettingRow[];
  summary: StoreMaterialSettingSummary;
  pagination: ReportPagination;
}

// POST save

export interface StoreMaterialSettingPayload extends StoreMaterialSettingValues {
  store_id: number;
  material_id: number;
}

export interface StoreMaterialSettingSaveResponse {
  message: string;
  data: StoreMaterialSettingRecord;
}

// POST bulk

export interface StoreMaterialSettingBulkPayload {
  store_id: number;
  material_ids: number[];
  is_monitored: boolean;
}

export interface StoreMaterialSettingBulkResult {
  requested: number;
  created: number;
  updated: number;
  unchanged: number;
}

export interface StoreMaterialSettingBulkResponse {
  message: string;
  data: StoreMaterialSettingBulkResult;
}

// DELETE response

export interface StoreMaterialSettingDeleteResponse {
  message: string;
}
