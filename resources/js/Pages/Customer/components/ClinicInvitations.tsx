import React, { useCallback, useEffect, useState } from 'react';
import axios from 'axios';
import {
  MailPlus,
  Mail,
  Clock,
  CheckCircle2,
  XCircle,
  Ban,
  CalendarX,
  RefreshCw,
  Loader2,
  AlertCircle,
  Inbox,
} from 'lucide-react';

import ClinicInvitationModal from './ClinicInvitationModal';

type InvitationStatus = 'pending' | 'accepted' | 'rejected' | 'cancelled' | 'expired';

interface ClinicInvitation {
  id: number;
  clinic_id: number;
  invited_by: number;
  user_id: number | null;
  email: string;
  message: string | null;
  status: InvitationStatus;
  created_at: string;
  expires_at: string;
  accepted_at: string | null;
  rejected_at: string | null;
  cancelled_at: string | null;
}

interface Props {
  canInvite: boolean;
  msg: any;
}

type StatusFilter = 'all' | InvitationStatus;

const formatDate = (value: string | null) => {
  if (!value) return '—';

  return new Intl.DateTimeFormat('uk-UA', {
    day: '2-digit',
    month: '2-digit',
    year: 'numeric',
    hour: '2-digit',
    minute: '2-digit',
  }).format(new Date(value));
};

const getStatus = (invitation: ClinicInvitation): InvitationStatus => {
  if (invitation.status === 'pending' && new Date(invitation.expires_at).getTime() <= Date.now()) {
    return 'expired';
  }

  return invitation.status;
};

