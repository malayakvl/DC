import React, { useState } from 'react';
import { useForm } from '@inertiajs/react';
import { Mail, KeyRound, ShieldCheck, ShieldAlert, Eye, EyeOff, UserRound } from 'lucide-react';

interface Props {
  user: {
    id: number;
    first_name: string;
    last_name: string;
    email: string;
    email_verified_at: string | null;
  };
}

const Security = ({ user }: Props) => {
  const [showPassword, setShowPassword] = useState(false);

  const account = useForm({
    first_name: user.first_name,
    last_name: user.last_name,
    email: user.email,
    current_password: '',
  });
  const password = useForm({
    current_password: '',
    password: '',
    password_confirmation: '',
  });
  const emailChanged = account.data.email.trim().toLowerCase() !== user.email;
  const busy = account.processing || password.processing;

  const saveAccount = (e: React.FormEvent) => {
    e.preventDefault();
    if (busy) return;
    account.transform((data) => ({ ...data, current_password: emailChanged ? data.current_password : '' }));
    account.patch(route('professional-profile.security.account'), {
      preserveScroll: true,
      errorBag: 'account',
      onFinish: () => account.reset('current_password'),
    });
  };

  const savePassword = (e: React.FormEvent) => {
    e.preventDefault();
    if (busy) return;
    password.patch(route('professional-profile.security.password'), {
      preserveScroll: true,
      errorBag: 'password',
      onSuccess: () => {
        password.reset();
        setShowPassword(false);
      },
      onError: () => password.reset('current_password'),
    });
  };

  const errorText = (message?: string) =>
    message ? <p className="mt-1 text-xs text-rose-600">{message}</p> : null;

  const buttonClass = 'rounded-xl bg-teal-600 px-4 py-2.5 text-sm font-medium text-white hover:bg-teal-700 disabled:opacity-50';

  const inputClass =
    'block w-full rounded-xl border border-slate-200 ' +
    'bg-slate-50/50 px-3.5 py-2.5 text-sm ' +
    'text-slate-900 outline-none transition-colors ' +
    'focus:border-teal-500 focus:bg-white focus:ring-1 focus:ring-teal-500';

  const labelClass = 'mb-1.5 block text-xs font-semibold text-slate-700';

  return (
    <div className="space-y-6">
      <div>
        <h2 className="text-xl font-semibold text-slate-800">Безпека та вхід</h2>

        <p className="mt-1 text-sm text-slate-500">
          Керування обліковим записом та налаштуваннями безпеки
        </p>
      </div>

      {/* Account information */}
      <form onSubmit={saveAccount} className="rounded-2xl border border-slate-200 bg-white p-5">
        <div className="mb-5 flex items-center gap-3">
          <div className="flex h-10 w-10 items-center justify-center rounded-xl bg-teal-50 text-teal-600">
            <UserRound className="h-5 w-5" />
          </div>

          <div>
            <h3 className="font-semibold text-slate-800">Обліковий запис</h3>
            <p className="text-xs text-slate-500">Основні дані вашого акаунта</p>
          </div>
        </div>

        <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
          <div>
            <label className={labelClass} htmlFor="security-first-name">
              Ім'я
            </label>
            <input
              id="security-first-name"
              className={inputClass}
              value={account.data.first_name}
              onChange={(e) => account.setData('first_name', e.target.value)}
            />
            {errorText(account.errors.first_name)}
          </div>

          <div>
            <label className={labelClass} htmlFor="security-last-name">
              Прізвище
            </label>
            <input
              id="security-last-name"
              className={inputClass}
              value={account.data.last_name}
              onChange={(e) => account.setData('last_name', e.target.value)}
            />
            {errorText(account.errors.last_name)}
          </div>
        </div>

        <div className="mt-4">
          <label className={labelClass} htmlFor="security-email">
            Електронна пошта
          </label>

          <div className="relative">
            <Mail className="absolute left-3.5 top-3 h-4 w-4 text-slate-400" />

            <input
              id="security-email"
              type="email"
              autoComplete="email"
              className={`${inputClass} pl-10`}
              value={account.data.email}
              onChange={(e) => account.setData('email', e.target.value)}
            />
            {errorText(account.errors.email)}
          </div>

          {emailChanged ? (
            <p className="mt-2 text-xs text-amber-600">Нову електронну пошту потрібно підтвердити.</p>
          ) : user.email_verified_at ? (
            <div className="mt-2 flex items-center gap-1.5 text-xs text-emerald-600">
              <ShieldCheck className="h-4 w-4" />
              Поточну електронну пошту підтверджено
            </div>
          ) : (
            <div className="mt-2 flex items-center gap-1.5 text-xs text-amber-600">
              <ShieldAlert className="h-4 w-4" />
              Електронну пошту не підтверджено
            </div>
          )}
        </div>
        {emailChanged && (
          <div className="mt-4">
            <label className={labelClass} htmlFor="account-current-password">Поточний пароль</label>
            <input id="account-current-password" type="password" autoComplete="current-password"
                   required className={inputClass} value={account.data.current_password}
                   onChange={(e) => account.setData('current_password', e.target.value)} />
            {errorText(account.errors.current_password)}
          </div>
        )}
        <div className="mt-5 flex items-center justify-end gap-3">
          {account.recentlySuccessful && <span role="status" className="text-sm text-emerald-600">Збережено</span>}
          <button type="submit" disabled={busy} className={buttonClass}>
            {account.processing ? 'Збереження…' : 'Зберегти зміни'}
          </button>
        </div>
      </form>

      {/* Password */}
      <form onSubmit={savePassword} className="rounded-2xl border border-slate-200 bg-white p-5">
        <div className="mb-5 flex items-center gap-3">
          <div className="flex h-10 w-10 items-center justify-center rounded-xl bg-teal-50 text-teal-600">
            <KeyRound className="h-5 w-5" />
          </div>

          <div>
            <h3 className="font-semibold text-slate-800">Зміна пароля</h3>
            <p className="text-xs text-slate-500">Оновлення пароля для входу в систему</p>
          </div>
        </div>

        <div className="space-y-4">
          <div>
            <label className={labelClass} htmlFor="current-password">
              Поточний пароль
            </label>

            <input
              id="current-password"
              type="password"
              autoComplete="current-password"
              className={inputClass}
              value={password.data.current_password}
              onChange={(e) => password.setData('current_password', e.target.value)}
            />
            {errorText(password.errors.current_password)}
          </div>

          <div>
            <label className={labelClass} htmlFor="new-password">
              Новий пароль
            </label>

            <div className="relative">
              <input
                id="new-password"
                type={showPassword ? 'text' : 'password'}
                autoComplete="new-password"
                className={`${inputClass} pr-10`}
                value={password.data.password}
                onChange={(e) => password.setData('password', e.target.value)}
              />

              <button
                type="button"
                aria-label={showPassword ? 'Приховати пароль' : 'Показати пароль'}
                onClick={() => setShowPassword(!showPassword)}
                className="absolute right-3 top-1/2 -translate-y-1/2 text-slate-400 hover:text-slate-600"
              >
                {showPassword ? <EyeOff className="h-4 w-4" /> : <Eye className="h-4 w-4" />}
              </button>
            </div>
            {errorText(password.errors.password)}
          </div>

          <div>
            <label className={labelClass} htmlFor="confirm-password">
              Підтвердження нового пароля
            </label>

            <input
              id="confirm-password"
              type="password"
              autoComplete="new-password"
              className={inputClass}
              value={password.data.password_confirmation}
              onChange={(e) =>
                password.setData('password_confirmation', e.target.value)
              }
            />
            {errorText(password.errors.password_confirmation)}
          </div>
        </div>
        <div className="mt-5 flex items-center justify-end gap-3">
          {password.recentlySuccessful && (
            <span role="status" className="text-sm text-emerald-600">
              Пароль оновлено
            </span>
          )}
          <button type="submit" disabled={busy} className={buttonClass}>
            {password.processing ? 'Збереження…' : 'Змінити пароль'}
          </button>
        </div>
      </form>
    </div>
  );
};

export default Security;
