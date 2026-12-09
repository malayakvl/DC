import React from 'react';
import ToothRenderer from './shared/components/ToothRenderer';
import { tooth55Geometry } from './shared/geometry/tooth55';

export default function Tooth55() {
  return <ToothRenderer number={55} geometry={tooth55Geometry} />;
}
