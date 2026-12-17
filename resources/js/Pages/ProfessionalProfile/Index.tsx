import React, { useState } from 'react';
import { Head, usePage } from '@inertiajs/react';

import Header from '../../Components/Header/Header';
import Footer from '../../Components/Footer/Footer';

import {
  UserRound,
  GraduationCap,
  Stethoscope,
  Award,
  FolderOpen,
  Building2,
  Mail,
  ShieldCheck,
} from 'lucide-react';

import GeneralInformation from './Components/GeneralInformation';
import ProfessionalAvatar from './Components/ProfessionalAvatar';
import Education from './Components/Education';
import Qualifications from './Components/Qualifications';
import Certificates from './Components/Certificates';
import Documents from './Components/Documents';
import Invitations, { type ProfessionalInvitation } from './Components/Invitations';
import Clinics, { type ProfessionalClinic } from './Components/Clinics';
import Security from './Components/Security';

export type ProfessionalUser = {
  id: number;
  first_name: string;
  last_name: string;
  email: string;
  email_verified_at: string | null;
};
export type ProfessionalEducation = {
  id: number;
  professional_profile_id: number;
  institution: string;
  education_level: string | null;
  speciality: string | null;
  qualification: string | null;
  start_year: number | null;
  graduation_year: number | null;
  diploma_number: string | null;
  issued_at: string | null;
  notes: string | null;
  created_at: string;
  updated_at: string;
  attachments: any;
};
export type ProfessionalQualification = {
  id: number;
  professional_profile_id: number;
  speciality: string;
  specialization: string | null;
  qualification: string | null;
  category: string | null;
  institution: string | null;
  document_number: string | null;
  issued_at: string | null;
  valid_until: string | null;
  notes: string | null;
  created_at: string;
  updated_at: string;
  attachments: ProfessionalAttachment[];
};
export type ProfessionalCertificate = {
  id: number;
  professional_profile_id: number;
  title: string;
  event_type: string | null;
  organizer: string | null;
  certificate_number: string | null;
  start_date: string | null;
  end_date: string | null;
  issued_at: string | null;
  valid_until: string | null;
  bpr_points: string | null;
  duration_hours: string | null;
  notes: string | null;
  created_at: string;
  updated_at: string;
  attachments: ProfessionalAttachment[];
};

export type ProfessionalAttachment = {
  id: number;
  professional_profile_id: number;
  attachable_type: string;
  attachable_id: number;
  title: string | null;
  original_name: string;
  mime_type: string;
  size: number;
  created_at: string;
  updated_at: string;
};

export type ProfessionalDocument = {
  id: number;
  professional_profile_id: number;
  document_type: string;
  title: string;
  document_number: string | null;
  issued_by: string | null;
  issued_at: string | null;
  valid_until: string | null;
  notes: string | null;
  created_at: string;
  updated_at: string;
  attachments: ProfessionalAttachment[];
};

export type ProfessionalProfile = {
  id: number;
  user_id: number;
  middle_name: string | null;
  birth_date: string | null;
  avatar: string | null;
  phone: string | null;
  country: string | null;
  region: string | null;
  city: string | null;
  career_start_date: string | null;
  bio: string | null;
  educations: ProfessionalEducation[];
  attachments: ProfessionalAttachment[];
  qualifications: ProfessionalQualification[];
  certificates: ProfessionalCertificate[];
  documents: ProfessionalDocument[];
  invitations: ProfessionalInvitation[];
  pendingInvitationsCount: number;
  clinics: ProfessionalClinic[];
};

type Props = {
  user: ProfessionalUser;
  profile: ProfessionalProfile;
  invitations: ProfessionalInvitation[];
  pendingInvitationsCount: number;
  clinics: ProfessionalClinic[];
};

const TABS = [
  {
    key: 'general',
    label: 'Загальна інформація',
    icon: UserRound,
  },
  {
    key: 'security',
    label: 'Безпека та вхід',
    icon: ShieldCheck,
  },
  {
    key: 'education',
    label: 'Освіта та дипломи',
    icon: GraduationCap,
  },
  {
    key: 'qualifications',
    label: 'Кваліфікації',
    icon: Stethoscope,
  },
  {
    key: 'certificates',
    label: 'Сертифікати',
    icon: Award,
  },
  {
    key: 'documents',
    label: 'Документи',
    icon: FolderOpen,
  },
  {
    key: 'clinics',
    label: 'Мої клініки',
    icon: Building2,
  },
  {
    key: 'invitations',
    label: 'Запрошення',
    icon: Mail,
  },
] as const;

