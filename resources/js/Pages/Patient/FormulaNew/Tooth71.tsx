import React from 'react';
import ToothRenderer from './shared/components/ToothRenderer';
import { tooth81Geometry } from './shared/geometry/tooth81';

export default function Tooth71() {
  return <ToothRenderer number={71} geometry={tooth81Geometry} mirrored />;
}
