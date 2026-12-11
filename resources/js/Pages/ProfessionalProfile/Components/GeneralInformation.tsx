import React from 'react';
import { useForm } from '@inertiajs/react';
import { CheckCircle2, Save } from 'lucide-react';

import PrimaryButton from '../../../Components/Form/PrimaryButton';

import type { ProfessionalUser, ProfessionalProfile } from '../Index';

type Props = {
  user: ProfessionalUser;
  profile: ProfessionalProfile;
};

type FormData = {
  middle_name: string;
  birth_date: string;
  phone: string;
  country: string;
  region: string;
  city: string;
  career_start_date: string;
  bio: string;
};

const inputClass =
  'block w-full rounded-xl border border-slate-200 bg-slate-50/50 px-3.5 py-2.5 text-sm text-slate-900 outline-none transition-colors focus:border-teal-500 focus:bg-white focus:ring-2 focus:ring-teal-500/20';

const labelClass = 'mb-1.5 block text-xs font-semibold text-slate-700';

const formatDate = (value: string | null): string => {
  return value ? value.slice(0, 10) : '';
};

export default function GeneralInformation({ user, profile }: Props) {
  const { data, setData, patch, errors, processing, recentlySuccessful, isDirty, defaults } =
    useForm<FormData>({
      middle_name: profile.middle_name ?? '',
      birth_date: formatDate(profile.birth_date),
      phone: profile.phone ?? '',
      country: profile.country ?? '',
      region: profile.region ?? '',
      city: profile.city ?? '',
      career_start_date: formatDate(profile.career_start_date),
      bio: profile.bio ?? '',
    });

  const submit = (e: React.FormEvent) => {
    e.preventDefault();

    patch(route('professional-profile.update'), {
      preserveScroll: true,
      onSuccess: () => {
        defaults();
      },
    });
  };

  const fields: {
    key: Exclude<keyof FormData, 'bio'>;
    label: string;
    type?: string;
    placeholder?: string;
  }[] = [
    {
      key: 'middle_name',
      label: 'По батькові',
    },
    {
      key: 'birth_date',
      label: 'Дата народження',
      type: 'date',
    },
    {
      key: 'phone',
      label: 'Контактний телефон',
      type: 'tel',
      placeholder: '+380',
    },
    {
      key: 'career_start_date',
      label: 'Початок професійної діяльності',
      type: 'date',
    },
    {
      key: 'country',
      label: 'Країна',
    },
    {
      key: 'region',
      label: 'Область',
    },
    {
      key: 'city',
      label: 'Місто',
    },
  ];

  return (
    <form onSubmit={submit}>
      <div className="mb-6">
        <h2 className="text-lg font-bold text-slate-900">Загальна інформація</h2>

        <p className="mt-1 text-sm text-slate-500">
          Персональні дані та інформація про професійну діяльність
        </p>
      </div>

      <div className="grid grid-cols-1 gap-5 sm:grid-cols-2">
        {/* Имя */}
        <div>
          <label htmlFor="first_name" className={labelClass}>
            Ім’я
          </label>

          <input
            id="first_name"
            value={user.first_name}
            readOnly
            className={`${inputClass} cursor-default bg-slate-100 text-slate-500`}
          />
        </div>

        {/* Фамилия */}
        <div>
          <label htmlFor="last_name" className={labelClass}>
            Прізвище
          </label>

          <input
            id="last_name"
            value={user.last_name}
            readOnly
            className={`${inputClass} cursor-default bg-slate-100 text-slate-500`}
          />
        </div>

        {/* Редактируемые поля */}
        {fields.map((field) => (
          <div key={field.key}>
            <label htmlFor={field.key} className={labelClass}>
              {field.label}
            </label>

            <input
              id={field.key}
              name={field.key}
              type={field.type ?? 'text'}
              value={data[field.key]}
              placeholder={field.placeholder}
              onChange={(e) => setData(field.key, e.target.value)}
              className={`${inputClass} ${errors[field.key] ? 'border-rose-400' : ''}`}
            />

            {errors[field.key] && <p className="mt-1 text-xs text-rose-600">{errors[field.key]}</p>}
          </div>
        ))}

        {/* О себе */}
        <div className="sm:col-span-2">
          <label htmlFor="bio" className={labelClass}>
            Про себе
          </label>

          <textarea
            id="bio"
            rows={5}
            maxLength={5000}
            value={data.bio}
            onChange={(e) => setData('bio', e.target.value)}
            placeholder="Коротка інформація про професійну діяльність..."
            className={`${inputClass} resize-y ${errors.bio ? 'border-rose-400' : ''}`}
          />

          <div className="mt-1 flex justify-between">
            <p className="text-xs text-rose-600">{errors.bio}</p>

            <span className="text-xs text-slate-400">{data.bio.length} / 5000</span>
          </div>
        </div>
      </div>

      {/* Сохранение */}
      <div className="mt-6 flex flex-wrap items-center justify-end gap-4 border-t border-slate-100 pt-5">
        {recentlySuccessful && (
          <div role="status" className="flex items-center gap-2 text-sm text-emerald-600">
            <CheckCircle2 className="h-4 w-4" />
            Зміни збережено
          </div>
        )}

        <PrimaryButton disabled={processing || !isDirty} className="justify-center gap-2">
          <Save className="h-4 w-4" />

          {processing ? 'Збереження...' : 'Зберегти зміни'}
        </PrimaryButton>
      </div>
    </form>
  );
}
