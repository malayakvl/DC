import React from 'react';
import ToothRenderer from './shared/components/ToothRenderer';
import { tooth11Geometry } from './shared/geometry/tooth11';

export default function Tooth21New() {
  return <ToothRenderer number={21} geometry={tooth11Geometry} mirrored />;
}
