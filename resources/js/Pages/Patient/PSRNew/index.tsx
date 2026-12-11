import React, { useRef, useState } from 'react';
import { useDispatch, useSelector } from 'react-redux';
import { getPsrDataSelector } from '../../../Redux/Formula/selectors';
import { setPsrValues } from '../../../Redux/Formula';
import './psr.css';

const sectors = [
  ['S1', '17–14'],
  ['S2', '13–23'],
  ['S3', '24–27'],
  ['S6', '47–44'],
  ['S5', '43–33'],
  ['S4', '34–37'],
];
const order = [0, 1, 2, 3, 4, 5]; // preserve legacy storage and navigation
const codes = [
  ['Без ознак за PSR', '< 3.5 мм, без кровоточивості, каменю та дефектних країв реставрацій.'],
  ['Кровоточивість', '< 3.5 мм, кровоточивість при зондуванні.'],
  ['Камінь / реставрації', '< 3.5 мм, камінь або дефектні краї реставрацій.'],
  ['Кишеня 3.5–5.5 мм', 'Кольорова зона зонда частково занурена. Потрібне детальніше обстеження.'],
  [
    'Кишеня > 5.5 мм',
    'Кольорова зона зонда повністю занурена. Потрібне повне пародонтологічне обстеження.',
  ],
];
const colors = ['#047857', '#4d7c0f', '#a16207', '#c2410c', '#be123c'];
const tone = (v: string) => (/^[0-4]$/.test(v) ? colors[Number(v)] : '#64748b');
const pad = <T,>(a: T[] | undefined, fallback: T): T[] =>
  Array.from({ length: Math.max(8, a?.length ?? 0) }, (_, i) => a?.[i] ?? fallback);

type PsrData = { values?: string[]; stars?: number[]; minuses?: number[] };
type PsrProps = {
  readOnly?: boolean;
  data?: PsrData;
  onSave?: (data: { values: string[]; stars: number[]; minuses: number[] }) => void;
};

export default function PSR() {
  const dispatch = useDispatch();
  const data = useSelector(getPsrDataSelector);
  return (
    <PSRContent
      data={data}
      onSave={(value) => {
        dispatch(setPsrValues(value));
      }}
    />
  );
}

