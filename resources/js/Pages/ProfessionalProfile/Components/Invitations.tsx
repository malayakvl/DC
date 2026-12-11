import React from 'react';
import { Building2, Mail, CalendarDays, Clock, ShieldCheck, Check, X } from 'lucide-react';
import { useState } from 'react';
import { router } from '@inertiajs/react';
import axios from 'axios';

export type InvitationStatus = 'pending' | 'accepted' | 'rejected' | 'cancelled' | 'expired';

export interface ProfessionalInvitation {
  id: number;
  clinic_id: number;
  clinic_name: string;
  inviter_name: string;
  message: string | null;
  status: InvitationStatus;
  created_at: string;
  expires_at: string;
  accepted_at: string | null;
  rejected_at: string | null;
  cancelled_at: string | null;
}

interface Props {
  invitations: ProfessionalInvitation[];
}

const STATUS_CONFIG: Record<InvitationStatus, { label: string; className: string }> = {
  pending: {
    label: 'Очікує відповіді',
    className: 'bg-amber-50 text-amber-700',
  },
  accepted: {
    label: 'Прийнято',
    className: 'bg-teal-50 text-teal-700',
  },
  rejected: {
    label: 'Відхилено',
    className: 'bg-red-50 text-red-600',
  },
  cancelled: {
    label: 'Скасовано',
    className: 'bg-slate-100 text-slate-500',
  },
  expired: {
    label: 'Термін дії минув',
    className: 'bg-slate-100 text-slate-500',
  },
};

const formatDate = (value: string | null): string => {
  if (!value) return '—';

  const date = value.slice(0, 10);
  const [year, month, day] = date.split('-');

  return `${day}.${month}.${year}`;
};

