import React from 'react';
import { PSRContent } from './index';

type PsrData = { values?: string[]; stars?: number[]; minuses?: number[] };

export default function PSRView({ data }: { data: PsrData }) {
  return <PSRContent data={data} readOnly />;
}
