import React, { useState } from 'react';

import {
  History,
  CalendarDays,
  ChevronDown,
  ChevronRight,
  Wallet,
  Clock3,
  Timer,
  Percent,
  Settings2,
  Info,
} from 'lucide-react';

import {
  Decimal,
  SalaryContract,
  SalaryPricing,
  SalaryHistoryRates,
  SalaryServiceRate,
} from '../types';

interface Props {
  contract: SalaryContract | null;
  history: SalaryContract[];
  historyRates: SalaryHistoryRates;
  pricings: SalaryPricing[];
}

type ContractStatus = 'active' | 'archived' | 'future';

const statusConfig = {
  active: {
    label: 'Діючі',
    className: `
            bg-emerald-50 text-emerald-700
            dark:bg-emerald-900/30 dark:text-emerald-400
        `,
  },

  archived: {
    label: 'Архів',
    className: `
            bg-gray-100 text-gray-600
            dark:bg-gray-700 dark:text-gray-300
        `,
  },

  future: {
    label: 'Заплановані',
    className: `
            bg-blue-50 text-blue-700
            dark:bg-blue-900/30 dark:text-blue-400
        `,
  },
};

const formatDate = (value: string | null): string => {
  if (!value) return 'Безстроково';

  const [year, month, day] = value.slice(0, 10).split('-');

  return `${day}.${month}.${year}`;
};

const formatMoney = (value: Decimal | null): string => {
  if (value === null) return 'Не передбачено';

  return new Intl.NumberFormat('uk-UA', {
    style: 'currency',
    currency: 'UAH',
    minimumFractionDigits: 2,
    maximumFractionDigits: 2,
  }).format(Number(value));
};

const formatHourly = (value: Decimal | null): string => {
  if (value === null) return 'Не передбачено';

  return `${formatMoney(value)} / год`;
};

const formatPercent = (value: Decimal | null): string => {
  if (value === null) return '—';

  return `${Number(value).toLocaleString('uk-UA')}%`;
};

const formatMinutes = (value: number | null): string => {
  if (value === null) {
    return 'За налаштуваннями філії';
  }

  const hours = Math.floor(value / 60);
  const minutes = value % 60;

  return [hours > 0 ? `${hours} год` : '', minutes > 0 ? `${minutes} хв` : '']
    .filter(Boolean)
    .join(' ');
};

const formatMaterialCost = (value: boolean | null): string => {
  if (value === null) {
    return 'За налаштуваннями філії';
  }

  return value ? 'Вираховується' : 'Не вираховується';
};

const localDate = (): string => {
  const date = new Date();

  const year = date.getFullYear();

  const month = String(date.getMonth() + 1).padStart(2, '0');

  const day = String(date.getDate()).padStart(2, '0');

  return `${year}-${month}-${day}`;
};

interface DetailItemProps {
  icon: React.ReactNode;
  label: string;
  value: string;
}

const DetailItem = ({ icon, label, value }: DetailItemProps) => (
  <div className="flex items-start gap-3">
    <div
      className="
            mt-1 shrink-0 text-gray-400
        "
    >
      {icon}
    </div>

    <div>
      <div
        className="
                text-xs text-gray-500
            "
      >
        {label}
      </div>

      <div
        className="
                mt-1 text-sm font-medium
            "
      >
        {value}
      </div>
    </div>
  </div>
);

interface ContractCardProps {
  item: SalaryContract;
  status: ContractStatus;
  rates: SalaryServiceRate[];
  pricingNames: Map<number, string>;
}

