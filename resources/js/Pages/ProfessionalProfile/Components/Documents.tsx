import React, { useMemo, useState } from 'react';
import { router } from '@inertiajs/react';

import {
  FolderLock,
  Plus,
  Pencil,
  Trash2,
  Loader2,
  ShieldCheck,
  CalendarDays,
  CreditCard,
  Fingerprint,
  BookOpen,
  HeartPulse,
  Shield,
  FileText,
} from 'lucide-react';

import type { ProfessionalDocument } from '../Index';

import DocumentModal from './DocumentModal';
import Attachments from './Attachments';

import { getDocumentStatus, DOCUMENT_STATUS_CONFIG } from '../utils/documentStatus';

import {
  PROFESSIONAL_DOCUMENT_TYPES,
  getDocumentTypeLabel,
  maskDocumentNumber,
} from '../utils/documentTypes';

type Props = {
  documents: ProfessionalDocument[];
};

const DOCUMENT_ICONS = {
  passport: CreditCard,
  tax_number: Fingerprint,
  international_passport: BookOpen,
  medical_book: HeartPulse,
  military_document: Shield,
  name_change: FileText,
  other: FileText,
};

const getDocumentIcon = (type: string) => {
  return DOCUMENT_ICONS[type as keyof typeof DOCUMENT_ICONS] ?? FileText;
};

const formatDate = (value: string | null): string => {
  if (!value) return '—';

  return value.slice(0, 10).split('-').reverse().join('.');
};

const renderField = (label: string, value: string | null) => {
  if (!value) return null;

  return (
    <div className="flex flex-col gap-1">
      <div className="text-xs text-slate-400">{label}</div>

      <div className="text-sm text-slate-700 break-words">{value}</div>
    </div>
  );
};

