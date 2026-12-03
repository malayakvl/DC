import React from 'react';
import { NotebookDot } from 'lucide-react';

const COMPACT_EVENT_HEIGHT = 90;
const PRICE_EVENT_HEIGHT = 110;
const EVENT_WITHOUT_FOOTER_CHROME = 62;
const EVENT_WITH_FOOTER_CHROME = 84;
const EVENT_SERVICE_LINE_HEIGHT = 18;

type SchedulerEventCardProps = {
  event: any;
  layout: { top: number; height: number };
  statusLabel: string;
  onClick: (event: React.MouseEvent<HTMLDivElement>) => void;
  onMouseDown: (event: React.MouseEvent<HTMLDivElement>) => void;
  onResizeStart: (event: React.MouseEvent<HTMLDivElement>) => void;
};

interface EventTheme {
  bg: string;
  border: string;
  accentLeft: string;
  timeBg: string;
  timeText: string;
  pillBg: string;
  pillText: string;
  pillBorder: string;
  dotColor: string;
  dividerColor: string;
}

const getEventTheme = (status?: string): EventTheme => {
  switch (status) {
    case 'confirm':
    case 'done':
      return {
        bg: 'rgba(236, 253, 245, 0.9)',
        border: '#99f6e4',
        accentLeft: '#0d9488',
        timeBg: '#ccfbf1',
        timeText: '#115e59',
        pillBg: '#ecfdf5',
        pillText: '#047857',
        pillBorder: '#a7f3d0',
        dotColor: '#10b981',
        dividerColor: '#d1fae5',
      };
    case 'inclinic':
    case 'new':
      return {
        bg: 'rgba(255, 251, 235, 0.92)',
        border: '#fcd34d',
        accentLeft: '#f59e0b',
        timeBg: '#fef3c7',
        timeText: '#92400e',
        pillBg: '#fffbeb',
        pillText: '#92400e',
        pillBorder: '#fde68a',
        dotColor: '#f59e0b',
        dividerColor: '#fde68a',
      };
    case 'incabinet':
      return {
        bg: 'rgba(240, 249, 255, 0.92)',
        border: '#7dd3fc',
        accentLeft: '#0284c7',
        timeBg: '#e0f2fe',
        timeText: '#075985',
        pillBg: '#f0f9ff',
        pillText: '#075985',
        pillBorder: '#bae6fd',
        dotColor: '#0ea5e9',
        dividerColor: '#e0f2fe',
      };
    case 'planned':
      return {
        bg: 'rgba(238, 242, 255, 0.9)',
        border: '#c7d2fe',
        accentLeft: '#4f46e5',
        timeBg: '#e0e7ff',
        timeText: '#3730a3',
        pillBg: '#eef2ff',
        pillText: '#3730a3',
        pillBorder: '#c7d2fe',
        dotColor: '#6366f1',
        dividerColor: '#e0e7ff',
      };
    case 'late':
    case 'deny':
      return {
        bg: 'rgba(255, 241, 242, 0.92)',
        border: '#fda4af',
        accentLeft: '#e11d48',
        timeBg: '#ffe4e6',
        timeText: '#9f1239',
        pillBg: '#fff1f2',
        pillText: '#be123c',
        pillBorder: '#fecdd3',
        dotColor: '#f43f5e',
        dividerColor: '#fecdd3',
      };
    case 'absent':
    case 'noanswer':
      return {
        bg: 'rgba(248, 250, 252, 0.92)',
        border: '#cbd5e1',
        accentLeft: '#64748b',
        timeBg: '#e2e8f0',
        timeText: '#334155',
        pillBg: '#f1f5f9',
        pillText: '#475569',
        pillBorder: '#cbd5e1',
        dotColor: '#64748b',
        dividerColor: '#e2e8f0',
      };
    case 'posted':
      return {
        bg: 'rgba(240, 253, 250, 0.92)',
        border: '#5eead4',
        accentLeft: '#0f766e',
        timeBg: '#ccfbf1',
        timeText: '#115e59',
        pillBg: '#f0fdfa',
        pillText: '#0f766e',
        pillBorder: '#99f6e4',
        dotColor: '#14b8a6',
        dividerColor: '#ccfbf1',
      };
    default:
      return {
        bg: 'rgba(248, 250, 252, 0.92)',
        border: '#e2e8f0',
        accentLeft: '#0d9488',
        timeBg: '#f1f5f9',
        timeText: '#334155',
        pillBg: '#f8fafc',
        pillText: '#475569',
        pillBorder: '#e2e8f0',
        dotColor: '#0d9488',
        dividerColor: '#e2e8f0',
      };
  }
};

const formatPatientName = (name?: string) => {
  if (!name) return '';

  const [surname, ...rest] = name.trim().split(/\s+/);
  const initials = rest.map((part) => `${part.charAt(0)}.`).join(' ');

  return initials ? `${surname} ${initials}` : surname;
};

const parseServices = (services: unknown): any[] => {
  if (Array.isArray(services)) return services;

  if (typeof services === 'string') {
    try {
      const parsed = JSON.parse(services);
      return Array.isArray(parsed) ? parsed : [];
    } catch {
      return [];
    }
  }

  return [];
};

const formatPrice = (value: unknown) => {
  const num = Number(value ?? 0);
  if (Number.isNaN(num)) return '0 ₴';
  return `${num.toLocaleString('uk-UA')} ₴`;
};

