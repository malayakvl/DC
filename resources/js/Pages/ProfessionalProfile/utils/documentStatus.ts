export type DocumentStatus = 'valid' | 'expiring' | 'expired' | 'unknown';

export const getDocumentStatus = (validUntil: string | null): DocumentStatus => {
  if (!validUntil) {
    return 'unknown';
  }

  const [year, month, day] = validUntil.slice(0, 10).split('-').map(Number);

  const today = new Date();

  const todayUTC = Date.UTC(today.getFullYear(), today.getMonth(), today.getDate());

  const expiryUTC = Date.UTC(year, month - 1, day);

  const daysLeft = Math.round((expiryUTC - todayUTC) / 86400000);

  if (daysLeft < 0) {
    return 'expired';
  }

  if (daysLeft <= 90) {
    return 'expiring';
  }

  return 'valid';
};

export const DOCUMENT_STATUS_CONFIG = {
  valid: {
    label: 'Дійсний',
    className: 'bg-emerald-50 text-emerald-700',
  },
  expiring: {
    label: 'Термін дії спливає',
    className: 'bg-amber-50 text-amber-700',
  },
  expired: {
    label: 'Термін дії закінчився',
    className: 'bg-red-50 text-red-700',
  },
  unknown: {
    label: 'Термін дії не зазначено',
    className: 'bg-slate-100 text-slate-500',
  },
} as const;
