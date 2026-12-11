export const PROFESSIONAL_DOCUMENT_TYPES = {
  passport: 'Паспорт громадянина України',
  tax_number: 'РНОКПП',
  international_passport: 'Закордонний паспорт',
  medical_book: 'Медична книжка',
  military_document: 'Військово-обліковий документ',
  name_change: 'Документ про зміну прізвища',
  other: 'Інший документ',
} as const;

export const getDocumentTypeLabel = (value: string | null): string => {
  if (!value) return 'Тип документа не зазначено';

  return PROFESSIONAL_DOCUMENT_TYPES[value as keyof typeof PROFESSIONAL_DOCUMENT_TYPES] ?? value;
};

export const maskDocumentNumber = (value: string | null): string => {
  if (!value) return '—';

  if (value.length <= 4) {
    return '•'.repeat(value.length);
  }

  return '•'.repeat(value.length - 4) + value.slice(-4);
};
