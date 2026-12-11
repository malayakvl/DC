import React, { useState } from 'react';
import SalaryServiceRates from './components/SalaryServiceRates';
import SalaryHistory from './components/SalaryHistory';

import {
  Head,
  Link,
} from '@inertiajs/react';

import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';

import {
  ArrowLeft,
  Wallet,
  Building2,
  SlidersHorizontal,
  Percent,
  History,
  UserRound,
  Save,
} from 'lucide-react';

import SalaryConditions from './components/SalaryConditions';

import type {
  EmployeeSalaryProps,
  SalaryContractForm,
  SalaryServiceRatesForm,
} from './types';

type SalaryTab =
  | 'conditions'
  | 'rates'
  | 'history';

const tabs = [
  {
    id: 'conditions' as const,
    title: 'Умови оплати',
    icon: SlidersHorizontal,
  },
  {
    id: 'rates' as const,
    title: 'Тарифи послуг',
    icon: Percent,
  },
  {
    id: 'history' as const,
    title: 'Історія',
    icon: History,
  },
];

function localDate(): string {
  const date = new Date();

  const year = date.getFullYear();

  const month = String(
    date.getMonth() + 1
  ).padStart(2, '0');

  const day = String(
    date.getDate()
  ).padStart(2, '0');

  return `${year}-${month}-${day}`;
}

export default function EmployeeSalary({
  employee,
  filial,
  branchSettings,
  contract,
  categories,
  pricings,
  serviceRates,
  history,
  historyRates,
}: EmployeeSalaryProps) {
  const [activeTab, setActiveTab] = useState<SalaryTab>('conditions');

  const [data, setData] = useState<SalaryContractForm>(() => ({
    fixed_salary: String(contract?.fixed_salary ?? ''),

    fixed_salary_period: contract?.fixed_salary_period ?? null,

    hourly_rate: String(contract?.hourly_rate ?? ''),

    overtime_rate: String(contract?.overtime_rate ?? ''),

    shift_minutes: String(contract?.shift_minutes ?? ''),

    service_percent_enabled: contract?.service_percent_enabled ?? false,

    deduct_material_cost: contract?.deduct_material_cost ?? null,

    valid_from: contract?.valid_from ?? localDate(),
  }));

  const [rates, setRates] = useState<SalaryServiceRatesForm>(() =>
    Object.fromEntries(
      Object.entries(serviceRates).map(([id, rate]) => [
        id,
        {
          doctor_percent: String(rate.doctor_percent ?? ''),
          assistant_percent: String(rate.assistant_percent ?? ''),
        },
      ])
    )
  );

  const employeeName = [employee.last_name, employee.first_name].filter(Boolean).join(' ');

  return (
    <AuthenticatedLayout header={<Head title="Оплата праці" />}>
      <div className="p-4 sm:p-6 mb-8 content-data bg-content">
        <div className="mx-auto max-w-6xl space-y-5">
          {/* Повернення до співробітників */}

          <Link
            href="/customers"
            className="
                            inline-flex items-center gap-2
                            text-sm text-gray-500
                            transition-colors
                            hover:text-indigo-600
                            dark:text-gray-400
                        "
          >
            <ArrowLeft size={17} />
            Співробітники
          </Link>

          {/* Заголовок */}

          <div className="flex items-center gap-3">
            <Wallet size={25} />

            <h1 className="text-xl font-semibold">Налаштування оплати праці</h1>
          </div>

          {/* Співробітник */}

          <div
            className="
                        flex flex-wrap items-center gap-4
                        rounded-xl border border-gray-200
                        bg-white p-5
                        dark:border-gray-700
                        dark:bg-gray-800
                    "
          >
            <div
              className="
                            flex h-14 w-14 shrink-0
                            items-center justify-center
                            overflow-hidden rounded-xl
                            bg-gray-100 dark:bg-gray-700
                        "
            >
              {employee.avatar ? (
                <img
                  src={`/storage/users/${employee.avatar}`}
                  alt={employeeName}
                  className="h-full w-full object-cover"
                />
              ) : (
                <UserRound size={26} />
              )}
            </div>

            <div className="min-w-0 flex-1">
              <h2 className="text-lg font-semibold">{employeeName}</h2>

              <div
                className="
                                mt-1 flex items-center gap-1.5
                                text-sm text-gray-500
                                dark:text-gray-400
                            "
              >
                <Building2 size={15} />

                {filial.name}
              </div>
            </div>

            <span
              className={`
                            rounded-full px-3 py-1.5
                            text-xs font-medium
                            ${
                              contract
                                ? `
                                        bg-green-50 text-green-700
                                        dark:bg-green-900/30
                                        dark:text-green-300
                                    `
                                : `
                                        bg-gray-100 text-gray-600
                                        dark:bg-gray-700
                                        dark:text-gray-300
                                    `
                            }
                        `}
            >
              {contract ? 'Умови налаштовано' : 'Не налаштовано'}
            </span>
          </div>

          {/* Вкладки */}

          <div
            className="
                        flex gap-1 overflow-x-auto
                        rounded-xl border border-gray-200
                        bg-gray-100 p-1
                        dark:border-gray-700
                        dark:bg-gray-900
                    "
          >
            {tabs.map((tab) => {
              const Icon = tab.icon;
              const active = activeTab === tab.id;

              return (
                <button
                  key={tab.id}
                  type="button"
                  onClick={() => setActiveTab(tab.id)}
                  className={`
                                        flex flex-1 items-center
                                        justify-center gap-2
                                        whitespace-nowrap
                                        rounded-lg px-4 py-2.5
                                        text-sm font-medium
                                        transition-all
                                        ${
                                          active
                                            ? `
                                                    bg-white shadow-sm
                                                    text-indigo-600
                                                    dark:bg-gray-800
                                                    dark:text-indigo-300
                                                `
                                            : `
                                                    text-gray-500
                                                    hover:text-gray-900
                                                    dark:text-gray-400
                                                    dark:hover:text-white
                                                `
                                        }
                                    `}
                >
                  <Icon size={17} />

                  {tab.title}
                </button>
              );
            })}
          </div>

          {/* Вміст вкладок */}

          {activeTab === 'conditions' && (
            <SalaryConditions
              data={data}
              branchSettings={branchSettings}
              onChange={setData}
              onOpenRates={() => setActiveTab('rates')}
            />
          )}

          {activeTab === 'rates' && (
            <SalaryServiceRates
              categories={categories}
              pricings={pricings}
              rates={rates}
              enabled={data.service_percent_enabled}
              onChange={setRates}
            />
          )}

          {activeTab === 'history' && (
            <SalaryHistory
              contract={contract}
              history={history}
              historyRates={historyRates}
              pricings={pricings}
            />
          )}

          {/* Збереження */}

          <div
            className="
                        flex flex-wrap items-center
                        justify-between gap-3
                        border-t border-gray-200 pt-5
                        dark:border-gray-700
                    "
          >
            <span className="text-xs text-gray-500">Попередній перегляд налаштувань</span>

            <button
              type="button"
              disabled
              className="
                                flex items-center gap-2
                                rounded-lg bg-indigo-600
                                px-5 py-2.5 text-sm
                                font-medium text-white
                                disabled:cursor-not-allowed
                                disabled:opacity-50
                            "
            >
              <Save size={17} />
              Зберегти налаштування
            </button>
          </div>
        </div>
      </div>
    </AuthenticatedLayout>
  );
}