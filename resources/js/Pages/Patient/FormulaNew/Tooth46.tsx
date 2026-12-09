import React from 'react';
import ToothRenderer from './shared/components/ToothRenderer';
import { tooth46Geometry } from './shared/geometry/tooth46';

export default function Tooth46() {
  return <ToothRenderer number={46} geometry={tooth46Geometry} />;
}
