import React, { useRef, useState } from 'react';
import { router, useForm } from '@inertiajs/react';
import {
  Paperclip,
  Upload,
  FileText,
  FileImage,
  Eye,
  Download,
  Trash2,
  X,
  Loader2,
} from 'lucide-react';

import type { ProfessionalAttachment } from '../Index';

type Props = {
  type: string;
  attachableId: number;
  attachments: ProfessionalAttachment[];
};

type AttachmentForm = {
  file: File | null;
  title: string;
};

export default function Attachments({ type, attachableId, attachments = [] }: Props) {
  const inputRef = useRef<HTMLInputElement>(null);

  const [deletingId, setDeletingId] = useState<number | null>(null);

  const { data, setData, post, processing, errors, reset, clearErrors } = useForm<AttachmentForm>({
    file: null,
    title: '',
  });

  const busy = processing || deletingId !== null;

  const formatSize = (bytes: number) => {
    if (bytes < 1024) {
      return `${bytes} Б`;
    }

    if (bytes < 1024 * 1024) {
      return `${(bytes / 1024).toFixed(1)} КБ`;
    }

    return `${(bytes / (1024 * 1024)).toFixed(1)} МБ`;
  };

  const selectFile = (event: React.ChangeEvent<HTMLInputElement>) => {
    const file = event.target.files?.[0];

    if (!file) return;

    clearErrors();

    setData({
      file,
      title: '',
    });

    event.target.value = '';
  };

  const cancelUpload = () => {
    reset();
    clearErrors();
  };

  const upload = () => {
    if (!data.file || busy) return;

    post(
      route('professional-profile.attachments.store', {
        type,
        attachable: attachableId,
      }),
      {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: () => {
          reset();
          clearErrors();
        },
      }
    );
  };

  const remove = (attachment: ProfessionalAttachment) => {
    if (busy) return;

    if (!window.confirm('Видалити цей документ?')) {
      return;
    }

    router.delete(route('professional-profile.attachments.destroy', attachment.id), {
      preserveScroll: true,
      onStart: () => setDeletingId(attachment.id),
      onFinish: () => setDeletingId(null),
    });
  };

  return (
    <div className="space-y-3">
      {/* Header */}

      <div className="flex flex-wrap items-center justify-between gap-2">
        <div className="flex items-center gap-2 text-sm font-medium text-slate-500">
          <Paperclip className="h-4 w-4" />
          Прикріплені документи
          {attachments.length > 0 && (
            <span className="rounded-full bg-slate-200 px-2 py-0.5 text-xs">
              {attachments.length}
            </span>
          )}
        </div>

        <button
          type="button"
          disabled={busy || !!data.file}
          onClick={() => inputRef.current?.click()}
          className="
                        inline-flex items-center gap-1.5
                        text-xs font-medium text-teal-600
                        hover:text-teal-700
                        disabled:opacity-50
                    "
        >
          <Upload className="h-4 w-4" />
          Додати документ
        </button>

        <input
          ref={inputRef}
          type="file"
          accept=".pdf,.jpg,.jpeg,.png,.webp"
          onChange={selectFile}
          className="hidden"
        />
      </div>

      {/* Upload preview */}

      {data.file && (
        <div className="space-y-3 rounded-xl border border-teal-200 bg-teal-50/50 p-3">
          <div className="flex items-center gap-3">
            <FileText className="h-7 w-7 shrink-0 text-teal-600" />

            <div className="min-w-0 flex-1">
              <p className="truncate text-sm font-medium text-slate-700">{data.file.name}</p>

              <p className="text-xs text-slate-400">{formatSize(data.file.size)}</p>
            </div>

            <button
              type="button"
              disabled={processing}
              onClick={cancelUpload}
              aria-label="Скасувати завантаження"
              className="rounded-lg p-1.5 text-slate-400 hover:bg-white"
            >
              <X className="h-4 w-4" />
            </button>
          </div>

          <input
            type="text"
            value={data.title}
            maxLength={255}
            disabled={processing}
            placeholder="Назва документа (необов'язково)"
            onChange={(event) => setData('title', event.target.value)}
            className="
                            w-full rounded-lg border-slate-200
                            bg-white text-sm
                            focus:border-teal-500 focus:ring-teal-500
                        "
          />

          {errors.title && <p className="text-xs text-red-500">{errors.title}</p>}

          {errors.file && <p className="text-xs text-red-500">{errors.file}</p>}

          <div className="flex justify-end">
            <button
              type="button"
              disabled={busy}
              onClick={upload}
              className="
                                inline-flex items-center gap-2
                                rounded-lg bg-teal-600
                                px-3 py-2 text-xs font-medium
                                text-white hover:bg-teal-700
                                disabled:opacity-50
                            "
            >
              {processing ? (
                <Loader2 className="h-4 w-4 animate-spin" />
              ) : (
                <Upload className="h-4 w-4" />
              )}

              {processing ? 'Завантаження...' : 'Завантажити'}
            </button>
          </div>
        </div>
      )}

      {/* Empty state */}

      {!attachments.length && !data.file && (
        <p className="text-xs text-slate-400">Прикріплені документи відсутні</p>
      )}

      {/* Documents */}

      <div className="space-y-2">
        {attachments.map((attachment) => {
          const isImage = attachment.mime_type.startsWith('image/');

          const FileIcon = isImage ? FileImage : FileText;

          return (
            <div
              key={attachment.id}
              className={`
                                flex items-center gap-3
                                rounded-xl border border-slate-200
                                bg-white p-3
                                ${deletingId === attachment.id ? 'opacity-50' : ''}
                            `}
            >
              <div className="shrink-0 rounded-lg bg-teal-50 p-2">
                <FileIcon className="h-5 w-5 text-teal-600" />
              </div>

              <div className="min-w-0 flex-1">
                <p className="truncate text-sm font-medium text-slate-700">
                  {attachment.title || attachment.original_name}
                </p>

                {attachment.title && (
                  <p className="truncate text-xs text-slate-400">{attachment.original_name}</p>
                )}

                <p className="mt-0.5 text-xs text-slate-400">{formatSize(attachment.size)}</p>
              </div>

              <div className="flex shrink-0 items-center gap-1">
                <a
                  href={route('professional-profile.attachments.show', attachment.id)}
                  target="_blank"
                  rel="noopener noreferrer"
                  title="Переглянути"
                  aria-label="Переглянути документ"
                  className="rounded-lg p-2 text-slate-400 hover:bg-teal-50 hover:text-teal-600"
                >
                  <Eye className="h-4 w-4" />
                </a>

                <a
                  href={route('professional-profile.attachments.download', attachment.id)}
                  title="Завантажити"
                  aria-label="Завантажити документ"
                  className="rounded-lg p-2 text-slate-400 hover:bg-teal-50 hover:text-teal-600"
                >
                  <Download className="h-4 w-4" />
                </a>

                <button
                  type="button"
                  disabled={busy}
                  onClick={() => remove(attachment)}
                  title="Видалити"
                  aria-label="Видалити документ"
                  className="rounded-lg p-2 text-slate-400 hover:bg-red-50 hover:text-red-500 disabled:opacity-50"
                >
                  <Trash2 className="h-4 w-4" />
                </button>
              </div>
            </div>
          );
        })}
      </div>
    </div>
  );
}
