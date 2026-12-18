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