const ContractCard = ({ item, status, rates, pricingNames }: ContractCardProps) => {
  const [expanded, setExpanded] = useState(status === 'active');

  const [showRates, setShowRates] = useState(false);

  const config = statusConfig[status];

  const fixedLabel =
    item.fixed_salary_period === 'month'
      ? 'Місячна ставка'
      : item.fixed_salary_period === 'shift'
        ? 'Ставка за зміну'
        : 'Фіксована ставка';

  const periodLabel = item.valid_to
    ? `${formatDate(item.valid_from)} — ${formatDate(item.valid_to)}`
    : `З ${formatDate(item.valid_from)}`;

  const sortedRates = [...rates].sort((a, b) => {
    const nameA = pricingNames.get(a.pricing_id) ?? '';
    const nameB = pricingNames.get(b.pricing_id) ?? '';

    return nameA.localeCompare(nameB, 'uk');
  });

  return (
    <div
      className={`
            overflow-hidden rounded-xl border
            ${
              status === 'active'
                ? 'border-emerald-300 dark:border-emerald-800'
                : 'border-gray-200 dark:border-gray-700'
            }
        `}
    >
      {/* Заголовок договору */}
      <button
        type="button"
        aria-expanded={expanded}
        onClick={() => setExpanded(!expanded)}
        className="
                    flex w-full items-center
                    gap-3 p-4 text-left
                    hover:bg-gray-50
                    dark:hover:bg-gray-800/50
                "
      >
        <div
          className="
                    shrink-0 rounded-lg
                    bg-gray-100 p-3
                    dark:bg-gray-800
                "
        >
          {status === 'archived' ? <History size={20} /> : <CalendarDays size={20} />}
        </div>

        <div className="min-w-0 flex-1">
          <div
            className="
                        text-sm font-semibold
                        sm:text-base
                    "
          >
            {periodLabel}
          </div>

          <div
            className="
                        mt-1 text-xs text-gray-500
                    "
          >
            Версія умов №{item.id}
          </div>
        </div>

        <span
          className={`
                    rounded-full px-3 py-1
                    text-xs font-medium
                    ${config.className}
                `}
        >
          {config.label}
        </span>

        {expanded ? (
          <ChevronDown size={18} className="shrink-0 text-gray-400" />
        ) : (
          <ChevronRight size={18} className="shrink-0 text-gray-400" />
        )}
      </button>

      {expanded && (
        <div
          className="
                    border-t border-gray-200 p-4
                    dark:border-gray-700
                "
        >
          {/* Основні умови */}
          <div
            className="
                        grid grid-cols-1 gap-5
                        sm:grid-cols-2
                    "
          >
            <DetailItem
              icon={<Wallet size={18} />}
              label={fixedLabel}
              value={formatMoney(item.fixed_salary)}
            />

            <DetailItem
              icon={<Clock3 size={18} />}
              label="Погодинна оплата"
              value={formatHourly(item.hourly_rate)}
            />

            <DetailItem
              icon={<Timer size={18} />}
              label="Понаднормова робота"
              value={formatHourly(item.overtime_rate)}
            />

            <DetailItem
              icon={<Percent size={18} />}
              label="Відсоток від послуг"
              value={item.service_percent_enabled ? 'Передбачено' : 'Не передбачено'}
            />
          </div>

          {/* Додаткові умови */}
          <div
            className="
                        mt-5 grid grid-cols-1 gap-5
                        border-t border-gray-200 pt-5
                        dark:border-gray-700
                        sm:grid-cols-2
                    "
          >
            <DetailItem
              icon={<Clock3 size={18} />}
              label="Тривалість зміни"
              value={formatMinutes(item.shift_minutes)}
            />

            <DetailItem
              icon={<Settings2 size={18} />}
              label="Собівартість матеріалів"
              value={formatMaterialCost(item.deduct_material_cost)}
            />
          </div>

          {/* Історичні тарифи */}
          {(item.service_percent_enabled || rates.length > 0) && (
            <div
              className="
                            mt-5 overflow-hidden
                            rounded-lg border
                            border-gray-200
                            dark:border-gray-700
                        "
            >
              <button
                type="button"
                aria-expanded={showRates}
                onClick={() => setShowRates(!showRates)}
                className="
                                    flex w-full items-center
                                    gap-3 bg-gray-50 p-3
                                    text-left text-sm
                                    dark:bg-gray-800
                                "
              >
                <Percent size={17} />

                <span
                  className="
                                    flex-1 font-medium
                                "
                >
                  Тарифи за послугами
                </span>

                <span
                  className="
                                    text-xs text-gray-500
                                "
                >
                  {rates.length}
                </span>

                {showRates ? <ChevronDown size={17} /> : <ChevronRight size={17} />}
              </button>

              {showRates && (
                <div className="p-3">
                  {!item.service_percent_enabled && (
                    <div
                      className="
                                            mb-3 flex items-center
                                            gap-2 text-xs
                                            text-amber-600
                                        "
                    >
                      <Info size={15} />
                      Відсоткова оплата не активована
                    </div>
                  )}

                  {sortedRates.length === 0 ? (
                    <div
                      className="
                                            py-5 text-center
                                            text-sm text-gray-500
                                        "
                    >
                      Тарифи не налаштовано
                    </div>
                  ) : (
                    <>
                      <div
                        className="
                                                grid grid-cols-[minmax(0,1fr)_70px_80px]
                                                gap-3 border-b
                                                border-gray-200 pb-3
                                                text-xs text-gray-500
                                                dark:border-gray-700
                                                sm:grid-cols-[minmax(0,1fr)_100px_100px]
                                            "
                      >
                        <span>Послуга</span>

                        <span className="text-right">Лікар</span>

                        <span className="text-right">Асистент</span>
                      </div>

                      <div
                        className="
                                                divide-y divide-gray-100
                                                dark:divide-gray-700
                                            "
                      >
                        {sortedRates.map((rate) => (
                          <div
                            key={rate.pricing_id}
                            className="
                                                            grid grid-cols-[minmax(0,1fr)_70px_80px]
                                                            items-center gap-3
                                                            py-3 text-sm
                                                            sm:grid-cols-[minmax(0,1fr)_100px_100px]
                                                        "
                          >
                            <span>
                              {pricingNames.get(rate.pricing_id) ?? `Послуга №${rate.pricing_id}`}
                            </span>

                            <span
                              className="
                                                            text-right
                                                            font-medium
                                                            tabular-nums
                                                        "
                            >
                              {formatPercent(rate.doctor_percent)}
                            </span>

                            <span
                              className="
                                                            text-right
                                                            font-medium
                                                            tabular-nums
                                                        "
                            >
                              {formatPercent(rate.assistant_percent)}
                            </span>
                          </div>
                        ))}
                      </div>
                    </>
                  )}
                </div>
              )}
            </div>
          )}

          {item.created_at && (
            <div
              className="
                            mt-4 text-xs text-gray-400
                        "
            >
              Створено: {formatDate(item.created_at)}
            </div>
          )}
        </div>
      )}
    </div>
  );
};

