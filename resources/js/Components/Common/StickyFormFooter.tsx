import React from 'react';
import { Link } from '@inertiajs/react';
import { Transition } from '@headlessui/react';
import PrimaryButton from '../Form/PrimaryButton'; // Проверьте правильность пути к вашей кнопке
import { SaveIcon, LoaderPinwheel, LucideCircleCheck } from 'lucide-react';

export default function StickyFormFooter({
  backUrl,
  backLabel = 'Повернутись',
  saveLabel = 'Зберегти',
  processingLabel = 'Збереження...',
  successMessage = 'Збережено успішно!',
  processing = false,
  recentlySuccessful = false,
  onSave, // Опционально, если кнопка должна делать что-то кроме submit
}: {
  backUrl: string;
  backLabel: string;
  saveLabel: string;
  processingLabel: string;
  successMessage: string;
  processing: boolean;
  recentlySuccessful: boolean;
  onSave: any;
}) {
  return (
    <div className="bg-white rounded-xl p-4 shadow-md border border-slate-100 flex flex-col sm:flex-row items-center justify-between gap-4 sticky bottom-4 z-40">
      <div className="flex items-center gap-3 w-full sm:w-auto">
        {backUrl && (
          <Link
            href={backUrl}
            className="btn-back"
            /* Если используете отдельный класс, замените классы выше на className="btn-new-back" */
          >
            <span>{backLabel}</span>
          </Link>
        )}
      </div>

      <div className="flex items-center gap-3 w-full sm:w-auto justify-end">
        <Transition
          show={recentlySuccessful}
          enter="transition ease-in-out duration-300"
          enterFrom="opacity-0 translate-y-1"
          enterTo="opacity-100 translate-y-0"
          leave="transition ease-in-out duration-300"
          leaveFrom="opacity-100 translate-y-0"
          leaveTo="opacity-0 translate-y-1"
        >
          <p className="text-xs font-semibold text-emerald-600 flex items-center gap-1">
            <LucideCircleCheck className="w-4 h-4" />
            {successMessage}
          </p>
        </Transition>

        <PrimaryButton
          type="submit"
          disabled={processing}
          onClick={onSave}
          className="w-full sm:w-auto justify-center px-6"
        >
          {processing ? <LoaderPinwheel className="w-4 h-4" /> : <SaveIcon className="w-4 h-4" />}
          <span className={processing ? 'animate-pulse' : ''}>
            {processing ? processingLabel : saveLabel}
          </span>
        </PrimaryButton>
      </div>
    </div>
  );
}
