import React, { useState } from 'react';
import { router } from '@inertiajs/react';
import { Stethoscope, Plus, Pencil, Trash2, CalendarDays, Building2, Loader2 } from 'lucide-react';

import type { ProfessionalQualification } from '../Index';

import QualificationModal from './QualificationModal';
import Attachments from './Attachments';

import { getDocumentStatus, DOCUMENT_STATUS_CONFIG } from '../utils/documentStatus';

type Props = {
  qualifications: ProfessionalQualification[];
};

export default function Qualifications({ qualifications }: Props) {
  const [modalOpen, setModalOpen] = useState(false);

  const [selectedQualification, setSelectedQualification] =
    useState<ProfessionalQualification | null>(null);

  const [deletingId, setDeletingId] = useState<number | null>(null);

  const openCreate = () => {
    setSelectedQualification(null);
    setModalOpen(true);
  };

  const openEdit = (item: ProfessionalQualification) => {
    setSelectedQualification(item);
    setModalOpen(true);
  };

  const closeModal = () => {
    setModalOpen(false);
    setSelectedQualification(null);
  };

  const remove = (item: ProfessionalQualification) => {
    if (!window.confirm('Видалити кваліфікацію разом із прикріпленими документами?')) {
      return;
    }

    router.delete(route('professional-profile.qualification.destroy', item.id), {
      preserveScroll: true,
      onStart: () => setDeletingId(item.id),
      onFinish: () => setDeletingId(null),
    });
  };

  const formatDate = (value: string | null) => {
    if (!value) return '—';

    return value.slice(0, 10).split('-').reverse().join('.');
  };

  const renderField = (label: string, value: string | null) => {
    if (!value) return null;

    return (
      <div className="flex flex-col gap-1">
        <div className="text-xs text-slate-400">{label}</div>

        <div className="text-sm text-slate-700">{value}</div>
      </div>
    );
  };

  return (
    <div className="space-y-5">
      {/* Header */}

      <div
        className="flex flex-wrap items-center
                            justify-between gap-3"
      >
        <div>
          <div className="text-lg font-semibold text-slate-800">Кваліфікації та спеціалізації</div>

          <div className="mt-1 text-sm text-slate-400">
            Професійні кваліфікації та терміни їх дії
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
          Додати кваліфікацію
        </button>
      </div>

      {/* Empty state */}

      {qualifications.length === 0 && (
        <div
          className="flex min-h-[260px] flex-col
                                items-center justify-center gap-3
                                rounded-2xl border border-dashed
                                border-slate-200 p-6 text-center"
        >
          <div
            className="flex h-16 w-16 items-center
                                    justify-center rounded-2xl
                                    bg-teal-50 text-teal-500"
          >
            <Stethoscope className="h-8 w-8" />
          </div>

          <div className="font-medium text-slate-700">Кваліфікації відсутні</div>

          <div className="max-w-sm text-sm text-slate-400">
            Додайте інформацію про свої професійні кваліфікації та спеціалізації.
          </div>

          <button
            type="button"
            onClick={openCreate}
            className="mt-2 inline-flex items-center
                                   gap-2 text-sm font-medium
                                   text-teal-600 hover:text-teal-700"
          >
            <Plus className="h-4 w-4" />
            Додати першу кваліфікацію
          </button>
        </div>
      )}

      {/* Qualification cards */}

      {qualifications.map((item) => {
        const status = getDocumentStatus(item.valid_until);

        const statusConfig = DOCUMENT_STATUS_CONFIG[status];

        return (
          <div
            key={item.id}
            className="rounded-2xl border
                                   border-slate-200 bg-white"
          >
            <div className="p-5">
              <div className="flex items-start gap-3">
                <div
                  className="flex h-12 w-12
                                                shrink-0 items-center
                                                justify-center rounded-xl
                                                bg-teal-50 text-teal-600"
                >
                  <Stethoscope className="h-6 w-6" />
                </div>

                <div className="min-w-0 flex-1">
                  <div
                    className="text-base
                                                    font-semibold
                                                    text-slate-800
                                                    break-words"
                  >
                    {item.speciality}
                  </div>

                  {item.qualification && (
                    <div
                      className="mt-1 text-sm
                                                        text-slate-500"
                    >
                      {item.qualification}
                    </div>
                  )}

                  <div
                    className="mt-2 flex flex-wrap
                                                    items-center gap-2"
                  >
                    <span
                      className={`inline-flex
                                                rounded-lg px-2.5 py-1
                                                text-xs font-medium
                                                ${statusConfig.className}`}
                    >
                      {statusConfig.label}
                    </span>
                  </div>
                </div>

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

              {item.institution && (
                <div
                  className="mt-4 flex items-start
                                                gap-2 text-sm
                                                text-slate-500"
                >
                  <Building2 className="mt-0.5 h-4 w-4 shrink-0" />

                  <span>{item.institution}</span>
                </div>
              )}

              <div
                className="mt-5 grid grid-cols-1
                                            gap-4 sm:grid-cols-2"
              >
                {renderField('Спеціалізація', item.specialization)}

                {renderField('Кваліфікаційна категорія', item.category)}

                {renderField('Номер документа', item.document_number)}
              </div>

              {/* Document validity */}

              <div
                className="mt-4 flex flex-wrap
                                            items-center gap-x-6 gap-y-3
                                            rounded-xl bg-slate-50 p-3"
              >
                <div className="flex items-center gap-2">
                  <CalendarDays className="h-4 w-4 text-slate-400" />

                  <div>
                    <div className="text-xs text-slate-400">Дата видачі</div>

                    <div className="text-sm text-slate-700">{formatDate(item.issued_at)}</div>
                  </div>
                </div>

                <div className="flex items-center gap-2">
                  <CalendarDays className="h-4 w-4 text-slate-400" />

                  <div>
                    <div className="text-xs text-slate-400">Дійсний до</div>

                    <div
                      className={`text-sm font-medium
                                            ${
                                              status === 'expired'
                                                ? 'text-red-600'
                                                : status === 'expiring'
                                                  ? 'text-amber-600'
                                                  : 'text-slate-700'
                                            }`}
                    >
                      {formatDate(item.valid_until)}
                    </div>
                  </div>
                </div>
              </div>

              {item.notes && (
                <div
                  className="mt-4 whitespace-pre-wrap
                                                text-sm text-slate-500"
                >
                  {item.notes}
                </div>
              )}
            </div>

            {/* Universal attachments */}

            <div className="border-t border-slate-100 p-5">
              <Attachments
                type="qualification"
                attachableId={item.id}
                attachments={item.attachments ?? []}
              />
            </div>
          </div>
        );
      })}

      {modalOpen && (
        <QualificationModal qualification={selectedQualification} onClose={closeModal} />
      )}
    </div>
  );
}
