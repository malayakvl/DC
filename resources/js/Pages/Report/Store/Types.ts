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
