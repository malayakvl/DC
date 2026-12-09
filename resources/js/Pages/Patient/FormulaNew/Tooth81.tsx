import React from 'react';
import ToothRenderer from './shared/components/ToothRenderer';
import { tooth81Geometry } from './shared/geometry/tooth81';

export default function Tooth81() {
  return <ToothRenderer number={81} geometry={tooth81Geometry} />;
}
