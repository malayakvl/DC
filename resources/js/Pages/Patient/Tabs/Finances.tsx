import React, { useMemo, useState } from 'react';
import Lang from 'lang.js';
import lngPlan from '../../../Lang/Plan/translation';
import { useSelector } from 'react-redux';
import { appLangSelector } from '../../../Redux/Layout/selectors';
import {
  ArrowDownLeft,
  ArrowUpRight,
  CheckCircle2,
  Clock,
  Download,
  Eye,
  FileSpreadsheet,
  FileText,
  Plus,
  Printer,
  QrCode,
  Scale,
  Undo2,
  Wallet,
} from 'lucide-react';
import type { TreatmentPlan } from './Plans';

export type FinanceOperationKind = 'payment' | 'refund' | 'act' | 'work' | 'package' | string;

export interface FinanceTransaction {
  id: number | string;
  occurred_at: string; // 'YYYY-MM-DD HH:mm' або ISO
  kind: FinanceOperationKind;
  operation_label?: string | null;
  title: string;
  subtitle?: string | null;
  document_label?: string | null;
  doctor_name?: string | null;
  doctor_role?: string | null;
  amount: number; // позитивне або негативне значення залежно від логіки бекенду
  direction?: 'in' | 'out' | 'neutral';
  status_label?: string | null;
  status_tone?: 'success' | 'info' | 'warning' | 'neutral';
  payment_method?: string | null;
}

export interface FinanceSummary {
  balance?: number;
  completed_works_amount?: number;
  paid_amount?: number;
  paid_card?: number;
  paid_cash?: number;
  due_amount?: number;
  acts_count?: number;
}

interface FinancesProps {
  patientData: any;
  transactions?: FinanceTransaction[];
  summary?: FinanceSummary;
  treatmentPlans?: TreatmentPlan[];
  currency?: string;
  onAcceptPayment?: () => void;
  onRefund?: () => void;
  onReconciliationAct?: () => void;
  onExport?: (format: 'xlsx' | 'csv') => void;
  onOpenTransaction?: (tx: FinanceTransaction) => void;
  onGenerateQr?: () => void;
  onNavigateTab?: (tab: string) => void;
}

type OperationFilterTab = 'all' | 'works' | 'payments' | 'acts';