export default function Invitations({ invitations = [] }: Props) {
  const pending = invitations.filter((item) => item.status === 'pending');

  const history = invitations.filter((item) => item.status !== 'pending');

  const [processingId, setProcessingId] = useState<number | null>(null);
  const [error, setError] = useState<string | null>(null);

  const handleRespond = async (invitationId: number, action: 'accept' | 'reject') => {
    if (processingId !== null) return;

    setProcessingId(invitationId);
    setError(null);

    try {
      await axios.patch(
        `/professional-profile/invitations/${invitationId}/${action}`,
        {},
        {
          headers: {
            Accept: 'application/json',
          },
        }
      );

      router.reload({
        only: ['invitations', 'pendingInvitationsCount'],
        onFinish: () => setProcessingId(null),
      });
    } catch (err) {
      if (axios.isAxiosError(err)) {
        setError(
          err.response?.data?.errors?.invitation?.[0] ??
            err.response?.data?.message ??
            'Не вдалося обробити запрошення.'
        );
      } else {
        setError('Виникла непередбачена помилка.');
      }

      setProcessingId(null);
    }
  };

  const renderInvitation = (invitation: ProfessionalInvitation) => {
    const status = STATUS_CONFIG[invitation.status];
    const isPending = invitation.status === 'pending';

    return (
      <div
        key={invitation.id}
        className="rounded-xl border border-slate-200
                           bg-white p-4 sm:p-5 space-y-4"
      >
        {/* Clinic information */}
        <div
          className="flex flex-wrap items-start
                                justify-between gap-3"
        >
          <div className="flex items-center gap-3">
            <div
              className="flex h-12 w-12 shrink-0
                                        items-center justify-center
                                        rounded-xl bg-teal-50
                                        text-teal-600"
            >
              <Building2 size={24} />
            </div>

            <div>
              <h3
                className="font-semibold
                                           text-slate-800"
              >
                {invitation.clinic_name}
              </h3>

              <p
                className="mt-1 text-sm
                                          text-slate-500"
              >
                Запрошує: {invitation.inviter_name}
              </p>
            </div>
          </div>

          <span
            className={`rounded-full px-3 py-1
                                    text-xs font-medium
                                    ${status.className}`}
          >
            {status.label}
          </span>
        </div>

        {/* Personal message */}
        {invitation.message && (
          <div className="rounded-lg bg-slate-50 p-4">
            <div
              className="mb-2 flex items-center
                                        gap-2 text-xs text-slate-500"
            >
              <Mail size={14} />
              Персональне повідомлення
            </div>

            <p
              className="whitespace-pre-wrap
                                      break-words text-sm
                                      text-slate-700"
            >
              {invitation.message}
            </p>
          </div>
        )}

        {/* Dates */}
        <div
          className="grid grid-cols-1
                                gap-4 sm:grid-cols-2"
        >
          <div className="flex items-center gap-3">
            <CalendarDays size={18} className="text-slate-400" />

            <div>
              <p className="text-xs text-slate-500">Дата запрошення</p>

              <p
                className="mt-1 text-sm font-medium
                                          text-slate-700"
              >
                {formatDate(invitation.created_at)}
              </p>
            </div>
          </div>

          <div className="flex items-center gap-3">
            <Clock size={18} className="text-slate-400" />

            <div>
              <p className="text-xs text-slate-500">Дійсне до</p>

              <p
                className="mt-1 text-sm font-medium
                                          text-slate-700"
              >
                {formatDate(invitation.expires_at)}
              </p>
            </div>
          </div>
        </div>

        {/* Actions */}
        {isPending && (
          <div
            className="space-y-4 border-t
                                    border-slate-100 pt-4"
          >
            <div
              className="flex items-start gap-2
                                        text-xs text-slate-500"
            >
              <ShieldCheck size={18} className="shrink-0 text-teal-600" />

              <p className="leading-relaxed">
                Прийняття запрошення не надає клініці автоматичного доступу до ваших особистих
                документів.
              </p>
            </div>

            <div
              className="flex flex-col-reverse
                                        justify-end gap-2
                                        sm:flex-row"
            >
              <button
                type="button"
                disabled={processingId !== null}
                onClick={() => handleRespond(invitation.id, 'reject')}
                className="flex items-center
                                           justify-center gap-2
                                           rounded-lg border
                                           border-slate-200
                                           px-4 py-2.5 text-sm
                                           text-slate-600
                                           disabled:opacity-60
                                           disabled:cursor-not-allowed"
              >
                <X size={16} />
                Відхилити
              </button>

              <button
                type="button"
                disabled={processingId !== null}
                onClick={() => handleRespond(invitation.id, 'accept')}
                className="flex items-center
                                           justify-center gap-2
                                           rounded-lg bg-teal-600
                                           px-4 py-2.5 text-sm
                                           font-medium text-white
                                           disabled:opacity-60
                                           disabled:cursor-not-allowed"
              >
                <Check size={16} />
                Прийняти запрошення
              </button>
            </div>
            {error && (
              <div
                className="mb-4 rounded-xl border border-red-200
                  bg-red-50 p-4 text-sm text-red-700"
              >
                {error}
              </div>
            )}
          </div>
        )}
      </div>
    );
  };

  return (
    <div className="space-y-6">
      {/* Header */}
      <div>
        <h2
          className="text-lg font-semibold
                               text-slate-800"
        >
          Запрошення до співпраці
        </h2>

        <p className="mt-1 text-sm text-slate-500">
          Переглядайте запрошення від клінік та керуйте співпрацею.
        </p>
      </div>

      {/* Empty state */}
      {invitations.length === 0 && (
        <div
          className="flex flex-col items-center
                                justify-center rounded-xl
                                border border-dashed
                                border-slate-200 px-4 py-16
                                text-center"
        >
          <Mail size={42} className="mb-4 text-slate-300" />

          <h3 className="font-medium text-slate-700">Запрошення відсутні</h3>

          <p className="mt-2 text-sm text-slate-400">
            Тут будуть відображатися запрошення від клінік.
          </p>
        </div>
      )}

      {/* Active invitations */}
      {pending.length > 0 && (
        <section className="space-y-3">
          <div className="flex items-center gap-2">
            <h3
              className="text-sm font-medium
                                       text-slate-600"
            >
              Нові запрошення
            </h3>

            <span
              className="rounded-full bg-teal-50
                                         px-2 py-0.5 text-xs
                                         font-medium text-teal-700"
            >
              {pending.length}
            </span>
          </div>

          {pending.map(renderInvitation)}
        </section>
      )}

      {/* History */}
      {history.length > 0 && (
        <section className="space-y-3">
          <h3
            className="text-sm font-medium
                                   text-slate-600"
          >
            Історія запрошень
          </h3>

          {history.map(renderInvitation)}
        </section>
      )}
    </div>
  );
}
