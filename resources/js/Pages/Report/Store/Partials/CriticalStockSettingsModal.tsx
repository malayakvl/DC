import { useEffect, useRef, useState } from 'react';
import {
  Settings2,
  X,
  Save,
  RotateCcw,
  Info,
  Loader2,
} from 'lucide-react';

import type {
  StoreMaterialSettingRow,
  StoreMaterialSettingPayload,
} from '../Types';

interface Props {
  material: StoreMaterialSettingRow;
  unitName?: string | null;
  weightUnitName?: string | null;
  saving?: boolean;
  errors?: Record<string, string[]>;
  onClose: () => void;
  onSave: (payload: StoreMaterialSettingPayload) => void;
  onReset: () => void;
}

interface FormValues {
  min_qty: string;
  min_fact_qty: string;
  min_uses_left: string;
  is_monitored: boolean;
  analysis_days: string;
  lead_time_days: string;
  safety_days: string;
}

const MODE_LABELS = {
  automatic: 'Автоматичний',
  custom: 'Індивідуальний',
  excluded: 'Виключено з моніторингу',
};

const inputClass = `
  w-full h-10 px-3 rounded-lg
  border border-slate-200 bg-white
  text-sm text-slate-700
  focus:outline-none focus:ring-2
  focus:ring-teal-500/20 focus:border-teal-500
  disabled:bg-slate-50 disabled:opacity-60
`;

const labelClass = `
  block mb-1.5 text-xs font-medium text-slate-600
`;

const toInput = (
  value: number | string | null
): string => value === null ? '' : String(value);

const getInitialValues = (
  material: StoreMaterialSettingRow
): FormValues => ({
  min_qty: toInput(material.min_qty),
  min_fact_qty: toInput(material.min_fact_qty),

  min_uses_left: material.is_instrument
    ? toInput(material.min_uses_left)
    : '',

  is_monitored: material.is_monitored,
  analysis_days: String(material.analysis_days),
  lead_time_days: String(material.lead_time_days),
  safety_days: String(material.safety_days),
});

const nullableDecimal = (value: string): string | null =>
  value.trim() === '' ? null : value.trim();

