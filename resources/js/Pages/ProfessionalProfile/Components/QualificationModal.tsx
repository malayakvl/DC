import React, { useEffect } from 'react';
import { useForm } from '@inertiajs/react';
import { X, Stethoscope } from 'lucide-react';

import PrimaryButton from '../../../Components/Form/PrimaryButton';
import type { ProfessionalQualification } from '../Index';

type Props = {
  qualification: ProfessionalQualification | null;
  onClose: () => void;
};

export default function QualificationModal({ qualification, onClose }: Props) {
  const isEdit = Boolean(qualification);

  const { data, setData, post, patch, processing, errors } = useForm({
    speciality: qualification?.speciality ?? '',
    specialization: qualification?.specialization ?? '',
    qualification: qualification?.qualification ?? '',
    category: qualification?.category ?? '',
    institution: qualification?.institution ?? '',
    document_number: qualification?.document_number ?? '',
    issued_at: qualification?.issued_at?.slice(0, 10) ?? '',
    valid_until: qualification?.valid_until?.slice(0, 10) ?? '',
    notes: qualification?.notes ?? '',
  });

  useEffect(() => {
    const previousOverflow = document.body.style.overflow;

    document.body.style.overflow = 'hidden';

    const handleKeyDown = (event: KeyboardEvent) => {
      if (event.key === 'Escape' && !processing) {
        onClose();
      }
    };

    window.addEventListener('keydown', handleKeyDown);

    return () => {
      document.body.style.overflow = previousOverflow;
      window.removeEventListener('keydown', handleKeyDown);
    };
  }, [onClose, processing]);

  const submit = (event: React.FormEvent) => {
    event.preventDefault();

    const options = {
      preserveScroll: true,
      onSuccess: () => onClose(),
    };

    if (qualification) {
      patch(route('professional-profile.qualification.update', qualification.id), options);
    } else {
      post(route('professional-profile.qualification.store'), options);
    }
  };

  const fields: {
    key: keyof typeof data;
    label: string;
    type?: string;
    required?: boolean;
    placeholder?: string;
    fullWidth?: boolean;
  }[] = [
    {
      key: 'speciality',
      label: 'Спеціальність',
      required: true,
      placeholder: 'Наприклад, стоматологія терапевтична',
      fullWidth: true,
    },
    {
      key: 'specialization',
      label: 'Спеціалізація',
      placeholder: 'Наприклад, ортодонтія',
      fullWidth: true,
    },
    {
      key: 'qualification',
      label: 'Кваліфікація',
      placeholder: 'Лікар-стоматолог',
    },
    {
      key: 'category',
      label: 'Кваліфікаційна категорія',
      placeholder: 'Вища категорія',
    },
    {
      key: 'institution',
      label: 'Заклад, що видав документ',
      fullWidth: true,
    },
    {
      key: 'document_number',
      label: 'Номер документа',
      fullWidth: true,
    },
    {
      key: 'issued_at',
      label: 'Дата видачі',
      type: 'date',
    },
    {
      key: 'valid_until',
      label: 'Дійсний до',
      type: 'date',
    },
  ];

  const inputClassName = `
        w-full rounded-xl border border-slate-200
        bg-white px-3 py-2.5 text-sm
        focus:border-teal-500 focus:ring-1
        focus:ring-teal-500 outline-none
        transition-colors
    `;

  return (
    <div
      className="fixed inset-0 z-50 flex items-center
                       justify-center bg-slate-900/40
                       backdrop-blur-sm p-4"
      onClick={() => !processing && onClose()}
    >
      <div
        role="dialog"
        aria-modal="true"
        aria-labelledby="qualification-modal-title"
        className="w-full max-w-2xl max-h-[90dvh]
                           overflow-y-auto rounded-2xl
                           bg-white shadow-xl"
        onClick={(event) => event.stopPropagation()}
      >
        <div
          className="flex items-center justify-between
                                border-b border-slate-100 p-5"
        >
          <div className="flex items-center gap-3">
            <div
              className="flex h-11 w-11 items-center
                                        justify-center rounded-xl
                                        bg-teal-50 text-teal-600"
            >
              <Stethoscope className="h-5 w-5" />
            </div>

            <div id="qualification-modal-title" className="text-lg font-semibold text-slate-800">
              {isEdit ? 'Редагування кваліфікації' : 'Нова кваліфікація'}
            </div>
          </div>

          <button
            type="button"
            disabled={processing}
            onClick={onClose}
            aria-label="Закрити"
            className="rounded-lg p-2 text-slate-400
                                   hover:bg-slate-100"
          >
            <X className="h-5 w-5" />
          </button>
        </div>

        <form onSubmit={submit}>
          <div
            className="grid grid-cols-1
                                    sm:grid-cols-2 gap-4 p-5"
          >
            {fields.map((field) => (
              <div key={field.key} className={field.fullWidth ? 'sm:col-span-2' : ''}>
                <label
                  htmlFor={`qualification-${field.key}`}
                  className="mb-1.5 block text-sm
                                               font-medium text-slate-600"
                >
                  {field.label}

                  {field.required && <span className="ml-1 text-red-500">*</span>}
                </label>

                <input
                  id={`qualification-${field.key}`}
                  type={field.type ?? 'text'}
                  value={data[field.key]}
                  placeholder={field.placeholder}
                  required={field.required}
                  disabled={processing}
                  min={field.key === 'valid_until' ? data.issued_at || undefined : undefined}
                  onChange={(event) => setData(field.key, event.target.value)}
                  className={`${inputClassName}
                                        ${errors[field.key] ? 'border-red-400' : ''}`}
                />

                {errors[field.key] && (
                  <div className="mt-1 text-xs text-red-500">{errors[field.key]}</div>
                )}
              </div>
            ))}

            <div
              className="sm:col-span-2 rounded-xl
                                        bg-slate-50 p-3 text-xs
                                        leading-relaxed text-slate-500"
            >
              Якщо термін дії документа не зазначено, залиште відповідне поле порожнім. Для
              документів із визначеним терміном дії система зможе нагадувати про необхідність
              підтвердження кваліфікації.
            </div>

            <div className="sm:col-span-2">
              <label
                htmlFor="qualification-notes"
                className="mb-1.5 block text-sm
                                           font-medium text-slate-600"
              >
                Додаткова інформація
              </label>

              <textarea
                id="qualification-notes"
                rows={3}
                value={data.notes}
                disabled={processing}
                onChange={(event) => setData('notes', event.target.value)}
                className={inputClassName}
              />

              {errors.notes && <div className="mt-1 text-xs text-red-500">{errors.notes}</div>}
            </div>
          </div>

          <div
            className="flex items-center justify-end
                                    gap-3 border-t border-slate-100 p-5"
          >
            <button
              type="button"
              disabled={processing}
              onClick={onClose}
              className="rounded-xl px-4 py-2.5
                                       text-sm text-slate-600
                                       hover:bg-slate-100"
            >
              Скасувати
            </button>

            <PrimaryButton disabled={processing}>
              {processing ? 'Збереження...' : 'Зберегти'}
            </PrimaryButton>
          </div>
        </form>
      </div>
    </div>
  );
}
