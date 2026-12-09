import React from 'react';
import ToothRenderer from './shared/components/ToothRenderer';
import { tooth84Geometry } from './shared/geometry/tooth84';

export default function Tooth84() {
  return <ToothRenderer number={84} geometry={tooth84Geometry} />;
}