export default function CriticalStockSettingsModal({
                                                     material,
                                                     unitName,
                                                     weightUnitName,
                                                     saving = false,
                                                     errors = {},
                                                     onClose,
                                                     onSave,
                                                     onReset,
                                                   }: Props) {
  const dialogRef = useRef<HTMLDialogElement>(null);

  const [values, setValues] = useState<FormValues>(
    () => getInitialValues(material)
  );

  const [localErrors, setLocalErrors] = useState<
    Record<string, string[]>
  >({});

  const [confirmReset, setConfirmReset] = useState(false);

  useEffect(() => {
    const dialog = dialogRef.current;

    if (dialog && !dialog.open) {
      dialog.showModal();
    }

    return () => {
      if (dialog?.open) {
        dialog.close();
      }
    };
  }, []);

  useEffect(() => {
    setValues(getInitialValues(material));
    setLocalErrors({});
    setConfirmReset(false);
  }, [material]);

  const updateField = <K extends keyof FormValues>(
    key: K,
    value: FormValues[K]
  ) => {
    if (saving) {
      return;
    }

    setValues((previous) => ({
      ...previous,
      [key]: value,
    }));

    setLocalErrors((previous) => {
      const next = { ...previous };
      delete next[key];
      return next;
    });

    setConfirmReset(false);
  };

  const fieldError = (key: string) => {
    const messages = localErrors[key] ?? errors[key];

    if (!messages?.length) {
      return null;
    }

    return (
      <div className="mt-1 text-xs text-red-600">
        {messages[0]}
      </div>
    );
  };

  // --------------------------------------------------
  // Validation
  // --------------------------------------------------

  const validate = (): boolean => {
    const nextErrors: Record<string, string[]> = {};

    const decimalFields = [
      'min_qty',
      'min_fact_qty',
      ...(material.is_instrument
        ? ['min_uses_left' as const]
        : []),
    ] as const;

    decimalFields.forEach((key) => {
      const value = values[key].trim();

      if (value === '') {
        return;
      }

      if (
        !/^\d+(?:\.\d{1,4})?$/.test(value) ||
        !Number.isFinite(Number(value)) ||
        Number(value) > 99999999.9999
      ) {
        nextErrors[key] = [
          'Введіть невід’ємне число з точністю до 4 знаків.',
        ];
      }
    });

    const dayFields = [
      {
        key: 'analysis_days',
        min: 1,
        max: 365,
      },
      {
        key: 'lead_time_days',
        min: 0,
        max: 365,
      },
      {
        key: 'safety_days',
        min: 0,
        max: 365,
      },
    ] as const;

    dayFields.forEach(({ key, min, max }) => {
      const value = values[key].trim();
      const number = Number(value);

      if (
        !/^\d+$/.test(value) ||
        !Number.isInteger(number) ||
        number < min ||
        number > max
      ) {
        nextErrors[key] = [
          `Введіть ціле число від ${min} до ${max}.`,
        ];
      }
    });

    setLocalErrors(nextErrors);

    return Object.keys(nextErrors).length === 0;
  };

  // --------------------------------------------------
  // Save
  // --------------------------------------------------

  const handleSubmit = (
    event: React.FormEvent<HTMLFormElement>
  ) => {
    event.preventDefault();

    if (saving || !validate()) {
      return;
    }

    onSave({
      store_id: material.store_id,
      material_id: material.material_id,

      min_qty: nullableDecimal(values.min_qty),
      min_fact_qty: nullableDecimal(values.min_fact_qty),

      min_uses_left: material.is_instrument
        ? nullableDecimal(values.min_uses_left)
        : null,

      is_monitored: values.is_monitored,

      analysis_days: Number(values.analysis_days),
      lead_time_days: Number(values.lead_time_days),
      safety_days: Number(values.safety_days),
    });
  };

  // --------------------------------------------------
  // Reset to automatic monitoring
  // --------------------------------------------------

  const handleReset = () => {
    if (saving || material.id === null) {
      return;
    }

    if (!confirmReset) {
      setConfirmReset(true);
      return;
    }

    onReset();
  };

  const handleClose = () => {
    if (!saving) {
      onClose();
    }
  };

  return (
    <dialog
      ref={dialogRef}
      aria-labelledby="monitoring-modal-title"
      onCancel={(event) => {
        event.preventDefault();
        handleClose();
      }}
      className="
        w-full max-w-2xl max-h-[90vh]
        p-0 rounded-2xl bg-white
        shadow-2xl overflow-y-auto
        backdrop:bg-slate-900/40
      "
    >
      <form
        onSubmit={handleSubmit}
        noValidate
        aria-busy={saving}
      >
        {/* Header */}

        <div
          className="flex items-start justify-between
                     gap-4 p-5 border-b border-slate-200"
        >
          <div className="flex items-start gap-3">
            <div
              className="flex items-center justify-center
                         w-11 h-11 rounded-xl
                         bg-teal-50 text-teal-700 shrink-0"
            >
              <Settings2 className="w-5 h-5" />
            </div>

            <div>
              <h2
                id="monitoring-modal-title"
                className="text-base font-semibold text-slate-800"
              >
                Налаштування моніторингу
              </h2>

              <div className="mt-1 text-sm text-slate-600">
                {material.material_name}
              </div>

              <div className="mt-1 text-xs text-slate-400">
                Поточний режим:{' '}
                {MODE_LABELS[material.monitoring_mode]}
              </div>
            </div>
          </div>

          <button
            type="button"
            disabled={saving}
            onClick={handleClose}
            aria-label="Закрити"
            className="p-2 rounded-lg text-slate-400
                       hover:bg-slate-100 hover:text-slate-700
                       disabled:opacity-50"
          >
            <X className="w-5 h-5" />
          </button>
        </div>

        {/* Body */}

        <fieldset
          disabled={saving}
          className="p-5 space-y-6 min-w-0"
        >
          {/* Monitoring switch */}

          <label
            className="flex items-center justify-between
                       gap-4 p-4 rounded-xl
                       border border-slate-200"
          >
            <div>
              <div className="text-sm font-medium text-slate-700">
                Контролювати залишки
              </div>

              <div className="mt-1 text-xs text-slate-500">
                Включати матеріал до звіту критичних залишків
              </div>
            </div>

            <div className="relative shrink-0">
              <input
                type="checkbox"
                role="switch"
                className="peer sr-only"
                checked={values.is_monitored}
                onChange={(event) =>
                  updateField(
                    'is_monitored',
                    event.target.checked
                  )
                }
              />

              <div
                className="w-11 h-6 rounded-full
                           bg-slate-300 transition-colors
                           peer-checked:bg-teal-600
                           peer-focus-visible:ring-2
                           peer-focus-visible:ring-teal-500"
              />

              <div
                className="absolute top-1 left-1
                           w-4 h-4 rounded-full bg-white
                           shadow-sm transition-transform
                           peer-checked:translate-x-5"
              />
            </div>
          </label>

          {fieldError('is_monitored')}

          {/* Minimum thresholds */}

          <section className="space-y-3">
            <h3 className="text-sm font-semibold text-slate-700">
              Мінімальні залишки
            </h3>

            <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
              <div>
                <label
                  htmlFor="monitoring-min-qty"
                  className={labelClass}
                >
                  Мінімальна кількість
                  {unitName ? ` (${unitName})` : ''}
                </label>

                <input
                  id="monitoring-min-qty"
                  type="number"
                  min="0"
                  step="0.0001"
                  max="99999999.9999"
                  placeholder="Не встановлено"
                  className={inputClass}
                  value={values.min_qty}
                  onChange={(event) =>
                    updateField('min_qty', event.target.value)
                  }
                />

                {fieldError('min_qty')}
              </div>

              <div>
                <label
                  htmlFor="monitoring-min-fact-qty"
                  className={labelClass}
                >
                  Мінімальна фактична кількість
                  {weightUnitName
                    ? ` (${weightUnitName})`
                    : ''}
                </label>

                <input
                  id="monitoring-min-fact-qty"
                  type="number"
                  min="0"
                  step="0.0001"
                  max="99999999.9999"
                  placeholder="Не встановлено"
                  className={inputClass}
                  value={values.min_fact_qty}
                  onChange={(event) =>
                    updateField(
                      'min_fact_qty',
                      event.target.value
                    )
                  }
                />

                {fieldError('min_fact_qty')}
              </div>

              {material.is_instrument && (
                <div className="sm:col-span-2">
                  <label
                    htmlFor="monitoring-min-uses"
                    className={labelClass}
                  >
                    Мінімальний залишок ресурсу
                    (використань)
                  </label>

                  <input
                    id="monitoring-min-uses"
                    type="number"
                    min="0"
                    step="0.0001"
                    max="99999999.9999"
                    placeholder="Не встановлено"
                    className={inputClass}
                    value={values.min_uses_left}
                    onChange={(event) =>
                      updateField(
                        'min_uses_left',
                        event.target.value
                      )
                    }
                  />

                  {fieldError('min_uses_left')}
                </div>
              )}
            </div>

            <div
              className="flex items-start gap-2
                         text-xs text-slate-500"
            >
              <Info className="w-4 h-4 shrink-0" />

              <span>
                Порожнє поле означає, що мінімальний
                залишок не встановлено. Нуль є допустимим
                значенням.
              </span>
            </div>
          </section>

          {/* Forecast parameters */}

          <section className="space-y-3">
            <h3 className="text-sm font-semibold text-slate-700">
              Параметри прогнозування
            </h3>

            <div className="grid grid-cols-1 sm:grid-cols-3 gap-4">
              {[
                {
                  key: 'analysis_days',
                  label: 'Період аналізу',
                  description: 'Період розрахунку середньої витрати',
                  min: 1,
                },
                {
                  key: 'lead_time_days',
                  label: 'Термін постачання',
                  description: 'Очікування надходження замовлення',
                  min: 0,
                },
                {
                  key: 'safety_days',
                  label: 'Страховий запас',
                  description: 'Додатковий резерв часу',
                  min: 0,
                },
              ].map((field) => {
                const key = field.key as
                  | 'analysis_days'
                  | 'lead_time_days'
                  | 'safety_days';

                return (
                  <div key={key}>
                    <label
                      htmlFor={`monitoring-${key}`}
                      className={labelClass}
                    >
                      {field.label}, дн.
                    </label>

                    <input
                      id={`monitoring-${key}`}
                      type="number"
                      min={field.min}
                      max={365}
                      step={1}
                      className={inputClass}
                      value={values[key]}
                      onChange={(event) =>
                        updateField(key, event.target.value)
                      }
                    />

                    <div className="mt-1 text-xs text-slate-400">
                      {field.description}
                    </div>

                    {fieldError(key)}
                  </div>
                );
              })}
            </div>
          </section>

          {/* General API errors */}

          {[
            'general',
            'store_id',
            'material_id',
          ].some((key) => errors[key]?.length) && (
            <div
              role="alert"
              className="rounded-lg border border-red-200
                         bg-red-50 p-3"
            >
              {[
                'general',
                'store_id',
                'material_id',
              ].map((key) => (
                <div key={key}>
                  {fieldError(key)}
                </div>
              ))}
            </div>
          )}

          {/* Reset confirmation */}

          {confirmReset && (
            <div
              role="alert"
              className="rounded-lg border border-amber-200
                         bg-amber-50 p-3 space-y-2"
            >
              <div className="text-sm font-medium text-amber-800">
                Скинути індивідуальні налаштування?
              </div>

              <div className="text-xs text-amber-700">
                Мінімальні залишки буде видалено.
                Моніторинг буде увімкнено зі стандартними
                параметрами: 30 / 7 / 3 днів.
              </div>

              <button
                type="button"
                onClick={() => setConfirmReset(false)}
                className="text-xs font-medium text-amber-800
                           underline"
              >
                Не скидати
              </button>
            </div>
          )}
        </fieldset>

        {/* Footer */}

        <div
          className="flex flex-wrap items-center
                     justify-between gap-3 p-5
                     border-t border-slate-200"
        >
          {material.id !== null ? (
            <button
              type="button"
              disabled={saving}
              onClick={handleReset}
              className="inline-flex items-center gap-2
                         px-3 py-2 rounded-lg text-xs
                         font-medium text-slate-600
                         hover:bg-slate-100
                         disabled:opacity-50"
            >
              <RotateCcw className="w-4 h-4" />

              {confirmReset
                ? 'Підтвердити скидання'
                : 'Автоматичні налаштування'}
            </button>
          ) : (
            <span />
          )}

          <div className="flex items-center gap-2">
            <button
              type="button"
              disabled={saving}
              onClick={handleClose}
              className="h-10 px-4 rounded-lg
                         border border-slate-200
                         text-sm text-slate-600
                         hover:bg-slate-50
                         disabled:opacity-50"
            >
              Скасувати
            </button>

            <button
              type="submit"
              disabled={saving}
              className="inline-flex items-center gap-2
                         h-10 px-4 rounded-lg
                         bg-teal-600 text-white
                         text-sm font-medium
                         hover:bg-teal-700
                         disabled:opacity-50"
            >
              {saving ? (
                <Loader2 className="w-4 h-4 animate-spin" />
              ) : (
                <Save className="w-4 h-4" />
              )}

              {saving ? 'Збереження...' : 'Зберегти'}
            </button>
          </div>
        </div>
      </form>
    </dialog>
  );
}