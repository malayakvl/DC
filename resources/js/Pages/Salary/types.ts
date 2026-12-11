export type Decimal = string | number;

export type FixedSalaryPeriod = 'month' | 'shift';

export type AdminTimeSource = 'clinic_hours' | 'appointments';

export interface SalaryEmployee {
  id: number;
  first_name: string;
  last_name: string;
  avatar: string | null;
  role_id: number;
  color: string | null;
}

export interface SalaryFilial {
  id: number;
  clinic_id: number;
  name: string;
  start_at: string | null;
  end_at: string | null;
}

export interface SalaryBranchSettings {
  id?: number;
  filial_id: number;
  shift_minutes: number;
  deduct_material_cost: boolean;
  admin_time_source: AdminTimeSource;
}

export interface SalaryContract {
  id: number;
  user_id: number;
  filial_id: number;

  fixed_salary: Decimal | null;
  fixed_salary_period: FixedSalaryPeriod | null;

  hourly_rate: Decimal | null;
  overtime_rate: Decimal | null;

  shift_minutes: number | null;

  service_percent_enabled: boolean;
  deduct_material_cost: boolean | null;

  valid_from: string;
  valid_to: string | null;

  created_at: string | null;
  updated_at: string | null;
}

export interface SalaryCategory {
  id: number;
  name: string;
}

export interface SalaryPricing {
  id: number;
  name: string;
  category_id: number | null;
  price: Decimal | null;
  total_price: Decimal | null;
  duration: Decimal | null;
}

export interface SalaryServiceRate {
  pricing_id: number;
  doctor_percent: Decimal | null;
  assistant_percent: Decimal | null;
}

export type SalaryServiceRates = Record<number, SalaryServiceRate>;

export interface EmployeeSalaryProps {
  employee: SalaryEmployee;
  filial: SalaryFilial;
  branchSettings: SalaryBranchSettings;
  contract: SalaryContract | null;
  categories: SalaryCategory[];
  pricings: SalaryPricing[];
  serviceRates: SalaryServiceRates;
  historyRates: SalaryHistoryRates;
  history: SalaryContract[];
}

export interface SalaryContractForm {
  fixed_salary: string;
  fixed_salary_period: FixedSalaryPeriod | null;

  hourly_rate: string;
  overtime_rate: string;

  shift_minutes: string;

  service_percent_enabled: boolean;
  deduct_material_cost: boolean | null;

  valid_from: string;
}

export interface SalaryServiceRateForm {
  doctor_percent: string;
  assistant_percent: string;
}
export type SalaryHistoryRates = Record<number, SalaryServiceRate[]>;

export type SalaryServiceRatesForm = Record<number, SalaryServiceRateForm>;
