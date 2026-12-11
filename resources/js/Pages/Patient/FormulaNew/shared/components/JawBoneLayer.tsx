import React from 'react';
import BoneRenderer from './BoneRenderer';
const NUMBERS = {
  upper: [18, 17, 16, 15, 14, 13, 12, 11, 21, 22, 23, 24, 25, 26, 27, 28],
  lower: [31, 32, 33, 34, 35, 36, 37, 38, 41, 42, 43, 44, 45, 46, 47, 48],
};
export default function JawBoneLayer({ jaw }: { jaw: keyof typeof NUMBERS }) {
  return (
    <g className={jaw}>
      {NUMBERS[jaw].map((number) => (
        <BoneRenderer key={number} number={number} />
      ))}
    </g>
  );
}
