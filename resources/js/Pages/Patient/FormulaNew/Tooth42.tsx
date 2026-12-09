import React from 'react';
import ToothRenderer from './shared/components/ToothRenderer';
import { tooth42Geometry } from './shared/geometry/tooth42';

export default function Tooth42() {
  return <ToothRenderer number={42} geometry={tooth42Geometry} />;
}
