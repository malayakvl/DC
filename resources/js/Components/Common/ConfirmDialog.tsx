import React, { useCallback, useEffect, useId, useRef, useState } from 'react';
import { AlertTriangle, CheckCircle2, Trash2, X } from 'lucide-react';

export type ConfirmOptions = {
  title: string;
  message: string;
  confirmLabel: string;
  tone?: 'primary' | 'warning' | 'danger';
};

export function useConfirmation() {
  const [options, setOptions] = useState<ConfirmOptions | null>(null);
  const resolver = useRef<((value: boolean) => void) | null>(null);

  const ask = useCallback((next: ConfirmOptions): Promise<boolean> => {
    if (resolver.current) return Promise.resolve(false);
    return new Promise<boolean>(resolve => {
      resolver.current = resolve;
      setOptions(next);
    });
  }, []);

  const answer = useCallback((value: boolean) => {
    const resolve = resolver.current;
    resolver.current = null;
    setOptions(null);
    resolve?.(value);
  }, []);

  useEffect(() => () => {
    const resolve = resolver.current;
    resolver.current = null;
    resolve?.(false);
  }, []);

  return { ask, options, answer };
}

export default function ConfirmDialog({ options, answer }: {
  options: ConfirmOptions | null;
  answer: (value: boolean) => void;
}) {
  if (!options) return null;
  return <ActiveDialog options={options} answer={answer} />;
}

function ActiveDialog({ options, answer }: {
  options: ConfirmOptions;
  answer: (value: boolean) => void;
}) {
  const dialog = useRef<HTMLDialogElement>(null);
  const cancel = useRef<HTMLButtonElement>(null);
  const titleId = useId();
  const descriptionId = useId();
  const tone = options.tone ?? 'primary';
  const Icon = tone === 'danger' ? Trash2 : tone === 'warning' ? AlertTriangle : CheckCircle2;
  const accent = tone === 'danger' ? 'bg-rose-600' : tone === 'warning' ? 'bg-amber-500' : 'bg-teal-600';
  const iconStyle = tone === 'danger' ? 'bg-rose-50 text-rose-600' : tone === 'warning' ? 'bg-amber-50 text-amber-700' : 'bg-teal-50 text-teal-700';
  const buttonStyle = tone === 'danger' ? 'bg-rose-600 hover:bg-rose-700' : tone === 'warning' ? 'bg-amber-600 hover:bg-amber-700' : 'bg-teal-600 hover:bg-teal-700';

  useEffect(() => {
    const el = dialog.current;
    if (!el) return;
    if (!el.open) el.showModal();
    cancel.current?.focus();
    return () => { if (el.open) el.close(); };
  }, []);

  return (
    <dialog
      ref={dialog}
      role="alertdialog"
      aria-modal="true"
      aria-labelledby={titleId}
      aria-describedby={descriptionId}
      onCancel={event => { event.preventDefault(); answer(false); }}
      className="fixed inset-0 m-auto w-[92vw] max-w-md rounded-2xl border-0 bg-white p-0 text-slate-800 shadow-2xl backdrop:bg-black/40 backdrop:backdrop-blur-sm"
    >
      <div className={`h-1.5 ${accent}`} />
      <div className="px-5 pt-5 sm:px-6">
        <div className="flex items-start gap-3">
          <div className={`shrink-0 flex h-11 w-11 items-center justify-center rounded-xl ${iconStyle}`}>
            <Icon size={22} aria-hidden="true" />
          </div>
          <div className="min-w-0 flex-1 pt-1">
            <h2 id={titleId} className="text-lg font-semibold leading-snug text-slate-900">{options.title}</h2>
            <p id={descriptionId} className="mt-2 whitespace-pre-line text-sm leading-relaxed text-slate-600">{options.message}</p>
          </div>
          <button type="button" aria-label="Закрити" onClick={() => answer(false)}
            className="shrink-0 flex h-8 w-8 items-center justify-center rounded-lg text-slate-400 hover:bg-slate-100 hover:text-slate-700">
            <X size={18} />
          </button>
        </div>
      </div>
      <div className="mt-5 flex flex-wrap justify-end gap-2 border-t border-slate-100 bg-slate-50 px-5 py-4 sm:px-6">
        <button ref={cancel} type="button" onClick={() => answer(false)}
          className="rounded-lg border border-slate-200 bg-white px-4 py-2.5 text-sm font-medium text-slate-700 hover:bg-slate-100 focus-visible:ring-2 focus-visible:ring-slate-400">
          Скасувати
        </button>
        <button type="button" onClick={() => answer(true)}
          className={`rounded-lg px-4 py-2.5 text-sm font-semibold text-white shadow-sm focus-visible:ring-2 focus-visible:ring-offset-2 ${buttonStyle}`}>
          {options.confirmLabel}
        </button>
      </div>
    </dialog>
  );
}
