import React from 'react';
export default function GumRenderer({ path, width }: { path: string; width: number }) {
  return <path className="pdt" d={path} style={{ strokeWidth: width }} pointerEvents="none" />;
}
