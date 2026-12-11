import React from 'react';
import { Building2, CalendarDays, Clock } from 'lucide-react';

export interface ProfessionalClinic {
  id: number;
  name: string;
  joined_at: string | null;
}

interface Props {
  clinics: ProfessionalClinic[];
}

const Clinics = ({ clinics = [] }: Props) => {
  const formatDate = (date: string | null) => {
    if (!date) return '—';

    return date.slice(0, 10).split('-').reverse().join('.');
  };

  return (
    <div className="space-y-6">
      <div>
        <h2 className="text-xl font-semibold text-slate-800">Мої клініки</h2>

        <p className="mt-1 text-sm text-slate-500">Клініки, з якими ви співпрацюєте</p>
      </div>

      {clinics.length === 0 ? (
        <div
          className="rounded-xl border border-dashed
                        border-slate-300 p-10 text-center"
        >
          <Building2
            className="mx-auto mb-3 h-10 w-10
                                text-slate-300"
          />

          <h3 className="font-medium text-slate-700">У вас поки немає клінік</h3>

          <p className="mt-2 text-sm text-slate-500">
            Після прийняття запрошення клініка з'явиться у цьому розділі.
          </p>
        </div>
      ) : (
        <div className="grid grid-cols-1 gap-4 xl:grid-cols-2">
          {clinics.map((clinic) => (
            <div
              key={clinic.id}
              className="rounded-xl border border-slate-200
                         bg-white p-5"
            >
              <div className="flex items-center gap-4">
                <div
                  className="flex h-12 w-12 shrink-0
                                items-center justify-center
                                rounded-xl bg-teal-50 text-teal-600"
                >
                  <Building2 className="h-6 w-6" />
                </div>

                <div className="min-w-0">
                  <h3 className="font-semibold text-slate-800">{clinic.name}</h3>

                  <div
                    className="mt-1 flex items-center gap-2
                                  text-xs text-slate-500"
                  >
                    <CalendarDays className="h-3.5 w-3.5" />
                    Співпраця з {formatDate(clinic.joined_at)}
                  </div>
                </div>
              </div>

              <div
                className="mt-5 flex items-center gap-3
                              rounded-lg bg-slate-50 p-3"
              >
                <Clock
                  className="h-4 w-4 shrink-0
                                  text-slate-400"
                />

                <span className="text-sm text-slate-500">Налаштування доступу до клініки</span>
              </div>
            </div>
          ))}
        </div>
      )}
    </div>
  );
};

export default Clinics;
