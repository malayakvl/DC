import React from 'react';
import ToothRenderer from './shared/components/ToothRenderer';
import { tooth12Geometry } from './shared/geometry/tooth12';

export default function Tooth22New() {
  return <ToothRenderer number={22} geometry={tooth12Geometry} mirrored />;
}
