import React, { useMemo } from 'react';
import { useSelector } from 'react-redux';
import {
  schedulerViewSelector,
  schedulerStatusSelector,
  schedulerBaseDateSelector,
  schedulerCabinetFilterSelector,
  schedulerDoctorFilterSelector,
  viewScheduleSelector,
} from '../../../Redux/Scheduler/selectors';
import {
  setScheduleCabinetFilterAction,
  setScheduleDoctorFilterAction,
  setScheduleStatusFilterAction,
  setTypeViewAction,
} from '../../../Redux/Scheduler/index';
import { appLangSelector } from '@/Redux/Layout/selectors';
import getDays from '@/lib/calendarFunctions';
import { addDays, format, parseISO } from 'date-fns';
import { setCalendarDateAction, fetchPeriodEventsAction } from '../../../Redux/Scheduler/index';
import { useAppDispatch } from '@/hooks';
import { LucideCircleArrowLeft, LucideCircleArrowRight, CalendarFoldIcon, ArrowDown } from 'lucide-react';

interface SchedulerToolbarProps {
  onNewAppointment?: () => void;
  cabinetsData: any[];
  statusesData: any[];
  customerData: any[];
  allowViewSwitch?: boolean;
  grouppedOptions: any[];
}

export const SchedulerToolbar: React.FC<SchedulerToolbarProps> = ({
  cabinetsData,
  statusesData,
  customerData,
  onNewAppointment,
  allowViewSwitch = true,
  grouppedOptions,
}) => {
  const appLang = useSelector(appLangSelector);
  const viewMode = useSelector(schedulerViewSelector);
  const baseCalendarDate = useSelector(schedulerBaseDateSelector);
  const cabinetFilterId = useSelector(schedulerCabinetFilterSelector);
  const doctorFilterId = useSelector(schedulerDoctorFilterSelector);
  const statusFilter = useSelector(schedulerStatusSelector);
  const dispatch = useAppDispatch();
  const tab = useSelector(viewScheduleSelector);
  const tabStaff = 'roles.doctor';

  const dayStep = viewMode === 'day' ? 1 : 3;
  console.log(tab);
  const goToDate = (newDate: string) => {
    const dateTo = format(addDays(parseISO(newDate), dayStep - 1), 'yyyy-MM-dd');
    dispatch(setCalendarDateAction(newDate));
    dispatch(fetchPeriodEventsAction(newDate, dateTo));
  };

  // Динамически получаем дни для текущего периода
  const days = useMemo(() => {
    return getDays(baseCalendarDate, dayStep, appLang);
  }, [dayStep, baseCalendarDate, appLang]);

  // Красивый текст периода между стрелочками
  const periodLabel = useMemo(() => {
    if (!days || days.length === 0) return '';
    const first = days[0].label;
    const last = days[days.length - 1].label;
    return days.length > 1 ? `${first} — ${last}` : first;
  }, [days]);

  return (
    <div>
      <div className="bg-white rounded-2xl border border-slate-200/90 shadow-sm p-3.5 flex flex-col gap-3">
        <div className="flex flex-wrap items-center justify-between gap-3 pb-3 border-b border-slate-100">
          {/* Левая часть: Кнопка "Сьогодні" + Блок навигации периодом со стрелочками */}
          <div className="flex flex-wrap items-center gap-3">
            {/* Кнопка сброса на сегодняшний день */}
            <button
              onClick={() => goToDate(format(new Date(), 'yyyy-MM-dd'))}
              className="px-3 py-1.5 bg-slate-100 hover:bg-slate-200 text-slate-800 font-semibold text-xs rounded-lg transition-colors shadow-sm"
              type="button"
            >
              Сьогодні
            </button>

            {/* Единый блок: Стрелка назад -> Текст периода -> Стрелка вперед */}
            <div className="flex items-center bg-slate-50 border border-slate-200 rounded-lg p-1 gap-2">
              <button
                onClick={() => {
                  const newDate = format(
                    addDays(parseISO(baseCalendarDate), -dayStep),
                    'yyyy-MM-dd'
                  );
                  goToDate(newDate);
                }}
                className="p-1 hover:bg-white rounded text-slate-600 hover:text-slate-900 transition-colors shadow-none hover:shadow-sm"
                title="Попередній період"
                type="button"
              >
                <LucideCircleArrowLeft className={`w-4 h-4`} />
              </button>

              <div className="flex items-center gap-1.5 px-2">
                <span className="material-symbols-outlined text-primary text-[18px]">
                  <CalendarFoldIcon className={`w-4 h-4`} />
                </span>
                <span className="font-bold text-xs text-slate-900 tracking-tight whitespace-nowrap">
                  {periodLabel}
                </span>
              </div>

              <button
                onClick={() => {
                  const newDate = format(
                    addDays(parseISO(baseCalendarDate), dayStep),
                    'yyyy-MM-dd'
                  );
                  goToDate(newDate);
                }}
                className="p-1 hover:bg-white rounded text-slate-600 hover:text-slate-900 transition-colors shadow-none hover:shadow-sm"
                title="Наступний період"
                type="button"
              >
                <LucideCircleArrowRight className={`w-4 h-4`} />
              </button>
            </div>
            {/* Центральная часть: Фильтры (Кабинеты, Врачи, Статусы) */}
            <div className="flex flex-wrap items-center gap-2.5">
              {/* Cabinet Filter */}
              <div className="relative">
                <select
                  value={cabinetFilterId}
                  onChange={(event) => dispatch(setScheduleCabinetFilterAction(event.target.value))}
                  className="appearance-none bg-slate-50 border border-slate-200 hover:border-slate-300 text-slate-800 text-xs font-medium pl-3 pr-8 py-2 rounded-lg focus:bg-white focus:border-primary focus:ring-1 focus:ring-primary outline-none transition-all cursor-pointer"
                >
                  <option value="">Всі кабінети</option>
                  {cabinetsData?.map((cabinet) => (
                    <option key={cabinet.id} value={cabinet.id}>
                      {cabinet.name}
                    </option>
                  ))}
                </select>
              </div>

              {/* Doctor Filter */}
              <div className="relative">
                <select
                  value={doctorFilterId}
                  onChange={(event) => dispatch(setScheduleDoctorFilterAction(event.target.value))}
                  className="appearance-none bg-slate-50 border border-slate-200 hover:border-slate-300 text-slate-800 text-xs font-medium pl-3 pr-8 py-2 rounded-lg focus:bg-white focus:border-primary focus:ring-1 focus:ring-primary outline-none transition-all cursor-pointer"
                >
                  <option value="">Всі лікарі ({customerData?.length || 0})</option>
                  {customerData?.map((customer) => (
                    <option key={customer.id} value={customer.id}>
                      {customer.name}
                    </option>
                  ))}
                </select>
              </div>

              {/* Status Filter */}
              <div className="relative">
                <select
                  value={statusFilter}
                  onChange={(event) => dispatch(setScheduleStatusFilterAction(event.target.value))}
                  className="appearance-none bg-slate-50 border border-slate-200 hover:border-slate-300 text-slate-800 text-xs font-medium pl-3 pr-8 py-2 rounded-lg focus:bg-white focus:border-primary focus:ring-1 focus:ring-primary outline-none transition-all cursor-pointer"
                >
                  <option value="">Всі статуси</option>
                  {statusesData &&
                    statusesData.map((status) => (
                      <option key={status.id} value={status.name}>
                        {status.name}
                      </option>
                    ))}
                </select>
              </div>
            </div>
          </div>

          {/* Правая часть: Переключатель вида (День / 3 дня) и кнопка создания */}
          <div className="flex items-center gap-3">
            {allowViewSwitch && (
              <div className="inline-flex bg-slate-100 p-1 rounded-lg">
                <button
                  onClick={() => dispatch(setTypeViewAction('day'))}
                  className={`px-3 py-1 text-xs font-bold rounded transition-colors whitespace-nowrap ${viewMode === 'day' ? 'bg-white text-primary shadow-sm' : 'text-slate-600 hover:text-slate-900'}`}
                  type="button"
                >
                  День
                </button>
                <button
                  onClick={() => dispatch(setTypeViewAction('3days'))}
                  className={`px-3 py-1 text-xs font-medium rounded transition-colors whitespace-nowrap ${viewMode === '3days' ? 'bg-white text-primary shadow-sm' : 'text-slate-600 hover:text-slate-900'}`}
                  type="button"
                >
                  3 дні
                </button>
              </div>
            )}
          </div>
        </div>
        <div className="flex items-center justify-between">
          <div className="inline-flex p-1 bg-slate-100/80 rounded-xl border border-slate-200/90 gap-1">
            {grouppedOptions.map((group: any) => {
              // Приклад перевірки: якщо це CEO, можна залишити тільки тих, у кого є прапорць участі в розкладі
              const activeOptions = group.options.filter((person: any) => {
                if (group.label === 'roles.ceo') {
                  return person.is_in_schedule; // або ваша умова галочки
                }
                return true; // доктори, асистенти, медсестри завжди доступні в табах
              });

              if (activeOptions.length === 0) return null; // Якщо нікого немає — таб не показуємо
              const isActive = tabStaff === group.label;

              return (
                <button
                  key={group.label}
                  onClick={() => {
                    // Тут диспатчимо зміну таба в Redux або локальний стейт
                    // наприклад: dispatch(setViewSchedule(group.label))
                  }}
                  className={`roles-tab ${isActive ? 'active' : ''}`}
                >
                  {/* Можна витягнути локалізовану назву через msg.get(group.label) або захардкодити мапу */}
                  {group.label === 'roles.doctor' && 'Лікарі'}
                  {group.label === 'roles.ceo' && 'CEO'}
                  {group.label === 'roles.assistant' && 'Асистенти'}
                  {group.label === 'roles.nurse' && 'Медсестри'}
                  <span>{activeOptions.length}</span>
                </button>
              );
            })}
          </div>
        </div>
        {/* ПАНЕЛЬ ТАБІВ РОЛЕЙ */}
      </div>
      <div
        className="bg-white rounded-xl border border-slate-200/90 shadow-xs px-4 py-2.5 flex items-center justify-between gap-3 overflow-x-auto text-xs select-none mt-3"
        data-purpose="status-legend-bar"
      >
        <div className="flex items-center gap-2 shrink-0">
          <div className="flex items-center gap-1.5 text-slate-500 font-semibold text-[11px] uppercase tracking-wider pr-1">
            <svg
              className="w-3.5 h-3.5 text-slate-400"
              fill="none"
              stroke="currentColor"
              viewBox="0 0 24 24"
            >
              <path
                strokeLinecap="round"
                strokeLinejoin="round"
                strokeWidth="2"
                d="M3 4a1 1 0 011-1h16a1 1 0 011 1v2.586a1 1 0 01-.293.707l-6.414 6.414a1 1 0 00-.293.707V17l-4 4v-6.586a1 1 0 00-.293-.707L3.293 7.293A1 1 0 013 6.586V4z"
              ></path>
            </svg>
            <span>Статуси:</span>
          </div>
          <button
            type="button"
            className="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-teal-850 text-white font-semibold shadow-xs hover:bg-teal-900 transition-colors"
          >
            <span className="w-1.5 h-1.5 rounded-full bg-emerald-300"></span>
            <span>Всі</span>
            <span className="text-[10px] font-bold px-1.5 py-0.2 rounded bg-teal-700/80 text-teal-100">
              18
            </span>
          </button>
          <button
            type="button"
            className="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-slate-50 hover:bg-slate-100 text-slate-700 font-medium border border-slate-200 transition-colors"
          >
            <span className="w-2 h-2 rounded-full bg-emerald-500"></span>
            <span>Підтверджено</span>
            <span className="text-[10px] font-bold text-slate-500 bg-slate-200/70 px-1.5 py-0.2 rounded">
              6
            </span>
          </button>
          <button
            type="button"
            className="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-slate-50 hover:bg-slate-100 text-slate-700 font-medium border border-slate-200 transition-colors"
          >
            <span className="w-2 h-2 rounded-full bg-sky-500"></span>
            <span>В клініці</span>
            <span className="text-[10px] font-bold text-slate-500 bg-slate-200/70 px-1.5 py-0.2 rounded">
              3
            </span>
          </button>
          <button
            type="button"
            className="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-slate-50 hover:bg-slate-100 text-slate-700 font-medium border border-slate-200 transition-colors"
          >
            <span className="w-2 h-2 rounded-full bg-amber-500"></span>
            <span>В кабінеті</span>
            <span className="text-[10px] font-bold text-slate-500 bg-slate-200/70 px-1.5 py-0.2 rounded">
              4
            </span>
          </button>
          <button
            type="button"
            className="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-slate-50 hover:bg-slate-100 text-slate-700 font-medium border border-slate-200 transition-colors"
          >
            <span className="w-2 h-2 rounded-full bg-teal-600"></span>
            <span>Завершено</span>
            <span className="text-[10px] font-bold text-slate-500 bg-slate-200/70 px-1.5 py-0.2 rounded">
              2
            </span>
          </button>
          <button
            type="button"
            className="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-slate-50 hover:bg-slate-100 text-slate-700 font-medium border border-slate-200 transition-colors"
          >
            <span className="w-2 h-2 rounded-full bg-indigo-500"></span>
            <span>Заплановано</span>
            <span className="text-[10px] font-bold text-slate-500 bg-slate-200/70 px-1.5 py-0.2 rounded">
              2
            </span>
          </button>
          <button
            type="button"
            className="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-slate-50 hover:bg-slate-100 text-slate-700 font-medium border border-slate-200 transition-colors"
          >
            <span className="w-2 h-2 rounded-full bg-[#f97316]"></span>
            <span>Спізнюється</span>
            <span className="text-[10px] font-bold text-slate-500 bg-slate-200/70 px-1.5 py-0.2 rounded">
              1
            </span>
          </button>
          <button
            type="button"
            className="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-slate-50 hover:bg-slate-100 text-slate-500 font-medium border border-slate-200 transition-colors"
          >
            <span className="w-2 h-2 rounded-full bg-rose-500"></span>
            <span>Скасовано / Не з'явився</span>
            <span className="text-[10px] font-bold text-slate-400 bg-slate-200/70 px-1.5 py-0.2 rounded">
              0
            </span>
          </button>
        </div>
        <div className="hidden xl:flex items-center gap-3 text-slate-400 text-xs shrink-0 pl-2 border-l border-slate-200">
          <span className="flex items-center gap-1.5 text-[11px] font-medium">
            <span className="w-2 h-2 rounded-full bg-emerald-500 ring-2 ring-emerald-100"></span>{' '}
            онлайн синхронізація
          </span>
        </div>
      </div>
    </div>
  );
};