export function PSRContent({ data, readOnly = false, onSave }: PsrProps) {
  const values = pad<string>(data?.values, '');
  const stars = pad<number>(data?.stars, 0);
  const minuses = pad<number>(data?.minuses, 0);
  const [active, setActive] = useState(0);
  const [last, setLast] = useState<number | null>(null);
  const refs = useRef<(HTMLInputElement | null)[]>([]);
  const save = (v: string[], s: number[], m: number[]) =>
    !readOnly && onSave?.({ values: v, stars: s, minuses: m });
  const focus = (i: number) => {
    setActive(i);
    refs.current[i]?.focus();
  };
  const score = (i: number, v: string) => {
    if (!/^[0-4-]?$/.test(v)) return;
    const next = [...values],
      s = [...stars],
      m = [...minuses];
    next[i] = v;
    m[i] = v === '-' ? 1 : 0;
    if (v === '-' || v === '') s[i] = 0;
    save(next, s, m);
    if (v !== '') {
      setLast(i);
      focus(order[(order.indexOf(i) + 1) % 6]);
    }
  };
  const star = (i: number) => {
    if (minuses[i] === 1 || values[i] === '-') return;
    const s = [...stars];
    s[i] = s[i] === 1 ? 0 : 1;
    save(values, s, minuses);
  };
  const exclude = (i: number) => {
    const v = [...values],
      s = [...stars],
      m = [...minuses];
    const on = !(m[i] === 1 || v[i] === '-');
    v[i] = on ? '-' : '';
    m[i] = on ? 1 : 0;
    s[i] = 0;
    save(v, s, m);
  };
  const filled = values.slice(0, 6).filter((v, i) => /^[0-4-]$/.test(v) || minuses[i] === 1).length;
  const numeric = values
    .slice(0, 6)
    .filter((v, i) => minuses[i] !== 1 && /^[0-4]$/.test(v))
    .map(Number);
  const max = numeric.length ? Math.max(...numeric) : -1;
  const flagged = sectors
    .filter((_, i) => stars[i] === 1 && minuses[i] !== 1 && values[i] !== '-')
    .map((s) => s[0]);
  const renderSector = (i: number) => {
    const [name, teeth] = sectors[i];
    const excluded = minuses[i] === 1 || values[i] === '-';
    const v = excluded ? '-' : values[i];
    return (
      <div
        key={i}
        className={'psrn-card' + (!readOnly && active === i ? ' active' : '')}
        style={{ '--score': tone(v) } as React.CSSProperties}
      >
        {readOnly ? (
          <div className="psrn-sector">
            {name} <span>{teeth}</span>
          </div>
        ) : (
          <button type="button" className="psrn-sector" onClick={() => focus(i)}>
            {name} <span>{teeth}</span>
          </button>
        )}
        <div className="psrn-value">
          {readOnly ? (
            <strong className="psrn-static-value">{v || '–'}</strong>
          ) : (
            <input
              aria-label={`${name} код PSR`}
              ref={(el) => {
                refs.current[i] = el;
              }}
              value={v}
              placeholder="–"
              inputMode="numeric"
              onFocus={(e) => {
                setActive(i);
                e.currentTarget.select();
              }}
              onChange={(e) => score(i, e.target.value.slice(-1))}
              onKeyDown={(e) => {
                if (e.key === 'Enter') {
                  e.preventDefault();
                  focus(order[(order.indexOf(i) + 1) % 6]);
                }
                if (e.key === '*') {
                  e.preventDefault();
                  star(i);
                }
              }}
            />
          )}{' '}
          {stars[i] === 1 && !excluded && <span>★</span>}
        </div>
        <small>
          {excluded ? 'Виключено' : /^[0-4]$/.test(v) ? codes[Number(v)][0] : 'Не заповнено'}
        </small>
        {!readOnly && (
          <div className="psrn-actions">
            <button
              type="button"
              aria-label={`Виключити ${name}`}
              aria-pressed={excluded}
              onClick={() => exclude(i)}
            >
              −
            </button>
            <button
              type="button"
              aria-label={`Позначка ${name}`}
              aria-pressed={stars[i] === 1 && !excluded}
              disabled={excluded}
              onClick={() => star(i)}
            >
              ★
            </button>
          </div>
        )}
      </div>
    );
  };
  return (
    <section className="psrn">
      <header className="psrn-header">
        <div>
          <h2>Пародонтальний скринінг (PSR)</h2>
          <p>Максимальний код зондування для кожного секстанту</p>
        </div>
        <div>
          Заповнено: <strong>{filled} / 6</strong>{' '}
          {!readOnly && (
            <button
              type="button"
              onClick={() => {
                if (window.confirm('Очистити всі секстанти?')) {
                  save(
                    values.map(() => ''),
                    stars.map(() => 0),
                    minuses.map(() => 0)
                  );
                  setLast(null);
                  focus(0);
                }
              }}
            >
              Очистити
            </button>
          )}
        </div>
      </header>
      <div className="psrn-layout">
        <div className="psrn-panel">
          <div className="psrn-sides">
            <span>Правий сектор (R)</span>
            <span>Лівий сектор (L)</span>
          </div>
          <h3>Верхня щелепа</h3>
          <div className="psrn-grid">{[0, 1, 2].map(renderSector)}</div>
          <h3>Нижня щелепа</h3>
          <div className="psrn-grid">{[3, 4, 5].map(renderSector)}</div>
        </div>
        <aside className="psrn-panel">
          {!readOnly && (
            <>
              <h3>Швидке введення · {sectors[active][0]}</h3>
              <div className="psrn-grid psrn-quick">
                {codes.map((c, i) => (
                  <button
                    type="button"
                    key={i}
                    style={{ '--score': colors[i] } as React.CSSProperties}
                    onClick={() => score(active, String(i))}
                  >
                    <strong>{i}</strong>
                    <small>{c[0]}</small>
                  </button>
                ))}
                <button
                  type="button"
                  onClick={() => star(active)}
                  disabled={minuses[active] === 1 || values[active] === '-'}
                >
                  <strong>★</strong>
                  <small>Позначка *</small>
                </button>
              </div>
              {last !== null && (
                <button
                  type="button"
                  className="psrn-last"
                  disabled={minuses[last] === 1 || values[last] === '-'}
                  aria-pressed={stars[last] === 1}
                  onClick={() => star(last)}
                >
                  ★ Позначка для попереднього {sectors[last][0]}
                </button>
              )}
            </>
          )}
          <h3>Шкала кодів PSR</h3>
          {codes.map((c, i) => (
            <p className="psrn-legend" key={i}>
              <b style={{ color: colors[i] }}>{i}</b> {c[1]}
            </p>
          ))}
          <p className="psrn-legend">
            <b>★</b> Додаткова клінічна ознака, що потребує оцінки лікаря.
          </p>
          <p className="psrn-legend">
            <b>−</b> Секстант виключено з оцінювання.
          </p>
        </aside>
      </div>
      <div className="psrn-panel psrn-result">
        <h3>Результат скринінгу {filled < 6 ? '· попередній' : ''}</h3>
        <p>
          {max < 0
            ? filled
              ? 'Немає числових кодів у заповнених секстантах.'
              : readOnly
                ? 'Коди секстантів не заповнено.'
                : 'Введіть коди секстантів.'
            : `Максимальний код ${max}: ${codes[max][0]}. ${codes[max][1]}`}
        </p>
        {flagged.length > 0 && <p>Додаткові ознаки (*): {flagged.join(', ')}.</p>}
        <small>PSR — скринінг, а не діагноз чи визначення стадії пародонтиту.</small>
      </div>
    </section>
  );
}
