import React, { useRef, useState } from 'react';
import type { Measurement, Metric } from './types';

export default function PerioInput({
  value,
  metric,
  disabled,
  id,
  onCommit,
  onNext,
}: {
  value: Measurement;
  metric: Metric;
  disabled: boolean;
  id: string;
  onCommit: (v: Measurement) => void;
  onNext: () => void;
}) {
  const [draft, setDraft] = useState<string | null>(null);
  const pending = useRef<string | null>(null);
  const commit = () => {
    const text = pending.current;
    pending.current = null;
    setDraft(null);
    if (text === '') onCommit('');
    else if (text !== null && text !== '-' && Number.isInteger(Number(text))) {
      onCommit(Number(text));
    }
  };
  const advance = () => {
    commit();
    onNext();
  };
  return (
    <input
      id={id}
      aria-label={id}
      className="pn-input"
      disabled={disabled}
      inputMode={metric === 'gm' ? 'text' : 'numeric'}
      value={draft ?? String(value)}
      onFocus={(e) => e.currentTarget.select()}
      onChange={(e) => {
        const text = e.currentTarget.value;
        const valid = metric === 'gm' ? /^-?(?:[0-9]|1[0-9])?$/ : /^(?:[0-9]|1[0-9])?$/;
        if (!valid.test(text)) return;
        pending.current = text;
        setDraft(text);
        const deleting = (e.nativeEvent as InputEvent).inputType?.startsWith('delete');
        if (!deleting && /^(?:0|-?[2-9]|-?1[0-9])$/.test(text)) advance();
      }}
      onBlur={commit}
      onKeyDown={(e) => {
        if (e.key === 'Enter') {
          e.preventDefault();
          advance();
        }
      }}
    />
  );
}
