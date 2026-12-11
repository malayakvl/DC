import React, { useMemo, useState } from 'react';
import { router } from '@inertiajs/react';

import {
  Award,
  Plus,
  Pencil,
  Trash2,
  CalendarDays,
  Building2,
  Loader2,
  Clock,
  FileCheck,
  GraduationCap,
  AlertCircle,
} from 'lucide-react';

import type { ProfessionalCertificate } from '../Index';

import CertificateModal from './CertificateModal';
import Attachments from './Attachments';

import {
  getDocumentStatus,
  DOCUMENT_STATUS_CONFIG,
} from '../utils/documentStatus';

import {
  getCertificateEventLabel,
} from '../utils/certificateTypes';

type Props = {
  certificates: ProfessionalCertificate[];
};

const CURRENT_YEAR = new Date().getFullYear();

const formatDate = (value: string | null): string => {
  if (!value) return '—';

  return value
    .slice(0, 10)
    .split('-')
    .reverse()
    .join('.');
};

const formatPeriod = (
  start: string | null,
  end: string | null
): string => {
  if (!start && !end) return 'Дату не зазначено';

  if (!start) return formatDate(end);
  if (!end) return formatDate(start);

  if (start.slice(0, 10) === end.slice(0, 10)) {
    return formatDate(start);
  }

  return `${formatDate(start)} — ${formatDate(end)}`;
};

const formatNumber = (value: number | string): string => {
  return new Intl.NumberFormat('uk-UA', {
    maximumFractionDigits: 2,
  }).format(Number(value));
};

const getCertificateYear = (
  item: ProfessionalCertificate
): number | null => {
  if (!item.end_date) return null;

  const year = Number(item.end_date.slice(0, 4));

  return Number.isInteger(year) && year > 0
    ? year
    : null;
};

const renderField = (
  label: string,
  value: string | null
) => {
  if (!value) return null;

  return (
    <div className="flex flex-col gap-1">
      <div className="text-xs text-slate-400">
        {label}
      </div>

      <div className="text-sm text-slate-700 break-words">
        {value}
      </div>
    </div>
  );
};

