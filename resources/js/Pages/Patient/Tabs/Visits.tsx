import React, { useMemo, useState } from 'react';
import Lang from 'lang.js';
import lngPlan from '../../../Lang/Plan/translation';
import { useSelector } from 'react-redux';
import { appLangSelector } from '../../../Redux/Layout/selectors';
import { Link } from '@inertiajs/react';
import {
  Activity,
  ArrowRight,
  Bell,
  Calendar,
  CheckCircle2,
  ChevronLeft,
  ChevronRight,
  Clock,
  FileText,
  Layers,
  MapPin,
  Plus,
  Printer,
  Stethoscope,
  User,
  XCircle,
} from 'lucide-react';
import type { TreatmentPlan } from './Plans';

export type VisitStatus =
  | 'scheduled'
  | 'confirmed'
  | 'in_progress'
  | 'completed'
  | 'cancelled'
  | 'rescheduled'
  | string;

export interface PatientVisit {
  id: number | string;
  patient_id?: number;
  title?: string | null;
  visit_type?: string | null; // напр. 'Консультація', 'Огляд', 'Лікування', 'Гігієна'
  complaint_or_reason?: string | null;
  start_at: string; // ISO або 'YYYY-MM-DD HH:mm'
  end_at?: string | null;
  duration_minutes?: number | null;
  status: VisitStatus;
  doctor_name?: string | null;
  assistant_name?: string | null;
  room_name?: string | null;
  notes?: string | null;
  // Опціональна прив'язка до плану та етапу
  plan_id?: number | null;
  plan_title?: string | null;
  stage_id?: number | null;
  stage_title?: string | null;
  stage_number?: number | string | null;
  // Фінанси / протокол / вкладення (опціонально)
  amount?: number | null;
  is_paid?: boolean;
  protocol_id?: number | string | null;
  attachments?: Array<{ id: number | string; title: string; type?: string; url?: string }>;
}

interface VisitsProps {
  patientData: any;
  visits?: PatientVisit[];
  treatmentPlans?: TreatmentPlan[];
  currency?: string;
  onCreateVisit?: () => void;
  onStartVisit?: (visit: PatientVisit) => void;
  onRescheduleVisit?: (visit: PatientVisit) => void;
  onCancelVisit?: (visit: PatientVisit) => void;
  onOpenVisit?: (visit: PatientVisit) => void;
  onNavigateTab?: (tab: string) => void;
}

type VisitFilterTab = 'all' | 'upcoming' | 'completed' | 'cancelled';

const UPCOMING_STATUSES = new Set(['scheduled', 'confirmed', 'in_progress', 'rescheduled']);
const CANCELLED_STATUSES = new Set(['cancelled', 'canceled', 'no_show']);