export default function ClinicInvitations({ canInvite, msg }: Props) {
  const [invitations, setInvitations] = useState<ClinicInvitation[]>([]);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');
  const [filter, setFilter] = useState<StatusFilter>('all');
  const [modalOpen, setModalOpen] = useState(false);
  const [cancellingId, setCancellingId] = useState<number | null>(null);
  const [cancelTarget, setCancelTarget] = useState<ClinicInvitation | null>(null);
  const STATUS_CONFIG = {
    pending: {
      label: msg.get('customer.caption_waiting'),
      icon: Clock,
      className: 'inline-tab',
    },
    accepted: {
      label: msg.get('customer.caption_accept'),
      icon: CheckCircle2,
      className: 'inline-tab',
    },
    rejected: {
      label: msg.get('customer.caption_reject'),
      icon: XCircle,
      className: 'inline-tab tab-red',
    },
    cancelled: {
      label: msg.get('customer.caption_cancell'),
      icon: Ban,
      className: 'inline-tab',
    },
    expired: {
      label: msg.get('customer.caption_expire'),
      icon: CalendarX,
      className: 'inline-tab',
    },
  };

  const FILTERS: {
    value: StatusFilter;
    label: string;
  }[] = [
    { value: 'all', label: msg.get('customer.filter_tab_all') },
    { value: 'pending', label: msg.get('customer.filter_tab_pending') },
    { value: 'accepted', label: msg.get('customer.filter_tab_accepted') },
    { value: 'rejected', label: msg.get('customer.filter_tab_rejected') },
    { value: 'cancelled', label: msg.get('customer.filter_tab_cancelled') },
    { value: 'expired', label: msg.get('customer.filter_tab_expired') },
  ];

  const [notice, setNotice] = useState<{
    message: string;
    type: 'success' | 'warning';
  } | null>(null);

  const loadInvitations = useCallback(async () => {
    setLoading(true);
    setError('');

    try {
      const { data } = await axios.get('/customer/invitations', {
        headers: {
          Accept: 'application/json',
        },
      });

      setInvitations(data.invitations || []);
    } catch (error) {
      setError(
        axios.isAxiosError(error) && error.response?.status === 403
          ? msg.get('customer.no_repmission_view_invite')
          : msg.get('customer.cant_load_invite')
      );
    } finally {
      setLoading(false);
    }
  }, []);

  useEffect(() => {
    void loadInvitations();
  }, [loadInvitations]);

  const pendingCount = invitations.filter((item) => getStatus(item) === 'pending').length;

  const filteredInvitations = invitations.filter(
    (item) => filter === 'all' || getStatus(item) === filter
  );

  const cancelInvitation = async () => {
    if (!cancelTarget || cancellingId !== null) return;

    setCancellingId(cancelTarget.id);
    setError('');
    setNotice(null);

    try {
      const { data } = await axios.patch(
        `/customer/invitations/${cancelTarget.id}/cancel`,
        {},
        {
          headers: {
            Accept: 'application/json',
          },
        }
      );

      setCancelTarget(null);

      setNotice({
        message: data.message || msg.get('customer.invite_cancel'),
        type: 'success',
      });

      await loadInvitations();
    } catch (error) {
      setCancelTarget(null);

      await loadInvitations();

      setError(
        axios.isAxiosError(error)
          ? error.response?.data?.message || msg.get('customer.cant_cancel_invite')
          : msg.get('customer.cant_cancel_invite')
      );
    } finally {
      setCancellingId(null);
    }
  };

  return (
    <div className="space-y-5">
      {/* Header */}
      <div
        className="flex flex-wrap items-center
                      justify-between gap-4"
      >
        <div>
          <div className="flex items-center gap-3">
            <h2 className="text-lg font-semibold">{msg.get('customer.invite_head')}</h2>

            {pendingCount > 0 && (
              <span
                className="rounded-full bg-amber-50
                               px-3 py-1 text-xs
                               font-medium text-amber-700"
              >
                {pendingCount} {msg.get('customer.t_waiting')}
              </span>
            )}
          </div>

          <p className="mt-[-15px] text-sm text-slate-500">
            {msg.get('customer.invite_description')}
          </p>
        </div>

        <div className="flex items-center gap-2">
          <button
            type="button"
            title={msg.get('customer.update_list')}
            aria-label={msg.get('customer.update_list')}
            disabled={loading}
            onClick={() => void loadInvitations()}
            className="rounded-xl border border-slate-200
                       p-2.5 text-slate-500
                       hover:bg-slate-50
                       disabled:opacity-50"
          >
            <RefreshCw size={18} className={loading ? 'animate-spin' : ''} />
          </button>

          {canInvite && (
            <button
              type="button"
              onClick={() => setModalOpen(true)}
              className="inline-flex items-center gap-2
                         rounded-xl bg-teal-600 px-4 py-2.5
                         text-sm font-medium text-white
                         hover:bg-teal-700"
            >
              <MailPlus size={18} />
              {msg.get('customer.invite_customer')}
            </button>
          )}
        </div>
      </div>

      {/* Notifications */}
      {notice && (
        <div
          role="status"
          className={`flex items-center gap-3
                      rounded-xl p-4 text-sm ${
                        notice.type === 'success'
                          ? 'bg-emerald-50 text-emerald-700'
                          : 'bg-amber-50 text-amber-700'
                      }`}
        >
          {notice.type === 'success' ? <CheckCircle2 size={18} /> : <AlertCircle size={18} />}

          <span className="flex-1">{notice.message}</span>

          <button
            type="button"
            aria-label={msg.get('customer.close_message')}
            onClick={() => setNotice(null)}
          >
            <XCircle size={16} />
          </button>
        </div>
      )}

      {error && (
        <div
          role="alert"
          className="flex items-center gap-3 rounded-xl
                     bg-red-50 p-4 text-sm text-red-600"
        >
          <AlertCircle size={18} />
          {error}
        </div>
      )}

      {/* Filters */}
      <div className="flex flex-wrap items-center gap-2">
        {FILTERS.map((item) => {
          const count =
            item.value === 'all'
              ? invitations.length
              : invitations.filter((invitation) => getStatus(invitation) === item.value).length;

          return (
            <button
              key={item.value}
              type="button"
              aria-pressed={filter === item.value}
              onClick={() => setFilter(item.value)}
              className={`inline-tab ${filter === item.value ? 'active' : ''}`}
            >
              {item.label}
              <span className="text-xs opacity-1">{count}</span>
            </button>
          );
        })}
      </div>

      {/* Loading */}
      {loading ? (
        <div
          className="flex items-center justify-center
                        gap-3 py-16 text-sm text-slate-400"
        >
          <Loader2 size={22} className="animate-spin" />
          {msg.get('customer.loading')}
        </div>
      ) : filteredInvitations.length === 0 ? (
        /* Empty state */
        <div
          className="flex flex-col items-center
                        justify-center rounded-2xl
                        border border-dashed border-slate-200
                        px-6 py-14 text-center"
        >
          <div
            className="mb-4 flex h-16 w-16
                          items-center justify-center
                          rounded-2xl bg-slate-50
                          text-slate-400"
          >
            <Inbox size={30} />
          </div>

          <h3 className="font-medium text-slate-700">
            {error
              ? msg.get('customer.cant_receive_data')
              : filter === 'all'
                ? msg.get('customer.empty_invite')
                : msg.get('customer.invite_not_found')}
          </h3>

          <p className="mt-2 max-w-sm text-sm text-slate-400">
            {error
              ? 'Спробуйте оновити список.'
              : filter === 'all'
                ? msg.get('customer.send_first_invite')
                : msg.get('customer.not_found_with_status')}
          </p>
        </div>
      ) : (
        /* Table */
        <section className="table-card overflow-x-auto">
          <table className="w-full min-w-[850px] text-sm">
            <thead>
              <tr
                className="border-b border-slate-100
                             text-left text-xs text-slate-500"
              >
                <th className="px-4 py-4 font-medium">{msg.get('customer.tbl_customer')}</th>
                <th className="px-4 py-4 font-medium">{msg.get('customer.tbl_status')}</th>
                <th className="px-4 py-4 font-medium">{msg.get('customer.tbl_created')}</th>
                <th className="px-4 py-4 font-medium">{msg.get('customer.tbl_activeuntill')}</th>
                <th className="px-4 py-4 text-right font-medium">
                  {msg.get('customer.tbl_actions')}
                </th>
              </tr>
            </thead>

            <tbody>
              {filteredInvitations.map((item) => {
                const status = getStatus(item);
                const config = STATUS_CONFIG[status];
                const StatusIcon = config.icon;

                return (
                  <tr
                    key={item.id}
                    className="border-b border-slate-100
                               last:border-0
                               hover:bg-slate-50/50"
                  >
                    <td className="px-4 py-4">
                      <div className="flex items-center gap-3">
                        <div
                          className="flex h-10 w-10
                                        shrink-0 items-center
                                        justify-center rounded-xl
                                        bg-teal-50 text-teal-600"
                        >
                          <Mail size={18} />
                        </div>

                        <div className="min-w-0">
                          <div className="font-medium">{item.email}</div>

                          {item.message && (
                            <div
                              title={item.message}
                              className="mt-1 max-w-[260px]
                                         truncate text-xs
                                         text-slate-400"
                            >
                              {item.message}
                            </div>
                          )}
                        </div>
                      </div>
                    </td>

                    <td className="px-4 py-4">
                      <span
                        className={`inline-flex items-center
                                    gap-1.5 whitespace-nowrap
                                    rounded-lg px-2.5 py-1.5
                                    text-xs font-medium
                                    ${config.className}`}
                      >
                        <StatusIcon size={14} />
                        {config.label}
                      </span>
                    </td>

                    <td
                      className="whitespace-nowrap
                                   px-4 py-4 text-slate-500"
                    >
                      {formatDate(item.created_at)}
                    </td>

                    <td
                      className="whitespace-nowrap
                                   px-4 py-4 text-slate-500"
                    >
                      {formatDate(item.expires_at)}
                    </td>

                    <td className="px-4 py-4 text-right">
                      {status === 'pending' && canInvite ? (
                        <button
                          type="button"
                          disabled={cancellingId !== null}
                          onClick={() => setCancelTarget(item)}
                          className="inline-flex items-center
                                     gap-1.5 rounded-lg px-3 py-2
                                     text-xs text-red-500
                                     hover:bg-red-50
                                     disabled:opacity-50"
                        >
                          <Ban size={14} />
                          {msg.get('customer.action_cancel')}
                        </button>
                      ) : (
                        <span className="text-slate-300">—</span>
                      )}
                    </td>
                  </tr>
                );
              })}
            </tbody>
          </table>
        </section>
      )}

      {/* Invitation modal */}
      {modalOpen && canInvite && (
        <ClinicInvitationModal
          onClose={() => setModalOpen(false)}
          onSuccess={(result) => {
            setModalOpen(false);
            setFilter('all');

            setNotice({
              message: result.message,
              type: result.mail_sent ? 'success' : 'warning',
            });

            void loadInvitations();
          }}
        />
      )}

      {/* Cancellation confirmation */}
      {cancelTarget && (
        <div
          className="fixed inset-0 z-50 flex
                        items-center justify-center
                        bg-slate-900/40 backdrop-blur-sm p-4"
        >
          <div
            role="dialog"
            aria-modal="true"
            aria-labelledby="cancel-invitation-title"
            className="w-full max-w-md rounded-2xl
                       bg-white p-6 shadow-xl"
          >
            <div
              className="mb-4 flex h-12 w-12
                            items-center justify-center
                            rounded-xl bg-red-50 text-red-500"
            >
              <Ban size={24} />
            </div>

            <h3 id="cancel-invitation-title" className="text-lg font-semibold">
              {msg.get('customer.q_cancel_invitation')}
            </h3>

            <p
              className="mt-3 text-sm leading-relaxed
                          text-slate-500"
            >
              {msg.get('customer.invite_for')}{' '}
              <strong className="break-all text-slate-700">{cancelTarget.email}</strong>{' '}
              {msg.get('customer.text_expire')}
            </p>

            <div className="mt-6 flex justify-end gap-3">
              <button
                type="button"
                disabled={cancellingId !== null}
                onClick={() => setCancelTarget(null)}
                className="rounded-xl border border-slate-200
                           px-4 py-2.5 text-sm text-slate-600"
              >
                {msg.get('customer.btn_back')}
              </button>

              <button
                type="button"
                disabled={cancellingId !== null}
                onClick={() => void cancelInvitation()}
                className="inline-flex items-center gap-2
                           rounded-xl bg-red-500 px-4 py-2.5
                           text-sm font-medium text-white
                           hover:bg-red-600
                           disabled:opacity-50"
              >
                {cancellingId !== null && <Loader2 size={16} className="animate-spin" />}
                {msg.get('customer.btn_cancel_invite')}
              </button>
            </div>
          </div>
        </div>
      )}
    </div>
  );
}
