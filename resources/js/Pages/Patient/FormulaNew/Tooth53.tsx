import React from 'react';
import ToothRenderer from './shared/components/ToothRenderer';
import { tooth53Geometry } from './shared/geometry/tooth53';
export default function Tooth53() {
  return <ToothRenderer number={53} geometry={tooth53Geometry} />;
}
