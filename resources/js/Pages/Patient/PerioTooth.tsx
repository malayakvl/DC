import React from 'react';

const labels: Record<string, string> = {
  exist: 'Наявний',
  absent: 'Відсутній',
  implant: 'Імплантат',
  crown: 'Коронка',
  middlepart: 'Проміжна частина протеза',
};

export default function PerioTooth({ number, status }: { number: number; status: unknown }) {
  const kind =
    typeof status === 'string' && Object.prototype.hasOwnProperty.call(labels, status)
      ? status
      : 'exist';
  const label = `${number} — ${labels[kind]}`;
  return (
    <div className={`pn-tooth pn-tooth-${kind}`} title={label}>
      <svg viewBox="0 0 60 76" role="img" aria-label={label}>
        {kind === 'exist' && (
          <rect
            x="12"
            y="5"
            width="36"
            height="64"
            rx="8"
            fill="#fff8e7"
            stroke="#b9a98a"
            strokeWidth="1.5"
          />
        )}
        {kind === 'absent' && (
          <g fill="none" stroke="#94a3b8" strokeWidth="1.5">
            <rect x="12" y="5" width="36" height="64" rx="8" strokeDasharray="4 3" />
            <path d="M20 26 L40 48 M40 26 L20 48" strokeWidth="2" />
          </g>
        )}
        {kind === 'implant' && (
          <g stroke="#64748b" strokeLinejoin="round">
            <rect x="22" y="6" width="16" height="62" rx="4" fill="#cbd5e1" />
            <path d="M16 13 H44 V21 H16 Z" fill="#e2e8f0" />
            {[29, 37, 45, 53, 61].map((y) => (
              <path
                key={y}
                d={`M17 ${y + 3} L43 ${y - 3}`}
                strokeWidth="2.5"
                strokeLinecap="round"
              />
            ))}
          </g>
        )}
        {kind === 'crown' && (
          <g>
            <rect x="12" y="5" width="36" height="64" rx="8" fill="#fff8e7" stroke="#b9a98a" />
            <rect
              x="8"
              y="23"
              width="44"
              height="30"
              rx="6"
              fill="#cbd5e1"
              stroke="#64748b"
              strokeWidth="1.5"
            />
          </g>
        )}
        {kind === 'middlepart' && (
          <g stroke="#64748b">
            <path d="M0 32 H60 M0 44 H60" strokeWidth="3" />
            <rect x="8" y="23" width="44" height="30" rx="6" fill="#cbd5e1" strokeWidth="1.5" />
          </g>
        )}
      </svg>
      <span className="pn-tooth-number">{number}</span>
    </div>
  );
}
