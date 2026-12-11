import React, { useEffect } from 'react';
import { useForm } from '@inertiajs/react';
import { Award, X } from 'lucide-react';

import PrimaryButton from '../../../Components/Form/PrimaryButton';
import type { ProfessionalCertificate } from '../Index';

import {
  CERTIFICATE_EVENT_TYPES,
} from '../utils/certificateTypes';

type Props = {
  certificate: ProfessionalCertificate | null;
  onClose: () => void;
};

export default function CertificateModal({
                                           certificate,
                                           onClose,
                                         }: Props) {
  const isEdit = Boolean(certificate);

  const {
    data,
    setData,
    post,
    patch,
    processing,
    errors,
  } = useForm({
    title: certificate?.title ?? '',
    event_type: certificate?.event_type ?? '',
    organizer: certificate?.organizer ?? '',
    certificate_number: certificate?.certificate_number ?? '',

    start_date: certificate?.start_date?.slice(0, 10) ?? '',
    end_date: certificate?.end_date?.slice(0, 10) ?? '',
    issued_at: certificate?.issued_at?.slice(0, 10) ?? '',
    valid_until: certificate?.valid_until?.slice(0, 10) ?? '',

    bpr_points: certificate?.bpr_points ?? '',
    duration_hours: certificate?.duration_hours ?? '',

    notes: certificate?.notes ?? '',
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

      window.removeEventListener(
        'keydown',
        handleKeyDown
      );
    };
  }, [onClose, processing]);

  const submit = (event: React.FormEvent) => {
    event.preventDefault();

    const options = {
      preserveScroll: true,
      onSuccess: () => onClose(),
    };

    if (certificate) {
      patch(
        route(
          'professional-profile.certificate.update',
          certificate.id
        ),
        options
      );
    } else {
      post(
        route('professional-profile.certificate.store'),
        options
      );
    }
  };

  const inputClassName = `
        w-full rounded-xl border border-slate-200
        bg-white px-3 py-2.5 text-sm
        focus:border-teal-500 focus:ring-1
        focus:ring-teal-500 outline-none
        transition-colors
    `;

  type FieldKey = keyof typeof data;

  const renderInput = (
    key: FieldKey,
    label: string,
    options: {
      type?: string;
      required?: boolean;
      placeholder?: string;
      fullWidth?: boolean;
      min?: string;
      max?: string;
      step?: string;
    } = {}
  ) => (
    <div className={options.fullWidth ? 'sm:col-span-2' : ''}>
      <label
        htmlFor={`certificate-${key}`}
        className="mb-1.5 block text-sm
                           font-medium text-slate-600"
      >
        {label}

        {options.required && (
          <span className="ml-1 text-red-500">*</span>
        )}
      </label>

      <input
        id={`certificate-${key}`}
        type={options.type ?? 'text'}
        value={data[key]}
        required={options.required}
        placeholder={options.placeholder}
        min={options.min}
        max={options.max}
        step={options.step}
        disabled={processing}
        onChange={(event) =>
          setData(key, event.target.value)
        }
        className={`${inputClassName}
                    ${errors[key] ? 'border-red-400' : ''}`}
      />

      {errors[key] && (
        <div className="mt-1 text-xs text-red-500">
          {errors[key]}
        </div>
      )}
    </div>
  );

  const now = new Date();

  const today = [
    now.getFullYear(),
    String(now.getMonth() + 1).padStart(2, '0'),
    String(now.getDate()).padStart(2, '0'),
  ].join('-');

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
        aria-labelledby="certificate-modal-title"
        className="w-full max-w-2xl max-h-[90dvh]
                           overflow-y-auto rounded-2xl
                           bg-white shadow-xl"
        onClick={(event) => event.stopPropagation()}
      >
        {/* Header */}

        <div className="flex items-center justify-between
                                border-b border-slate-100 p-5">
          <div className="flex items-center gap-3">
            <div className="flex h-11 w-11 items-center
                                        justify-center rounded-xl
                                        bg-teal-50 text-teal-600">
              <Award className="h-5 w-5" />
            </div>

            <div
              id="certificate-modal-title"
              className="text-lg font-semibold text-slate-800"
            >
              {isEdit
                ? 'Редагування сертифіката'
                : 'Новий сертифікат'}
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
          <div className="grid grid-cols-1
                                    sm:grid-cols-2 gap-4 p-5">

            {renderInput('title', 'Назва заходу', {
              required: true,
              fullWidth: true,
              placeholder: 'Назва курсу або конференції',
            })}

            {/* Event type */}

            <div>
              <label
                htmlFor="certificate-event-type"
                className="mb-1.5 block text-sm
                                           font-medium text-slate-600"
              >
                Тип заходу
              </label>

              <select
                id="certificate-event-type"
                value={data.event_type}
                disabled={processing}
                onChange={(event) =>
                  setData(
                    'event_type',
                    event.target.value
                  )
                }
                className={`${inputClassName}
                                    ${errors.event_type
                  ? 'border-red-400'
                  : ''}`}
              >
                <option value="">
                  Оберіть тип заходу
                </option>

                {data.event_type &&
                  !(data.event_type in CERTIFICATE_EVENT_TYPES) && (
                    <option value={data.event_type}>
                      {data.event_type}
                    </option>
                  )}

                {Object.entries(
                  CERTIFICATE_EVENT_TYPES
                ).map(([value, label]) => (
                  <option key={value} value={value}>
                    {label}
                  </option>
                ))}
              </select>

              {errors.event_type && (
                <div className="mt-1 text-xs text-red-500">
                  {errors.event_type}
                </div>
              )}
            </div>

            {renderInput(
              'certificate_number',
              'Номер сертифіката'
            )}

            {renderInput('organizer', 'Організатор', {
              fullWidth: true,
            })}

            {/* Event dates */}

            {renderInput('start_date', 'Дата початку', {
              type: 'date',
              max: today,
            })}

            {renderInput('end_date', 'Дата завершення', {
              type: 'date',
              min: data.start_date || undefined,
              max: today,
            })}

            {renderInput('issued_at', 'Дата видачі', {
              type: 'date',
              min: data.end_date || undefined,
              max: today,
            })}

            {renderInput('valid_until', 'Дійсний до', {
              type: 'date',
              min: data.issued_at
                || data.end_date
                || undefined,
            })}

            {/* BPR */}

            <div className="sm:col-span-2 grid
                                        grid-cols-1 sm:grid-cols-2
                                        gap-4 rounded-xl
                                        bg-teal-50/50 p-4">

              {renderInput('bpr_points', 'Бали БПР', {
                type: 'number',
                min: '0',
                max: '999999.99',
                step: '0.01',
                placeholder: '0',
              })}

              {renderInput(
                'duration_hours',
                'Кількість годин',
                {
                  type: 'number',
                  min: '0',
                  max: '999999.99',
                  step: '0.01',
                  placeholder: '0',
                }
              )}

              <div className="sm:col-span-2 text-xs
                                            leading-relaxed text-slate-500">
                Бали БПР враховуються у річній
                статистиці за датою завершення заходу.
                Якщо кількість балів не зазначено,
                залиште поле порожнім.
              </div>
            </div>

            {/* Notes */}

            <div className="sm:col-span-2">
              <label
                htmlFor="certificate-notes"
                className="mb-1.5 block text-sm
                                           font-medium text-slate-600"
              >
                Додаткова інформація
              </label>

              <textarea
                id="certificate-notes"
                rows={3}
                value={data.notes}
                disabled={processing}
                onChange={(event) =>
                  setData('notes', event.target.value)
                }
                className={inputClassName}
              />

              {errors.notes && (
                <div className="mt-1 text-xs text-red-500">
                  {errors.notes}
                </div>
              )}
            </div>
          </div>

          {/* Footer */}

          <div className="flex items-center justify-end
                                    gap-3 border-t border-slate-100 p-5">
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