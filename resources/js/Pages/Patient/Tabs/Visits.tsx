import React, { useEffect, useMemo, useState } from 'react';
import Lang from 'lang.js';
import lngVisit from '../../../Lang/Visits/translation';
import { useSelector } from 'react-redux';
import { appLangSelector } from '../../../Redux/Layout/selectors';
import { Link, router } from '@inertiajs/react';
import {
  Activity,
  ArrowRight,
  Bell,
  Calendar,
  Check,
  CheckCircle2,
  ChevronLeft,
  ChevronRight,
  Clock,
  FileText,
  Layers,
  MapPin,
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
  | 'done'
  | 'cancelled'
  | 'canceled'
  | 'no_show'
  | 'rescheduled'
  | string;

export interface VisitServiceItem {
  id: number | string;
  name: string;
  price?: string | number | null;
  category_id?: number | null;
  total_price?: string | number | null;
  duration?: string | number | null;
  qty?: number | string | null;
  services?: any;
}

export interface ClinicDoctorOption {
  id: number | string;
  first_name?: string | null;
  last_name?: string | null;
  name?: string | null;
  email?: string | null;
  role_name?: string | null;
}

export interface ClinicCabinetOption {
  id: number | string;
  name: string;
  description?: string | null;
}

export interface BookingStageContext {
  planId?: number | string | null;
  planTitle?: string | null;
  stageId?: number | string | null;
  stageTitle?: string | null;
  doctorId?: number | string | null;
  durationMinutes?: number | null;
  services?: VisitServiceItem[];
  title?: string | null;
}

export interface PatientVisit {
  id: number | string;
  patient_id?: number;
  doctor_id?: number | null;
  cabinet_id?: number | null;
  title?: string | null;
  visit_type?: string | null;
  complaint_or_reason?: string | null;
  services?: VisitServiceItem[] | string | null;
  services_list?: VisitServiceItem[];
  total_price?: string | number | null;
  computed_total_price?: number | null;
  event_date: string;
  event_time_from?: string | null;
  event_time_to?: string | null;
  duration_minutes?: number | null;
  status_name: string;
  status_color?: string | null;
  doctor_name?: string | null;
  doctor_first_name?: string | null;
  doctor_last_name?: string | null;
  assistant_name?: string | null;
  room_name?: string | null;
  cabinet_name?: string | null;
  notes?: string | null;
  plan_id?: number | null;
  plan_title?: string | null;
  stage_id?: number | null;
  stage_title?: string | null;
  stage_number?: number | string | null;
  amount?: number | null;
  is_paid?: boolean;
  protocol_id?: number | string | null;
  attachments?: Array<{ id: number | string; title: string; type?: string; url?: string }>;
}

interface SlotItem {
  time_from: string;
  time_to: string;
  duration: number;
}

interface BusyIntervalItem {
  id?: number | string;
  from: string;
  to: string;
  start_min: number;
  end_min: number;
  reason: string;
  title?: string | null;
  is_current_patient?: boolean;
}

interface VisitsProps {
  patientData: any;
  visits?: PatientVisit[];
  visitStatuses?: any;
  treatmentPlans?: TreatmentPlan[];
  doctorsData?: ClinicDoctorOption[];
  cabinetsData?: ClinicCabinetOption[];
  bookingContext?: BookingStageContext | null;
  currency?: string | { symbol?: string; code?: string; name?: string; value?: string } | null;
  onCreateVisit?: () => void;
  onStartVisit?: (visit: PatientVisit) => void;
  onRescheduleVisit?: (visit: PatientVisit) => void;
  onCancelVisit?: (visit: PatientVisit) => void;
  onOpenVisit?: (visit: PatientVisit) => void;
  onNavigateTab?: (tab: string) => void;
}

type VisitFilterTab = 'all' | 'upcoming' | 'completed' | 'cancelled';

interface CalendarCell {
  date: Date;
  key: string;
  dayNumber: number;
  inMonth: boolean;
  upcomingCount: number;
  completedCount: number;
}

const UPCOMING_STATUSES = new Set(['scheduled', 'confirmed', 'in_progress', 'rescheduled']);
const COMPLETED_STATUSES = new Set(['completed', 'done']);
const CANCELLED_STATUSES = new Set(['cancelled', 'canceled', 'no_show', 'cancel']);
const DURATION_PRESETS = [30, 45, 60, 90];

const resolveCurrencyLabel = (currency: VisitsProps['currency']): string => {
  if (!currency) return '₴';
  if (typeof currency === 'string' || typeof currency === 'number') {
    const str = String(currency).trim();
    return str || '₴';
  }
  if (typeof currency === 'object') {
    const candidate = currency.symbol ?? currency.code ?? currency.value ?? currency.name ?? null;
    if (candidate && typeof candidate !== 'object') {
      const str = String(candidate).trim();
      if (str) return str;
    }
  }
  return '₴';
};

const parseTimeToMinutes = (timeStr?: string | null): number | null => {
  if (!timeStr) return null;
  const raw = String(timeStr).trim();
  const timePart = raw.includes('T')
    ? raw.split('T')[1]
    : raw.includes(' ')
      ? raw.split(' ')[1]
      : raw;
  const match = timePart.match(/^(\d{1,2}):(\d{2})(?::(\d{2}))?/);
  if (!match) return null;

  const hours = Number(match[1]);
  const minutes = Number(match[2]);
  if (Number.isNaN(hours) || Number.isNaN(minutes) || hours > 23 || minutes > 59) {
    return null;
  }

  return hours * 60 + minutes;
};

const formatClockMinutes = (totalMinutes: number): string => {
  const dayMinutes = 24 * 60;
  const normalized = ((totalMinutes % dayMinutes) + dayMinutes) % dayMinutes;
  const h = String(Math.floor(normalized / 60)).padStart(2, '0');
  const m = String(normalized % 60).padStart(2, '0');
  return `${h}:${m}`;
};

const parseVisitServices = (visit: PatientVisit): VisitServiceItem[] => {
  if (Array.isArray(visit.services_list)) return visit.services_list;
  if (Array.isArray(visit.services)) return visit.services;
  if (typeof visit.services === 'string' && visit.services.trim()) {
    try {
      const parsed = JSON.parse(visit.services);
      return Array.isArray(parsed) ? parsed : [];
    } catch {
      return [];
    }
  }
  return [];
};

const getServicesDurationMinutes = (visit: PatientVisit): number => {
  const items = parseVisitServices(visit);
  return items.reduce((sum, item) => {
    const qty = Math.max(1, Number(item.qty ?? 1) || 1);
    const dur = Number(item.duration ?? 0) || 0;
    return sum + dur * qty;
  }, 0);
};

const getDurationMinutes = (visit: PatientVisit): number => {
  const startMin = parseTimeToMinutes(visit.event_time_from);
  const endMin = parseTimeToMinutes(visit.event_time_to);

  if (startMin !== null && endMin !== null) {
    const diff = endMin >= startMin ? endMin - startMin : 24 * 60 - startMin + endMin;
    if (diff > 0) return diff;
  }

  if (visit.duration_minutes && Number(visit.duration_minutes) > 0) {
    return Number(visit.duration_minutes);
  }

  const servicesDuration = getServicesDurationMinutes(visit);
  if (servicesDuration > 0) {
    return servicesDuration;
  }

  return 60;
};

const getVisitAmount = (visit: PatientVisit): number | null => {
  if (visit.amount !== null && visit.amount !== undefined) {
    const val = Number(visit.amount);
    if (!Number.isNaN(val) && val > 0) return val;
  }
  if (visit.computed_total_price !== null && visit.computed_total_price !== undefined) {
    const val = Number(visit.computed_total_price);
    if (!Number.isNaN(val) && val > 0) return val;
  }
  if (visit.total_price !== null && visit.total_price !== undefined && visit.total_price !== '') {
    const val = Number(visit.total_price);
    if (!Number.isNaN(val) && val > 0) return val;
  }

  const items = parseVisitServices(visit);
  if (!items.length) {
    if (visit.amount === 0 || visit.total_price === 0 || visit.total_price === '0.00') {
      return 0;
    }
    return null;
  }

  return items.reduce((sum, item) => {
    const qty = Math.max(1, Number(item.qty ?? 1) || 1);
    if (item.total_price !== null && item.total_price !== undefined && item.total_price !== '') {
      return sum + (Number(item.total_price) || 0);
    }
    return sum + (Number(item.price ?? 0) || 0) * qty;
  }, 0);
};

const formatDoctorOptionName = (doc: ClinicDoctorOption): string => {
  const full = [doc.last_name, doc.first_name].filter(Boolean).join(' ').trim();
  const label = full || doc.name || doc.email || `Лікар #${doc.id}`;
  return doc.role_name ? `${label} (${doc.role_name})` : label;
};

export default function Visits({
  patientData,
  visits = [],
  treatmentPlans = [],
  doctorsData = [],
  cabinetsData = [],
  bookingContext = null,
  currency = '₴',
  onStartVisit,
  onRescheduleVisit,
  onCancelVisit,
  onOpenVisit,
}: VisitsProps) {
  const appLang = useSelector(appLangSelector);
  const msg = new Lang({ messages: lngVisit, locale: appLang });
  const currencyLabel = useMemo(() => resolveCurrencyLabel(currency), [currency]);

  const [activeFilter, setActiveFilter] = useState<VisitFilterTab>('all');
  const [selectedDateKey, setSelectedDateKey] = useState<string | null>(null);

  const [selectedDoctorId, setSelectedDoctorId] = useState<string>(() => {
    if (bookingContext?.doctorId) return String(bookingContext.doctorId);
    const activePlan = Array.isArray(treatmentPlans) ? treatmentPlans[0] : null;
    if (activePlan?.lead_doctor_id) return String(activePlan.lead_doctor_id);
    if (activePlan?.curator_id) return String(activePlan.curator_id);
    return '';
  });

  const [selectedCabinetId, setSelectedCabinetId] = useState<string>('');

  const [selectedDuration, setSelectedDuration] = useState<number>(() => {
    if (bookingContext?.durationMinutes && Number(bookingContext.durationMinutes) > 0) {
      return Number(bookingContext.durationMinutes);
    }
    const srvDur = (bookingContext?.services || []).reduce((acc, s) => {
      const qty = Math.max(1, Number(s.qty ?? 1) || 1);
      return acc + (Number(s.duration ?? 0) || 0) * qty;
    }, 0);
    return srvDur > 0 ? srvDur : 45;
  });

  const [selectedPlanId, setSelectedPlanId] = useState<string>(() =>
    bookingContext?.planId ? String(bookingContext.planId) : ''
  );
  const [selectedStageId, setSelectedStageId] = useState<string>(() =>
    bookingContext?.stageId ? String(bookingContext.stageId) : ''
  );

  const [freeSlots, setFreeSlots] = useState<SlotItem[]>([]);
  const [busyIntervals, setBusyIntervals] = useState<BusyIntervalItem[]>([]);
  const [slotsLoading, setSlotsLoading] = useState<boolean>(false);
  const [slotsError, setSlotsError] = useState<string | null>(null);
  const [selectedSlot, setSelectedSlot] = useState<SlotItem | null>(null);
  const [visitTitle, setVisitTitle] = useState<string>(bookingContext?.title || '');
  const [submittingVisit, setSubmittingVisit] = useState<boolean>(false);
  const [bookingSuccess, setBookingSuccess] = useState<string | null>(null);

  const parseVisitDate = (
    visit: Pick<PatientVisit, 'event_date' | 'event_time_from'>
  ): Date | null => {
    const datePart = visit.event_date ? String(visit.event_date).trim() : '';
    const timePart = visit.event_time_from ? String(visit.event_time_from).trim() : '';

    if (datePart) {
      const cleanDate = datePart.includes('T') ? datePart.split('T')[0] : datePart.split(' ')[0];
      if (timePart) {
        const cleanTime = timePart.includes('T')
          ? timePart.split('T')[1]
          : timePart.includes(' ')
            ? timePart.split(' ')[1]
            : timePart;
        const combined = new Date(`${cleanDate}T${cleanTime}`);
        if (!Number.isNaN(combined.getTime())) return combined;
      }
      const dateOnly = new Date(`${cleanDate}T00:00:00`);
      if (!Number.isNaN(dateOnly.getTime())) return dateOnly;
    }

    if (timePart) {
      const fallback = new Date(timePart.replace(' ', 'T'));
      if (!Number.isNaN(fallback.getTime())) return fallback;
    }

    return null;
  };

  const toDateKey = (d: Date) => {
    const y = d.getFullYear();
    const m = String(d.getMonth() + 1).padStart(2, '0');
    const day = String(d.getDate()).padStart(2, '0');
    return `${y}-${m}-${day}`;
  };

  const [calendarMonth, setCalendarMonth] = useState<Date>(() => {
    const firstUpcoming = (Array.isArray(visits) ? visits : []).find((v) =>
      UPCOMING_STATUSES.has(String(v.status_name || '').toLowerCase())
    );
    const base = firstUpcoming ? parseVisitDate(firstUpcoming) : null;
    const fallback = base || new Date();
    return new Date(fallback.getFullYear(), fallback.getMonth(), 1);
  });

  const normalizedVisits = useMemo(() => {
    const list = Array.isArray(visits) ? visits : [];
    return [...list].sort((a, b) => {
      const da = parseVisitDate(a)?.getTime() || 0;
      const db = parseVisitDate(b)?.getTime() || 0;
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

  const activePlanObj = useMemo(() => {
    if (!selectedPlanId) return null;
    return (
      (Array.isArray(treatmentPlans) ? treatmentPlans : []).find(
        (p: any) => String(p.id) === selectedPlanId
      ) || null
    );
  }, [treatmentPlans, selectedPlanId]);

  const planStagesList = useMemo(() => {
    const stages = (activePlanObj as any)?.stages;
    return Array.isArray(stages) ? stages : [];
  }, [activePlanObj]);

  const activeStageObj = useMemo(() => {
    if (!selectedStageId) return null;
    return planStagesList.find((s: any) => String(s.id) === selectedStageId) || null;
  }, [planStagesList, selectedStageId]);

  const handlePlanChange = (planIdValue: string) => {
    setSelectedPlanId(planIdValue);
    setSelectedStageId('');
  };

  const handleStageChange = (stageIdValue: string) => {
    setSelectedStageId(stageIdValue);
    const stage = planStagesList.find((s: any) => String(s.id) === stageIdValue);
    if (!stage) return;

    if (!visitTitle.trim() && stage.title) {
      setVisitTitle(stage.title);
    }

    const stageServices = Array.isArray(stage.services) ? stage.services : [];
    const srvMinutes = stageServices.reduce((sum: number, s: any) => {
      const qty = Math.max(1, Number(s.qty ?? 1) || 1);
      return sum + (Number(s.duration ?? 0) || 0) * qty;
    }, 0);

    const stageMinutes = Number(stage.duration_minutes ?? stage.duration ?? srvMinutes ?? 0);
    if (stageMinutes > 0) {
      setSelectedDuration(stageMinutes);
    }
  };

  const computeLocalSlots = (
    dateKey: string,
    docIdNum: number,
    cabIdNum: number,
    durationMin: number
  ) => {
    const dayBusy: BusyIntervalItem[] = [];

    normalizedVisits.forEach((v) => {
      const statusKey = String(v.status_name || '').toLowerCase();
      if (CANCELLED_STATUSES.has(statusKey)) return;

      const vDate = parseVisitDate(v);
      if (!vDate || toDateKey(vDate) !== dateKey) return;

      const sameDoc = Number(v.doctor_id) === docIdNum;
      const sameCab = Number(v.cabinet_id) === cabIdNum;
      const samePatient = Number(v.patient_id) === Number(patientData?.id);

      if (!sameDoc && !sameCab && !samePatient) return;

      const start = parseTimeToMinutes(v.event_time_from);
      if (start === null) return;

      const parsedEnd = parseTimeToMinutes(v.event_time_to);
      const end = parsedEnd && parsedEnd > start ? parsedEnd : start + getDurationMinutes(v);

      dayBusy.push({
        id: v.id,
        from: formatClockMinutes(start),
        to: formatClockMinutes(end),
        start_min: start,
        end_min: end,
        reason: samePatient
          ? `Поточний пацієнт (${v.title || 'Візит'})`
          : sameDoc && sameCab
            ? 'Зайнято (лікар і кабінет)'
            : sameDoc
              ? 'Лікар зайнятий'
              : 'Зайнято кабінет',
        title: v.title,
        is_current_patient: samePatient,
      });
    });

    const workStart = 9 * 60;
    const workEnd = 19 * 60;
    const step = 15;
    const slots: SlotItem[] = [];

    for (let t = workStart; t + durationMin <= workEnd; t += step) {
      const slotEnd = t + durationMin;
      const conflict = dayBusy.some((b) => t < b.end_min && slotEnd > b.start_min);
      if (!conflict) {
        slots.push({
          time_from: formatClockMinutes(t),
          time_to: formatClockMinutes(slotEnd),
          duration: durationMin,
        });
      }
    }

    return { slots, dayBusy };
  };

  useEffect(() => {
    setSelectedSlot(null);
    setBookingSuccess(null);
    setSlotsError(null);

    if (!selectedDateKey || !selectedDoctorId || !selectedCabinetId || !patientData?.id) {
      setFreeSlots([]);
      setBusyIntervals([]);
      return;
    }

    const docNum = Number(selectedDoctorId);
    const cabNum = Number(selectedCabinetId);
    const fallback = computeLocalSlots(selectedDateKey, docNum, cabNum, selectedDuration);

    let cancelled = false;
    setSlotsLoading(true);

    const params = new URLSearchParams({
      date: selectedDateKey,
      doctor_id: String(docNum),
      cabinet_id: String(cabNum),
      duration: String(selectedDuration),
    });

    fetch(`/patient/${patientData.id}/visits/slots?${params.toString()}`, {
      headers: {
        Accept: 'application/json',
        'X-Requested-With': 'XMLHttpRequest',
      },
    })
      .then(async (res) => {
        if (!res.ok) throw new Error('fallback');
        return res.json();
      })
      .then((data) => {
        if (cancelled) return;
        setFreeSlots(Array.isArray(data?.free_slots) ? data.free_slots : fallback.slots);
        setBusyIntervals(
          Array.isArray(data?.busy_intervals) ? data.busy_intervals : fallback.dayBusy
        );
      })
      .catch(() => {
        if (cancelled) return;
        setFreeSlots(fallback.slots);
        setBusyIntervals(fallback.dayBusy);
      })
      .finally(() => {
        if (!cancelled) setSlotsLoading(false);
      });

    return () => {
      cancelled = true;
    };
  }, [
    selectedDateKey,
    selectedDoctorId,
    selectedCabinetId,
    selectedDuration,
    patientData?.id,
    normalizedVisits,
  ]);

  const handleConfirmQuickBooking = () => {
    if (
      !selectedDateKey ||
      !selectedDoctorId ||
      !selectedCabinetId ||
      !selectedSlot ||
      !patientData?.id
    ) {
      return;
    }

    setSubmittingVisit(true);
    setSlotsError(null);
    setBookingSuccess(null);

    const stageServices: VisitServiceItem[] = Array.isArray((activeStageObj as any)?.services)
      ? (activeStageObj as any).services
      : bookingContext?.services || [];

    const computedPrice =
      stageServices.length > 0
        ? stageServices.reduce((sum, s) => {
            const qty = Math.max(1, Number(s.qty ?? 1) || 1);
            if (s.total_price !== undefined && s.total_price !== null && s.total_price !== '') {
              return sum + (Number(s.total_price) || 0);
            }
            return sum + (Number(s.price ?? 0) || 0) * qty;
          }, 0)
        : Number((activeStageObj as any)?.total_price ?? (activeStageObj as any)?.price ?? 0);

    const effectiveStageTitle =
      (activeStageObj as any)?.title || bookingContext?.stageTitle || null;

    const defaultTitle =
      visitTitle.trim() ||
      bookingContext?.title ||
      (effectiveStageTitle ? `Етап: ${effectiveStageTitle}` : '') ||
      (stageServices.length > 0 ? stageServices.map((s) => s.name).join(', ') : '') ||
      'Візит пацієнта';

    const resolvedPlanId = selectedPlanId ? Number(selectedPlanId) : null;
    const resolvedStageId = selectedStageId ? Number(selectedStageId) : null;

    router.post(
      `/patient/${patientData.id}/visits/quick-book`,
      {
        event_date: selectedDateKey,
        event_time_from: selectedSlot.time_from,
        event_time_to: selectedSlot.time_to,
        doctor_id: Number(selectedDoctorId),
        cabinet_id: Number(selectedCabinetId),
        plan_id: resolvedPlanId,
        stage_id: resolvedStageId,
        title: defaultTitle,
        description:
          resolvedPlanId || resolvedStageId
            ? `План #${resolvedPlanId ?? '—'}, Етап #${resolvedStageId ?? '—'}`
            : null,
        services: stageServices,
        total_price: computedPrice,
      },
      {
        preserveScroll: true,
        onSuccess: () => {
          setSelectedSlot(null);
          setBookingSuccess(
            `Записано на ${selectedDateKey}, ${selectedSlot.time_from} – ${selectedSlot.time_to}`
          );
        },
        onError: (errors) => {
          const firstErr = Object.values(errors || {})[0];
          setSlotsError(String(firstErr || 'Не вдалося створити запис'));
        },
        onFinish: () => {
          setSubmittingVisit(false);
        },
      }
    );
  };

  const formatMoney = (value?: number | null) => {
    if (value === null || value === undefined || Number.isNaN(Number(value))) return null;
    const num = Number(value);
    return `${num.toLocaleString('uk-UA', {
      minimumFractionDigits: num % 1 === 0 ? 0 : 2,
      maximumFractionDigits: 2,
    })} ${currencyLabel}`;
  };

  const formatDateShort = (visit: PatientVisit) => {
    const d = parseVisitDate(visit);
    if (!d) return '—';
    return d.toLocaleDateString('uk-UA', {
      day: '2-digit',
      month: 'short',
      year: 'numeric',
    });
  };

  const formatTimeRange = (visit: PatientVisit) => {
    const startMin = parseTimeToMinutes(visit.event_time_from);
    if (startMin === null) return '—';

    const endMin = parseTimeToMinutes(visit.event_time_to);
    if (endMin !== null) {
      return `${formatClockMinutes(startMin)} – ${formatClockMinutes(endMin)}`;
    }

    const duration = getDurationMinutes(visit);
    return `${formatClockMinutes(startMin)} – ${formatClockMinutes(startMin + duration)}`;
  };

  const getDoctorLabel = (visit: PatientVisit) => {
    if (visit.doctor_name && visit.doctor_name.trim()) return visit.doctor_name.trim();
    const full = [visit.doctor_last_name, visit.doctor_first_name].filter(Boolean).join(' ').trim();
    return full || null;
  };

  const getCabinetLabel = (visit: PatientVisit) => {
    return visit.room_name || visit.cabinet_name || null;
  };

  const getStatusMeta = (status: any) => {
    const key = String(status || '').toLowerCase();
    if (key === 'confirmed') {
      return {
        label: msg.get('visit.status_confirm_meta'),
        badgeClass: 'bg-emerald-50 text-emerald-700 border-emerald-200',
        dotClass: 'bg-emerald-500',
      };
    }
    if (key === 'in_progress') {
      return {
        label: msg.get('visit.status_inprogress_meta'),
        badgeClass: 'bg-teal-50 text-teal-700 border-teal-200',
        dotClass: 'bg-[#105752] animate-pulse',
      };
    }
    if (COMPLETED_STATUSES.has(key)) {
      return {
        label: msg.get('visit.status_completed_meta'),
        badgeClass: 'bg-emerald-50 text-emerald-700 border-emerald-200',
        dotClass: 'bg-emerald-600',
      };
    }
    if (CANCELLED_STATUSES.has(key)) {
      return {
        label: msg.get('visit.status_cancel_meta'),
        badgeClass: 'bg-rose-50 text-rose-700 border-rose-200',
        dotClass: 'bg-rose-500',
      };
    }
    if (key === 'rescheduled') {
      return {
        label: msg.get('visit.status_rescheduled_meta'),
        badgeClass: 'bg-amber-50 text-amber-800 border-amber-200',
        dotClass: 'bg-amber-500',
      };
    }
    return {
      label: msg.get('visit.status_planned_meta'),
      badgeClass: 'bg-sky-50 text-sky-700 border-sky-200',
      dotClass: 'bg-sky-600',
    };
  };

  const getOptionalLinkInfo = (visit: PatientVisit) => {
    const planFromStore = visit.plan_id ? plansMap.get(Number(visit.plan_id)) : undefined;
    const planLabel =
      visit.plan_title || planFromStore?.title || (visit.plan_id ? `План #${visit.plan_id}` : null);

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
        badgeText: visit.visit_type || msg.get('visit.alone_visit'),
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
      .filter((v) => UPCOMING_STATUSES.has(String(v.status_name || '').toLowerCase()))
      .sort((a, b) => {
        const da = parseVisitDate(a)?.getTime() || Number.MAX_SAFE_INTEGER;
        const db = parseVisitDate(b)?.getTime() || Number.MAX_SAFE_INTEGER;
        return da - db;
      });

    const completedList = normalizedVisits.filter((v) =>
      COMPLETED_STATUSES.has(String(v.status_name || '').toLowerCase())
    );
    const cancelledList = normalizedVisits.filter((v) =>
      CANCELLED_STATUSES.has(String(v.status_name || '').toLowerCase())
    );

    const nextVisit = upcomingList[0] || null;
    const totalMinutes = normalizedVisits
      .filter((v) => !CANCELLED_STATUSES.has(String(v.status_name || '').toLowerCase()))
      .reduce((sum, v) => sum + getDurationMinutes(v), 0);

    const completedMinutes = completedList.reduce((sum, v) => sum + getDurationMinutes(v), 0);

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
      const statusKey = String(v.status_name || '').toLowerCase();
      if (activeFilter === 'upcoming' && !UPCOMING_STATUSES.has(statusKey)) return false;
      if (activeFilter === 'completed' && !COMPLETED_STATUSES.has(statusKey)) return false;
      if (activeFilter === 'cancelled' && !CANCELLED_STATUSES.has(statusKey)) return false;

      if (selectedDateKey) {
        const d = parseVisitDate(v);
        if (!d || toDateKey(d) !== selectedDateKey) return false;
      }
      return true;
    });
  }, [normalizedVisits, activeFilter, selectedDateKey]);

  const upcomingDisplayed = useMemo(
    () =>
      filteredVisits
        .filter((v) => UPCOMING_STATUSES.has(String(v.status_name || '').toLowerCase()))
        .sort((a, b) => {
          const da = parseVisitDate(a)?.getTime() || 0;
          const db = parseVisitDate(b)?.getTime() || 0;
          return da - db;
        }),
    [filteredVisits]
  );

  const historyDisplayed = useMemo(
    () =>
      filteredVisits.filter(
        (v) => !UPCOMING_STATUSES.has(String(v.status_name || '').toLowerCase())
      ),
    [filteredVisits]
  );

  const calendarData = useMemo(() => {
    const year = calendarMonth.getFullYear();
    const month = calendarMonth.getMonth();
    const firstDay = new Date(year, month, 1);
    const lastDay = new Date(year, month + 1, 0);

    const startWeekday = (firstDay.getDay() + 6) % 7;
    const daysInMonth = lastDay.getDate();

    const visitDateMap = new Map<string, { upcoming: number; completed: number }>();
    normalizedVisits.forEach((v) => {
      const d = parseVisitDate(v);
      if (!d) return;
      const key = toDateKey(d);
      const entry = visitDateMap.get(key) || { upcoming: 0, completed: 0 };
      const statusKey = String(v.status_name || '').toLowerCase();
      if (UPCOMING_STATUSES.has(statusKey)) {
        entry.upcoming += 1;
      } else if (COMPLETED_STATUSES.has(statusKey)) {
        entry.completed += 1;
      }
      visitDateMap.set(key, entry);
    });

    const cells: CalendarCell[] = [];

    for (let i = startWeekday - 1; i >= 0; i--) {
      const d = new Date(year, month, -i);
      const key = toDateKey(d);
      const counts = visitDateMap.get(key) || { upcoming: 0, completed: 0 };
      cells.push({
        date: d,
        key,
        dayNumber: d.getDate(),
        inMonth: false,
        upcomingCount: counts.upcoming,
        completedCount: counts.completed,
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
        upcomingCount: counts.upcoming,
        completedCount: counts.completed,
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
          upcomingCount: counts.upcoming,
          completedCount: counts.completed,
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

  const selectedDoctorObj = useMemo(
    () =>
      (Array.isArray(doctorsData) ? doctorsData : []).find(
        (d) => String(d.id) === selectedDoctorId
      ) || null,
    [doctorsData, selectedDoctorId]
  );

  const selectedCabinetObj = useMemo(
    () =>
      (Array.isArray(cabinetsData) ? cabinetsData : []).find(
        (c) => String(c.id) === selectedCabinetId
      ) || null,
    [cabinetsData, selectedCabinetId]
  );

  const renderVisitTitle = (visit: PatientVisit) => {
    if (visit.title && visit.title.trim()) return visit.title;
    if (visit.complaint_or_reason && visit.complaint_or_reason.trim()) {
      return visit.complaint_or_reason;
    }
    const srvList = parseVisitServices(visit);
    if (srvList.length > 0) {
      return srvList.map((s) => s.name).join(', ');
    }
    return visit.visit_type || `Візит #${visit.id}`;
  };

  const renderServicesChips = (visit: PatientVisit) => {
    const items = parseVisitServices(visit);
    if (!items.length) return null;

    return (
      <div className="flex flex-wrap items-center gap-1.5 mt-2">
        {items.map((srv, idx) => {
          const qty = Math.max(1, Number(srv.qty ?? 1) || 1);
          const dur = Number(srv.duration ?? 0) || 0;
          const srvAmount =
            srv.total_price !== null && srv.total_price !== undefined && srv.total_price !== ''
              ? Number(srv.total_price)
              : srv.price !== null && srv.price !== undefined && srv.price !== ''
                ? Number(srv.price) * qty
                : null;

          return (
            <span
              key={`${srv.id ?? 'srv'}-${idx}`}
              className="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-slate-50 border border-slate-200/90 text-[11px] text-slate-700"
            >
              <span className="font-semibold text-slate-800">{srv.name}</span>
              {qty > 1 && <span className="font-mono text-slate-500">×{qty}</span>}
              {dur > 0 && (
                <span className="font-mono text-slate-400">
                  {dur * qty} {msg.get('visit.min') || 'хв'}
                </span>
              )}
              {srvAmount !== null && !Number.isNaN(srvAmount) && (
                <span className="font-mono font-semibold text-teal-700">
                  {formatMoney(srvAmount)}
                </span>
              )}
            </span>
          );
        })}
      </div>
    );
  };

  return (
    <div className="flex flex-col gap-5 pt-1">
      {/* Top Action and Filter Bar */}
      <div className="bg-white rounded-2xl border border-slate-200 p-4 shadow-sm flex flex-col xl:flex-row xl:items-center justify-between gap-4">
        <div>
          <div className="flex items-center gap-2 flex-wrap">
            <Calendar className="w-5 h-5 text-teal-600" />
            <h2 className="text-lg font-bold text-slate-900 tracking-tight">
              {msg.get('visit.graph_visits')}
            </h2>
            <span className="font-mono text-xs px-2 py-0.5 rounded-md bg-slate-100 text-slate-600 border border-slate-200">
              {patientFullName}
            </span>
          </div>
          <p className="text-xs text-slate-500 mt-0.5">{msg.get('visit.visit_descr')}</p>
        </div>

        <div className="inline-flex flex-wrap p-1 bg-slate-100 rounded-xl border border-slate-200 text-xs font-medium self-start xl:self-auto">
          {(
            [
              { key: 'all', label: msg.get('visit.tab_all'), count: stats.total },
              {
                key: 'upcoming',
                label: msg.get('visit.tab_upcoming'),
                count: stats.upcomingList.length,
              },
              {
                key: 'completed',
                label: msg.get('visit.tab_completed'),
                count: stats.completedList.length,
              },
              {
                key: 'cancelled',
                label: msg.get('visit.tab_cancelled'),
                count: stats.cancelledList.length,
              },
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

        <div className="flex items-center flex-wrap gap-2">
          {selectedDateKey && (
            <button
              type="button"
              onClick={() => setSelectedDateKey(null)}
              className="h-9 px-3 bg-amber-50 hover:bg-amber-100 text-amber-800 border border-amber-200 rounded-lg text-xs font-semibold transition-colors"
            >
              {msg.get('visit.date_label')}: {selectedDateKey} ×
            </button>
          )}
          <button
            type="button"
            onClick={() => window.print()}
            className="h-9 px-3 bg-white border border-slate-200 hover:bg-slate-50 text-slate-700 rounded-lg text-xs font-medium inline-flex items-center gap-1.5 shadow-2xs transition-colors"
          >
            <Printer className="w-3.5 h-3.5 text-slate-500" />
            <span>{msg.get('visit.print') || 'Друк'}</span>
          </button>

          {/*{onCreateVisit ? (*/}
          {/*  <button*/}
          {/*    type="button"*/}
          {/*    onClick={onCreateVisit}*/}
          {/*    className="h-9 px-4 bg-[#105752] hover:bg-teal-700 text-white font-semibold rounded-lg text-xs inline-flex items-center gap-1.5 shadow-sm transition-all"*/}
          {/*  >*/}
          {/*    <Plus className="w-4 h-4" />*/}
          {/*    <span>{msg.get('visit.planned_visit')}!</span>*/}
          {/*  </button>*/}
          {/*) : (*/}
          {/*  <Link*/}
          {/*    href={`/patient/${patientData?.id}/visits/create`}*/}
          {/*    className="h-9 px-4 bg-[#105752] hover:bg-teal-700 text-white font-semibold rounded-lg text-xs inline-flex items-center gap-1.5 shadow-sm transition-all"*/}
          {/*  >*/}
          {/*    <Plus className="w-4 h-4" />*/}
          {/*    <span>{msg.get('visit.planned_visit')}!!</span>*/}
          {/*  </Link>*/}
          {/*)}*/}
        </div>
      </div>

      {/* 4 KPI Summary Cards */}
      <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
        <div className="bg-white p-4 rounded-xl border border-slate-200 shadow-sm relative overflow-hidden flex flex-col justify-between">
          <div className="absolute top-0 left-0 w-1 h-full bg-[#105752]" />
          <div>
            <div className="flex items-center justify-between text-xs text-slate-500 mb-1">
              <span className="uppercase tracking-wider font-semibold">
                {msg.get('visit.near_visit')}
              </span>
              <span className="inline-flex items-center px-2 py-0.5 rounded text-[11px] font-semibold bg-teal-50 text-teal-700 border border-teal-200">
                {stats.nextVisit ? formatTimeRange(stats.nextVisit) : msg.get('visit.no_visit')}
              </span>
            </div>
            <div className="text-base font-bold text-slate-900">
              {stats.nextVisit ? formatDateShort(stats.nextVisit) : msg.get('visit.not_planned')}
            </div>
            <p className="text-xs text-slate-600 mt-1 truncate">
              {stats.nextVisit
                ? `${getCabinetLabel(stats.nextVisit) || msg.get('visit.empty_cabinet')} • ${
                    getDoctorLabel(stats.nextVisit) || msg.get('vist.empty_doctor')
                  }`
                : msg.get('visit.write_next_visit')}
            </p>
          </div>
          <div className="mt-3 pt-2.5 border-t border-slate-100 flex items-center justify-between text-xs">
            <span className="text-slate-500 truncate max-w-[170px]">
              {stats.nextVisit ? renderVisitTitle(stats.nextVisit) : msg.get('visit.wait_visit')}
            </span>
            {stats.nextVisit && (
              <span className="font-mono text-teal-700 font-semibold shrink-0">
                {getDurationMinutes(stats.nextVisit)} {msg.get('visit.min')}
              </span>
            )}
          </div>
        </div>

        <div className="bg-white p-4 rounded-xl border border-slate-200 shadow-sm flex flex-col justify-between">
          <div>
            <div className="flex items-center justify-between text-xs text-slate-500 mb-1">
              <span className="uppercase tracking-wider font-semibold">
                {msg.get('visit.visiting_title')}
              </span>
              <span className="font-mono font-bold text-teal-700 bg-teal-50 px-2 py-0.5 rounded-md border border-teal-100">
                {stats.completionPercent}%
              </span>
            </div>
            <div className="text-lg font-bold text-slate-900">
              {stats.completedList.length} з {stats.total} {msg.get('visit.total_visits')}
            </div>
            <p className="text-xs text-slate-500 mt-1">
              {stats.upcomingList.length} {msg.get('visit.visit_planned_title')} •{' '}
              {stats.cancelledList.length} {msg.get('visit.decline_title')}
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
              <span>
                {msg.get('visit.finished_title')}: {stats.completedList.length}
              </span>
              <span>
                {msg.get('visit.queue_title')}: {stats.upcomingList.length}
              </span>
            </div>
          </div>
        </div>

        <div className="bg-white p-4 rounded-xl border border-slate-200 shadow-sm flex flex-col justify-between">
          <div>
            <div className="flex items-center justify-between text-xs text-slate-500 mb-1">
              <span className="uppercase tracking-wider font-semibold">
                {msg.get('visit.time_in_cabinet')}
              </span>
              <Clock className="w-4 h-4 text-slate-400" />
            </div>
            <div className="text-lg font-bold font-mono text-slate-900">
              ~{stats.totalHours} {msg.get('visit.hour')}
            </div>
            <p className="text-xs text-slate-500 mt-1">
              {msg.get('visit.done_visit_title')}: {stats.completedHours}{' '}
              {msg.get('visit.done_visit_title1')}
            </p>
          </div>
          <div className="mt-3 pt-2.5 border-t border-slate-100 flex items-center justify-between text-xs text-slate-600">
            <span>{msg.get('visit.total_record')}:</span>
            <span className="font-mono font-semibold text-slate-900">{stats.total}</span>
          </div>
        </div>

        <div className="bg-white p-4 rounded-xl border border-slate-200 shadow-sm flex flex-col justify-between">
          <div>
            <div className="flex items-center justify-between text-xs text-slate-500 mb-1">
              <span className="uppercase tracking-wider font-semibold">
                {msg.get('visit.format_visit')}
              </span>
              <Layers className="w-4 h-4 text-teal-600" />
            </div>
            <div className="text-lg font-bold text-slate-900">
              {normalizedVisits.filter((v) => !getOptionalLinkInfo(v).isLinked).length}{' '}
              {msg.get('visit.along_title')}
            </div>
            <p className="text-xs text-slate-500 mt-1">
              {normalizedVisits.filter((v) => getOptionalLinkInfo(v).isLinked).length}{' '}
              {msg.get('visit.connect_stage_plan')}
            </p>
          </div>
          <div className="mt-3 pt-2.5 border-t border-slate-100 flex items-center justify-between text-xs">
            <span className="text-slate-500">{msg.get('visit.connect_stage_title')}:</span>
            <span className="text-slate-700 font-semibold">{msg.get('visit.optional_title')}</span>
          </div>
        </div>
      </div>

      {/* Main 2-Column Layout */}
      <div className="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">
        {/* LEFT COLUMN */}
        <div className="lg:col-span-8 flex flex-col gap-6">
          {filteredVisits.length === 0 ? (
            <div className="bg-white rounded-2xl border border-slate-200 p-10 text-center shadow-sm">
              <Calendar className="w-10 h-10 text-slate-300 mx-auto mb-3" />
              <h3 className="text-base font-bold text-slate-900">
                {msg.get('visit.no_found_record')}
              </h3>
              <p className="text-xs text-slate-500 mt-1 max-w-md mx-auto">
                {msg.get('visit.change_option')}
              </p>
            </div>
          ) : (
            <>
              {upcomingDisplayed.length > 0 && (
                <div className="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
                  <div className="px-5 py-4 border-b border-slate-200 bg-slate-50/70 flex items-center justify-between gap-2">
                    <div className="flex items-center gap-2.5">
                      <span className="w-2.5 h-2.5 rounded-full bg-[#105752] animate-pulse" />
                      <h3 className="text-sm font-bold text-slate-900">
                        {msg.get('visit.current_planned_title')}
                      </h3>
                    </div>
                    <span className="text-xs font-semibold px-2.5 py-0.5 rounded-full bg-teal-50 text-teal-700 border border-teal-200 font-mono">
                      {upcomingDisplayed.length}
                    </span>
                  </div>

                  <div className="p-5 flex flex-col gap-4">
                    {upcomingDisplayed.map((visit, index) => {
                      const d = parseVisitDate(visit);
                      const monthShort = d
                        ? d
                            .toLocaleDateString('uk-UA', { month: 'short' })
                            .replace('.', '')
                            .toUpperCase()
                        : '—';
                      const dayNum = d ? String(d.getDate()).padStart(2, '0') : '--';
                      const weekday = d ? d.toLocaleDateString('uk-UA', { weekday: 'short' }) : '';
                      const statusMeta = getStatusMeta(visit.status_name);
                      const linkInfo = getOptionalLinkInfo(visit);
                      const isFirst = index === 0;
                      const formattedAmount = formatMoney(getVisitAmount(visit));
                      const doctorLabel = getDoctorLabel(visit);
                      const cabinetLabel = getCabinetLabel(visit);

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
                                    ({getDurationMinutes(visit)} {msg.get('visit.min')})
                                  </span>
                                  <span
                                    className={`inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-xs font-semibold border ${statusMeta.badgeClass}`}
                                  >
                                    <span
                                      className={`w-1.5 h-1.5 rounded-full ${statusMeta.dotClass}`}
                                    />
                                    {statusMeta.label}
                                  </span>
                                </div>

                                <h4 className="text-sm font-bold text-slate-900 mt-1">
                                  {renderVisitTitle(visit)}
                                </h4>

                                {renderServicesChips(visit)}

                                <div className="flex flex-wrap items-center gap-x-4 gap-y-1 text-xs text-slate-600 mt-2">
                                  {doctorLabel && (
                                    <span className="inline-flex items-center gap-1">
                                      <Stethoscope className="w-3.5 h-3.5 text-teal-600" />
                                      {msg.get('visit.doctor')}:{' '}
                                      <strong className="text-slate-800">{doctorLabel}</strong>
                                    </span>
                                  )}
                                  {visit.assistant_name && (
                                    <span className="inline-flex items-center gap-1">
                                      <User className="w-3.5 h-3.5 text-slate-400" />
                                      Асистент: {visit.assistant_name}
                                    </span>
                                  )}
                                  {cabinetLabel && (
                                    <span className="inline-flex items-center gap-1">
                                      <MapPin className="w-3.5 h-3.5 text-slate-400" />
                                      {cabinetLabel}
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
                                  {msg.get('visit.moved')}
                                </button>
                              )}
                              {onCancelVisit && (
                                <button
                                  type="button"
                                  onClick={() => onCancelVisit(visit)}
                                  className="h-8 px-3 bg-white border border-slate-200 hover:bg-rose-50 hover:text-rose-700 hover:border-rose-200 text-slate-600 rounded-lg text-xs font-medium transition-colors"
                                >
                                  {msg.get('visit.cancel')}
                                </button>
                              )}
                            </div>

                            {onOpenVisit && (
                              <button
                                type="button"
                                onClick={() => onOpenVisit(visit)}
                                className="text-xs text-teal-700 font-semibold hover:underline inline-flex items-center gap-1"
                              >
                                <span>{msg.get('visit.visit_card')}</span>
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

              {historyDisplayed.length > 0 && (
                <div className="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
                  <div className="px-5 py-4 border-b border-slate-200 bg-slate-50/70 flex items-center justify-between gap-2">
                    <div className="flex items-center gap-2">
                      <CheckCircle2 className="w-4 h-4 text-slate-500" />
                      <h3 className="text-sm font-bold text-slate-900">
                        {msg.get('visit.visit_history')}
                      </h3>
                    </div>
                    <span className="text-xs text-slate-500 font-mono">
                      {historyDisplayed.length} запис(ів)
                    </span>
                  </div>

                  <div className="p-5 flex flex-col gap-3.5">
                    {historyDisplayed.map((visit) => {
                      const d = parseVisitDate(visit);
                      const monthShort = d
                        ? d
                            .toLocaleDateString('uk-UA', { month: 'short' })
                            .replace('.', '')
                            .toUpperCase()
                        : '—';
                      const dayNum = d ? String(d.getDate()).padStart(2, '0') : '--';
                      const statusMeta = getStatusMeta(visit.status_name);
                      const linkInfo = getOptionalLinkInfo(visit);
                      const isCancelled = CANCELLED_STATUSES.has(
                        String(visit.status_name || '').toLowerCase()
                      );
                      const formattedAmount = formatMoney(getVisitAmount(visit));
                      const doctorLabel = getDoctorLabel(visit);
                      const cabinetLabel = getCabinetLabel(visit);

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
                                <span className="text-[10px] font-semibold uppercase">
                                  {monthShort}
                                </span>
                                <span className="text-xl font-bold font-mono leading-tight">
                                  {dayNum}
                                </span>
                              </div>

                              <div className="min-w-0 flex-1">
                                <div className="flex flex-wrap items-center gap-2">
                                  <span className="font-mono text-xs font-semibold text-slate-700">
                                    {formatTimeRange(visit)} ({getDurationMinutes(visit)}{' '}
                                    {msg.get('visit.min') || 'хв'})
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

                                {renderServicesChips(visit)}

                                <p className="text-xs text-slate-500 mt-1.5">
                                  {doctorLabel ? `Лікар: ${doctorLabel}` : 'Лікар не вказано'}
                                  {cabinetLabel ? ` • ${cabinetLabel}` : ''}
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
                                  {msg.get('visit.open_protocol')} →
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

        {/* RIGHT SIDEBAR: Mini-Calendar + Interactive Slot Booking Pipeline */}
        <div className="lg:col-span-4 flex flex-col gap-4">
          <div className="bg-white rounded-2xl border border-slate-200 shadow-sm p-4">
            <div className="flex items-center justify-between mb-3">
              <span className="text-sm font-bold text-slate-900">{calendarData.monthLabel}</span>
              <div className="flex items-center gap-1">
                <button
                  type="button"
                  onClick={() =>
                    setCalendarMonth((prev) => new Date(prev.getFullYear(), prev.getMonth() - 1, 1))
                  }
                  className="w-7 h-7 rounded-lg hover:bg-slate-100 flex items-center justify-center text-slate-600 transition-colors"
                >
                  <ChevronLeft className="w-4 h-4" />
                </button>
                <button
                  type="button"
                  onClick={() =>
                    setCalendarMonth((prev) => new Date(prev.getFullYear(), prev.getMonth() + 1, 1))
                  }
                  className="w-7 h-7 rounded-lg hover:bg-slate-100 flex items-center justify-center text-slate-600 transition-colors"
                >
                  <ChevronRight className="w-4 h-4" />
                </button>
              </div>
            </div>

            <div className="grid grid-cols-7 gap-1 text-center font-mono text-[11px] font-semibold text-slate-400 mb-1">
              <span>{msg.get('visit.day_1')}</span>
              <span>{msg.get('visit.day_2')}</span>
              <span>{msg.get('visit.day_3')}</span>
              <span>{msg.get('visit.day_4')}</span>
              <span>{msg.get('visit.day_5')}</span>
              <span>{msg.get('visit.day_6')}</span>
              <span>{msg.get('visit.day_7')}</span>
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
                {msg.get('visit.planned')}
              </span>
              <span className="inline-flex items-center gap-1.5">
                <span className="w-2.5 h-2.5 rounded bg-emerald-100 border border-emerald-300 inline-block" />
                {msg.get('visit.posted')}
              </span>
            </div>
          </div>

          {/* Interactive Booking Pipeline for Selected Date */}
          {selectedDateKey && (
            <div className="bg-white rounded-2xl border-2 border-[#105752]/25 shadow-sm p-4 space-y-4">
              <div className="flex items-center justify-between pb-2.5 border-b border-slate-100">
                <div>
                  <div className="text-sm font-bold text-slate-900">{selectedDateKey}</div>
                  <div className="text-[11px] text-slate-500">
                    Підбір слотів та запис без виходу з картки
                  </div>
                </div>
                <span className="px-2 py-0.5 rounded-full text-[10px] font-bold uppercase tracking-wider bg-teal-50 text-teal-800 border border-teal-200">
                  Запис
                </span>
              </div>

              {bookingSuccess && (
                <div className="p-2.5 rounded-xl bg-emerald-50 border border-emerald-200 text-xs font-semibold text-emerald-800 flex items-center gap-2">
                  <Check className="w-4 h-4 shrink-0" />
                  <span>{bookingSuccess}</span>
                </div>
              )}

              {slotsError && (
                <div className="p-2.5 rounded-xl bg-rose-50 border border-rose-200 text-xs font-medium text-rose-700">
                  {slotsError}
                </div>
              )}

              {/* Step 1: Doctor, Cabinet, Duration, Optional Plan & Stage */}
              <div className="space-y-3">
                <div>
                  <label className="block text-xs font-semibold text-slate-700 mb-1">Лікар:</label>
                  <select
                    value={selectedDoctorId}
                    onChange={(e) => setSelectedDoctorId(e.target.value)}
                    className="block w-full text-xs font-medium rounded-xl border-slate-200 focus:border-[#105752] focus:ring-[#105752] bg-slate-50/60 py-2"
                  >
                    <option value="">Оберіть лікаря...</option>
                    {(Array.isArray(doctorsData) ? doctorsData : []).map((doc) => (
                      <option key={doc.id} value={String(doc.id)}>
                        {formatDoctorOptionName(doc)}
                      </option>
                    ))}
                  </select>
                </div>

                <div>
                  <label className="block text-xs font-semibold text-slate-700 mb-1">
                    Кабінет:
                  </label>
                  <select
                    value={selectedCabinetId}
                    onChange={(e) => setSelectedCabinetId(e.target.value)}
                    className="block w-full text-xs font-medium rounded-xl border-slate-200 focus:border-[#105752] focus:ring-[#105752] bg-slate-50/60 py-2"
                  >
                    <option value="">Оберіть кабінет...</option>
                    {(Array.isArray(cabinetsData) ? cabinetsData : []).map((cab) => (
                      <option key={cab.id} value={String(cab.id)}>
                        {cab.name}
                      </option>
                    ))}
                  </select>
                </div>

                <div>
                  <div className="flex items-center justify-between mb-1">
                    <span className="text-xs font-semibold text-slate-700">Тривалість:</span>
                    <span className="text-[11px] font-mono font-semibold text-[#105752]">
                      {selectedDuration} хв
                    </span>
                  </div>
                  <div className="grid grid-cols-4 gap-1.5">
                    {DURATION_PRESETS.map((mins) => {
                      const active = selectedDuration === mins;
                      return (
                        <button
                          key={mins}
                          type="button"
                          onClick={() => setSelectedDuration(mins)}
                          className={`py-1.5 text-xs font-semibold rounded-lg border transition-colors ${
                            active
                              ? 'border-[#105752] bg-[#105752] text-white font-bold'
                              : 'border-slate-200 text-slate-600 hover:bg-slate-50'
                          }`}
                        >
                          {mins} хв
                        </button>
                      );
                    })}
                  </div>
                </div>

                {Array.isArray(treatmentPlans) && treatmentPlans.length > 0 && (
                  <div className="pt-2 border-t border-slate-100 space-y-2.5">
                    <div>
                      <label className="block text-xs font-semibold text-slate-700 mb-1">
                        План лікування (опціонально):
                      </label>
                      <select
                        value={selectedPlanId}
                        onChange={(e) => handlePlanChange(e.target.value)}
                        className="block w-full text-xs font-medium rounded-xl border-slate-200 focus:border-[#105752] focus:ring-[#105752] bg-slate-50/60 py-2"
                      >
                        <option value="">Без прив’язки до плану</option>
                        {treatmentPlans.map((plan: any) => (
                          <option key={plan.id} value={String(plan.id)}>
                            {plan.title || `План #${plan.id}`}
                          </option>
                        ))}
                      </select>
                    </div>

                    {selectedPlanId && (
                      <div>
                        <label className="block text-xs font-semibold text-slate-700 mb-1">
                          Етап плану:
                        </label>
                        <select
                          value={selectedStageId}
                          onChange={(e) => handleStageChange(e.target.value)}
                          className="block w-full text-xs font-medium rounded-xl border-slate-200 focus:border-[#105752] focus:ring-[#105752] bg-slate-50/60 py-2"
                        >
                          <option value="">Оберіть етап...</option>
                          {planStagesList.map((stage: any, idx: number) => (
                            <option key={stage.id} value={String(stage.id)}>
                              #{stage.order ?? stage.stage_number ?? idx + 1} —{' '}
                              {stage.title || `Етап #${stage.id}`}
                            </option>
                          ))}
                        </select>
                      </div>
                    )}
                  </div>
                )}

                {bookingContext?.stageTitle && !selectedStageId && (
                  <div className="p-2 rounded-xl bg-teal-50/70 border border-teal-200 text-[11px] text-teal-900 flex items-center justify-between">
                    <span>Прив’язка до етапу:</span>
                    <strong className="truncate max-w-[170px]">{bookingContext.stageTitle}</strong>
                  </div>
                )}
              </div>

              {/* Step 2: Slots only after Doctor & Cabinet are selected */}
              <div className="pt-3 border-t border-slate-100 space-y-2.5">
                {!selectedDoctorId || !selectedCabinetId ? (
                  <div className="p-3 rounded-xl bg-slate-50 border border-dashed border-slate-200 text-center text-xs text-slate-500">
                    Оберіть лікаря та кабінет, щоб побачити вільні вікна
                  </div>
                ) : slotsLoading ? (
                  <div className="p-3 rounded-xl bg-slate-50 text-center text-xs text-slate-500">
                    Перевіряємо розклад...
                  </div>
                ) : (
                  <>
                    <div className="flex items-center justify-between">
                      <span className="text-xs font-bold text-slate-900">Вільні вікна:</span>
                      <span className="text-[10px] font-mono text-slate-400">09:00 – 19:00</span>
                    </div>

                    {freeSlots.length === 0 ? (
                      <div className="p-3 rounded-xl bg-amber-50/70 border border-amber-200 text-xs text-amber-800">
                        Немає вільних вікон на {selectedDuration} хв для обраного лікаря й кабінету
                      </div>
                    ) : (
                      <div className="grid grid-cols-4 gap-1.5 max-h-40 overflow-y-auto pr-0.5">
                        {freeSlots.map((slot) => {
                          const isPicked =
                            selectedSlot?.time_from === slot.time_from &&
                            selectedSlot?.time_to === slot.time_to;
                          return (
                            <button
                              key={`${slot.time_from}-${slot.time_to}`}
                              type="button"
                              onClick={() => setSelectedSlot(isPicked ? null : slot)}
                              className={`py-1.5 px-2 rounded-lg border font-mono text-xs transition-all ${
                                isPicked
                                  ? 'border-[#105752] bg-[#105752] text-white font-bold shadow-2xs'
                                  : 'border-teal-700/30 text-teal-800 hover:bg-teal-50 font-semibold'
                              }`}
                            >
                              {slot.time_from}
                            </button>
                          );
                        })}
                      </div>
                    )}

                    {busyIntervals.length > 0 && (
                      <div className="pt-2">
                        <span className="block text-[10px] uppercase font-bold text-slate-400 mb-1">
                          Зайняті інтервали:
                        </span>
                        <div className="space-y-1 max-h-28 overflow-y-auto pr-0.5">
                          {busyIntervals.map((b, i) => (
                            <div
                              key={`${b.id ?? 'b'}-${i}`}
                              className="flex items-center justify-between text-[11px] py-1 px-2 rounded bg-slate-100 text-slate-500"
                            >
                              <span className="font-mono">
                                {b.from} – {b.to}
                              </span>
                              <span className="truncate ml-2">{b.reason}</span>
                            </div>
                          ))}
                        </div>
                      </div>
                    )}
                  </>
                )}
              </div>

              {/* Step 3: Confirmation */}
              {selectedSlot && selectedDoctorObj && selectedCabinetObj && (
                <div className="pt-3 border-t border-slate-100 space-y-2.5">
                  <div className="p-3 rounded-xl bg-teal-50/70 border border-teal-200 space-y-1 text-xs">
                    <div className="flex items-center justify-between font-bold text-teal-950">
                      <span className="font-mono">
                        {selectedSlot.time_from} – {selectedSlot.time_to} ({selectedDuration} хв)
                      </span>
                      <span className="text-[10px] px-2 py-0.5 rounded bg-white border border-teal-200 text-teal-800">
                        Новий запис
                      </span>
                    </div>
                    <div className="text-slate-700">
                      Пацієнт: <strong>{patientFullName}</strong>
                    </div>
                    <div className="text-slate-600">
                      {formatDoctorOptionName(selectedDoctorObj)} • {selectedCabinetObj.name}
                    </div>
                    {(activePlanObj || activeStageObj) && (
                      <div className="text-teal-900 font-medium">
                        {[
                          (activePlanObj as any)?.title ||
                            (selectedPlanId ? `План #${selectedPlanId}` : null),
                          (activeStageObj as any)?.title ||
                            (selectedStageId ? `Етап #${selectedStageId}` : null),
                        ]
                          .filter(Boolean)
                          .join(' · ')}
                      </div>
                    )}
                  </div>

                  <div>
                    <label className="block text-[11px] font-semibold text-slate-600 mb-1">
                      Причина / назва візиту:
                    </label>
                    <input
                      type="text"
                      value={visitTitle}
                      onChange={(e) => setVisitTitle(e.target.value)}
                      placeholder="Напр. Консультація, Зліпки, Пломбування..."
                      className="block w-full text-xs rounded-xl border-slate-200 focus:border-[#105752] focus:ring-[#105752] py-1.5"
                    />
                  </div>

                  <button
                    type="button"
                    disabled={submittingVisit}
                    onClick={handleConfirmQuickBooking}
                    className="w-full py-2 px-3.5 rounded-xl text-xs font-bold text-white bg-[#105752] hover:bg-teal-700 disabled:opacity-60 transition-colors flex items-center justify-center gap-1.5 shadow-xs"
                  >
                    <Check className="w-4 h-4" />
                    <span>{submittingVisit ? 'Збереження...' : 'Підтвердити запис'}</span>
                  </button>
                </div>
              )}
            </div>
          )}

          {/* Patient Notes & Quick Transitions */}
          <div className="bg-white rounded-2xl border border-slate-200 shadow-sm p-4 space-y-3">
            <h4 className="text-xs font-bold text-slate-900 uppercase tracking-wide flex items-center gap-1.5">
              <Bell className="w-4 h-4 text-teal-600" />
              {msg.get('visit.record_notice')}
            </h4>

            {patientData?.notes ? (
              <div className="p-3 rounded-xl bg-slate-50 border border-slate-200 text-xs text-slate-700 leading-relaxed">
                {patientData.notes}
              </div>
            ) : (
              <p className="text-xs text-slate-500">{msg.get('visit.no_add_notice')}</p>
            )}

            <div className="pt-2 border-t border-slate-100 flex flex-col gap-1.5">
              <Link
                type="button"
                href={`/patient/view/${patientData?.id}?type=plans`}
                className="w-full h-8 px-3 rounded-lg bg-slate-50 hover:bg-slate-100 text-slate-700 border border-slate-200 text-xs font-medium flex items-center justify-between transition-colors"
              >
                <span className="inline-flex items-center gap-1.5">
                  <FileText className="w-3.5 h-3.5 text-teal-600" />
                  {msg.get('visit.treatment_plans')}
                </span>
                <ArrowRight className="w-3.5 h-3.5 text-slate-400" />
              </Link>

              <Link
                type="button"
                href={`/patient/view/${patientData?.id}?type=stages`}
                className="w-full h-8 px-3 rounded-lg bg-slate-50 hover:bg-slate-100 text-slate-700 border border-slate-200 text-xs font-medium flex items-center justify-between transition-colors"
              >
                <span className="inline-flex items-center gap-1.5">
                  <Activity className="w-3.5 h-3.5 text-teal-600" />
                  {msg.get('visit.treatment_stages')}
                </span>
                <ArrowRight className="w-3.5 h-3.5 text-slate-400" />
              </Link>
            </div>
          </div>
        </div>
      </div>
    </div>
  );
}
