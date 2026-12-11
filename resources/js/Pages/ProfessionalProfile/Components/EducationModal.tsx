import React, { FormEvent, useEffect } from 'react';
import { useForm } from '@inertiajs/react';
import { GraduationCap, X } from 'lucide-react';

import PrimaryButton from '../../../Components/Form/PrimaryButton';
import type { ProfessionalEducation } from '../Index';

type Props = {
  education: ProfessionalEducation | null;
  onClose: () => void;
};

type EducationForm = {
  institution: string;
  education_level: string;
  speciality: string;
  qualification: string;
  start_year: string;
  graduation_year: string;
  diploma_number: string;
  issued_at: string;
  notes: string;
};

const inputClass = `
    w-full rounded-xl border-slate-200
    bg-white text-sm text-slate-700
    focus:border-teal-500 focus:ring-teal-500
`;

const labelClass = 'block mb-1.5 text-sm font-medium text-slate-600';

export default function EducationModal({
                                         education,
                                         onClose,
                                       }: Props) {
  const isEditing = education !== null;
  const currentYear = new Date().getFullYear();

  const {
    data,
    setData,
    post,
    patch,
    processing,
    errors,
  } = useForm<EducationForm>({
    institution: education?.institution ?? '',
    education_level: education?.education_level ?? '',
    speciality: education?.speciality ?? '',
    qualification: education?.qualification ?? '',
    start_year: education?.start_year?.toString() ?? '',
    graduation_year: education?.graduation_year?.toString() ?? '',
    diploma_number: education?.diploma_number ?? '',
    issued_at: education?.issued_at?.slice(0, 10) ?? '',
    notes: education?.notes ?? '',
  });

  useEffect(() => {
    const previousOverflow = document.body.style.overflow;

    document.body.style.overflow = 'hidden';

    return () => {
      document.body.style.overflow = previousOverflow;
    };
  }, []);

  useEffect(() => {
    const handleKeyDown = (event: KeyboardEvent) => {
      if (event.key === 'Escape' && !processing) {
        onClose();
      }
    };

    window.addEventListener('keydown', handleKeyDown);

    return () => {
      window.removeEventListener('keydown', handleKeyDown);
    };
  }, [processing, onClose]);

  const submit = (event: FormEvent<HTMLFormElement>) => {
    event.preventDefault();

    const options = {
      preserveScroll: true,
      onSuccess: () => onClose(),
    };

    if (education) {
      patch(
        route(
          'professional-profile.education.update',
          education.id
        ),
        options
      );
    } else {
      post(
        route('professional-profile.education.store'),
        options
      );
    }
  };

  const renderInput = (
    name: keyof EducationForm,
    label: string,
    type = 'text',
    required = false
  ) => (
    <div>
      <label htmlFor={`education-${name}`} className={labelClass}>
        {label}

        {required && (
          <span className="ml-1 text-red-500">*</span>
        )}
      </label>

      <input
        id={`education-${name}`}
        type={type}
        value={data[name]}
        onChange={(event) =>
          setData(name, event.target.value)
        }
        required={required}
        disabled={processing}
        min={type === 'number' ? 1900 : undefined}
        max={type === 'number' ? currentYear : undefined}
        className={`${inputClass} ${
          errors[name] ? 'border-red-400' : ''
        }`}
      />

      {errors[name] && (
        <p className="mt-1 text-xs text-red-500">
          {errors[name]}
        </p>
      )}
    </div>
  );

  return (
    <div
      className="
                fixed inset-0 z-50 flex items-center
                justify-center bg-slate-900/40
                backdrop-blur-sm p-4
            "
      onClick={() => !processing && onClose()}
    >
      <div
        role="dialog"
        aria-modal="true"
        aria-labelledby="education-modal-title"
        className="
                    flex w-full max-w-2xl flex-col
                    max-h-[90dvh] overflow-hidden
                    rounded-2xl bg-white shadow-xl
                "
        onClick={(event) => event.stopPropagation()}
      >
        {/* Header */}

        <div className="flex items-center gap-3 border-b border-slate-100 p-5">
          <div className="rounded-xl bg-teal-50 p-3 text-teal-600">
            <GraduationCap className="h-6 w-6" />
          </div>

          <div className="flex-1">
            <h2
              id="education-modal-title"
              className="font-semibold text-slate-800"
            >
              {isEditing
                ? 'Редагування освіти'
                : 'Додавання освіти'}
            </h2>

            <p className="text-xs text-slate-400">
              Інформація про здобуту освіту
            </p>
          </div>

          <button
            type="button"
            onClick={onClose}
            disabled={processing}
            aria-label="Закрити"
            className="rounded-lg p-2 text-slate-400 hover:bg-slate-100"
          >
            <X className="h-5 w-5" />
          </button>
        </div>

        {/* Form */}

        <form
          onSubmit={submit}
          className="flex min-h-0 flex-1 flex-col"
        >
          <div className="space-y-4 overflow-y-auto p-5">

            {renderInput(
              'institution',
              'Навчальний заклад',
              'text',
              true
            )}

            <div className="grid gap-4 sm:grid-cols-2">

              {renderInput(
                'education_level',
                'Рівень освіти'
              )}

              {renderInput(
                'speciality',
                'Спеціальність'
              )}

            </div>

            {renderInput(
              'qualification',
              'Кваліфікація'
            )}

            <div className="grid gap-4 sm:grid-cols-2">

              {renderInput(
                'start_year',
                'Рік вступу',
                'number'
              )}

              {renderInput(
                'graduation_year',
                'Рік закінчення',
                'number'
              )}

              {renderInput(
                'diploma_number',
                'Серія та номер диплома'
              )}

              {renderInput(
                'issued_at',
                'Дата видачі',
                'date'
              )}

            </div>

            <div>
              <label
                htmlFor="education-notes"
                className={labelClass}
              >
                Додаткова інформація
              </label>

              <textarea
                id="education-notes"
                rows={3}
                value={data.notes}
                disabled={processing}
                onChange={(event) =>
                  setData('notes', event.target.value)
                }
                className={inputClass}
              />

              {errors.notes && (
                <p className="mt-1 text-xs text-red-500">
                  {errors.notes}
                </p>
              )}
            </div>
          </div>

          {/* Footer */}

          <div className="flex justify-end gap-3 border-t border-slate-100 p-5">
            <button
              type="button"
              onClick={onClose}
              disabled={processing}
              className="
                                rounded-xl border border-slate-200
                                px-4 py-2 text-sm text-slate-600
                                hover:bg-slate-50
                            "
            >
              Скасувати
            </button>

            <PrimaryButton disabled={processing}>
              {processing
                ? 'Збереження...'
                : 'Зберегти'}
            </PrimaryButton>
          </div>
        </form>
      </div>
    </div>
  );
}