import React from 'react';
import {
  Building2,
  CalendarDays,
  Clock,
  MapPin,
  Crown,
  ArrowRight,
  ShieldCheck,
  UsersRound,
} from 'lucide-react';
import { router } from '@inertiajs/react';

export interface ProfessionalFilial {
  id: number;
  name: string;
  address: string | null;
  start_at: string | null;
  end_at: string | null;
  role_id: number;
  role_name: string;
}

export interface ProfessionalClinic {
  id: number;
  name: string;
  joined_at: string | null;
  license: string | null;
  is_owner: boolean;
  has_access: boolean;
  filials: ProfessionalFilial[];
}

interface Props {
  clinics: ProfessionalClinic[];
}

const formatDate = (date: string | null) =>
  date ? date.slice(0, 10).split('-').reverse().join('.') : '—';

const formatTime = (time: string | null) => (time ? time.slice(0, 5) : '—');

const Clinics = ({ clinics = [] }: Props) => {
  const [processing, setProcessing] = React.useState(false);

  const handleEnterFilial = (clinicId: number, filialId: number) => {
    if (processing) return;

    setProcessing(true);

    router.post(
      route('filial.enter'),
      {
        clinicId,
        filialId,
      },
      {
        onFinish: () => setProcessing(false),
      }
    );
  };

  return (
    <div className="space-y-6">
      <div className="flex flex-wrap items-center justify-between gap-4">
        <div>
          <h2 className="text-xl font-semibold text-slate-800">Мої клініки</h2>
          <p className="mt-1 text-sm text-slate-500">Клініки, з якими ви співпрацюєте</p>
        </div>
        <div className="flex items-center gap-3 rounded-xl border border-slate-200 bg-white px-4 py-2.5">
          <Building2 className="h-5 w-5 text-teal-600" />
          <div>
            <div className="text-lg font-bold leading-none text-slate-800">{clinics.length}</div>
            <div className="mt-1 text-xs text-slate-500">Клініки</div>
          </div>
        </div>
      </div>

      {clinics.length === 0 ? (
        <div className="rounded-xl border border-dashed border-slate-300 p-10 text-center">
          <Building2 className="mx-auto mb-3 h-10 w-10 text-slate-300" />
          <h3 className="font-medium text-slate-700">У вас поки немає клінік</h3>
          <p className="mt-2 text-sm text-slate-500">
            Після прийняття запрошення клініка з'явиться у цьому розділі.
          </p>
        </div>
      ) : (
        <div className="space-y-5">
          {clinics.map((clinic) => {
            const filials = clinic.filials ?? [];
            return (
              <section
                key={clinic.id}
                className="overflow-hidden rounded-3xl border border-teal-500/20 bg-white shadow-sm"
              >
                <div className="grid grid-cols-1 divide-y divide-slate-100 xl:grid-cols-12 xl:divide-x xl:divide-y-0">
                  <div className="min-w-0 bg-gradient-to-br from-white via-white to-slate-50/70 p-5 sm:p-6 xl:col-span-5">
                    <div className="flex items-start gap-3">
                      <div className="flex h-12 w-12 shrink-0 items-center justify-center rounded-xl border border-teal-100 bg-teal-50 text-teal-600">
                        <Building2 className="h-6 w-6" />
                      </div>
                      <div className="min-w-0">
                        <h3 className="break-words text-xl font-bold tracking-tight text-slate-900">
                          {clinic.name}
                        </h3>
                        <div className="mt-2 inline-flex items-center gap-1.5 rounded-full border border-slate-200 bg-white px-2.5 py-1 text-xs font-medium text-slate-600">
                          {clinic.is_owner ? (
                            <Crown className="h-3.5 w-3.5 text-amber-600" />
                          ) : (
                            <UsersRound className="h-3.5 w-3.5 text-teal-600" />
                          )}
                          {clinic.is_owner ? 'Власник клініки' : 'Співробітник клініки'}
                        </div>
                      </div>
                    </div>
                    <div className="mt-5 flex flex-wrap gap-2 text-xs text-slate-500">
                      <span className="rounded-md bg-slate-100 px-2.5 py-1">ID: {clinic.id}</span>
                      <span className="break-all rounded-md bg-slate-100 px-2.5 py-1">
                        Ліцензія: {clinic.license || 'Не вказано'}
                      </span>
                    </div>
                    <div className="my-5 border-t border-slate-100" />
                    <div className="grid grid-cols-2 gap-3">
                      <div className="rounded-xl border border-slate-100 bg-white p-3 shadow-sm">
                        <div className="flex items-center gap-2 text-xs text-slate-500">
                          <Building2 className="h-4 w-4 shrink-0 text-orange-500" />
                          Доступні філії
                        </div>
                        <div className="mt-2 text-lg font-bold text-slate-800">
                          {filials.length}
                        </div>
                      </div>
                      <div className="rounded-xl border border-slate-100 bg-white p-3 shadow-sm">
                        <div className="flex items-center gap-2 text-xs text-slate-500">
                          <CalendarDays className="h-4 w-4 shrink-0 text-orange-500" />
                          Співпраця з
                        </div>
                        <div className="mt-2 text-sm font-bold text-slate-800">
                          {formatDate(clinic.joined_at)}
                        </div>
                      </div>
                    </div>
                  </div>
                  <div className="min-w-0 p-5 sm:p-6 xl:col-span-7">
                    <div className="mb-4 flex flex-wrap items-center justify-between gap-2">
                      <span className="text-xs font-bold uppercase tracking-wider text-slate-400">
                        Оберіть філію
                      </span>
                      <span className="text-xs text-slate-500">Доступно: {filials.length}</span>
                    </div>
                    {!clinic.has_access || filials.length === 0 ? (
                      <div className="flex items-start gap-3 rounded-xl border border-slate-200 bg-slate-50 p-4">
                        <Clock className="mt-0.5 h-5 w-5 shrink-0 text-slate-400" />
                        <div>
                          <h4 className="text-sm font-semibold text-slate-700">
                            Очікується налаштування доступу
                          </h4>
                          <p className="mt-1 text-xs leading-relaxed text-slate-500">
                            Для входу до робочого кабінету необхідно призначити філію та роль.
                          </p>
                        </div>
                      </div>
                    ) : (
                      <div className="space-y-3.5">
                        {filials.map((filial) => (
                          <div
                            key={`${filial.id}-${filial.role_id}`}
                            className="group flex flex-col justify-between gap-4 rounded-2xl border border-slate-200 bg-white p-4 shadow-sm transition-colors hover:border-teal-500/60 hover:bg-teal-50/20 2xl:flex-row 2xl:items-center"
                          >
                            <div className="flex min-w-0 items-start gap-3">
                              <div className="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl border border-teal-200 bg-teal-50 text-teal-600">
                                <Building2 className="h-5 w-5" />
                              </div>
                              <div className="min-w-0 space-y-1.5">
                                <h4 className="break-words text-base font-bold text-slate-900">
                                  {filial.name}
                                </h4>
                                <div className="flex items-center gap-1.5 text-xs text-slate-500">
                                  <Clock className="h-3.5 w-3.5 shrink-0" />
                                  {formatTime(filial.start_at)} – {formatTime(filial.end_at)}
                                </div>
                                {filial.address && (
                                  <div className="flex items-start gap-1.5 text-xs text-slate-500">
                                    <MapPin className="h-3.5 w-3.5 shrink-0" />
                                    <span className="break-words">{filial.address}</span>
                                  </div>
                                )}
                                <span className="inline-flex items-center gap-1.5 rounded-md border border-orange-200 bg-orange-50 px-2 py-0.5 text-xs font-semibold text-orange-700">
                                  <ShieldCheck className="h-3.5 w-3.5" />
                                  Роль: {filial.role_name}
                                </span>
                              </div>
                            </div>
                            <button
                              type="button"
                              disabled={processing}
                              onClick={() => handleEnterFilial(clinic.id, filial.id)}
                              className="inline-flex shrink-0 items-center justify-center gap-2
                                rounded-xl bg-gradient-to-r from-teal-600 to-teal-500
                                px-4 py-2.5 text-sm font-semibold text-white
                                transition-all hover:shadow-md hover:brightness-110
                                disabled:cursor-not-allowed disabled:opacity-60"
                            >
                              Увійти в кабінет
                              <ArrowRight className="h-4 w-4" />
                            </button>
                          </div>
                        ))}
                      </div>
                    )}
                  </div>
                </div>
              </section>
            );
          })}
        </div>
      )}
    </div>
  );
};

export default Clinics;
