import React, { useEffect, useId } from 'react';
import { useDispatch, useSelector } from 'react-redux';
import { checkAction } from '../../../Redux/Formula';
import { appLangSelector } from '../../../Redux/Layout/selectors';
import Lang from 'lang.js';
import lngFormula from '../../../Lang/Formula/translation';
import { usePerioData } from './usePerioData';
import PerioInput from './PerioInput';
import PerioChart from './PerioChart';
import PerioTooth from './PerioTooth';
import { UPPER, LOWER, unavailable, measurement, pocketBottom } from './perio.helpers';
import type { Jaw, Side, Metric, Diagnosis, Surface, Measurement } from './types';
import './perio.css';
type ChartData = Record<Jaw, Record<Side, Surface>>;
type ChartProps = {
  data: ChartData;
  diagnosis: Diagnosis;
  readOnly?: boolean;
  update?: (j: Jaw, s: Side, m: Metric, i: number, v: Measurement) => void;
  updateTooth?: (t: number, k: string, v: unknown) => void;
};
export default function Index() {
  const dispatch = useDispatch();
  const props = usePerioData();
  useEffect(() => {
    dispatch(checkAction());
  }, [dispatch]);
  return <PerioTable {...props} />;
}
export function PerioTable({ data, diagnosis, readOnly = false, update, updateTooth }: ChartProps) {
  const locale = useSelector(appLangSelector);
  const lang = new Lang({ messages: lngFormula, locale });
  const tr = (key: string) => lang.get(`formula.${key}`);
  const uid = useId();
  const id = (j: Jaw, s: Side, m: Metric, i: number) => `${uid}-${j}-${s}-${m}-${i}`;
  const next = (j: Jaw, s: Side, m: Metric, i: number) => {
    const order = [
      ...Array.from({ length: 48 }, (_, n) => ({ s: 'vest' as Side, i: n })),
      ...Array.from({ length: 48 }, (_, n) => ({ s: 'oral' as Side, i: 47 - n })),
    ];
    const start = order.findIndex((p) => p.s === s && p.i === i);
    for (let k = 1; k <= 96; k++) {
      const p = order[(start + k) % 96];
      const el = document.getElementById(id(j, p.s, m, p.i)) as HTMLInputElement | null;
      if (el && !el.disabled) {
        el.focus();
        break;
      }
    }
  };
  // Shared signed axis bounds across all four surfaces; never clip measured values.
  const axisValues: number[] = [-5, 10];
  for (const [jaw, teeth] of [
    ['upper', UPPER],
    ['lower', LOWER],
  ] as const) {
    for (const side of ['vest', 'oral'] as const) {
      const surface = data[jaw][side];
      for (let i = 0; i < 48; i++) {
        if (unavailable(diagnosis[`tooth${teeth[Math.floor(i / 3)]}`]?.status)) continue;
        const gm = measurement(surface.gm[i]);
        const bottom = pocketBottom(gm, measurement(surface.ppd[i]));
        if (gm !== '') axisValues.push(gm);
        if (bottom !== '') axisValues.push(bottom);
      }
    }
  }
  const axisMin = Math.floor(Math.min(...axisValues) / 5) * 5;
  const axisMax = Math.ceil(Math.max(...axisValues) / 5) * 5;
  const renderJaw = (jaw: Jaw, teeth: number[]) => {
    const toothData = (t: number) => diagnosis[`tooth${t}`] ?? {};
    const row = (label: string, cell: (t: number, i: number) => React.ReactNode, key = label) => (
      <tr key={key}>
        <th scope="row">{label}</th>
        {teeth.map((t, i) => (
          <td key={t}>{cell(t, i)}</td>
        ))}
      </tr>
    );
    const statuses = row(tr('teeth.status'), (t) =>
      readOnly ? (
        <span
          className="pn-view-status"
          title={tr(`perio_${String(toothData(t).status ?? 'exist').replace(/^intact$/, 'exist')}`)}
        >
          {tr(`perio_${String(toothData(t).status ?? 'exist').replace(/^intact$/, 'exist')}`)}
        </span>
      ) : (
        <select
          aria-label={`${t} ${tr('teeth.status')}`}
          value={String(toothData(t).status ?? 'exist').replace(/^intact$/, 'exist')}
          onChange={(e) => updateTooth?.(t, 'status', e.target.value)}
        >
          {['exist', 'absent', 'implant', 'crown', 'middlepart'].map((s) => (
            <option key={s} value={s}>
              {tr(`perio_${s}`)}
            </option>
          ))}
        </select>
      )
    );
    const mobility = row(tr('moving'), (t) => {
      const n = Number(toothData(t).moving_st) || 0;
      return readOnly ? (
        <span
          className="pn-mobility"
          title={`${tr('moving')}: ${n}`}
          aria-label={`${tr('moving')}: ${n}`}
          style={{
            opacity:
              unavailable(toothData(t).status) || toothData(t).status === 'implant' ? 0.35 : 1,
          }}
        >
          {[1, 2, 3].map((v) => (
            <span key={v} style={{ background: v <= n ? '#e11d48' : '#cbd5e1' }} />
          ))}
        </span>
      ) : (
        <button
          type="button"
          className="pn-mobility"
          disabled={unavailable(toothData(t).status) || toothData(t).status === 'implant'}
          title={`${tr('moving')}: ${n}`}
          onClick={() => updateTooth?.(t, 'moving_st', (n + 1) % 4)}
        >
          {[1, 2, 3].map((v) => (
            <span key={v} style={{ background: v <= n ? '#e11d48' : '#cbd5e1' }} />
          ))}
        </button>
      );
    });
    const dots = (s: Side, key: string, label: string, color: string, furcation = false) =>
      row(
        label,
        (t) => {
          const count = furcation
            ? t % 10 >= 6
              ? jaw === 'upper' && s === 'oral'
                ? 2
                : 1
              : 0
            : 3;
          return (
            <div className="pn-points">
              {Array.from({ length: count }, (_, i) => {
                const field = `${key}_${s}_st${i + 1}`;
                const active = Boolean(toothData(t)[field]);
                return readOnly ? (
                  <span
                    key={i}
                    className="pn-view-point"
                    aria-label={`${t} ${label} ${i + 1}: ${active ? '+' : '−'}`}
                    style={{
                      opacity:
                        unavailable(toothData(t).status) ||
                        (furcation && toothData(t).status === 'implant')
                          ? 0.35
                          : 1,
                    }}
                  >
                    <span
                      style={{
                        borderColor: active ? color : '#cbd5e1',
                        background: active && !furcation ? color : 'transparent',
                      }}
                    />
                  </span>
                ) : (
                  <button
                    type="button"
                    key={i}
                    disabled={
                      unavailable(toothData(t).status) ||
                      (furcation && toothData(t).status === 'implant')
                    }
                    aria-label={`${t} ${label} ${i + 1}`}
                    aria-pressed={active}
                    onClick={() => updateTooth?.(t, field, !active)}
                  >
                    <span
                      style={{
                        borderColor: active ? color : '#cbd5e1',
                        background: active && !furcation ? color : 'transparent',
                      }}
                    />
                  </button>
                );
              })}
            </div>
          );
        },
        `${s}-${key}`
      );
    const measure = (s: Side, m: Metric) =>
      row(
        tr(m === 'gm' ? 'yasn' : 'zond'),
        (t, i) => (
          <div className="pn-points">
            {[0, 1, 2].map((p) =>
              readOnly ? (
                <span key={p} className="pn-view-value">
                  {unavailable(toothData(t).status) ? '' : data[jaw][s][m][i * 3 + p]}
                </span>
              ) : (
                <PerioInput
                  key={p}
                  id={id(jaw, s, m, i * 3 + p)}
                  value={data[jaw][s][m][i * 3 + p]}
                  metric={m}
                  disabled={unavailable(toothData(t).status)}
                  onCommit={(v) => update?.(jaw, s, m, i * 3 + p, v)}
                  onNext={() => next(jaw, s, m, i * 3 + p)}
                />
              )
            )}
          </div>
        ),
        `${s}-${m}`
      );
    const surface = (s: Side) => [
      dots(s, 'furkacia', tr('furkacia'), '#2563eb', true),
      dots(s, 'bleeding', tr('bleeding'), '#e11d48'),
      dots(s, 'fertilizer', tr('fertilizer'), '#eab308'),
      dots(s, 'dentaldeposit', tr('depozit'), '#334155'),
      measure(s, 'gm'),
      measure(s, 'ppd'),
    ];
    const chart = (s: Side, direction: 1 | -1) => (
      <tr key={`chart-${s}`}>
        <th>
          {s === 'vest' ? 'Вестибулярно' : 'Орально'}
          <small>5 px / мм · 0 = ЦЕГ</small>
        </th>
        <td colSpan={16} className="pn-chart-cell">
          <PerioChart
            teeth={teeth}
            data={data[jaw][s]}
            diagnosis={diagnosis}
            direction={direction}
            axisMin={axisMin}
            axisMax={axisMax}
          />
        </td>
      </tr>
    );
    return (
      <table key={jaw} className="pn-table">
        <colgroup>
          <col className="pn-label-col" />
          {teeth.map((t) => (
            <col key={t} />
          ))}
        </colgroup>
        <thead>
          <tr>
            <th>{jaw === 'upper' ? 'Верхня щелепа' : 'Нижня щелепа'}</th>
            {teeth.map((t) => (
              <th key={t}>{t}</th>
            ))}
          </tr>
        </thead>
        <tbody>
          {statuses}
          {mobility}
          {surface('vest')}
          {chart('vest', jaw === 'upper' ? -1 : 1)}
          {row(
            'Зуби',
            (t) => (
              <PerioTooth number={t} status={toothData(t).status} />
            ),
            'tooth-symbols'
          )}
          {chart('oral', jaw === 'upper' ? 1 : -1)}
          {surface('oral').reverse()}
        </tbody>
      </table>
    );
  };
  return (
    <div className={`pn-root${readOnly ? ' pn-readonly' : ''}`}>
      <div className="pn-warning">
        Тестова периокарта · GM: + апікально від ЦЕГ. Клінічні правила потребують погодження.
      </div>
      <div className="pn-legend">
        <span style={{ color: '#2563eb' }}>{tr('yesen_legend')}</span>
        <span style={{ color: '#e11d48' }}>Дно кишені (GM + PPD)</span>
      </div>
      <div className="pn-scroll">
        {renderJaw('upper', UPPER)}
        {renderJaw('lower', LOWER)}
      </div>
    </div>
  );
}
