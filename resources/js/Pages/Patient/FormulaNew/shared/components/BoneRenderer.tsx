import React from 'react';
import { boneGeometry } from '../geometry/boneGeometry';
import { useBoneDiagnosis } from '../hooks/useBoneDiagnosis';
import GumRenderer from './GumRenderer';
export default function BoneRenderer({ number }: { number: number }) {
  const { readOnly, stage, canEdit, hover, click, gumWidth } = useBoneDiagnosis(number);
  const geometry = boneGeometry[number];
  if (!geometry) return null;
  const paths = geometry[stage ?? 'healthy'];
  return;
  <g
    className="df-bone top"
    onMouseEnter={readOnly ? undefined : () => hover(true)}
    onMouseLeave={readOnly ? undefined : () => hover(false)}
    onClick={readOnly ? undefined : click}
  >
    <g className={stage ?? undefined}>
      <path
        className="pdtfill"
        d={paths.fill}
        style={{ strokeWidth: 2, opacity: stage ? 1 : 0, cursor: canEdit ? 'pointer' : undefined }}
        pointerEvents={readOnly ? 'none' : 'all'}
      />
      {stage && <GumRenderer path={paths.edge} width={gumWidth} />}
    </g>
  </g>;
}
