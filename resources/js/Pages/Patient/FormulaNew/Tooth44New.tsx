import React from 'react';
import ToothRenderer from './shared/components/ToothRenderer';
import { tooth44Geometry } from './shared/geometry/tooth44';

export default function Tooth44New() {
  return <ToothRenderer number={44} geometry={tooth44Geometry} />;
}