export default function Visits({
                                 patientData,
                                 visits = [],
                                 treatmentPlans = [],
                                 currency = '₴',
                                 onCreateVisit,
                                 onStartVisit,
                                 onRescheduleVisit,
                                 onCancelVisit,
                                 onOpenVisit,
                                 onNavigateTab,
                               }: VisitsProps) {
  const appLang = useSelector(appLangSelector);
  const msg = new Lang({ messages: lngPlan, locale: appLang });

  const [activeFilter, setActiveFilter] = useState<VisitFilterTab>('all');
  const [selectedDateKey, setSelectedDateKey] = useState<string | null>(null);
  const [calendarMonth, setCalendarMonth] = useState<Date>(() => {
    const firstUpcoming = (Array.isArray(visits) ? visits : []).find((v) =>
      UPCOMING_STATUSES.has(String(v.status).toLowerCase())
    );
    const base = firstUpcoming?.start_at ? new Date(firstUpcoming.start_at.replace(' ', 'T')) : new Date();
    return Number.isNaN(base.getTime()) ? new Date() : new Date(base.getFullYear(), base.getMonth(), 1);
  });

  const normalizedVisits = useMemo(() => {
    const list = Array.isArray(visits) ? visits : [];
    return [...list].sort((a, b) => {
      const da = new Date(String(a.start_at || '').replace(' ', 'T')).getTime() || 0;
      const db = new Date(String(b.start_at || '').replace(' ', 'T')).getTime() || 0;
      return db - da;
    });
  }, [visits]);

  const plansMap = useMemo(() => {
    const map = new Map<number, TreatmentPlan>();
    (Array.isArray(treatmentPlans) ? treatmentPlans : []).forEach((p) => {
      map.set(Number(p.id), p);
    });
    return map;
  }, [treatmentPlans]);

  const parseDate = (value?: string | null): Date | null => {
    if (!value) return null;
    const d = new Date(String(value).replace(' ', 'T'));
    return Number.isNaN(d.getTime()) ? null : d;
  };

  const toDateKey = (d: Date) => {
    const y = d.getFullYear();
    const m = String(d.getMonth() + 1).padStart(2, '0');
    const day = String(d.getDate()).padStart(2, '0');
    return `${y}-${m}-${day}`;
  };

  const formatMoney = (value?: number | null) => {
    if (value === null || value === undefined) return null;
    const num = Number(value);
    return `${num.toLocaleString('uk-UA', {
      minimumFractionDigits: num % 1 === 0 ? 0 : 2,
      maximumFractionDigits: 2,
    })} ${currency}`;
  };

  const formatDateShort = (value?: string | null) => {
    const d = parseDate(value);
    if (!d) return '—';
    return d.toLocaleDateString('uk-UA', {
      day: '2-digit',
      month: 'short',
      year: 'numeric',
    });
  };

  const formatTimeRange = (visit: PatientVisit) => {
    const start = parseDate(visit.start_at);
    if (!start) return '—';
    const startStr = start.toLocaleTimeString('uk-UA', { hour: '2-digit', minute: '2-digit' });
    const end = parseDate(visit.end_at);
    if (end) {
      const endStr = end.toLocaleTimeString('uk-UA', { hour: '2-digit', minute: '2-digit' });
      return `${startStr} – ${endStr}`;
    }
    if (visit.duration_minutes) {
      const computedEnd = new Date(start.getTime() + Number(visit.duration_minutes) * 60000);
      const endStr = computedEnd.toLocaleTimeString('uk-UA', {
        hour: '2-digit',
        minute: '2-digit',
      });
      return `${startStr} – ${endStr}`;
    }
    return startStr;
  };

  const getDurationMinutes = (visit: PatientVisit): number => {
    if (visit.duration_minutes) return Number(visit.duration_minutes);
    const start = parseDate(visit.start_at);
    const end = parseDate(visit.end_at);
    if (start && end && end.getTime() > start.getTime()) {
      return Math.round((end.getTime() - start.getTime()) / 60000);
    }
    return 60;
  };

  const getStatusMeta = (status: VisitStatus) => {
    const key = String(status || '').toLowerCase();
    if (key === 'confirmed') {
      return {
        label: 'Підтверджено',
        badgeClass: 'bg-emerald-50 text-emerald-700 border-emerald-200',
        dotClass: 'bg-emerald-500',
      };
    }
    if (key === 'in_progress') {
      return {
        label: 'Триває прийом',
        badgeClass: 'bg-teal-50 text-teal-700 border-teal-200',
        dotClass: 'bg-[#105752] animate-pulse',
      };
    }
    if (key === 'completed') {
      return {
        label: 'Завершено',
        badgeClass: 'bg-emerald-50 text-emerald-700 border-emerald-200',
        dotClass: 'bg-emerald-600',
      };
    }
    if (CANCELLED_STATUSES.has(key)) {
      return {
        label: 'Скасовано',
        badgeClass: 'bg-rose-50 text-rose-700 border-rose-200',
        dotClass: 'bg-rose-500',
      };
    }
    if (key === 'rescheduled') {
      return {
        label: 'Перенесено',
        badgeClass: 'bg-amber-50 text-amber-800 border-amber-200',
        dotClass: 'bg-amber-500',
      };
    }
    return {
      label: 'Заплановано',
      badgeClass: 'bg-sky-50 text-sky-700 border-sky-200',
      dotClass: 'bg-sky-600',
    };
  };

  const getOptionalLinkInfo = (visit: PatientVisit) => {
    const planFromStore = visit.plan_id ? plansMap.get(Number(visit.plan_id)) : undefined;
    const planLabel =
      visit.plan_title ||
      planFromStore?.title ||
      (visit.plan_id ? `План #${visit.plan_id}` : null);

    let stageLabel: string | null = null;
    if (visit.stage_title) {
      stageLabel = visit.stage_number
        ? `Етап #${visit.stage_number}: ${visit.stage_title}`
        : visit.stage_title;
    } else if (visit.stage_id && planFromStore?.stages?.length) {
      const idx = planFromStore.stages.findIndex((s) => Number(s.id) === Number(visit.stage_id));
      const found = planFromStore.stages[idx];
      if (found) {
        stageLabel = `Етап #${idx + 1}: ${found.title}`;
      }
    } else if (visit.stage_id) {
      stageLabel = `Етап #${visit.stage_id}`;
    }

    if (!planLabel && !stageLabel) {
      return {
        isLinked: false,
        badgeText: visit.visit_type || 'Самостійний візит',
      };
    }

    return {
      isLinked: true,
      badgeText: [planLabel, stageLabel].filter(Boolean).join(' · '),
    };
  };

  const stats = useMemo(() => {
    const total = normalizedVisits.length;
    const upcomingList = normalizedVisits
      .filter((v) => UPCOMING_STATUSES.has(String(v.status).toLowerCase()))
      .sort((a, b) => {
        const da = parseDate(a.start_at)?.getTime() || Number.MAX_SAFE_INTEGER;
        const db = parseDate(b.start_at)?.getTime() || Number.MAX_SAFE_INTEGER;
        return da - db;
      });

    const completedList = normalizedVisits.filter(
      (v) => String(v.status).toLowerCase() === 'completed'
    );
    const cancelledList = normalizedVisits.filter((v) =>
      CANCELLED_STATUSES.has(String(v.status).toLowerCase())
    );

    const nextVisit = upcomingList[0] || null;
    const totalMinutes = normalizedVisits
      .filter((v) => !CANCELLED_STATUSES.has(String(v.status).toLowerCase()))
      .reduce((sum, v) => sum + getDurationMinutes(v), 0);

    const completedMinutes = completedList.reduce(
      (sum, v) => sum + getDurationMinutes(v),
      0
    );

    const completionPercent = total > 0 ? Math.round((completedList.length / total) * 100) : 0;

    return {
      total,
      upcomingList,
      completedList,
      cancelledList,
      nextVisit,
      totalHours: (totalMinutes / 60).toFixed(1),
      completedHours: (completedMinutes / 60).toFixed(1),
      completionPercent,
    };
  }, [normalizedVisits]);

  const filteredVisits = useMemo(() => {
    return normalizedVisits.filter((v) => {
      const statusKey = String(v.status).toLowerCase();
      if (activeFilter === 'upcoming' && !UPCOMING_STATUSES.has(statusKey)) return false;
      if (activeFilter === 'completed' && statusKey !== 'completed') return false;
      if (activeFilter === 'cancelled' && !CANCELLED_STATUSES.has(statusKey)) return false;

      if (selectedDateKey) {
        const d = parseDate(v.start_at);
        if (!d || toDateKey(d) !== selectedDateKey) return false;
      }
      return true;
    });
  }, [normalizedVisits, activeFilter, selectedDateKey]);

  const upcomingDisplayed = useMemo(
    () =>
      filteredVisits
        .filter((v) => UPCOMING_STATUSES.has(String(v.status).toLowerCase()))
        .sort((a, b) => {
          const da = parseDate(a.start_at)?.getTime() || 0;
          const db = parseDate(b.start_at)?.getTime() || 0;
          return da - db;
        }),
    [filteredVisits]
  );

  const historyDisplayed = useMemo(
    () =>
      filteredVisits.filter((v) => !UPCOMING_STATUSES.has(String(v.status).toLowerCase())),
    [filteredVisits]
  );

  // Дані для міні-календаря
  const calendarData = useMemo(() => {
    const year = calendarMonth.getFullYear();
    const month = calendarMonth.getMonth();
    const firstDay = new Date(year, month, 1);
    const lastDay = new Date(year, month + 1, 0);

    // Понеділок = 0 ... Неділя = 6
    const startWeekday = (firstDay.getDay() + 6) % 7;
    const daysInMonth = lastDay.getDate();

    const visitDateMap = new Map<string, { upcoming: number; completed: number }>();
    normalizedVisits.forEach((v) => {
      const d = parseDate(v.start_at);
      if (!d) return;
      const key = toDateKey(d);
      const entry = visitDateMap.get(key) || { upcoming: 0, completed: 0 };
      if (UPCOMING_STATUSES.has(String(v.status).toLowerCase())) {
        entry.upcoming += 1;
      } else if (String(v.status).toLowerCase() === 'completed') {
        entry.completed += 1;
      }
      visitDateMap.set(key, entry);
    });

    const cells: Array<{
      date: Date;
      key: string;
      dayNumber: number;
      inMonth: boolean;
      upcomingCount: number;
      completedCount: number;
    }> = [];

    for (let i = startWeekday - 1; i >= 0; i--) {
      const d = new Date(year, month, -i);
      const key = toDateKey(d);
      const counts = visitDateMap.get(key) || { upcoming: 0, completed: 0 };
      cells.push({
        date: d,
        key,
        dayNumber: d.getDate(),
        inMonth: false,
        ...counts,
      });
    }

    for (let day = 1; day <= daysInMonth; day++) {
      const d = new Date(year, month, day);
      const key = toDateKey(d);
      const counts = visitDateMap.get(key) || { upcoming: 0, completed: 0 };
      cells.push({
        date: d,
        key,
        dayNumber: day,
        inMonth: true,
        ...counts,
      });
    }

    const remainder = cells.length % 7;
    if (remainder > 0) {
      const needed = 7 - remainder;
      for (let i = 1; i <= needed; i++) {
        const d = new Date(year, month + 1, i);
        const key = toDateKey(d);
        const counts = visitDateMap.get(key) || { upcoming: 0, completed: 0 };
        cells.push({
          date: d,
          key,
          dayNumber: d.getDate(),
          inMonth: false,
          ...counts,
        });
      }
    }

    const monthLabel = calendarMonth.toLocaleDateString('uk-UA', {
      month: 'long',
      year: 'numeric',
    });

    return {
      cells,
      monthLabel: monthLabel.charAt(0).toUpperCase() + monthLabel.slice(1),
    };
  }, [calendarMonth, normalizedVisits]);

  const patientFullName =
    [patientData?.last_name, patientData?.first_name, patientData?.middle_name]
      .filter(Boolean)
      .join(' ') || `Пацієнт #${patientData?.id ?? ''}`;

  const renderVisitTitle = (visit: PatientVisit) => {
    if (visit.title && visit.title.trim()) return visit.title;
    if (visit.complaint_or_reason && visit.complaint_or_reason.trim()) {
      return visit.complaint_or_reason;
    }
    return visit.visit_type || `Візит #${visit.id}`;
  };

  return (
    <div className="flex flex-col gap-5 pt-1">
      {/* Top Action and Filter Bar */}
      <div className="bg-white rounded-2xl border border-slate-200 p-4 shadow-sm flex flex-col xl:flex-row xl:items-center justify-between gap-4">
        <div>
          <div className="flex items-center gap-2 flex-wrap">
            <Calendar className="w-5 h-5 text-teal-600" />
            <h2 className="text-lg font-bold text-slate-900 tracking-tight">
              Графік та історія візитів пацієнта
            </h2>
            <span className="font-mono text-xs px-2 py-0.5 rounded-md bg-slate-100 text-slate-600 border border-slate-200">
              {patientFullName}
            </span>
          </div>
          <p className="text-xs text-slate-500 mt-0.5">
            Самостійні прийоми (консультації, огляди, гігієна) та візити в межах планів лікування
          </p>
        </div>

        {/* Segmented Filter Tabs */}
        <div className="inline-flex flex-wrap p-1 bg-slate-100 rounded-xl border border-slate-200 text-xs font-medium self-start xl:self-auto">
          {(
            [
              { key: 'all', label: 'Усі візити', count: stats.total },
              { key: 'upcoming', label: 'Заплановані', count: stats.upcomingList.length },
              { key: 'completed', label: 'Завершені', count: stats.completedList.length },
              { key: 'cancelled', label: 'Скасовані', count: stats.cancelledList.length },
            ] as const
          ).map((tab) => {
            const isActive = activeFilter === tab.key;
            return (
              <button
                key={tab.key}
                type="button"
                onClick={() => setActiveFilter(tab.key)}
                className={`px-3 py-1.5 rounded-lg transition-all flex items-center gap-1.5 ${
                  isActive
                    ? 'bg-white text-slate-900 shadow-xs font-semibold'
                    : 'text-slate-600 hover:text-slate-900'
                }`}
              >
                <span>{tab.label}</span>
                <span className="text-[11px] px-1.5 py-0.2 rounded bg-slate-100 text-slate-600 font-mono">
                  {tab.count}
                </span>
              </button>
            );
          })}
        </div>

        {/* Action Buttons */}
        <div className="flex items-center flex-wrap gap-2">
          {selectedDateKey && (
            <button
              type="button"
              onClick={() => setSelectedDateKey(null)}
              className="h-9 px-3 bg-amber-50 hover:bg-amber-100 text-amber-800 border border-amber-200 rounded-lg text-xs font-semibold transition-colors"
            >
              Дата: {selectedDateKey} ×
            </button>
          )}
          <button
            type="button"
            onClick={() => window.print()}
            className="h-9 px-3 bg-white border border-slate-200 hover:bg-slate-50 text-slate-700 rounded-lg text-xs font-medium inline-flex items-center gap-1.5 shadow-2xs transition-colors"
          >
            <Printer className="w-3.5 h-3.5 text-slate-500" />
            <span>{msg.get('plan.print') || 'Друк'}</span>
          </button>

          {onCreateVisit ? (
            <button
              type="button"
              onClick={onCreateVisit}
              className="h-9 px-4 bg-[#105752] hover:bg-teal-700 text-white font-semibold rounded-lg text-xs inline-flex items-center gap-1.5 shadow-sm transition-all"
            >
              <Plus className="w-4 h-4" />
              <span>Запланувати візит</span>
            </button>
          ) : (
            <Link
              href={`/patient/${patientData?.id}/visits/create`}
              className="h-9 px-4 bg-[#105752] hover:bg-teal-700 text-white font-semibold rounded-lg text-xs inline-flex items-center gap-1.5 shadow-sm transition-all"
            >
              <Plus className="w-4 h-4" />
              <span>Запланувати візит</span>
            </Link>
          )}
        </div>
      </div>

      {/* 4 KPI Summary Cards */}
      <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
        {/* KPI 1: Next Visit */}
        <div className="bg-white p-4 rounded-xl border border-slate-200 shadow-sm relative overflow-hidden flex flex-col justify-between">
          <div className="absolute top-0 left-0 w-1 h-full bg-[#105752]" />
          <div>
            <div className="flex items-center justify-between text-xs text-slate-500 mb-1">
              <span className="uppercase tracking-wider font-semibold">Найближчий візит</span>
              <span className="inline-flex items-center px-2 py-0.5 rounded text-[11px] font-semibold bg-teal-50 text-teal-700 border border-teal-200">
                {stats.nextVisit ? formatTimeRange(stats.nextVisit) : 'Немає'}
              </span>
            </div>
            <div className="text-base font-bold text-slate-900">
              {stats.nextVisit ? formatDateShort(stats.nextVisit.start_at) : 'Не заплановано'}
            </div>
            <p className="text-xs text-slate-600 mt-1 truncate">
              {stats.nextVisit
                ? `${stats.nextVisit.room_name || 'Кабінет не вказано'} • ${
                  stats.nextVisit.doctor_name || 'Лікар не вказано'
                }`
                : 'Запишіть пацієнта на наступний прийом'}
            </p>
          </div>
          <div className="mt-3 pt-2.5 border-t border-slate-100 flex items-center justify-between text-xs">
            <span className="text-slate-500 truncate max-w-[170px]">
              {stats.nextVisit ? renderVisitTitle(stats.nextVisit) : 'Очікування запису'}
            </span>
            {stats.nextVisit && (
              <span className="font-mono text-teal-700 font-semibold shrink-0">
                {getDurationMinutes(stats.nextVisit)} хв
              </span>
            )}
          </div>
        </div>

        {/* KPI 2: Visits Progress */}
        <div className="bg-white p-4 rounded-xl border border-slate-200 shadow-sm flex flex-col justify-between">
          <div>
            <div className="flex items-center justify-between text-xs text-slate-500 mb-1">
              <span className="uppercase tracking-wider font-semibold">Відвідуваність</span>
              <span className="font-mono font-bold text-teal-700 bg-teal-50 px-2 py-0.5 rounded-md border border-teal-100">
                {stats.completionPercent}%
              </span>
            </div>
            <div className="text-lg font-bold text-slate-900">
              {stats.completedList.length} з {stats.total} візитів
            </div>
            <p className="text-xs text-slate-500 mt-1">
              {stats.upcomingList.length} заплановано • {stats.cancelledList.length} скасовано
            </p>
          </div>
          <div className="mt-3">
            <div className="w-full bg-slate-100 h-1.5 rounded-full overflow-hidden">
              <div
                className="bg-[#105752] h-full rounded-full transition-all duration-300"
                style={{ width: `${stats.completionPercent}%` }}
              />
            </div>
            <div className="flex justify-between items-center text-[11px] text-slate-400 mt-1.5">
              <span>Завершено: {stats.completedList.length}</span>
              <span>В черзі: {stats.upcomingList.length}</span>
            </div>
          </div>
        </div>

        {/* KPI 3: Chair Time */}
        <div className="bg-white p-4 rounded-xl border border-slate-200 shadow-sm flex flex-col justify-between">
          <div>
            <div className="flex items-center justify-between text-xs text-slate-500 mb-1">
              <span className="uppercase tracking-wider font-semibold">Час у кріслі</span>
              <Clock className="w-4 h-4 text-slate-400" />
            </div>
            <div className="text-lg font-bold font-mono text-slate-900">
              ~{stats.totalHours} год.
            </div>
            <p className="text-xs text-slate-500 mt-1">
              Проведено: {stats.completedHours} год. активних прийомів
            </p>
          </div>
          <div className="mt-3 pt-2.5 border-t border-slate-100 flex items-center justify-between text-xs text-slate-600">
            <span>Усього записів:</span>
            <span className="font-mono font-semibold text-slate-900">{stats.total}</span>
          </div>
        </div>

        {/* KPI 4: Standalone vs Linked */}
        <div className="bg-white p-4 rounded-xl border border-slate-200 shadow-sm flex flex-col justify-between">
          <div>
            <div className="flex items-center justify-between text-xs text-slate-500 mb-1">
              <span className="uppercase tracking-wider font-semibold">Формат візитів</span>
              <Layers className="w-4 h-4 text-teal-600" />
            </div>
            <div className="text-lg font-bold text-slate-900">
              {
                normalizedVisits.filter((v) => !getOptionalLinkInfo(v).isLinked).length
              }{' '}
              самостійних
            </div>
            <p className="text-xs text-slate-500 mt-1">
              {normalizedVisits.filter((v) => getOptionalLinkInfo(v).isLinked).length} прив'язано
              до планів/етапів
            </p>
          </div>
          <div className="mt-3 pt-2.5 border-t border-slate-100 flex items-center justify-between text-xs">
            <span className="text-slate-500">Прив'язка до етапу:</span>
            <span className="text-slate-700 font-semibold">Опціонально</span>
          </div>
        </div>
      </div>

      {/* Main 2-Column Layout: Left Visits Stream (8 cols) + Right Sidebar (4 cols) */}
      <div className="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">
        {/* LEFT COLUMN */}
        <div className="lg:col-span-8 flex flex-col gap-6">
          {filteredVisits.length === 0 ? (
            <div className="bg-white rounded-2xl border border-slate-200 p-10 text-center shadow-sm">
              <Calendar className="w-10 h-10 text-slate-300 mx-auto mb-3" />
              <h3 className="text-base font-bold text-slate-900">Візитів не знайдено</h3>
              <p className="text-xs text-slate-500 mt-1 max-w-md mx-auto">
                Змініть обраний фільтр або дату, чи заплануйте новий прийом для пацієнта.
              </p>
            </div>
          ) : (
            <>
              {/* UPCOMING VISITS */}
              {upcomingDisplayed.length > 0 && (
                <div className="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
                  <div className="px-5 py-4 border-b border-slate-200 bg-slate-50/70 flex items-center justify-between gap-2">
                    <div className="flex items-center gap-2.5">
                      <span className="w-2.5 h-2.5 rounded-full bg-[#105752] animate-pulse" />
                      <h3 className="text-sm font-bold text-slate-900">
                        Заплановані та поточні прийоми
                      </h3>
                    </div>
                    <span className="text-xs font-semibold px-2.5 py-0.5 rounded-full bg-teal-50 text-teal-700 border border-teal-200 font-mono">
                      {upcomingDisplayed.length}
                    </span>
                  </div>

                  <div className="p-5 flex flex-col gap-4">
                    {upcomingDisplayed.map((visit, index) => {
                      const d = parseDate(visit.start_at);
                      const monthShort = d
                        ? d.toLocaleDateString('uk-UA', { month: 'short' }).replace('.', '').toUpperCase()
                        : '—';
                      const dayNum = d ? String(d.getDate()).padStart(2, '0') : '--';
                      const weekday = d
                        ? d.toLocaleDateString('uk-UA', { weekday: 'short' })
                        : '';
                      const statusMeta = getStatusMeta(visit.status);
                      const linkInfo = getOptionalLinkInfo(visit);
                      const isFirst = index === 0;
                      const formattedAmount = formatMoney(visit.amount);

                      return (
                        <div
                          key={visit.id}
                          className={`rounded-xl p-4 transition-all ${
                            isFirst
                              ? 'border-2 border-teal-600/30 bg-teal-50/20'
                              : 'border border-slate-200 bg-white hover:border-slate-300'
                          }`}
                        >
                          <div className="flex flex-col md:flex-row md:items-start justify-between gap-3">
                            <div className="flex items-start gap-3.5 min-w-0">
                              <div
                                className={`flex flex-col items-center justify-center w-16 h-16 rounded-xl shrink-0 ${
                                  isFirst
                                    ? 'bg-teal-700 text-white shadow-xs'
                                    : 'bg-slate-100 border border-slate-200 text-slate-800'
                                }`}
                              >
                                <span
                                  className={`text-[10px] font-semibold uppercase tracking-wider ${
                                    isFirst ? 'text-teal-100' : 'text-slate-500'
                                  }`}
                                >
                                  {monthShort}
                                </span>
                                <span className="text-2xl font-bold font-mono leading-none my-0.5">
                                  {dayNum}
                                </span>
                                <span
                                  className={`text-[10px] capitalize ${
                                    isFirst ? 'text-teal-100' : 'text-slate-500'
                                  }`}
                                >
                                  {weekday}
                                </span>
                              </div>

                              <div className="min-w-0 flex-1">
                                <div className="flex flex-wrap items-center gap-2">
                                  <span className="font-mono text-sm font-bold text-slate-900 inline-flex items-center gap-1">
                                    <Clock className="w-3.5 h-3.5 text-teal-700" />
                                    {formatTimeRange(visit)}
                                  </span>
                                  <span className="text-xs text-slate-400 font-mono">
                                    ({getDurationMinutes(visit)} хв)
                                  </span>
                                  <span
                                    className={`inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-xs font-semibold border ${statusMeta.badgeClass}`}
                                  >
                                    <span className={`w-1.5 h-1.5 rounded-full ${statusMeta.dotClass}`} />
                                    {statusMeta.label}
                                  </span>
                                </div>

                                <h4 className="text-sm font-bold text-slate-900 mt-1">
                                  {renderVisitTitle(visit)}
                                </h4>

                                <div className="flex flex-wrap items-center gap-x-4 gap-y-1 text-xs text-slate-600 mt-1.5">
                                  {visit.doctor_name && (
                                    <span className="inline-flex items-center gap-1">
                                      <Stethoscope className="w-3.5 h-3.5 text-teal-600" />
                                      Лікар: <strong className="text-slate-800">{visit.doctor_name}</strong>
                                    </span>
                                  )}
                                  {visit.assistant_name && (
                                    <span className="inline-flex items-center gap-1">
                                      <User className="w-3.5 h-3.5 text-slate-400" />
                                      Асистент: {visit.assistant_name}
                                    </span>
                                  )}
                                  {visit.room_name && (
                                    <span className="inline-flex items-center gap-1">
                                      <MapPin className="w-3.5 h-3.5 text-slate-400" />
                                      {visit.room_name}
                                    </span>
                                  )}
                                </div>

                                {visit.notes && (
                                  <p className="text-xs text-slate-500 mt-1.5 line-clamp-2">
                                    {visit.notes}
                                  </p>
                                )}
                              </div>
                            </div>

                            {/* Optional Plan/Stage Badge + Amount */}
                            <div className="flex md:flex-col items-start md:items-end justify-between gap-2 shrink-0">
                              <span
                                className={`inline-flex items-center gap-1 px-2.5 py-1 rounded-md text-xs font-medium border ${
                                  linkInfo.isLinked
                                    ? 'bg-teal-50/80 text-teal-800 border-teal-200'
                                    : 'bg-slate-100 text-slate-600 border-slate-200'
                                }`}
                              >
                                <Layers className="w-3.5 h-3.5 shrink-0" />
                                <span className="truncate max-w-[210px]">{linkInfo.badgeText}</span>
                              </span>

                              {formattedAmount && (
                                <span className="font-mono text-xs font-bold text-slate-800">
                                  {formattedAmount}
                                </span>
                              )}
                            </div>
                          </div>

                          {/* Card Actions */}
                          <div className="mt-3.5 pt-3 border-t border-slate-200/80 flex flex-wrap items-center justify-between gap-2">
                            <div className="flex flex-wrap items-center gap-2">
                              {onStartVisit && (
                                <button
                                  type="button"
                                  onClick={() => onStartVisit(visit)}
                                  className="h-8 px-3.5 bg-[#105752] hover:bg-teal-700 text-white rounded-lg text-xs font-semibold inline-flex items-center gap-1.5 shadow-2xs transition-colors"
                                >
                                  <span>Розпочати прийом</span>
                                </button>
                              )}
                              {onRescheduleVisit && (
                                <button
                                  type="button"
                                  onClick={() => onRescheduleVisit(visit)}
                                  className="h-8 px-3 bg-white border border-slate-200 hover:bg-slate-50 text-slate-700 rounded-lg text-xs font-medium transition-colors"
                                >
                                  Перенести
                                </button>
                              )}
                              {onCancelVisit && (
                                <button
                                  type="button"
                                  onClick={() => onCancelVisit(visit)}
                                  className="h-8 px-3 bg-white border border-slate-200 hover:bg-rose-50 hover:text-rose-700 hover:border-rose-200 text-slate-600 rounded-lg text-xs font-medium transition-colors"
                                >
                                  Скасувати
                                </button>
                              )}
                            </div>

                            {onOpenVisit && (
                              <button
                                type="button"
                                onClick={() => onOpenVisit(visit)}
                                className="text-xs text-teal-700 font-semibold hover:underline inline-flex items-center gap-1"
                              >
                                <span>Картка візиту</span>
                                <ArrowRight className="w-3.5 h-3.5" />
                              </button>
                            )}
                          </div>
                        </div>
                      );
                    })}
                  </div>
                </div>
              )}

              {/* COMPLETED / CANCELLED VISITS HISTORY */}
              {historyDisplayed.length > 0 && (
                <div className="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
                  <div className="px-5 py-4 border-b border-slate-200 bg-slate-50/70 flex items-center justify-between gap-2">
                    <div className="flex items-center gap-2">
                      <CheckCircle2 className="w-4 h-4 text-slate-500" />
                      <h3 className="text-sm font-bold text-slate-900">
                        Історія проведених та скасованих візитів
                      </h3>
                    </div>
                    <span className="text-xs text-slate-500 font-mono">
                      {historyDisplayed.length} запис(ів)
                    </span>
                  </div>

                  <div className="p-5 flex flex-col gap-3.5">
                    {historyDisplayed.map((visit) => {
                      const d = parseDate(visit.start_at);
                      const monthShort = d
                        ? d.toLocaleDateString('uk-UA', { month: 'short' }).replace('.', '').toUpperCase()
                        : '—';
                      const dayNum = d ? String(d.getDate()).padStart(2, '0') : '--';
                      const statusMeta = getStatusMeta(visit.status);
                      const linkInfo = getOptionalLinkInfo(visit);
                      const isCancelled = CANCELLED_STATUSES.has(String(visit.status).toLowerCase());
                      const formattedAmount = formatMoney(visit.amount);

                      return (
                        <div
                          key={visit.id}
                          className="rounded-xl border border-slate-200 bg-white p-4 hover:border-slate-300 transition-all"
                        >
                          <div className="flex flex-col md:flex-row md:items-start justify-between gap-3">
                            <div className="flex items-start gap-3.5 min-w-0">
                              <div
                                className={`flex flex-col items-center justify-center w-14 h-14 rounded-xl border shrink-0 ${
                                  isCancelled
                                    ? 'bg-rose-50 border-rose-200 text-rose-700'
                                    : 'bg-emerald-50 border-emerald-200 text-emerald-800'
                                }`}
                              >
                                <span className="text-[10px] font-semibold uppercase">{monthShort}</span>
                                <span className="text-xl font-bold font-mono leading-tight">
                                  {dayNum}
                                </span>
                              </div>

                              <div className="min-w-0 flex-1">
                                <div className="flex flex-wrap items-center gap-2">
                                  <span className="font-mono text-xs font-semibold text-slate-700">
                                    {formatTimeRange(visit)} ({getDurationMinutes(visit)} хв)
                                  </span>
                                  <span
                                    className={`inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[11px] font-medium border ${statusMeta.badgeClass}`}
                                  >
                                    {isCancelled ? (
                                      <XCircle className="w-3 h-3" />
                                    ) : (
                                      <CheckCircle2 className="w-3 h-3" />
                                    )}
                                    {statusMeta.label}
                                  </span>
                                  <span className="inline-flex items-center gap-1 px-2 py-0.5 rounded bg-slate-100 text-slate-600 border border-slate-200 text-[11px]">
                                    {linkInfo.badgeText}
                                  </span>
                                </div>

                                <h4 className="text-sm font-bold text-slate-900 mt-1">
                                  {renderVisitTitle(visit)}
                                </h4>

                                <p className="text-xs text-slate-500 mt-0.5">
                                  {visit.doctor_name ? `Лікар: ${visit.doctor_name}` : 'Лікар не вказано'}
                                  {visit.room_name ? ` • ${visit.room_name}` : ''}
                                  {visit.protocol_id ? ` • Протокол #${visit.protocol_id}` : ''}
                                </p>
                              </div>
                            </div>

                            <div className="flex md:flex-col items-start md:items-end justify-between gap-1 shrink-0">
                              {formattedAmount && (
                                <span className="font-mono text-sm font-bold text-slate-900">
                                  {formattedAmount}
                                </span>
                              )}
                              {typeof visit.is_paid === 'boolean' && (
                                <span
                                  className={`text-[11px] font-medium ${
                                    visit.is_paid ? 'text-emerald-600' : 'text-amber-600'
                                  }`}
                                >
                                  {visit.is_paid ? 'Оплачено' : 'Не оплачено'}
                                </span>
                              )}
                              {onOpenVisit && (
                                <button
                                  type="button"
                                  onClick={() => onOpenVisit(visit)}
                                  className="text-xs text-teal-700 hover:underline font-medium mt-1"
                                >
                                  Відкрити протокол →
                                </button>
                              )}
                            </div>
                          </div>
                        </div>
                      );
                    })}
                  </div>
                </div>
              )}
            </>
          )}
        </div>

        {/* RIGHT SIDEBAR: Calendar & Quick Transitions (4 cols) */}
        <div className="lg:col-span-4 flex flex-col gap-4">
          {/* Mini Calendar */}
          <div className="bg-white rounded-2xl border border-slate-200 shadow-sm p-4">
            <div className="flex items-center justify-between mb-3">
              <span className="text-sm font-bold text-slate-900">{calendarData.monthLabel}</span>
              <div className="flex items-center gap-1">
                <button
                  type="button"
                  onClick={() =>
                    setCalendarMonth(
                      (prev) => new Date(prev.getFullYear(), prev.getMonth() - 1, 1)
                    )
                  }
                  className="w-7 h-7 rounded-lg hover:bg-slate-100 flex items-center justify-center text-slate-600 transition-colors"
                >
                  <ChevronLeft className="w-4 h-4" />
                </button>
                <button
                  type="button"
                  onClick={() =>
                    setCalendarMonth(
                      (prev) => new Date(prev.getFullYear(), prev.getMonth() + 1, 1)
                    )
                  }
                  className="w-7 h-7 rounded-lg hover:bg-slate-100 flex items-center justify-center text-slate-600 transition-colors"
                >
                  <ChevronRight className="w-4 h-4" />
                </button>
              </div>
            </div>

            <div className="grid grid-cols-7 gap-1 text-center font-mono text-[11px] font-semibold text-slate-400 mb-1">
              <span>Пн</span>
              <span>Вт</span>
              <span>Ср</span>
              <span>Чт</span>
              <span>Пт</span>
              <span>Сб</span>
              <span>Нд</span>
            </div>

            <div className="grid grid-cols-7 gap-1 text-center font-mono text-xs">
              {calendarData.cells.map((cell) => {
                const isSelected = selectedDateKey === cell.key;
                const hasUpcoming = cell.upcomingCount > 0;
                const hasCompleted = cell.completedCount > 0;

                return (
                  <button
                    key={cell.key}
                    type="button"
                    onClick={() =>
                      setSelectedDateKey((prev) => (prev === cell.key ? null : cell.key))
                    }
                    className={`py-1.5 rounded-lg relative transition-colors ${
                      isSelected
                        ? 'bg-[#105752] text-white font-bold shadow-2xs'
                        : hasUpcoming
                          ? 'bg-teal-50 text-teal-800 font-bold border border-teal-200 hover:bg-teal-100'
                          : hasCompleted
                            ? 'bg-emerald-50/70 text-emerald-800 font-semibold hover:bg-emerald-100'
                            : cell.inMonth
                              ? 'text-slate-700 hover:bg-slate-100'
                              : 'text-slate-300'
                    }`}
                  >
                    <span>{String(cell.dayNumber).padStart(2, '0')}</span>
                    {(hasUpcoming || hasCompleted) && !isSelected && (
                      <span
                        className={`w-1 h-1 rounded-full mx-auto mt-0.5 block ${
                          hasUpcoming ? 'bg-[#105752]' : 'bg-emerald-500'
                        }`}
                      />
                    )}
                  </button>
                );
              })}
            </div>

            <div className="mt-3 pt-2.5 border-t border-slate-100 flex items-center justify-between text-[11px] text-slate-500">
              <span className="inline-flex items-center gap-1.5">
                <span className="w-2.5 h-2.5 rounded bg-teal-100 border border-teal-300 inline-block" />
                Запланований
              </span>
              <span className="inline-flex items-center gap-1.5">
                <span className="w-2.5 h-2.5 rounded bg-emerald-100 border border-emerald-300 inline-block" />
                Проведений
              </span>
            </div>
          </div>

          {/* Patient Notes & Quick Transitions */}
          <div className="bg-white rounded-2xl border border-slate-200 shadow-sm p-4 space-y-3">
            <h4 className="text-xs font-bold text-slate-900 uppercase tracking-wide flex items-center gap-1.5">
              <Bell className="w-4 h-4 text-teal-600" />
              Примітки щодо записів
            </h4>

            {patientData?.notes ? (
              <div className="p-3 rounded-xl bg-slate-50 border border-slate-200 text-xs text-slate-700 leading-relaxed">
                {patientData.notes}
              </div>
            ) : (
              <p className="text-xs text-slate-500">
                Додаткових побажань щодо часу чи кабінету не вказано.
              </p>
            )}

            <div className="pt-2 border-t border-slate-100 flex flex-col gap-1.5">
              <button
                type="button"
                onClick={() => onNavigateTab?.('plany-likuvannya')}
                className="w-full h-8 px-3 rounded-lg bg-slate-50 hover:bg-slate-100 text-slate-700 border border-slate-200 text-xs font-medium flex items-center justify-between transition-colors"
              >
                <span className="inline-flex items-center gap-1.5">
                  <FileText className="w-3.5 h-3.5 text-teal-600" />
                  Плани лікування
                </span>
                <ArrowRight className="w-3.5 h-3.5 text-slate-400" />
              </button>

              <button
                type="button"
                onClick={() => onNavigateTab?.('etapy-likuvannya')}
                className="w-full h-8 px-3 rounded-lg bg-slate-50 hover:bg-slate-100 text-slate-700 border border-slate-200 text-xs font-medium flex items-center justify-between transition-colors"
              >
                <span className="inline-flex items-center gap-1.5">
                  <Activity className="w-3.5 h-3.5 text-teal-600" />
                  Етапи лікування
                </span>
                <ArrowRight className="w-3.5 h-3.5 text-slate-400" />
              </button>
            </div>
          </div>
        </div>
      </div>
    </div>
  );
}