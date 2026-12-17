import React, { useEffect, useState } from 'react';
import axios from 'axios';
import { X, MailPlus, Mail, Send, Loader2, Info } from 'lucide-react';
import { appLangSelector } from '@/Redux/Layout/selectors';
import Lang from 'lang.js';
import lngCustomer from '../../../Lang/Customer/translation';
import { useSelector } from 'react-redux';

interface Props {
  onClose: () => void;
  onSuccess: (result: { message: string; mail_sent: boolean }) => void;
}

export default function ClinicInvitationModal({ onClose, onSuccess }: Props) {
  const [email, setEmail] = useState('');
  const [message, setMessage] = useState('');
  const [processing, setProcessing] = useState(false);
  const [errors, setErrors] = useState<Record<string, string>>({});
  const appLang = useSelector(appLangSelector);
  const msg = new Lang({
    messages: lngCustomer,
    locale: appLang,
  });

  useEffect(() => {
    const previousOverflow = document.body.style.overflow;
    document.body.style.overflow = 'hidden';

    const handleKeyDown = (event: KeyboardEvent) => {
      if (event.key === 'Escape' && !processing) {
        onClose();
      }
    };

    document.addEventListener('keydown', handleKeyDown);

    return () => {
      document.body.style.overflow = previousOverflow;
      document.removeEventListener('keydown', handleKeyDown);
    };
  }, [onClose, processing]);

  const submit = async (event: React.FormEvent) => {
    event.preventDefault();

    if (processing) return;

    setProcessing(true);
    setErrors({});

    try {
      const { data } = await axios.post(
        '/customer/invitations',
        {
          email: email.trim(),
          message: message.trim() || null,
        },
        {
          headers: {
            Accept: 'application/json',
          },
        }
      );

      onSuccess(data);
    } catch (error) {
      if (axios.isAxiosError(error)) {
        const response = error.response;

        if (response?.status === 422) {
          const validationErrors = response.data.errors || {};

          setErrors({
            email: validationErrors.email?.[0] || '',
            message: validationErrors.message?.[0] || '',
            general: response.data.message || '',
          });
        } else if (response?.status === 403) {
          setErrors({
            general: 'У вас немає дозволу на надсилання запрошень.',
          });
        } else if (response?.status === 419) {
          setErrors({
            general: 'Сесія закінчилася. Оновіть сторінку.',
          });
        } else {
          setErrors({
            general:
              'Не вдалося виконати запит. Перевірте список запрошень перед повторною спробою.',
          });
        }
      } else {
        setErrors({
          general: 'Виникла непередбачена помилка.',
        });
      }
    } finally {
      setProcessing(false);
    }
  };

  const inputClass =
    'w-full rounded-xl border border-slate-200 ' +
    'bg-white px-4 py-3 text-sm outline-none ' +
    'focus:border-teal-500 focus:ring-2 focus:ring-teal-500/10 ' +
    'disabled:opacity-60 transition-all';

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
        aria-labelledby="invitation-modal-title"
        className="w-full max-w-lg max-h-[90dvh]
                   overflow-y-auto rounded-2xl
                   bg-white shadow-2xl"
        onClick={(event) => event.stopPropagation()}
      >
        {/* Header */}
        <div
          className="flex items-center justify-between
                        border-b border-slate-100 p-6"
        >
          <div className="flex items-center gap-4">
            <div
              className="flex h-12 w-12 shrink-0
                            items-center justify-center
                            rounded-xl bg-teal-50 text-teal-600"
            >
              <MailPlus size={24} />
            </div>

            <div>
              <div id="invitation-modal-title" className="text-lg font-semibold text-slate-800">
                {msg.get('customer.invite_customer')}
              </div>

              <div className="mt-1 text-xs text-slate-500">
                {msg.get('customer.invite_title_modal')}
              </div>
            </div>
          </div>

          <button
            type="button"
            aria-label="Закрити"
            disabled={processing}
            onClick={onClose}
            className="rounded-lg p-2 text-slate-400
                       hover:bg-slate-100 hover:text-slate-600"
          >
            <X size={20} />
          </button>
        </div>

        <form onSubmit={submit}>
          <div className="space-y-5 p-6">
            {/* Email */}
            <div>
              <label
                htmlFor="invitation-email"
                className="mb-2 block text-sm
                           font-medium text-slate-700"
              >
                {msg.get('customer.invite_modal_email')}
                <span className="ml-1 text-red-500">*</span>
              </label>

              <div className="relative">
                <Mail
                  size={18}
                  className="absolute left-4 top-1/2
                             -translate-y-1/2 text-slate-400"
                />

                <input
                  id="invitation-email"
                  type="email"
                  autoFocus
                  required
                  maxLength={255}
                  disabled={processing}
                  value={email}
                  onChange={(event) => {
                    setEmail(event.target.value);
                    setErrors({});
                  }}
                  placeholder="doctor@example.com"
                  className={`${inputClass} pl-11 ${errors.email ? 'border-red-400' : ''}`}
                />
              </div>

              {errors.email && <div className="mt-1 text-xs text-red-500">{errors.email}</div>}
            </div>

            {/* Message */}
            <div>
              <label
                htmlFor="invitation-message"
                className="mb-2 block text-sm
                           font-medium text-slate-700"
              >
                {msg.get('customer.invite_modal_text')}
              </label>

              <textarea
                id="invitation-message"
                rows={4}
                maxLength={2000}
                disabled={processing}
                value={message}
                onChange={(event) => setMessage(event.target.value)}
                placeholder={msg.get('customer.invite_modal_text_tips')}
                className={`${inputClass} resize-y`}
              />

              <div
                className="mt-1 flex justify-between
                              text-xs text-slate-400"
              >
                <span>{msg.get('customer.modal_not_required')}</span>
                <span>{message.length} / 2000</span>
              </div>

              {errors.message && <div className="mt-1 text-xs text-red-500">{errors.message}</div>}
            </div>

            {/* Information */}
            <div
              className="flex items-start gap-3
                            rounded-xl border border-teal-100
                            bg-teal-50/60 p-4"
            >
              <Info size={18} className="mt-0.5 shrink-0 text-teal-600" />
              <div
                className="space-y-2 text-xs
                              leading-relaxed text-slate-600"
              >
                <div className="font-semibold text-teal-700">
                  {msg.get('customer.modal_how_tip_text')}
                </div>
                <div>{msg.get('customer. modal_how_tip_text1')}</div>
                <div>{msg.get('customer.modal_how_tip_text2')}</div>
              </div>
            </div>

            {errors.general && !errors.email && !errors.message && (
              <div
                role="alert"
                className="rounded-xl bg-red-50 p-3
                           text-sm text-red-600"
              >
                {errors.general}
              </div>
            )}
          </div>

          {/* Footer */}
          <div
            className="flex flex-wrap items-center
                          justify-end gap-3 border-t
                          border-slate-100 px-6 py-4"
          >
            <button
              type="button"
              disabled={processing}
              onClick={onClose}
              className="rounded-xl border border-slate-200
                         px-5 py-2.5 text-sm font-medium
                         text-slate-600 hover:bg-slate-50"
            >
              {msg.get('customer.action_cancel')}
            </button>

            <button
              type="submit"
              disabled={processing || !email.trim()}
              className="inline-flex items-center
                         justify-center gap-2 rounded-xl
                         bg-teal-600 px-5 py-2.5 text-sm
                         font-medium text-white
                         hover:bg-teal-700
                         disabled:cursor-not-allowed
                         disabled:opacity-50"
            >
              {processing ? <Loader2 size={16} className="animate-spin" /> : <Send size={16} />}

              {processing
                ? msg.get('customer.action_sending')
                : msg.get('customer.action_send_invite')}
            </button>
          </div>
        </form>
      </div>
    </div>
  );
}
