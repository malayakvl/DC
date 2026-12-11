import React, { useState } from 'react';
import { router } from '@inertiajs/react';
import { GraduationCap, Plus, Pencil, Trash2, CalendarDays, Building2 } from 'lucide-react';

import EducationModal from './EducationModal';
import type { ProfessionalEducation } from '../Index';
import Attachments from './Attachments';

type Props = {
  educations: ProfessionalEducation[];
};

export default function Education({ educations = [] }: Props) {
  const [modalOpen, setModalOpen] = useState(false);

  const [selectedEducation, setSelectedEducation] = useState<ProfessionalEducation | null>(null);

  const [deletingId, setDeletingId] = useState<number | null>(null);

  const handleCreate = () => {
    setSelectedEducation(null);
    setModalOpen(true);
  };

  const handleEdit = (education: ProfessionalEducation) => {
    setSelectedEducation(education);
    setModalOpen(true);
  };

  const handleClose = () => {
    setModalOpen(false);
    setSelectedEducation(null);
  };

  const handleDelete = (education: ProfessionalEducation) => {
    if (deletingId !== null) return;

    if (!window.confirm('Видалити цей запис про освіту?')) {
      return;
    }

    router.delete(route('professional-profile.education.destroy', education.id), {
      preserveScroll: true,
      onStart: () => setDeletingId(education.id),
      onFinish: () => setDeletingId(null),
    });
  };

  const formatDate = (date: string | null) => {
    if (!date) return '—';

    const [year, month, day] = date.slice(0, 10).split('-');

    return `${day}.${month}.${year}`;
  };

  const formatPeriod = (education: ProfessionalEducation) => {
    const { start_year, graduation_year } = education;

    if (start_year && graduation_year) {
      return `${start_year}–${graduation_year}`;
    }

    if (start_year) return `З ${start_year} року`;
    if (graduation_year) return `Закінчено у ${graduation_year} році`;

    return null;
  };

  const renderField = (label: string, value: string | null) => (
    <div>
      <div className="mb-1 text-xs text-slate-400">{label}</div>

      <div className="break-words text-sm font-medium text-slate-700">{value || '—'}</div>
    </div>
  );

  return (
    <div className="space-y-5">
      {/* Header */}

      <div className="flex flex-wrap items-center justify-between gap-3">
        <div>
          <h2 className="text-lg font-semibold text-slate-800">Освіта та дипломи</h2>

          <p className="mt-1 text-sm text-slate-400">Інформація про здобуту освіту</p>
        </div>

        <button
          type="button"
          onClick={handleCreate}
          className="
                        inline-flex items-center gap-2
                        rounded-xl bg-teal-600 px-4 py-2.5
                        text-sm font-medium text-white
                        transition hover:bg-teal-700
                    "
        >
          <Plus className="h-4 w-4" />
          Додати освіту
        </button>
      </div>

      {/* Empty state */}

      {educations.length === 0 && (
        <div
          className="
                        flex flex-col items-center
                        rounded-2xl border border-dashed
                        border-slate-200 bg-slate-50/50
                        px-6 py-12 text-center
                    "
        >
          <div className="mb-4 rounded-2xl bg-teal-50 p-4">
            <GraduationCap className="h-9 w-9 text-teal-500" />
          </div>

          <h3 className="font-medium text-slate-700">Інформація про освіту відсутня</h3>

          <p className="mt-2 max-w-sm text-sm text-slate-400">
            Додайте інформацію про навчальні заклади, спеціальності та отримані дипломи.
          </p>

          <button
            type="button"
            onClick={handleCreate}
            className="
                            mt-5 inline-flex items-center gap-2
                            text-sm font-medium text-teal-600
                            hover:text-teal-700
                        "
          >
            <Plus className="h-4 w-4" />
            Додати перший запис
          </button>
        </div>
      )}

      {/* Education cards */}

      <div className="space-y-4">
        {educations.map((education) => {
          const period = formatPeriod(education);

          return (
            <article
              key={education.id}
              className={`
                                overflow-hidden rounded-2xl
                                border border-slate-200 bg-white
                                transition
                                ${deletingId === education.id ? 'opacity-50' : ''}
                            `}
            >
              {/* Card header */}

              <div className="flex items-start gap-3 p-4 sm:p-5">
                <div className="shrink-0 rounded-xl bg-teal-50 p-3">
                  <GraduationCap className="h-6 w-6 text-teal-600" />
                </div>

                <div className="min-w-0 flex-1">
                  <h3 className="break-words font-semibold text-slate-800">
                    {education.institution}
                  </h3>

                  {education.education_level && (
                    <div className="mt-1 flex items-center gap-1.5 text-sm text-slate-500">
                      <Building2 className="h-3.5 w-3.5 shrink-0" />

                      {education.education_level}
                    </div>
                  )}

                  {period && (
                    <div className="mt-2 flex items-center gap-1.5 text-xs text-slate-400">
                      <CalendarDays className="h-3.5 w-3.5" />

                      {period}
                    </div>
                  )}
                </div>

                {/* Actions */}

                <div className="flex shrink-0 items-center gap-1">
                  <button
                    type="button"
                    title="Редагувати"
                    aria-label="Редагувати"
                    disabled={deletingId !== null}
                    onClick={() => handleEdit(education)}
                    className="
                                            rounded-lg p-2 text-slate-400
                                            transition hover:bg-teal-50
                                            hover:text-teal-600
                                            disabled:opacity-50
                                        "
                  >
                    <Pencil className="h-4 w-4" />
                  </button>

                  <button
                    type="button"
                    title="Видалити"
                    aria-label="Видалити"
                    disabled={deletingId !== null}
                    onClick={() => handleDelete(education)}
                    className="
                                            rounded-lg p-2 text-slate-400
                                            transition hover:bg-red-50
                                            hover:text-red-500
                                            disabled:opacity-50
                                        "
                  >
                    <Trash2 className="h-4 w-4" />
                  </button>
                </div>
              </div>

              {/* Card information */}

              <div className="border-t border-slate-100 p-4 sm:p-5">
                <div className="grid gap-4 sm:grid-cols-2">
                  {renderField('Спеціальність', education.speciality)}

                  {renderField('Кваліфікація', education.qualification)}

                  {renderField('Серія та номер диплома', education.diploma_number)}

                  {renderField('Дата видачі', formatDate(education.issued_at))}
                </div>

                {education.notes && (
                  <div className="mt-4 rounded-xl bg-slate-50 p-3">
                    <div className="mb-1 text-xs text-slate-400">Додаткова інформація</div>

                    <p className="whitespace-pre-wrap break-words text-sm text-slate-600">
                      {education.notes}
                    </p>
                  </div>
                )}
              </div>

              {/* Documents placeholder */}

              <div className="border-t border-slate-100 bg-slate-50/50 px-4 py-3 sm:px-5">
                <div className="border-t border-slate-100 bg-slate-50/50 px-4 py-4 sm:px-5">
                  <Attachments
                    type="education"
                    attachableId={education.id}
                    attachments={education.attachments ?? []}
                  />
                </div>
              </div>
            </article>
          );
        })}
      </div>

      {/* Modal */}

      {modalOpen && (
        <EducationModal
          key={selectedEducation?.id ?? 'new'}
          education={selectedEducation}
          onClose={handleClose}
        />
      )}
    </div>
  );
}
