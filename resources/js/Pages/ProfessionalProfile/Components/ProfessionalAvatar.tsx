import React, { useEffect, useRef, useState } from 'react';
import { router, useForm } from '@inertiajs/react';
import { Camera, Trash2, Check, X, Loader2 } from 'lucide-react';

type Props = {
  avatar: string | null;
  initials: string;
};

export default function ProfessionalAvatar({ avatar, initials }: Props) {
  const inputRef = useRef<HTMLInputElement>(null);

  const [preview, setPreview] = useState<string | null>(null);
  const [deleting, setDeleting] = useState(false);

  const { data, setData, post, processing, errors, reset, clearErrors } = useForm<{
    avatar: File | null;
  }>({
    avatar: null,
  });

  useEffect(() => {
    if (!data.avatar) {
      setPreview(null);
      return;
    }

    const url = URL.createObjectURL(data.avatar);

    setPreview(url);

    return () => URL.revokeObjectURL(url);
  }, [data.avatar]);

  // const avatarUrl = profile.avatar
  //   ? `${route('professional-profile.avatar.show')}?v=${encodeURIComponent(profile.avatar)}`
  //   : null;

  const avatarUrl = avatar
    ? `${route('professional-profile.avatar.show')}?v=${encodeURIComponent(avatar)}`
    : null;

  const imageUrl = preview ?? avatarUrl;
  const busy = processing || deleting;

  const selectFile = (e: React.ChangeEvent<HTMLInputElement>) => {
    const file = e.target.files?.[0];

    if (file) {
      clearErrors();
      setData('avatar', file);
    }

    e.target.value = '';
  };

  const cancel = () => {
    reset();
    clearErrors();
  };

  const upload = () => {
    if (!data.avatar || busy) return;

    post(route('professional-profile.avatar.update'), {
      forceFormData: true,
      preserveScroll: true,
      onSuccess: () => {
        reset();
        clearErrors();
      },
    });
  };

  const remove = () => {
    if (busy) return;

    if (!window.confirm('Видалити фотографію профілю?')) {
      return;
    }

    router.delete(route('professional-profile.avatar.destroy'), {
      preserveScroll: true,
      onStart: () => setDeleting(true),
      onFinish: () => setDeleting(false),
    });
  };

  return (
    <div className="flex shrink-0 flex-col items-center">
      <input
        ref={inputRef}
        type="file"
        accept="image/jpeg,image/png,image/webp"
        className="hidden"
        onChange={selectFile}
      />

      <div className="relative">
        <div className="flex h-24 w-24 items-center justify-center overflow-hidden rounded-2xl border border-teal-100 bg-teal-50 text-2xl font-bold text-teal-700">
          {imageUrl ? (
            <img src={imageUrl} alt="Фото профілю" className="h-full w-full object-cover" />
          ) : (
            initials
          )}

          {busy && (
            <div className="absolute inset-0 flex items-center justify-center rounded-2xl bg-white/70">
              <Loader2 className="h-6 w-6 animate-spin text-teal-600" />
            </div>
          )}
        </div>

        <button
          type="button"
          disabled={busy}
          onClick={() => inputRef.current?.click()}
          title="Змінити фотографію"
          aria-label="Змінити фотографію"
          className="absolute -bottom-2 -right-2 flex h-8 w-8 items-center justify-center rounded-xl border-2 border-white bg-teal-600 text-white shadow-sm transition-colors hover:bg-teal-700 disabled:opacity-50"
        >
          <Camera className="h-4 w-4" />
        </button>
      </div>

      {data.avatar ? (
        <div className="mt-4 flex items-center gap-2">
          <button
            type="button"
            disabled={busy}
            onClick={upload}
            title="Зберегти фотографію"
            aria-label="Зберегти фотографію"
            className="flex h-8 w-8 items-center justify-center rounded-lg bg-teal-50 text-teal-700 hover:bg-teal-100 disabled:opacity-50"
          >
            <Check className="h-4 w-4" />
          </button>

          <button
            type="button"
            disabled={busy}
            onClick={cancel}
            title="Скасувати"
            aria-label="Скасувати"
            className="flex h-8 w-8 items-center justify-center rounded-lg bg-slate-100 text-slate-500 hover:bg-slate-200 disabled:opacity-50"
          >
            <X className="h-4 w-4" />
          </button>
        </div>
      ) : avatar ? (
        <button
          type="button"
          disabled={busy}
          onClick={remove}
          className="mt-4 flex items-center gap-1 text-xs text-slate-400 transition-colors hover:text-rose-600 disabled:opacity-50"
        >
          <Trash2 className="h-3 w-3" />
          Видалити
        </button>
      ) : null}

      {errors.avatar && (
        <p
          role="alert"
          className="mt-2 max-w-[160px] break-words text-center text-xs text-rose-600"
        >
          {errors.avatar}
        </p>
      )}
    </div>
  );
}