export default function Finances({
                                   patientData,
                                   transactions = [],
                                   summary,
                                   treatmentPlans = [],
                                   currency = '₴',
                                   onAcceptPayment,
                                   onRefund,
                                   onReconciliationAct,
                                   onExport,
                                   onOpenTransaction,
                                   onGenerateQr,
                                   onNavigateTab,
                                 }: FinancesProps) {
  const appLang = useSelector(appLangSelector);
  const msg = new Lang({ messages: lngPlan, locale: appLang });

  const [activeTab, setActiveTab] = useState<OperationFilterTab>('all');

  const list = useMemo(
    () => (Array.isArray(transactions) ? transactions : []),
    [transactions]
  );

  const parseDate = (value?: string | null): Date | null => {
    if (!value) return null;
    const d = new Date(String(value).replace(' ', 'T'));
    return Number.isNaN(d.getTime()) ? null : d;
  };

  const formatMoney = (value: number, withSign = false) => {
    const num = Number(value || 0);
    const absFormatted = Math.abs(num).toLocaleString('uk-UA', {
      minimumFractionDigits: 2,
      maximumFractionDigits: 2,
    });
    if (withSign && num !== 0) {
      return `${num > 0 ? '+' : '-'}${absFormatted} ${currency}`;
    }
    return `${num < 0 ? '-' : ''}${absFormatted} ${currency}`;
  };

  const formatDatePart = (value?: string | null) => {
    const d = parseDate(value);
    if (!d) return String(value || '—');
    return d.toLocaleDateString('uk-UA', {
      day: '2-digit',
      month: '2-digit',
      year: 'numeric',
    });
  };

  const formatTimePart = (value?: string | null) => {
    const d = parseDate(value);
    if (!d) return '';
    return d.toLocaleTimeString('uk-UA', {
      hour: '2-digit',
      minute: '2-digit',
    });
  };

  const classifyOperation = (tx: FinanceTransaction): 'payment' | 'act' | 'work' => {
    const k = String(tx.kind || '').toLowerCase();
    if (k === 'payment' || k === 'refund' || k === 'deposit') return 'payment';
    if (k === 'act' || k === 'package') return 'act';
    return 'work';
  };

  const tabCounts = useMemo(() => {
    const works = list.filter((t) => classifyOperation(t) === 'work').length;
    const payments = list.filter((t) => classifyOperation(t) === 'payment').length;
    const acts = list.filter((t) => classifyOperation(t) === 'act').length;
    return {
      all: list.length,
      works,
      payments,
      acts,
    };
  }, [list]);

  const filteredTransactions = useMemo(() => {
    const base = list.filter((tx) => {
      if (activeTab === 'all') return true;
      const group = classifyOperation(tx);
      if (activeTab === 'works') return group === 'work';
      if (activeTab === 'payments') return group === 'payment';
      if (activeTab === 'acts') return group === 'act';
      return true;
    });

    return [...base].sort((a, b) => {
      const da = parseDate(a.occurred_at)?.getTime() || 0;
      const db = parseDate(b.occurred_at)?.getTime() || 0;
      return db - da;
    });
  }, [list, activeTab]);

  const computedSummary = useMemo(() => {
    const derivedPaid = list
      .filter((t) => classifyOperation(t) === 'payment')
      .reduce((acc, t) => acc + Number(t.amount || 0), 0);

    const derivedWorks = list
      .filter((t) => classifyOperation(t) !== 'payment')
      .reduce((acc, t) => acc + Math.abs(Number(t.amount || 0)), 0);

    const derivedActsCount = list.filter((t) => classifyOperation(t) === 'act').length;

    const paid = summary?.paid_amount ?? derivedPaid;
    const works = summary?.completed_works_amount ?? derivedWorks;
    const balance = summary?.balance ?? paid - works;
    const due = summary?.due_amount ?? Math.max(0, works - paid);
    const actsCount = summary?.acts_count ?? derivedActsCount;

    return {
      balance,
      works,
      paid,
      due,
      actsCount,
      paidCard: summary?.paid_card ?? null,
      paidCash: summary?.paid_cash ?? null,
    };
  }, [list, summary]);

  const activePlan = useMemo(() => {
    const plans = Array.isArray(treatmentPlans) ? treatmentPlans : [];
    return plans.find((p) => p.status === 'in_progress' || p.status === 'approved') || plans[0] || null;
  }, [treatmentPlans]);

  const activePlanCompletedAmount = useMemo(() => {
    if (!activePlan) return 0;
    return activePlan.stages.reduce(
      (sum, st) =>
        sum +
        (st.items || [])
          .filter((i) => i.is_completed)
          .reduce((s, i) => s + Number(i.total_price || 0), 0),
      0
    );
  }, [activePlan]);

  const activePlanPercent = useMemo(() => {
    if (!activePlan || !Number(activePlan.total_amount)) return 0;
    return Math.min(100, Math.round((activePlanCompletedAmount / Number(activePlan.total_amount)) * 100));
  }, [activePlan, activePlanCompletedAmount]);

  const getKindBadge = (tx: FinanceTransaction) => {
    const group = classifyOperation(tx);
    const label =
      tx.operation_label ||
      (group === 'payment'
        ? Number(tx.amount) < 0
          ? 'Повернення коштів'
          : 'Оплата'
        : group === 'act'
          ? 'Акт робіт'
          : 'Виконані роботи');

    if (group === 'payment') {
      const isRefund = Number(tx.amount) < 0 || String(tx.kind).toLowerCase() === 'refund';
      return {
        label,
        badgeClass: isRefund
          ? 'bg-amber-50 text-amber-800 border-amber-200'
          : 'bg-emerald-50 text-emerald-800 border-emerald-200',
        dotClass: isRefund ? 'bg-amber-500' : 'bg-emerald-500',
      };
    }

    if (group === 'act') {
      return {
        label,
        badgeClass: 'bg-sky-50 text-sky-800 border-sky-200',
        dotClass: 'bg-sky-500',
      };
    }

    return {
      label,
      badgeClass: 'bg-slate-100 text-slate-800 border-slate-200',
      dotClass: 'bg-[#105752]',
    };
  };

  const getStatusPill = (tx: FinanceTransaction) => {
    const text = tx.status_label || 'Проведено';
    const tone = tx.status_tone || 'neutral';
    const cls =
      tone === 'success'
        ? 'bg-emerald-50 text-emerald-700 border-emerald-200'
        : tone === 'warning'
          ? 'bg-amber-50 text-amber-800 border-amber-200'
          : tone === 'info'
            ? 'bg-sky-50 text-sky-700 border-sky-200'
            : 'bg-slate-100 text-slate-700 border-slate-200';

    return (
      <span
        className={`inline-flex items-center gap-1 px-2 py-0.5 rounded text-[11px] font-medium border ${cls}`}
      >
        {tone === 'success' && <CheckCircle2 className="w-3 h-3" />}
        {text}
      </span>
    );
  };

  return (
    <div className="flex flex-col gap-5 pt-1">
      {/* Action and Filter Bar */}
      <section className="bg-white rounded-2xl border border-slate-200 shadow-sm p-3.5 flex flex-wrap items-center justify-between gap-4">
        <div className="flex flex-wrap items-center gap-2.5">
          <button
            type="button"
            onClick={onAcceptPayment}
            className="inline-flex items-center gap-2 px-4 py-2 rounded-xl bg-[#105752] hover:bg-teal-700 active:bg-teal-800 text-white text-xs sm:text-sm font-semibold shadow-sm transition-all"
          >
            <Plus className="w-4 h-4 stroke-[2.5]" />
            <span>Прийняти платіж</span>
          </button>

          <button
            type="button"
            onClick={onRefund}
            className="inline-flex items-center gap-2 px-4 py-2 rounded-xl bg-white hover:bg-slate-50 text-slate-700 hover:text-slate-900 border border-slate-200 text-xs sm:text-sm font-semibold shadow-2xs transition-all"
          >
            <Undo2 className="w-4 h-4 text-slate-500" />
            <span>Повернути кошти</span>
          </button>
        </div>

        {/* Operation Category Switcher */}
        <div className="bg-slate-100 p-1 rounded-xl flex flex-wrap items-center gap-1 border border-slate-200/80">
          {(
            [
              { key: 'all', label: 'Усі операції', count: tabCounts.all },
              { key: 'works', label: 'Виконані роботи', count: tabCounts.works },
              { key: 'payments', label: 'Платежі', count: tabCounts.payments },
              { key: 'acts', label: 'Акти', count: tabCounts.acts },
            ] as const
          ).map((tab) => {
            const isSelected = activeTab === tab.key;
            return (
              <button
                key={tab.key}
                type="button"
                onClick={() => setActiveTab(tab.key)}
                className={`px-3.5 py-1.5 rounded-lg text-xs sm:text-sm flex items-center gap-2 transition-all ${
                  isSelected
                    ? 'bg-white text-slate-900 font-semibold shadow-xs'
                    : 'text-slate-600 hover:text-slate-900 font-medium hover:bg-white/50'
                }`}
              >
                <span>{tab.label}</span>
                <span className="inline-flex items-center justify-center bg-teal-50 text-teal-700 font-mono font-bold px-2 py-0.5 rounded-full text-xs border border-teal-200">
                  {tab.count}
                </span>
              </button>
            );
          })}
        </div>

        {/* Reports & Export */}
        <div className="flex flex-wrap items-center gap-2">
          <button
            type="button"
            onClick={onReconciliationAct}
            className="inline-flex items-center gap-2 px-3.5 py-2 rounded-xl bg-white hover:bg-slate-50 text-slate-700 hover:text-teal-700 border border-slate-200 text-xs sm:text-sm font-semibold shadow-2xs transition-all"
          >
            <FileText className="w-4 h-4 text-slate-500" />
            <span>Акт звірки</span>
          </button>

          <button
            type="button"
            onClick={() => onExport?.('xlsx')}
            className="inline-flex items-center gap-2 px-3.5 py-2 rounded-xl bg-teal-50 hover:bg-teal-100 text-teal-700 border border-teal-200 text-xs sm:text-sm font-semibold shadow-2xs transition-all"
          >
            <Download className="w-4 h-4 text-teal-700" />
            <span>XLSX</span>
          </button>
        </div>
      </section>

      {/* 4 Financial KPI Cards */}
      <section className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
        {/* KPI 1: Current Balance */}
        <div className="bg-white rounded-2xl border border-slate-200 p-4 shadow-sm flex flex-col justify-between">
          <div className="flex items-center justify-between">
            <span className="text-xs font-semibold uppercase tracking-wider text-slate-500">
              Поточний баланс
            </span>
            <span className="p-1.5 rounded-lg bg-teal-50 text-teal-600">
              <Scale className="w-4 h-4" />
            </span>
          </div>
          <div className="mt-3">
            <div
              className={`text-2xl font-bold font-mono tracking-tight ${
                computedSummary.balance < 0 ? 'text-rose-600' : 'text-slate-900'
              }`}
            >
              {formatMoney(computedSummary.balance)}
            </div>
            <div className="mt-1 flex items-center gap-1.5 text-xs font-medium text-slate-500">
              <CheckCircle2 className="w-3.5 h-3.5 text-emerald-600 shrink-0" />
              <span>
                {computedSummary.balance === 0
                  ? 'Взаєморозрахунки закриті'
                  : computedSummary.balance > 0
                    ? 'Аванс / залишок на рахунку'
                    : 'Є заборгованість'}
              </span>
            </div>
          </div>
        </div>

        {/* KPI 2: Completed Works / Acts */}
        <div className="bg-white rounded-2xl border border-slate-200 p-4 shadow-sm flex flex-col justify-between">
          <div className="flex items-center justify-between">
            <span className="text-xs font-semibold uppercase tracking-wider text-slate-500">
              Виконано за актами
            </span>
            <span className="p-1.5 rounded-lg bg-sky-50 text-sky-600">
              <FileSpreadsheet className="w-4 h-4" />
            </span>
          </div>
          <div className="mt-3">
            <div className="text-2xl font-bold font-mono tracking-tight text-slate-900">
              {formatMoney(computedSummary.works)}
            </div>
            <div className="mt-1 text-xs text-slate-500 flex items-center justify-between gap-2">
              <span>{computedSummary.actsCount} акт(и)</span>
              {activePlan && (
                <span className="text-slate-700 font-medium truncate">
                  План #{activePlan.id}
                </span>
              )}
            </div>
          </div>
        </div>

        {/* KPI 3: Paid Amount */}
        <div className="bg-white rounded-2xl border border-slate-200 p-4 shadow-sm flex flex-col justify-between">
          <div className="flex items-center justify-between">
            <span className="text-xs font-semibold uppercase tracking-wider text-slate-500">
              Фактично сплачено
            </span>
            <span className="p-1.5 rounded-lg bg-emerald-50 text-emerald-600">
              <Wallet className="w-4 h-4" />
            </span>
          </div>
          <div className="mt-3">
            <div className="text-2xl font-bold font-mono tracking-tight text-emerald-600">
              {formatMoney(computedSummary.paid)}
            </div>
            <div className="mt-1 text-xs text-slate-500 flex items-center gap-2 flex-wrap">
              {computedSummary.paidCard !== null && (
                <span>Картка: {formatMoney(computedSummary.paidCard)}</span>
              )}
              {computedSummary.paidCard !== null && computedSummary.paidCash !== null && (
                <span>•</span>
              )}
              {computedSummary.paidCash !== null && (
                <span>Готівка: {formatMoney(computedSummary.paidCash)}</span>
              )}
              {computedSummary.paidCard === null && computedSummary.paidCash === null && (
                <span>Зараховані платежі пацієнта</span>
              )}
            </div>
          </div>
        </div>

        {/* KPI 4: Expected Due */}
        <div className="bg-white rounded-2xl border border-slate-200 p-4 shadow-sm flex flex-col justify-between">
          <div className="flex items-center justify-between">
            <span className="text-xs font-semibold uppercase tracking-wider text-slate-500">
              Очікується до сплати
            </span>
            <span className="p-1.5 rounded-lg bg-amber-50 text-amber-600">
              <Clock className="w-4 h-4" />
            </span>
          </div>
          <div className="mt-3">
            <div className="text-2xl font-bold font-mono tracking-tight text-slate-900">
              {formatMoney(computedSummary.due)}
            </div>
            <div className="mt-1 text-xs text-slate-500">
              {computedSummary.due > 0 ? 'Залишок до оплати' : 'Заборгованість відсутня'}
            </div>
          </div>
        </div>
      </section>

      {/* Main Content Grid: Transactions Table (9 cols) + Sidebar (3 cols) */}
      <div className="grid grid-cols-1 xl:grid-cols-12 gap-5 items-start">
        {/* Left 9 Cols: Register Table */}
        <section className="xl:col-span-9 bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden flex flex-col">
          <div className="px-6 py-4 border-b border-slate-200 flex flex-wrap items-center justify-between gap-2 bg-slate-50/50">
            <div>
              <h2 className="text-base font-bold text-slate-900">
                Реєстр фінансових взаєморозрахунків
              </h2>
              <p className="text-xs text-slate-500 mt-0.5">
                Історія нарахувань, актів виконаних робіт та проведених платежів
              </p>
            </div>
            <span className="text-xs font-semibold text-slate-700 bg-white border border-slate-200 px-2.5 py-1 rounded-md">
              За датою (нові зверху) ↓
            </span>
          </div>

          {filteredTransactions.length === 0 ? (
            <div className="p-12 text-center text-xs text-slate-500">
              Фінансових операцій за обраним фільтром поки немає.
            </div>
          ) : (
            <div className="overflow-x-auto">
              <table className="w-full text-left border-collapse text-sm">
                <thead>
                <tr className="border-b border-slate-200 bg-slate-50 text-[11px] font-semibold text-slate-500 uppercase tracking-wider">
                  <th className="py-3 px-4">Дата / Час</th>
                  <th className="py-3 px-4">Тип операції</th>
                  <th className="py-3 px-5">Призначення / Послуга</th>
                  <th className="py-3 px-4">Документ / Лікар</th>
                  <th className="py-3 px-4 text-right">Сума</th>
                  <th className="py-3 px-4 text-center">Статус</th>
                  <th className="py-3 px-4 text-right">Дії</th>
                </tr>
                </thead>
                <tbody className="divide-y divide-slate-100 font-normal text-slate-700">
                {filteredTransactions.map((tx) => {
                  const badge = getKindBadge(tx);
                  const group = classifyOperation(tx);
                  const numericAmount = Number(tx.amount || 0);
                  const isPositivePayment =
                    group === 'payment' &&
                    (tx.direction === 'in' || (!tx.direction && numericAmount >= 0));

                  return (
                    <tr key={tx.id} className="hover:bg-slate-50/80 transition-colors">
                      <td className="py-3.5 px-4 whitespace-nowrap">
                        <div className="font-medium text-slate-900">
                          {formatDatePart(tx.occurred_at)}
                        </div>
                        <div className="text-xs text-slate-400 font-mono">
                          {formatTimePart(tx.occurred_at)}
                        </div>
                      </td>

                      <td className="py-3.5 px-4 whitespace-nowrap">
                          <span
                            className={`inline-flex items-center gap-1.5 px-2.5 py-1 rounded-md text-xs font-medium border ${badge.badgeClass}`}
                          >
                            <span className={`w-1.5 h-1.5 rounded-full ${badge.dotClass}`} />
                            {badge.label}
                          </span>
                      </td>

                      <td className="py-3.5 px-5">
                        <div className="font-medium text-slate-900 leading-snug">{tx.title}</div>
                        {tx.subtitle && (
                          <div className="text-xs text-slate-400 mt-0.5">{tx.subtitle}</div>
                        )}
                      </td>

                      <td className="py-3.5 px-4 whitespace-nowrap text-xs">
                        {tx.document_label && (
                          <span className="font-mono text-slate-600 bg-slate-100 px-2 py-0.5 rounded border border-slate-200 inline-block">
                              {tx.document_label}
                            </span>
                        )}
                        {tx.doctor_name && (
                          <div className="text-slate-800 font-medium mt-0.5">
                            {tx.doctor_name}
                          </div>
                        )}
                        {tx.doctor_role && (
                          <div className="text-slate-400">{tx.doctor_role}</div>
                        )}
                      </td>

                      <td className="py-3.5 px-4 text-right whitespace-nowrap">
                          <span
                            className={`font-mono font-bold text-base inline-flex items-center gap-0.5 ${
                              isPositivePayment ? 'text-emerald-600' : 'text-slate-800'
                            }`}
                          >
                            {isPositivePayment ? (
                              <ArrowDownLeft className="w-3.5 h-3.5 text-emerald-600" />
                            ) : (
                              <ArrowUpRight className="w-3.5 h-3.5 text-slate-400" />
                            )}
                            {formatMoney(numericAmount, isPositivePayment)}
                          </span>
                      </td>

                      <td className="py-3.5 px-4 text-center whitespace-nowrap">
                        {getStatusPill(tx)}
                      </td>

                      <td className="py-3.5 px-4 text-right whitespace-nowrap">
                        <button
                          type="button"
                          onClick={() => onOpenTransaction?.(tx)}
                          className="text-slate-400 hover:text-slate-700 p-1.5 rounded-lg hover:bg-slate-100 transition-colors inline-flex items-center justify-center"
                          title={group === 'payment' ? 'Друк / деталі' : 'Переглянути'}
                        >
                          {group === 'payment' ? (
                            <Printer className="w-4 h-4" />
                          ) : (
                            <Eye className="w-4 h-4" />
                          )}
                        </button>
                      </td>
                    </tr>
                  );
                })}
                </tbody>
              </table>
            </div>
          )}

          {/* Table Footer */}
          <div className="p-4 bg-slate-50 border-t border-slate-200 flex flex-wrap items-center justify-between text-xs text-slate-500 gap-3">
            <div>
              Відображено <strong>{filteredTransactions.length}</strong> із{' '}
              <strong>{list.length}</strong> записів
              {patientData?.id ? ` • Пацієнт #${patientData.id}` : ''}
            </div>
            <div className="flex items-center gap-4 font-mono text-xs sm:text-sm">
              <span>
                Нараховано: <strong className="text-slate-900">{formatMoney(computedSummary.works)}</strong>
              </span>
              <span>
                Внесено:{' '}
                <strong className="text-emerald-700">{formatMoney(computedSummary.paid)}</strong>
              </span>
            </div>
          </div>
        </section>

        {/* Right 3 Cols: Plan Summary & Quick Payment Card */}
        <aside className="xl:col-span-3 flex flex-col gap-5">
          {activePlan && (
            <div className="bg-white rounded-2xl border border-slate-200 p-5 shadow-sm">
              <div className="flex items-center justify-between pb-3 border-b border-slate-100">
                <span className="text-xs font-bold uppercase tracking-wider text-teal-700">
                  Поточний план
                </span>
                <span className="px-2 py-0.5 rounded text-[11px] font-semibold bg-emerald-100 text-emerald-800 font-mono">
                  {activePlanPercent}%
                </span>
              </div>

              <div className="mt-3.5 space-y-1.5">
                <h3 className="font-bold text-slate-900 text-sm leading-snug">
                  {activePlan.title} #{activePlan.id}
                </h3>
                {(activePlan.curator_name || activePlan.lead_doctor_name) && (
                  <p className="text-xs text-slate-500">
                    Куратор: {activePlan.curator_name || activePlan.lead_doctor_name}
                  </p>
                )}
              </div>

              <div className="mt-4 pt-3 border-t border-slate-100">
                <div className="flex justify-between text-xs font-medium mb-1.5">
                  <span className="text-slate-600">Виконано по плану</span>
                  <span className="text-slate-900 font-mono font-bold">
                    {formatMoney(activePlanCompletedAmount)} / {formatMoney(activePlan.total_amount)}
                  </span>
                </div>
                <div className="w-full h-2 bg-slate-100 rounded-full overflow-hidden">
                  <div
                    className="h-full bg-[#105752] rounded-full transition-all duration-300"
                    style={{ width: `${activePlanPercent}%` }}
                  />
                </div>
              </div>

              {onNavigateTab && (
                <button
                  type="button"
                  onClick={() => onNavigateTab('plany-likuvannya')}
                  className="mt-4 w-full py-2 px-3 rounded-xl border border-slate-200 hover:bg-slate-50 text-xs font-semibold text-slate-700 transition-colors"
                >
                  Відкрити план лікування
                </button>
              )}
            </div>
          )}

          {/* Quick Payment / QR Card */}
          <div className="bg-gradient-to-br from-teal-800 to-teal-950 rounded-2xl p-5 text-white shadow-sm flex flex-col justify-between">
            <div>
              <div className="flex items-center justify-between">
                <span className="text-xs font-bold uppercase tracking-wider text-teal-200">
                  Швидка оплата
                </span>
                <span className="text-[10px] bg-white/15 px-2 py-0.5 rounded text-white font-medium">
                  QR / Каса
                </span>
              </div>
              <h4 className="mt-2 text-base font-bold text-white">Прийом оплати на стійці</h4>
              <p className="mt-1 text-xs text-teal-100/90 leading-relaxed">
                Швидке проведення платежу або формування посилання/QR для оплати пацієнтом.
              </p>
            </div>

            <div className="mt-5 p-3.5 bg-white/10 rounded-xl border border-white/10 flex items-center gap-3">
              <div className="w-11 h-11 bg-white rounded-lg flex items-center justify-center shrink-0 text-slate-900">
                <QrCode className="w-6 h-6" />
              </div>
              <div className="text-xs min-w-0">
                <div className="font-bold text-white truncate">Оплата рахунку пацієнта</div>
                <div className="text-teal-200 text-[11px] truncate">
                  {msg.get('plan.patient_caption') || 'Пацієнт'} #{patientData?.id ?? '—'}
                </div>
              </div>
            </div>

            <button
              type="button"
              onClick={onGenerateQr || onAcceptPayment}
              className="mt-4 w-full py-2.5 bg-white text-teal-950 font-semibold text-xs rounded-xl hover:bg-teal-50 transition-colors shadow-sm"
            >
              Провести оплату
            </button>
          </div>
        </aside>
      </div>
    </div>
  );
}