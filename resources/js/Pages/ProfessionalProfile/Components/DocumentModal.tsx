import React, { useEffect } from 'react';
import { useForm } from '@inertiajs/react';
import { FolderLock, X } from 'lucide-react';

import PrimaryButton from '../../../Components/Form/PrimaryButton';

import type { ProfessionalDocument } from '../Index';

import { PROFESSIONAL_DOCUMENT_TYPES } from '../utils/documentTypes';

type Props = {
  document: ProfessionalDocument | null;
  onClose: () => void;
};

export default function DocumentModal({ document: item, onClose }: Props) {
  const isEdit = Boolean(item);

  const { data, setData, post, patch, processing, errors } = useForm({
    document_type: item?.document_type ?? '',
    title: item?.title ?? '',
    document_number: item?.document_number ?? '',
    issued_by: item?.issued_by ?? '',
    issued_at: item?.issued_at?.slice(0, 10) ?? '',
    valid_until: item?.valid_until?.slice(0, 10) ?? '',
    notes: item?.notes ?? '',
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

    if (item) {
      patch(route('professional-profile.document.update', item.id), options);
    } else {
      post(route('professional-profile.document.store'), options);
    }
  };

  const changeDocumentType = (value: string) => {
    const previousLabel =
      PROFESSIONAL_DOCUMENT_TYPES[data.document_type as keyof typeof PROFESSIONAL_DOCUMENT_TYPES];

    const nextLabel =
      PROFESSIONAL_DOCUMENT_TYPES[value as keyof typeof PROFESSIONAL_DOCUMENT_TYPES];

    const shouldUpdateTitle = !data.title.trim() || data.title === previousLabel;

    setData({
      ...data,
      document_type: value,
      title: shouldUpdateTitle ? (nextLabel ?? '') : data.title,
    });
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
      maxLength?: number;
    } = {}
  ) => (
    <div className={options.fullWidth ? 'sm:col-span-2' : ''}>
      <label
        htmlFor={`document-${key}`}
        className="mb-1.5 block text-sm
                           font-medium text-slate-600"
      >
        {label}

        {options.required && <span className="ml-1 text-red-500">*</span>}
      </label>

      <input
        id={`document-${key}`}
        type={options.type ?? 'text'}
        value={data[key]}
        required={options.required}
        placeholder={options.placeholder}
        min={options.min}
        max={options.max}
        maxLength={options.maxLength}
        disabled={processing}
        onChange={(event) => setData(key, event.target.value)}
        className={`${inputClassName}
                    ${errors[key] ? 'border-red-400' : ''}`}
      />

      {errors[key] && <div className="mt-1 text-xs text-red-500">{errors[key]}</div>}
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
        aria-labelledby="document-modal-title"
        className="w-full max-w-2xl max-h-[90dvh]
                           overflow-y-auto rounded-2xl
                           bg-white shadow-xl"
        onClick={(event) => event.stopPropagation()}
      >
        {/* Header */}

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
              <FolderLock className="h-5 w-5" />
            </div>

            <div id="document-modal-title" className="text-lg font-semibold text-slate-800">
              {isEdit ? 'Редагування документа' : 'Новий документ'}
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
            {/* Document type */}

            <div className="sm:col-span-2">
              <label
                htmlFor="document-type"
                className="mb-1.5 block text-sm
                                           font-medium text-slate-600"
              >
                Тип документа
                <span className="ml-1 text-red-500">*</span>
              </label>

              <select
                id="document-type"
                value={data.document_type}
                required
                disabled={processing}
                onChange={(event) => changeDocumentType(event.target.value)}
                className={`${inputClassName}
                                    ${errors.document_type ? 'border-red-400' : ''}`}
              >
                <option value="">Оберіть тип документа</option>

                {Object.entries(PROFESSIONAL_DOCUMENT_TYPES).map(([value, label]) => (
                  <option key={value} value={value}>
                    {label}
                  </option>
                ))}
              </select>

              {errors.document_type && (
                <div className="mt-1 text-xs text-red-500">{errors.document_type}</div>
              )}
            </div>

            {renderInput('title', 'Назва документа', {
              required: true,
              fullWidth: true,
              maxLength: 255,
              placeholder: 'Назва документа',
            })}

            {renderInput('document_number', 'Серія та номер документа', {
              fullWidth: true,
              maxLength: 100,
            })}

            {renderInput('issued_by', 'Ким видано', {
              fullWidth: true,
              maxLength: 255,
            })}

            {renderInput('issued_at', 'Дата видачі', {
              type: 'date',
              max: today,
            })}

            {renderInput('valid_until', 'Дійсний до', {
              type: 'date',
              min: data.issued_at || undefined,
            })}

            <div
              className="sm:col-span-2 text-xs
                                        leading-relaxed text-slate-400"
            >
              Якщо термін дії документа не зазначено, залиште відповідне поле порожнім.
            </div>

            {/* Notes */}

            <div className="sm:col-span-2">
              <label
                htmlFor="document-notes"
                className="mb-1.5 block text-sm
                                           font-medium text-slate-600"
              >
                Додаткова інформація
              </label>

              <textarea
                id="document-notes"
                rows={3}
                maxLength={5000}
                value={data.notes}
                disabled={processing}
                onChange={(event) => setData('notes', event.target.value)}
                className={inputClassName}
              />

              {errors.notes && <div className="mt-1 text-xs text-red-500">{errors.notes}</div>}
            </div>
          </div>

          {/* Footer */}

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