export default function Documents({ documents }: Props) {
  const [modalOpen, setModalOpen] = useState(false);

  const [selectedDocument, setSelectedDocument] = useState<ProfessionalDocument | null>(null);

  const [deletingId, setDeletingId] = useState<number | null>(null);

  const [selectedType, setSelectedType] = useState('all');

  // Фільтрація документів

  const filteredDocuments = useMemo(() => {
    if (selectedType === 'all') {
      return documents;
    }

    return documents.filter((item) => item.document_type === selectedType);
  }, [documents, selectedType]);

  // CRUD

  const openCreate = () => {
    setSelectedDocument(null);
    setModalOpen(true);
  };

  const openEdit = (item: ProfessionalDocument) => {
    setSelectedDocument(item);
    setModalOpen(true);
  };

  const closeModal = () => {
    setModalOpen(false);
    setSelectedDocument(null);
  };

  const remove = (item: ProfessionalDocument) => {
    if (!window.confirm('Видалити документ разом із прикріпленими файлами?')) {
      return;
    }

    router.delete(route('professional-profile.document.destroy', item.id), {
      preserveScroll: true,
      onStart: () => setDeletingId(item.id),
      onFinish: () => setDeletingId(null),
    });
  };

  return (
    <div className="space-y-5">
      {/* Header */}

      <div
        className="flex flex-wrap items-center
                            justify-between gap-3"
      >
        <div>
          <div
            className="text-lg font-semibold
                                    text-slate-800"
          >
            Особисті документи
          </div>

          <div className="mt-1 text-sm text-slate-400">
            Зберігання та керування особистими документами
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
          Додати документ
        </button>
      </div>

      {/* Privacy information */}

      <div
        className="flex items-start gap-3
                            rounded-xl border border-teal-100
                            bg-teal-50/50 p-4"
      >
        <ShieldCheck
          className="mt-0.5 h-5 w-5
                                        shrink-0 text-teal-600"
        />

        <div className="flex flex-col gap-1">
          <div
            className="text-sm font-medium
                                    text-teal-800"
          >
            Конфіденційність документів
          </div>

          <div
            className="text-xs leading-relaxed
                                    text-slate-500"
          >
            Особисті документи не передаються клінікам автоматично при встановленні співпраці.
          </div>
        </div>
      </div>

      {/* Filter */}

      {documents.length > 0 && (
        <div
          className="flex flex-wrap items-center
                                justify-between gap-3"
        >
          <div className="text-sm text-slate-500">
            Документів: {filteredDocuments.length}
            {selectedType !== 'all' && (
              <span className="text-slate-400"> з {documents.length}</span>
            )}
          </div>

          <select
            value={selectedType}
            onChange={(event) => setSelectedType(event.target.value)}
            aria-label="Тип документа"
            className="max-w-full rounded-xl
                                   border border-slate-200
                                   bg-white px-3 py-2
                                   text-sm text-slate-600
                                   outline-none focus:border-teal-500"
          >
            <option value="all">Усі документи</option>

            {Object.entries(PROFESSIONAL_DOCUMENT_TYPES).map(([value, label]) => (
              <option key={value} value={value}>
                {label}
              </option>
            ))}
          </select>
        </div>
      )}

      {/* Empty state */}

      {filteredDocuments.length === 0 && (
        <div
          className="flex min-h-[240px] flex-col
                                items-center justify-center gap-3
                                rounded-2xl border border-dashed
                                border-slate-200 p-6 text-center"
        >
          <div
            className="flex h-16 w-16 items-center
                                    justify-center rounded-2xl
                                    bg-teal-50 text-teal-500"
          >
            <FolderLock className="h-8 w-8" />
          </div>

          <div className="font-medium text-slate-700">
            {documents.length === 0
              ? 'Особисті документи відсутні'
              : 'Документи обраного типу відсутні'}
          </div>

          <div className="max-w-sm text-sm text-slate-400">
            Додавайте особисті документи та прикріплюйте їх електронні копії.
          </div>

          <button
            type="button"
            onClick={openCreate}
            className="mt-2 inline-flex items-center
                                   gap-2 text-sm font-medium
                                   text-teal-600 hover:text-teal-700"
          >
            <Plus className="h-4 w-4" />
            Додати документ
          </button>

          {selectedType !== 'all' && (
            <button
              type="button"
              onClick={() => setSelectedType('all')}
              className="text-xs text-slate-500
                                       hover:text-teal-600"
            >
              Переглянути всі документи
            </button>
          )}
        </div>
      )}

      {/* Document cards */}

      {filteredDocuments.map((item) => {
        const DocumentIcon = getDocumentIcon(item.document_type);

        const status = getDocumentStatus(item.valid_until);

        const statusConfig = DOCUMENT_STATUS_CONFIG[status];

        const typeLabel = getDocumentTypeLabel(item.document_type);

        return (
          <div
            key={item.id}
            className="rounded-2xl border
                                   border-slate-200 bg-white"
          >
            <div className="p-5">
              {/* Card header */}

              <div className="flex items-start gap-3">
                <div
                  className="flex h-12 w-12
                                                shrink-0 items-center
                                                justify-center rounded-xl
                                                bg-teal-50 text-teal-600"
                >
                  <DocumentIcon className="h-6 w-6" />
                </div>

                <div className="min-w-0 flex-1">
                  <div
                    className="text-base
                                                    font-semibold
                                                    text-slate-800
                                                    break-words"
                  >
                    {item.title}
                  </div>

                  {item.title !== typeLabel && (
                    <div
                      className="mt-1 text-sm
                                                        text-slate-500"
                    >
                      {typeLabel}
                    </div>
                  )}

                  {item.valid_until && (
                    <div className="mt-2">
                      <span
                        className={`inline-flex
                                                    rounded-lg px-2.5 py-1
                                                    text-xs font-medium
                                                    ${statusConfig.className}`}
                      >
                        {statusConfig.label}
                      </span>
                    </div>
                  )}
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

              {/* Document details */}

              {(item.document_number || item.issued_by) && (
                <div
                  className="mt-5 grid grid-cols-1
                                                gap-4 sm:grid-cols-2"
                >
                  {item.document_number && (
                    <div className="flex flex-col gap-1">
                      <div
                        className="text-xs
                                                            text-slate-400"
                      >
                        Серія та номер документа
                      </div>

                      <div
                        className="text-sm
                                                            font-medium
                                                            tracking-wider
                                                            text-slate-700
                                                            break-all"
                      >
                        {maskDocumentNumber(item.document_number)}
                      </div>
                    </div>
                  )}

                  {renderField('Ким видано', item.issued_by)}
                </div>
              )}

              {/* Dates */}

              <div
                className="mt-4 flex flex-wrap
                                            items-center gap-x-6 gap-y-3
                                            rounded-xl bg-slate-50 p-3"
              >
                <div className="flex items-center gap-2">
                  <CalendarDays
                    className="h-4 w-4
                                                             text-slate-400"
                  />

                  <div>
                    <div
                      className="text-xs
                                                        text-slate-400"
                    >
                      Дата видачі
                    </div>

                    <div
                      className="text-sm
                                                        text-slate-700"
                    >
                      {formatDate(item.issued_at)}
                    </div>
                  </div>
                </div>

                <div className="flex items-center gap-2">
                  <CalendarDays
                    className="h-4 w-4
                                                             text-slate-400"
                  />

                  <div>
                    <div
                      className="text-xs
                                                        text-slate-400"
                    >
                      Дійсний до
                    </div>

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
                      {item.valid_until ? formatDate(item.valid_until) : 'Не зазначено'}
                    </div>
                  </div>
                </div>
              </div>

              {/* Notes */}

              {item.notes && (
                <div
                  className="mt-4 whitespace-pre-wrap
                                                break-words text-sm
                                                text-slate-500"
                >
                  {item.notes}
                </div>
              )}
            </div>

            {/* Universal attachments */}

            <div className="border-t border-slate-100 p-5">
              <Attachments
                type="document"
                attachableId={item.id}
                attachments={item.attachments ?? []}
              />
            </div>
          </div>
        );
      })}

      {/* Modal */}

      {modalOpen && <DocumentModal document={selectedDocument} onClose={closeModal} />}
    </div>
  );
}
