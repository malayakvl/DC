import React, { useMemo } from 'react';
import { faMinus, faStar } from '@fortawesome/free-solid-svg-icons';
import { FontAwesomeIcon } from '@fortawesome/react-fontawesome';
import Lang from 'lang.js';
import { useSelector } from 'react-redux';
import { appLangSelector } from '@/Redux/Layout/selectors';
import lngFormula from '@/Lang/Formula/translation';
import Tooth48 from './Tooth48';
import Tooth47 from './Tooth47';
import Tooth46 from './Tooth46';
import Tooth45 from './Tooth45';
import Tooth44 from './Tooth44';
import Tooth43 from './Tooth43';
import Tooth42 from './Tooth42';
import Tooth41 from './Tooth41';
import Tooth31 from './Tooth31';
import Tooth32 from './Tooth32';
import Tooth33 from './Tooth33';
import Tooth34 from './Tooth34';
import Tooth35 from './Tooth35';
import Tooth36 from './Tooth36';
import Tooth37 from './Tooth37';
import Tooth38 from './Tooth38';
import Tooth28 from './Tooth28';
import Tooth27 from './Tooth27';
import Tooth26 from './Tooth26';
import Tooth25 from './Tooth25';
import Tooth24 from './Tooth24';
import Tooth23 from './Tooth23';
import Tooth22 from './Tooth22';
import Tooth21 from './Tooth21';
import Tooth11 from './Tooth11';
import Tooth12 from './Tooth12';
import Tooth13 from './Tooth13';
import Tooth14 from './Tooth14';
import Tooth15 from './Tooth15';
import Tooth16 from './Tooth16';
import Tooth17 from './Tooth17';
import Tooth18 from './Tooth18';

interface PsrData {
  values?: (string | number | null)[];
  stars?: number[];
  minuses?: number[];
}

const ALL_SEXTANTS = [
  { index: 0, code: 'S1', teeth: '17–14' },
  { index: 1, code: 'S2', teeth: '13–23' },
  { index: 2, code: 'S3', teeth: '24–27' },
  { index: 3, code: 'S6', teeth: '47–44' },
  { index: 4, code: 'S5', teeth: '43–33' },
  { index: 5, code: 'S4', teeth: '34–37' },
];

const PSR_LEGEND = [
  {
    code: 0,
    dot: 'bg-emerald-500',
    badge: 'bg-emerald-50 text-emerald-700 border-emerald-200',
    titleKey: 'formula.code_0',
    descKey: 'formula.code_0_description',
  },
  {
    code: 1,
    dot: 'bg-lime-500',
    badge: 'bg-lime-50 text-lime-700 border-lime-200',
    titleKey: 'formula.code_1',
    descKey: 'formula.code_1_description',
  },
  {
    code: 2,
    dot: 'bg-amber-500',
    badge: 'bg-amber-50 text-amber-700 border-amber-200',
    titleKey: 'formula.code_2',
    descKey: 'formula.code_2_description',
  },
  {
    code: 3,
    dot: 'bg-orange-500',
    badge: 'bg-orange-50 text-orange-700 border-orange-200',
    titleKey: 'formula.code_3',
    descKey: 'formula.code_3_description',
  },
  {
    code: 4,
    dot: 'bg-rose-500',
    badge: 'bg-rose-50 text-rose-700 border-rose-200',
    titleKey: 'formula.code_4',
    descKey: 'formula.code_4_description',
  },
];