export default function SalaryHistory({ contract, history, historyRates, pricings }: Props) {
  const today = localDate();

  const pricingNames = new Map(pricings.map((pricing) => [pricing.id, pricing.name]));

  const getStatus = (item: SalaryContract): ContractStatus => {
    if (item.valid_from > today) {
      return 'future';
    }

    if (item.valid_to !== null && item.valid_to < today) {
      return 'archived';
    }

    return 'active';
  };

  const contracts = [
    ...(contract ? [contract] : []),
    ...history.filter((item) => item.id !== contract?.id),
  ];

  const statusOrder: Record<ContractStatus, number> = {
    active: 0,
    future: 1,
    archived: 2,
  };

  const sortedContracts = [...contracts].sort((a, b) => {
    const statusA = getStatus(a);
    const statusB = getStatus(b);

    const order = statusOrder[statusA] - statusOrder[statusB];

    if (order !== 0) return order;

    if (statusA === 'future') {
      return a.valid_from.localeCompare(b.valid_from);
    }

    return b.valid_from.localeCompare(a.valid_from);
  });

  return (
    <div className="space-y-5">
      <div>
        <h3 className="text-lg font-semibold">Історія умов оплати</h3>

        <p
          className="
                    mt-1 text-sm text-gray-500
                "
        >
          Перегляд діючих, попередніх та запланованих умов оплати співробітника.
        </p>
      </div>

      {/* Статистика */}
      <div className="grid grid-cols-3 gap-3">
        {[
          {
            label: 'Діючі',
            value: contracts.filter((item) => getStatus(item) === 'active').length,
          },
          {
            label: 'Архівні',
            value: contracts.filter((item) => getStatus(item) === 'archived').length,
          },
          {
            label: 'Заплановані',
            value: contracts.filter((item) => getStatus(item) === 'future').length,
          },
        ].map((item) => (
          <div
            key={item.label}
            className="
                            rounded-xl border
                            border-gray-200 p-4
                            dark:border-gray-700
                        "
          >
            <div
              className="
                            text-2xl font-semibold
                        "
            >
              {item.value}
            </div>

            <div
              className="
                            mt-1 text-xs text-gray-500
                        "
            >
              {item.label}
            </div>
          </div>
        ))}
      </div>

      {/* Порожній стан */}
      {sortedContracts.length === 0 && (
        <div
          className="
                    rounded-xl border border-dashed
                    border-gray-300 px-4 py-12
                    text-center dark:border-gray-600
                "
        >
          <History
            size={36}
            strokeWidth={1.5}
            className="
                            mx-auto mb-4 text-gray-400
                        "
          />

          <div
            className="
                        text-sm font-medium
                    "
          >
            Історія умов оплати відсутня
          </div>

          <p
            className="
                        mx-auto mt-2 max-w-sm
                        text-sm text-gray-500
                    "
          >
            Після збереження умов оплати співробітника тут з'явиться перша версія.
          </p>
        </div>
      )}

      {/* Історія договорів */}
      <div className="space-y-3">
        {sortedContracts.map((item) => (
          <ContractCard
            key={item.id}
            item={item}
            status={getStatus(item)}
            rates={historyRates[item.id] ?? []}
            pricingNames={pricingNames}
          />
        ))}
      </div>

      <div
        className="
                flex items-start gap-3
                rounded-lg bg-gray-50 p-4
                text-xs text-gray-500
                dark:bg-gray-800
            "
      >
        <Info size={18} className="shrink-0" />

        <div className="space-y-1">
          <p>Попередні умови оплати зберігаються для перегляду.</p>

          <p>Зміна умов оплати створюватиме нову версію із зазначенням дати початку її дії.</p>
        </div>
      </div>
    </div>
  );
}
