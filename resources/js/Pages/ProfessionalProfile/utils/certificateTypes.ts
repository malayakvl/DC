export const CERTIFICATE_EVENT_TYPES = {
  course: 'Навчальний курс',
  conference: 'Конференція',
  seminar: 'Семінар',
  webinar: 'Вебінар',
  master_class: 'Майстер-клас',
  training: 'Тренінг',
  workshop: 'Практикум',
  internship: 'Стажування',
  congress: 'Конгрес',
  symposium: 'Симпозіум',
  self_education: 'Самоосвіта',
  other: 'Інше',
} as const;

export const getCertificateEventLabel = (value: string | null): string => {
  if (!value) return 'Тип заходу не зазначено';

  return CERTIFICATE_EVENT_TYPES[value as keyof typeof CERTIFICATE_EVENT_TYPES] ?? value;
};