export default function SchedulerEventCard({
  event,
  layout,
  statusLabel,
  onClick,
  onMouseDown,
  onResizeStart,
}: SchedulerEventCardProps) {
  const compact = layout.height < COMPACT_EVENT_HEIGHT;
  const showPrice = layout.height >= PRICE_EVENT_HEIGHT;
  const theme = getEventTheme(event.status_name);
  const services = parseServices(event.services);

  const serviceLineCapacity = compact
    ? 1
    : Math.max(
        1,
        Math.floor(
          (layout.height - (showPrice ? EVENT_WITH_FOOTER_CHROME : EVENT_WITHOUT_FOOTER_CHROME)) /
            EVENT_SERVICE_LINE_HEIGHT
        )
      );
  const visibleServicesCount =
    services.length > serviceLineCapacity ? Math.max(1, serviceLineCapacity - 1) : services.length;
  const hiddenServicesCount = Math.max(0, services.length - visibleServicesCount);
  const showInlineMore = hiddenServicesCount > 0 && serviceLineCapacity === 1;

  const rawPrice = event.service?.total_price ?? event.total_price ?? 0;
  const locationText = [event.cabinet_name || event.room_name, event.chair_name]
    .filter(Boolean)
    .join(' • ');
  const paymentLabel =
    event.payment_status_label ||
    (event.is_paid === true ? 'Оплачено' : event.is_paid === false ? 'Не оплачено' : null);

  return (
    <div
      className={`rounded-xl shadow-sm hover:shadow-md transition-all calendar-event scheduler-event-card group ${
        compact ? 'compact' : ''
      }`}
      onClick={onClick}
      onMouseDown={onMouseDown}
      style={{
        position: 'absolute',
        top: layout.top,
        height: layout.height,
        left: 4,
        right: 4,
        backgroundColor: theme.bg,
        borderTop: `1px solid ${theme.border}`,
        borderRight: `1px solid ${theme.border}`,
        borderBottom: `1px solid ${theme.border}`,
        borderLeft: `4px solid ${theme.accentLeft}`,
      }}
    >
      <div className="calendar-event-body scheduler-event-card__body">
        <div className="scheduler-event-card__header">
          <div className="flex items-center gap-1.5 min-w-0">
            <span
              className="inline-flex items-center px-1.5 py-0.5 rounded text-[10px] font-semibold whitespace-nowrap shrink-0"
              style={{
                backgroundColor: theme.timeBg,
                color: theme.timeText,
              }}
            >
              {event.event_time_from} – {event.event_time_to}
            </span>

            {statusLabel && (
              <span
                className="event-status inline-flex items-center rounded-full text-[9px] font-semibold px-1.5 py-0.5 truncate"
                style={{
                  backgroundColor: theme.pillBg,
                  color: theme.pillText,
                  border: `1px solid ${theme.accentLeft}`,
                }}
              >
                <span
                  className="w-1.5 h-1.5 rounded-full mr-1 shrink-0"
                  style={{ backgroundColor: theme.dotColor }}
                />
                <span className="truncate mt-[10px]">{statusLabel}</span>
              </span>
            )}
          </div>

          <div className="flex items-center gap-1 shrink-0">
            {showPrice && (
              <span className="text-[11px] font-bold text-slate-800 whitespace-nowrap px-1">
                {formatPrice(rawPrice)}
              </span>
            )}

            <a
              href={`/act/create?visit_id=${event.id}`}
              target="_blank"
              rel="noopener noreferrer"
              onClick={(mouseEvent) => {
                mouseEvent.stopPropagation();
              }}
              title="Створити акт"
              className="w-6 h-6 rounded-md bg-white/85 hover:bg-white border border-slate-200/80 text-slate-600 hover:text-teal-800 flex items-center justify-center transition-colors shadow-2xs"
            >
              <NotebookDot className={`w-3 h-3`} />
            </a>
          </div>
        </div>

        <div className="flex items-center gap-1.5 min-w-0">
          <div className="scheduler-event-card__patient group-hover:text-teal-950 transition-colors">
            {formatPatientName(event.patient_name)}
          </div>
          {event.patient_id && (
            <span className="text-[10px] text-slate-400 font-medium shrink-0">
              #{event.patient_id}
            </span>
          )}
        </div>

        <div className="scheduler-event-card__services">
          {event.title && (
            <div className="scheduler-event-card__service-name text-[11px] text-slate-600 font-medium">
              {event.title}
            </div>
          )}

          {services.slice(0, visibleServicesCount).map((service: any, index: number) => (
            <div
              className="scheduler-event-card__service-line"
              key={service.id ?? `${event.id}-${index}`}
            >
              <span className="scheduler-event-card__service-name">{service.name}</span>
              {showInlineMore && index === visibleServicesCount - 1 && (
                <span className="scheduler-event-card__more scheduler-event-card__more--inline">
                  +{hiddenServicesCount} ще
                </span>
              )}
            </div>
          ))}

          {hiddenServicesCount > 0 && !showInlineMore && (
            <span className="scheduler-event-card__more">+{hiddenServicesCount} ще</span>
          )}
        </div>

        {showPrice && (paymentLabel || locationText) && (
          <div
            className="scheduler-event-card__footer flex items-center justify-between gap-2 pt-1 mt-auto border-t text-[10px] font-medium text-slate-600"
            style={{ borderColor: theme.dividerColor }}
          >
            {paymentLabel ? (
              <span className="inline-flex items-center px-1.5 py-0.5 rounded-full text-[9px] font-semibold bg-white/90 text-slate-700 border border-slate-200/80 shrink-0">
                <span
                  className={`w-1.5 h-1.5 rounded-full mr-1 ${
                    event.is_paid ? 'bg-emerald-500' : 'bg-amber-500'
                  }`}
                />
                {paymentLabel}
              </span>
            ) : (
              <span />
            )}

            {locationText && <span className="truncate text-slate-500">{locationText}</span>}
          </div>
        )}
      </div>

      <div onMouseDown={onResizeStart} data-resize-handle className="calendar-event-resize" />
    </div>
  );
}