const RECOMMENDATION_KEYS: Record<number, { titleKey: string; textKey: string; tone: string }> = {
  0: {
    titleKey: 'formula.psr_rec_0_title',
    textKey: 'formula.psr_rec_0_text',
    tone: 'bg-emerald-50 border-emerald-200 text-emerald-800',
  },
  1: {
    titleKey: 'formula.psr_rec_1_title',
    textKey: 'formula.psr_rec_1_text',
    tone: 'bg-lime-50 border-lime-200 text-lime-800',
  },
  2: {
    titleKey: 'formula.psr_rec_2_title',
    textKey: 'formula.psr_rec_2_text',
    tone: 'bg-amber-50 border-amber-200 text-amber-800',
  },
  3: {
    titleKey: 'formula.psr_rec_3_title',
    textKey: 'formula.psr_rec_3_text',
    tone: 'bg-orange-50 border-orange-200 text-orange-800',
  },
  4: {
    titleKey: 'formula.psr_rec_4_title',
    textKey: 'formula.psr_rec_4_text',
    tone: 'bg-rose-50 border-rose-200 text-rose-800',
  },
};

export default function PSR({ psrData }: { psrData?: PsrData | null }) {
  const values = psrData?.values ?? [];
  const stars = psrData?.stars ?? [];
  const minuses = psrData?.minuses ?? [];
  const appLang = useSelector(appLangSelector);

  const msgFormula = useMemo(
    () =>
      new Lang({
        messages: lngFormula,
        locale: appLang,
      }),
    [appLang]
  );

  const t = (key: string) => msgFormula.get(key);

  const summary = useMemo(() => {
    const numericValues = [0, 1, 2, 3, 4, 5]
      .map((i) =>
        values[i] !== null && values[i] !== undefined && values[i] !== '' ? Number(values[i]) : null
      )
      .filter((v): v is number => v !== null && !Number.isNaN(v));

    const maxCode = numericValues.length ? Math.max(...numericValues) : null;
    const presentCodes = new Set(numericValues);
    const starsCount = [0, 1, 2, 3, 4, 5].filter((i) => stars[i] === 1).length;
    const affectedCount = numericValues.filter((v) => v > 0).length;

    const attentionSextants = ALL_SEXTANTS.filter(({ index }) => {
      const val = Number(values[index]);
      return (!Number.isNaN(val) && val >= 3) || stars[index] === 1;
    });

    return { maxCode, presentCodes, starsCount, affectedCount, attentionSextants };
  }, [values, stars]);

  const renderSextantRow = (sextants: typeof ALL_SEXTANTS) => (
    <div className="grid grid-cols-3 gap-3 my-2.5 max-w-[420px] mx-auto">
      {sextants.map(({ index, code, teeth }) => {
        const val = values[index];
        const hasStar = stars[index] === 1;
        const hasMinus = minuses[index] === 1;

        return (
          <div
            key={index}
            className="rounded-xl border border-slate-200/80 bg-white px-3 py-2 text-center shadow-2xs"
          >
            <div className="text-[11px] font-medium text-slate-400 whitespace-nowrap">
              {code} ({teeth})
            </div>
            <div className="psr-view-value text-lg font-bold text-slate-800 my-0.5 leading-tight">
              {val !== null && val !== undefined && val !== '' ? val : '—'}
            </div>
            <div className="h-[1px] w-10 mx-auto bg-slate-200 my-1.5" />
            <div className="flex items-center justify-center gap-3 text-xs">
              <span className={`c-gray ${hasMinus ? 'active text-amber-500' : 'text-slate-300'}`}>
                <FontAwesomeIcon icon={faMinus} />
              </span>
              <span className={`c-gray ${hasStar ? 'active text-purple-600' : 'text-slate-300'}`}>
                <FontAwesomeIcon icon={faStar} />
              </span>
            </div>
          </div>
        );
      })}
    </div>
  );

  const rec = summary.maxCode !== null ? RECOMMENDATION_KEYS[summary.maxCode] : null;

  return (
    <div className="w-full grid grid-cols-1 xl:grid-cols-12 gap-6 items-start">
      {/* Левая колонка: дуги зубов + матрица секстантов */}
      <div className="xl:col-span-7 rounded-2xl border border-slate-200/80 bg-white p-4 sm:p-6 shadow-2xs">
        <section className="psr-jaw-up max-w-[680px] mx-auto">
          <svg
            className="w-full h-auto block"
            version="1.1"
            xmlns="http://www.w3.org/2000/svg"
            xmlnsXlink="http://www.w3.org/1999/xlink"
            viewBox="0 0 2085 550"
            xmlSpace="preserve"
          >
            <Tooth28 />
            <Tooth27 psrValue={values[2]} psrStar={stars[2]} />
            <Tooth26 psrValue={values[2]} psrStar={stars[2]} />
            <Tooth25 psrValue={values[2]} psrStar={stars[2]} />
            <Tooth24 psrValue={values[2]} psrStar={stars[2]} />
            <Tooth23 psrValue={values[1]} psrStar={stars[1]} />
            <Tooth22 psrValue={values[1]} psrStar={stars[1]} />
            <Tooth21 psrValue={values[1]} psrStar={stars[1]} />
            <Tooth11 psrValue={values[1]} psrStar={stars[1]} />
            <Tooth12 psrValue={values[1]} psrStar={stars[1]} />
            <Tooth13 psrValue={values[1]} psrStar={stars[1]} />
            <Tooth14 psrValue={values[0]} psrStar={stars[0]} />
            <Tooth15 psrValue={values[0]} psrStar={stars[0]} />
            <Tooth16 psrValue={values[0]} psrStar={stars[0]} />
            <Tooth17 psrValue={values[0]} psrStar={stars[0]} />
            <Tooth18 />
          </svg>
        </section>

        <div className="my-4">
          {renderSextantRow(ALL_SEXTANTS.slice(0, 3))}
          {renderSextantRow(ALL_SEXTANTS.slice(3, 6))}
        </div>

        <section className="psr-jaw-down max-w-[680px] mx-auto">
          <svg
            className="w-full h-auto block"
            version="1.1"
            xmlns="http://www.w3.org/2000/svg"
            xmlnsXlink="http://www.w3.org/1999/xlink"
            viewBox="0 1002.9 2085 550"
            xmlSpace="preserve"
          >
            <Tooth48 />
            <Tooth47 psrValue={values[3]} psrStar={stars[3]} />
            <Tooth46 psrValue={values[3]} psrStar={stars[3]} />
            <Tooth45 psrValue={values[3]} psrStar={stars[3]} />
            <Tooth44 psrValue={values[3]} psrStar={stars[3]} />
            <Tooth43 psrValue={values[4]} psrStar={stars[4]} />
            <Tooth42 psrValue={values[4]} psrStar={stars[4]} />
            <Tooth41 psrValue={values[4]} psrStar={stars[4]} />
            <Tooth31 psrValue={values[4]} psrStar={stars[4]} />
            <Tooth32 psrValue={values[4]} psrStar={stars[4]} />
            <Tooth33 psrValue={values[4]} psrStar={stars[4]} />
            <Tooth34 psrValue={values[4]} psrStar={stars[4]} />
            <Tooth35 psrValue={values[5]} psrStar={stars[5]} />
            <Tooth36 psrValue={values[5]} psrStar={stars[5]} />
            <Tooth37 psrValue={values[5]} psrStar={stars[5]} />
            <Tooth38 />
          </svg>
        </section>
      </div>

      {/* Правая колонка: клиническое резюме + шкала ВООЗ */}
      <div className="xl:col-span-5 flex flex-col gap-5 min-w-0">
        <div className="rounded-2xl border border-slate-200/80 bg-white p-5 shadow-2xs">
          <div className="flex items-center justify-between gap-3 mb-4">
            <h3 className="text-xs font-bold uppercase tracking-wider text-slate-500">
              {t('formula.clinic_resume_psr')}
            </h3>
            {summary.maxCode !== null && (
              <span
                className={`shrink-0 whitespace-nowrap inline-flex items-center rounded-full border px-3 py-1 text-xs font-semibold ${
                  PSR_LEGEND[summary.maxCode]?.badge
                }`}
              >
                {t('formula.psr_max_code')}: {summary.maxCode}
              </span>
            )}
          </div>

          <div className="grid grid-cols-3 gap-2.5 mb-4">
            <div className="rounded-xl bg-slate-50 px-2.5 py-2.5 text-center">
              <div className="text-lg font-bold text-slate-800 leading-snug">
                {summary.maxCode !== null ? summary.maxCode : '—'}
              </div>
              <div className="text-[11px] text-slate-500 leading-tight mt-0.5">
                {t('formula.psr_max_score')}
              </div>
            </div>
            <div className="rounded-xl bg-slate-50 px-2.5 py-2.5 text-center">
              <div className="text-lg font-bold text-slate-800 leading-snug">
                {summary.affectedCount} / 6
              </div>
              <div className="text-[11px] text-slate-500 leading-tight mt-0.5">
                {t('formula.psr_affected_zones')}
              </div>
            </div>
            <div className="rounded-xl bg-slate-50 px-2.5 py-2.5 text-center">
              <div className="text-lg font-bold text-purple-600 leading-snug">
                {summary.starsCount}
              </div>
              <div className="text-[11px] text-slate-500 leading-tight mt-0.5">
                {t('formula.label_star')}
              </div>
            </div>
          </div>

          {summary.attentionSextants.length > 0 && (
            <div className="mb-4">
              <div className="text-xs font-medium text-slate-500 mb-2">
                {t('formula.psr_attention_sextants')}:
              </div>
              <div className="flex flex-wrap gap-1.5">
                {summary.attentionSextants.map(({ index, code, teeth }) => {
                  const val = Number(values[index]);
                  const hasStar = stars[index] === 1;
                  const badgeStyle =
                    !Number.isNaN(val) && PSR_LEGEND[val]
                      ? PSR_LEGEND[val].badge
                      : 'bg-slate-100 text-slate-700 border-slate-200';

                  return (
                    <span
                      key={index}
                      className={`whitespace-nowrap inline-flex items-center gap-1 rounded-lg border px-2.5 py-1 text-xs font-medium ${badgeStyle}`}
                    >
                      <span>{code}</span>
                      <span className="opacity-75">({teeth})</span>
                      <strong className="ml-0.5">
                        — {values[index]}
                        {hasStar ? '*' : ''}
                      </strong>
                    </span>
                  );
                })}
              </div>
            </div>
          )}

          {rec && (
            <div className={`rounded-xl border p-3.5 text-xs leading-relaxed ${rec.tone}`}>
              <div className="font-semibold mb-0.5">{t(rec.titleKey)}</div>
              <div className="opacity-90">{t(rec.textKey)}</div>
            </div>
          )}
        </div>

        <div className="rounded-2xl border border-slate-200/80 bg-white p-5 shadow-2xs">
          <h3 className="text-xs font-bold uppercase tracking-wider text-slate-500 text-center mb-4">
            {t('formula.scale_codes')}
          </h3>

          <ul className="space-y-2.5 text-xs text-slate-600">
            {PSR_LEGEND.map((item) => {
              const isPresent = summary.presentCodes.has(item.code);
              return (
                <li
                  key={item.code}
                  className={`flex items-start gap-2.5 rounded-lg px-2 py-1 transition-opacity ${
                    isPresent ? 'bg-slate-50/90 font-medium text-slate-800' : 'opacity-65'
                  }`}
                >
                  <span className={`mt-1 h-2.5 w-2.5 shrink-0 rounded-full ${item.dot}`} />
                  <span>
                    <strong className="text-slate-900">{t(item.titleKey)}:</strong>{' '}
                    {t(item.descKey)}
                  </span>
                </li>
              );
            })}
          </ul>

          <div className="mt-3 pt-3 border-t border-slate-100 flex items-start gap-2.5 px-2 text-xs text-slate-600">
            <span className="mt-1 h-2.5 w-2.5 shrink-0 rounded-full bg-purple-600" />
            <span>
              <strong className="text-slate-900">{t('formula.code_star')}:</strong>{' '}
              {t('formula.code_star_description')}
            </span>
          </div>
        </div>
      </div>
    </div>
  );
}
