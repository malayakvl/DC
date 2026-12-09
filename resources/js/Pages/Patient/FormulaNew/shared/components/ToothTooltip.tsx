import React, { useCallback, useEffect, useRef, useState, useLayoutEffect, useMemo } from 'react';
import { createPortal } from 'react-dom';
import { useSelector } from 'react-redux';
import Lang from 'lang.js';
import { appLangSelector } from '@/Redux/Layout/selectors';
import lngFormula from '@/Lang/Formula/translation';
import {
  getToothMeta,
  getToothActiveDiagnozis,
  formatToothTitle,
} from '../../../Partials/ViewFormulaDiagnozis';

type Point = { x: number; y: number };

export function useToothTooltip(enabled: boolean, readOnly: boolean) {
  const [point, setPoint] = useState<Point | null>(null);
  const timer = useRef<ReturnType<typeof setTimeout> | null>(null);
  const close = useCallback(() => {
    if (timer.current !== null) clearTimeout(timer.current);
    timer.current = null;
    setPoint(null);
  }, []);
  useEffect(() => {
    if (!enabled) close();
    return () => {
      if (timer.current !== null) clearTimeout(timer.current);
    };
  }, [enabled, close]);
  useEffect(() => {
    if (!point) return;
    const key = (e: KeyboardEvent) => {
      if (e.key === 'Escape') close();
    };
    window.addEventListener('keydown', key);
    window.addEventListener('pointerdown', close);
    window.addEventListener('scroll', close, true);
    window.addEventListener('resize', close);
    return () => {
      window.removeEventListener('keydown', key);
      window.removeEventListener('pointerdown', close);
      window.removeEventListener('scroll', close, true);
      window.removeEventListener('resize', close);
    };
  }, [point, close]);
  return {
    point: enabled ? point : null,
    close,
    enter: (e: React.PointerEvent<SVGGElement>) => {
      if (!enabled || e.pointerType === 'touch') return;
      close();
      const p = { x: e.clientX, y: e.clientY };
      timer.current = setTimeout(() => {
        timer.current = null;
        setPoint(p);
      }, 280);
    },
    leave: (e: React.PointerEvent<SVGGElement>) => {
      if (e.pointerType !== 'touch') close();
    },
    tap: (e: React.PointerEvent<SVGGElement>) => {
      if (enabled && readOnly && e.pointerType === 'touch')
        setPoint({ x: e.clientX, y: e.clientY });
    },
  };
}

export default function ToothTooltip({
  number,
  tooth,
  point,
}: {
  number: number;
  tooth: Record<string, any>;
  point: Point;
}) {
  const appLang = useSelector(appLangSelector);
  const msg = useMemo(() => new Lang({ messages: lngFormula, locale: appLang }), [appLang]);
  const meta = getToothMeta(number);
  const keys = getToothActiveDiagnozis(tooth);
  const ref = useRef<HTMLDivElement>(null);
  const [position, setPosition] = useState<Point | null>(null);
  useLayoutEffect(() => {
    const el = ref.current;
    if (!el) return;
    const { width, height } = el.getBoundingClientRect();
    const x = Math.max(8, Math.min(point.x + 16, window.innerWidth - width - 8));
    const y = Math.max(
      8,
      Math.min(
        point.y + 18 + height <= window.innerHeight - 8 ? point.y + 18 : point.y - height - 12,
        window.innerHeight - height - 8
      )
    );
    setPosition({ x, y });
  }, [point, tooth, appLang]);

  return createPortal(
    <div
      ref={ref}
      role="tooltip"
      className="rounded-xl border border-slate-200 bg-white p-3 shadow-xl text-slate-800"
      style={{
        position: 'fixed',
        zIndex: 9999,
        pointerEvents: 'none',
        width: 290,
        maxWidth: 'calc(100vw - 16px)',
        maxHeight: 'calc(100vh - 16px)',
        overflow: 'hidden',
        left: position?.x ?? 0,
        top: position?.y ?? 0,
        visibility: position ? 'visible' : 'hidden',
      }}
    >
      <div className="flex items-center gap-2 border-b border-slate-100 pb-2 mb-2">
        <span className="rounded-lg bg-teal-50 border border-teal-200 text-teal-800 font-bold text-sm px-2 py-1">
          {number}
        </span>
        <div>
          <div className="text-xs font-bold">{formatToothTitle(meta, false)}</div>
          <div className="text-[11px] text-slate-500">
            {meta.jaw === 'ВЧ' ? 'Верхня щелепа' : 'Нижня щелепа'}
          </div>
        </div>
      </div>
      {keys.length ? (
        <div className="flex flex-wrap gap-1.5">
          {keys.map((key) => (
            <span
              key={key}
              className={`rounded border border-teal-200 bg-teal-50 text-teal-800 px-2 py-1 text-xs ${tooth[`${key}_color`] || ''}`}
            >
              {msg.get(`formula.${key}`)}
              {key === 'parodontit' && tooth.parodontit_stage
                ? ` ${msg.get(`formula.${tooth.parodontit_stage}`)}`
                : ''}
            </span>
          ))}
        </div>
      ) : (
        <div className="text-xs text-slate-500">Діагнози не зафіксовано</div>
      )}
    </div>,
    document.body
  );
}
