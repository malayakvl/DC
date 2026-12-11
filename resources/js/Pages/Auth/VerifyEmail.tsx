import PrimaryButton from '../../Components/Form/PrimaryButton';
import AuthStatusLayout from '../../Layouts/AuthStatusLayout';
import { Head, Link, useForm, usePage } from '@inertiajs/react';
import { useSelector } from 'react-redux';
import { appLangSelector } from '@/Redux/Layout/selectors';
import Lang from 'lang.js';
import lngAuth from '../../Lang/Auth/translation';
import React from 'react';
import { MailCheck, RefreshCw, LogOut, CheckCircle2 } from 'lucide-react';

type Props = {
  status?: string;
};

export default function VerifyEmail({ status }: Props) {
  const appLang = useSelector(appLangSelector);
  const { auth } = usePage<any>().props;
  const { post, processing } = useForm({});

  const msg = new Lang({
    messages: lngAuth,
    locale: appLang,
  });

  const submit = (e: React.FormEvent) => {
    e.preventDefault();

    post(route('verification.send'), {
      preserveScroll: true,
    });
  };

  return (
    <AuthStatusLayout auth={auth}>
      <Head title={msg.get('auth.verify_title')} />

      <div className="text-center">
        <div className="mx-auto mb-5 flex h-20 w-20 items-center justify-center rounded-2xl bg-teal-50 text-teal-600">
          <MailCheck className="h-10 w-10" strokeWidth={1.5} />
        </div>

        <h1 className="mb-3 text-2xl font-bold tracking-tight text-slate-900">
          {msg.get('auth.verify_title')}
        </h1>

        <p className="text-sm leading-relaxed text-slate-500">
          {msg.get('auth.verify_description')}
        </p>

        {auth?.user?.email && (
          <div className="my-5 break-all rounded-xl border border-slate-200 bg-slate-50 px-4 py-3 text-sm font-semibold text-slate-700">
            {auth.user.email}
          </div>
        )}

        <p className="mt-4 text-sm leading-relaxed text-slate-500">
          {msg.get('auth.verify_instruction')}
        </p>
      </div>

      {status === 'verification-link-sent' && (
        <div
          role="status"
          className="mt-5 flex items-start gap-2 rounded-xl border border-emerald-200 bg-emerald-50 p-3 text-sm text-emerald-700"
        >
          <CheckCircle2 className="mt-0.5 h-4 w-4 shrink-0" />

          <span>{msg.get('auth.verify_sent')}</span>
        </div>
      )}

      <form onSubmit={submit} className="mt-6">
        <PrimaryButton className="w-full justify-center gap-2" disabled={processing}>
          <RefreshCw className={`h-4 w-4 ${processing ? 'animate-spin' : ''}`} />

          {msg.get('auth.verify_resend')}
        </PrimaryButton>
      </form>

      <p className="mt-4 text-center text-xs leading-relaxed text-slate-400">
        {msg.get('auth.verify_spam')}
      </p>

      <div className="mt-6 border-t border-slate-100 pt-5 text-center">
        <Link
          href={route('logout')}
          method="post"
          as="button"
          className="inline-flex items-center gap-2 text-sm font-medium text-slate-500 transition-colors hover:text-teal-600"
        >
          <LogOut className="h-4 w-4" />

          {msg.get('auth.verify_logout')}
        </Link>
      </div>
    </AuthStatusLayout>
  );
}