export default function Certificates({
                                       certificates,
                                     }: Props) {
  const [modalOpen, setModalOpen] = useState(false);

  const [selectedCertificate, setSelectedCertificate] =
    useState<ProfessionalCertificate | null>(null);

  const [deletingId, setDeletingId] =
    useState<number | null>(null);

  const [selectedYear, setSelectedYear] =
    useState(String(CURRENT_YEAR));

  // Доступні роки

  const availableYears = useMemo(() => {
    const years = new Set<number>([CURRENT_YEAR]);

    certificates.forEach((item) => {
      const year = getCertificateYear(item);

      if (year !== null) {
        years.add(year);
      }
    });

    return Array.from(years).sort((a, b) => b - a);
  }, [certificates]);

  // Сертифікати без дати завершення

  const undatedCount = useMemo(() => {
    return certificates.filter(
      (item) => getCertificateYear(item) === null
    ).length;
  }, [certificates]);

  // Фільтрація

  const filteredCertificates = useMemo(() => {
    if (selectedYear === 'all') {
      return certificates;
    }

    if (selectedYear === 'undated') {
      return certificates.filter(
        (item) => getCertificateYear(item) === null
      );
    }

    return certificates.filter(
      (item) =>
        getCertificateYear(item) === Number(selectedYear)
    );
  }, [certificates, selectedYear]);

  // Статистика

  const statistics = useMemo(() => {
    const items = filteredCertificates.filter(
      (item) => getCertificateYear(item) !== null
    );

    const totalPoints = items.reduce(
      (sum, item) =>
        sum + Math.round(Number(item.bpr_points ?? 0) * 100),
      0
    ) / 100;

    const totalHours = items.reduce(
      (sum, item) =>
        sum + Math.round(Number(item.duration_hours ?? 0) * 100),
      0
    ) / 100;

    const unknownPoints = items.filter(
      (item) => item.bpr_points === null
    ).length;

    const unknownHours = items.filter(
      (item) => item.duration_hours === null
    ).length;

    return {
      totalPoints,
      totalHours,
      totalCertificates: items.length,
      unknownPoints,
      unknownHours,
    };
  }, [filteredCertificates]);

  // CRUD

  const openCreate = () => {
    setSelectedCertificate(null);
    setModalOpen(true);
  };

  const openEdit = (item: ProfessionalCertificate) => {
    setSelectedCertificate(item);
    setModalOpen(true);
  };

  const closeModal = () => {
    setModalOpen(false);
    setSelectedCertificate(null);
  };

  const remove = (item: ProfessionalCertificate) => {
    if (
      !window.confirm(
        'Видалити сертифікат разом із прикріпленими документами?'
      )
    ) {
      return;
    }

    router.delete(
      route(
        'professional-profile.certificate.destroy',
        item.id
      ),
      {
        preserveScroll: true,
        onStart: () => setDeletingId(item.id),
        onFinish: () => setDeletingId(null),
      }
    );
  };

  return (
    <div className="space-y-5">

      {/* Header */}

      <div className="flex flex-wrap items-center
                            justify-between gap-3">
        <div>
          <div className="text-lg font-semibold text-slate-800">
            Сертифікати та БПР
          </div>

          <div className="mt-1 text-sm text-slate-400">
            Безперервний професійний розвиток
          </div>
        </div>

        <button
          type="button"
          onClick={openCreate}
          className="inline-flex items-center gap-2
                               rounded-xl bg-teal-600 px-4 py-2.5
                               text-sm font-medium text-white
                               hover:bg-teal-700 transition-colors"
        >
          <Plus className="h-4 w-4" />
          Додати сертифікат
        </button>
      </div>

      {/* Year filter */}

      <div className="flex flex-wrap items-center
                            justify-between gap-3">

        <div className="flex items-center gap-2
                                text-sm font-medium text-slate-600">
          <CalendarDays className="h-4 w-4 text-slate-400" />

          {selectedYear === 'all'
            ? 'Загальна статистика'
            : selectedYear === 'undated'
              ? 'Сертифікати без дати'
              : `Статистика за ${selectedYear} рік`}
        </div>

        <select
          value={selectedYear}
          onChange={(event) =>
            setSelectedYear(event.target.value)
          }
          aria-label="Рік проходження навчання"
          className="rounded-xl border border-slate-200
                               bg-white px-3 py-2 text-sm
                               text-slate-600 outline-none
                               focus:border-teal-500"
        >
          <option value="all">
            Усі роки
          </option>

          {availableYears.map((year) => (
            <option key={year} value={String(year)}>
              {year} рік
            </option>
          ))}

          <option value="undated">
            Без дати завершення
          </option>
        </select>
      </div>

      {/* Statistics */}

      {selectedYear !== 'undated' && (
        <div className="grid grid-cols-1
                                sm:grid-cols-3 gap-3">

          {/* BPR points */}

          <div className="rounded-2xl border
                                    border-teal-100
                                    bg-teal-50/50 p-4">
            <div className="flex items-center
                                        justify-between gap-2">
              <div className="text-xs font-medium
                                            text-teal-700">
                Бали БПР
              </div>

              <Award className="h-5 w-5 text-teal-500" />
            </div>

            <div className="mt-3 text-3xl font-semibold
                                        tabular-nums text-teal-700">
              {formatNumber(statistics.totalPoints)}
            </div>

            <div className="mt-1 text-xs text-teal-600">
              Накопичено за період
            </div>

            {statistics.unknownPoints > 0 && (
              <div className="mt-2 text-xs text-slate-500">
                Без зазначення балів: {statistics.unknownPoints}
              </div>
            )}
          </div>

          {/* Certificates count */}

          <div className="rounded-2xl border
                                    border-slate-200 bg-white p-4">
            <div className="flex items-center
                                        justify-between gap-2">
              <div className="text-xs font-medium
                                            text-slate-500">
                Сертифікати
              </div>

              <FileCheck className="h-5 w-5 text-slate-400" />
            </div>

            <div className="mt-3 text-3xl font-semibold
                                        tabular-nums text-slate-800">
              {statistics.totalCertificates}
            </div>

            <div className="mt-1 text-xs text-slate-400">
              За обраний період
            </div>
          </div>

          {/* Education hours */}

          <div className="rounded-2xl border
                                    border-slate-200 bg-white p-4">
            <div className="flex items-center
                                        justify-between gap-2">
              <div className="text-xs font-medium
                                            text-slate-500">
                Години навчання
              </div>

              <Clock className="h-5 w-5 text-slate-400" />
            </div>

            <div className="mt-3 text-3xl font-semibold
                                        tabular-nums text-slate-800">
              {formatNumber(statistics.totalHours)}
            </div>

            <div className="mt-1 text-xs text-slate-400">
              Загальна тривалість
            </div>

            {statistics.unknownHours > 0 && (
              <div className="mt-2 text-xs text-slate-500">
                Без зазначення годин: {statistics.unknownHours}
              </div>
            )}
          </div>
        </div>
      )}

      {/* Undated certificates warning */}

      {undatedCount > 0 && (
        <div className="flex items-start gap-3
                                rounded-xl border border-amber-100
                                bg-amber-50/50 p-3">

          <AlertCircle className="mt-0.5 h-4 w-4
                                            shrink-0 text-amber-500" />

          <div className="flex-1 text-xs leading-relaxed
                                    text-amber-800">
            Сертифікати без дати завершення заходу
            ({undatedCount}) не враховуються
            у статистиці БПР.

            {selectedYear !== 'undated' && (
              <button
                type="button"
                onClick={() => setSelectedYear('undated')}
                className="ml-2 font-medium
                                           underline underline-offset-2"
              >
                Переглянути
              </button>
            )}
          </div>
        </div>
      )}

      {/* Empty state */}

      {filteredCertificates.length === 0 && (
        <div className="flex min-h-[240px] flex-col
                                items-center justify-center gap-3
                                rounded-2xl border border-dashed
                                border-slate-200 p-6 text-center">

          <div className="flex h-16 w-16 items-center
                                    justify-center rounded-2xl
                                    bg-teal-50 text-teal-500">
            <GraduationCap className="h-8 w-8" />
          </div>

          <div className="font-medium text-slate-700">
            {certificates.length === 0
              ? 'Сертифікати відсутні'
              : 'За обраний період сертифікатів немає'}
          </div>

          <div className="max-w-sm text-sm text-slate-400">
            Додавайте сертифікати про проходження курсів,
            конференцій та інших освітніх заходів.
          </div>

          <button
            type="button"
            onClick={openCreate}
            className="mt-2 inline-flex items-center
                                   gap-2 text-sm font-medium
                                   text-teal-600 hover:text-teal-700"
          >
            <Plus className="h-4 w-4" />
            Додати сертифікат
          </button>

          {certificates.length > 0 && selectedYear !== 'all' && (
            <button
              type="button"
              onClick={() => setSelectedYear('all')}
              className="text-xs text-slate-500
                                       hover:text-teal-600"
            >
              Переглянути всі сертифікати
            </button>
          )}
        </div>
      )}

      {/* Certificate cards */}

      {filteredCertificates.map((item) => {
        const status = getDocumentStatus(item.valid_until);
        const statusConfig = DOCUMENT_STATUS_CONFIG[status];

        return (
          <div
            key={item.id}
            className="rounded-2xl border
                                   border-slate-200 bg-white"
          >
            <div className="p-5">

              {/* Card header */}

              <div className="flex items-start gap-3">
                <div className="flex h-12 w-12
                                                shrink-0 items-center
                                                justify-center rounded-xl
                                                bg-teal-50 text-teal-600">
                  <Award className="h-6 w-6" />
                </div>

                <div className="min-w-0 flex-1">
                  <div className="text-base
                                                    font-semibold
                                                    text-slate-800
                                                    break-words">
                    {item.title}
                  </div>

                  <div className="mt-1 text-sm
                                                    text-slate-500">
                    {getCertificateEventLabel(
                      item.event_type
                    )}
                  </div>

                  <div className="mt-2 flex flex-wrap
                                                    items-center gap-2">

                    {item.bpr_points !== null && (
                      <span className="inline-flex
                                                             items-center gap-1
                                                             rounded-lg
                                                             bg-teal-50
                                                             px-2.5 py-1
                                                             text-xs font-medium
                                                             text-teal-700">
                                                <Award className="h-3.5 w-3.5" />

                                                Бали БПР: {
                        formatNumber(item.bpr_points)
                      }
                                            </span>
                    )}

                    {item.duration_hours !== null && (
                      <span className="inline-flex
                                                             items-center gap-1
                                                             rounded-lg
                                                             bg-slate-100
                                                             px-2.5 py-1
                                                             text-xs
                                                             text-slate-600">
                                                <Clock className="h-3.5 w-3.5" />

                                                Годин: {
                        formatNumber(item.duration_hours)
                      }
                                            </span>
                    )}

                    {item.valid_until && (
                      <span
                        className={`inline-flex
                                                    rounded-lg px-2.5 py-1
                                                    text-xs font-medium
                                                    ${statusConfig.className}`}
                      >
                                                {statusConfig.label}
                                            </span>
                    )}
                  </div>
                </div>

                {/* Actions */}

                <div className="flex shrink-0 gap-1">
                  <button
                    type="button"
                    onClick={() => openEdit(item)}
                    disabled={deletingId !== null}
                    title="Редагувати"
                    aria-label="Редагувати"
                    className="rounded-lg p-2
                                                   text-slate-400
                                                   hover:bg-teal-50
                                                   hover:text-teal-600"
                  >
                    <Pencil className="h-4 w-4" />
                  </button>

                  <button
                    type="button"
                    onClick={() => remove(item)}
                    disabled={deletingId !== null}
                    title="Видалити"
                    aria-label="Видалити"
                    className="rounded-lg p-2
                                                   text-slate-400
                                                   hover:bg-red-50
                                                   hover:text-red-500"
                  >
                    {deletingId === item.id ? (
                      <Loader2 className="h-4 w-4 animate-spin" />
                    ) : (
                      <Trash2 className="h-4 w-4" />
                    )}
                  </button>
                </div>
              </div>

              {/* Organizer */}

              {item.organizer && (
                <div className="mt-4 flex items-start
                                                gap-2 text-sm
                                                text-slate-500">
                  <Building2 className="mt-0.5 h-4 w-4 shrink-0" />

                  <span className="break-words">
                                        {item.organizer}
                                    </span>
                </div>
              )}

              {/* Certificate information */}

              <div className="mt-5 grid grid-cols-1
                                            gap-4 sm:grid-cols-2">

                {renderField(
                  'Номер сертифіката',
                  item.certificate_number
                )}

                {renderField(
                  'Період навчання',
                  formatPeriod(
                    item.start_date,
                    item.end_date
                  )
                )}
              </div>

              {/* Dates */}

              <div className="mt-4 flex flex-wrap
                                            items-center gap-x-6 gap-y-3
                                            rounded-xl bg-slate-50 p-3">

                <div className="flex items-center gap-2">
                  <CalendarDays className="h-4 w-4 text-slate-400" />

                  <div>
                    <div className="text-xs text-slate-400">
                      Дата видачі
                    </div>

                    <div className="text-sm text-slate-700">
                      {formatDate(item.issued_at)}
                    </div>
                  </div>
                </div>

                <div className="flex items-center gap-2">
                  <CalendarDays className="h-4 w-4 text-slate-400" />

                  <div>
                    <div className="text-xs text-slate-400">
                      Дійсний до
                    </div>

                    <div className={`text-sm font-medium
                                            ${status === 'expired'
                      ? 'text-red-600'
                      : status === 'expiring'
                        ? 'text-amber-600'
                        : 'text-slate-700'}`}
                    >
                      {item.valid_until
                        ? formatDate(item.valid_until)
                        : 'Не зазначено'}
                    </div>
                  </div>
                </div>
              </div>

              {/* Notes */}

              {item.notes && (
                <div className="mt-4 whitespace-pre-wrap
                                                break-words text-sm
                                                text-slate-500">
                  {item.notes}
                </div>
              )}
            </div>

            {/* Universal attachments */}

            <div className="border-t border-slate-100 p-5">
              <Attachments
                type="certificate"
                attachableId={item.id}
                attachments={item.attachments ?? []}
              />
            </div>
          </div>
        );
      })}

      {/* Modal */}

      {modalOpen && (
        <CertificateModal
          certificate={selectedCertificate}
          onClose={closeModal}
        />
      )}
    </div>
  );
}