type TabKey = (typeof TABS)[number]['key'];

export default function Index({ user, profile, invitations, clinics }: Props) {
  const { auth } = usePage<any>().props;

  const [activeTab, setActiveTab] = useState<TabKey>('general');

  const initials = [user.first_name?.[0], user.last_name?.[0]]
    .filter(Boolean)
    .join('')
    .toUpperCase();

  const avatarUrl = profile.avatar
    ? `${route('professional-profile.avatar.show')}?v=${encodeURIComponent(profile.avatar)}`
    : null;

  const currentTab = TABS.find((tab) => tab.key === activeTab);

  return (
    <div className="flex min-h-screen flex-col bg-slate-50/50">
      <Head title="Професійний кабінет" />

      <Header auth={auth} professional={true} avatarUrl={avatarUrl} />

      <main className="mx-auto w-full  flex-1 px-4 pb-10 pt-24 sm:px-6 lg:px-8">
        {/* Заголовок */}
        <div className="mb-6">
          <h1 className="text-2xl font-bold tracking-tight text-slate-900">Професійний кабінет</h1>

          <p className="mt-1 text-sm text-slate-500">
            Управління професійною інформацією та документами
          </p>
        </div>

        {/* Карточка специалиста */}
        <div className="mb-6 rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
          <div className="flex items-center gap-5">
            <div className="flex h-20 w-20 shrink-0 items-center justify-center rounded-2xl bg-teal-50 text-2xl font-bold text-teal-700">
              <ProfessionalAvatar avatar={profile.avatar} initials={initials} />
            </div>

            <div className="min-w-0">
              <h2 className="text-xl font-bold text-slate-900">
                {user.first_name} {user.last_name}
              </h2>

              <p className="mt-1 break-all text-sm text-slate-500">{user.email}</p>

              {user.email_verified_at && (
                <div className="mt-2 flex items-center gap-1.5 text-xs font-medium text-emerald-600">
                  <ShieldCheck className="h-4 w-4" />
                  Email підтверджено
                </div>
              )}
            </div>
          </div>
        </div>

        {/* Основной кабинет */}
        <div className="grid grid-cols-1 items-start gap-6 lg:grid-cols-12">
          {/* Навигация */}
          <aside className="rounded-2xl border border-slate-200 bg-white p-2 shadow-sm lg:col-span-3">
            <nav className="flex gap-1 overflow-x-auto lg:flex-col">
              {TABS.map(({ key, label, icon: Icon }) => {
                const isActive = activeTab === key;

                return (
                  <button
                    key={key}
                    type="button"
                    onClick={() => setActiveTab(key)}
                    aria-current={isActive ? 'page' : undefined}
                    className={`flex shrink-0 items-center gap-3 rounded-xl px-3 py-3 text-left text-sm font-medium transition-colors ${
                      isActive
                        ? 'bg-teal-50 text-teal-700'
                        : 'text-slate-600 hover:bg-slate-50 hover:text-slate-900'
                    }`}
                  >
                    <Icon className="h-4 w-4 shrink-0" />
                    <span>{label}</span>
                  </button>
                );
              })}
            </nav>
          </aside>

          {/* Контент */}
          <section className="min-w-0 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm sm:p-7 lg:col-span-9">
            {activeTab === 'general' ? (
              <GeneralInformation user={user} profile={profile} />
            ) : activeTab === 'education' ? (
              <Education educations={profile.educations ?? []} />
            ) : activeTab === 'qualifications' ? (
              <Qualifications qualifications={profile.qualifications ?? []} />
            ) : activeTab === 'certificates' ? (
              <Certificates certificates={profile.certificates ?? []} />
            ) : activeTab === 'documents' ? (
              <Documents documents={profile.documents ?? []} />
            ) : activeTab === 'invitations' ? (
              <Invitations invitations={invitations} />
            ) : activeTab === 'clinics' ? (
              <Clinics clinics={clinics} />
            ) : activeTab === 'security' ? (
              <Security user={user} />
            ) : (
              <div className="flex min-h-[300px] flex-col items-center justify-center text-center">
                {currentTab && <currentTab.icon className="mb-4 h-10 w-10 text-slate-300" />}

                <h3 className="text-lg font-semibold text-slate-700">{currentTab?.label}</h3>

                <p className="mt-2 text-sm text-slate-400">Розділ у процесі наповнення</p>
              </div>
            )}
          </section>
        </div>
      </main>

      <Footer />
    </div>
  );
}
