import React from 'react';
import ToothRenderer from './shared/components/ToothRenderer';
import { tooth83Geometry } from './shared/geometry/tooth83';

export default function Tooth83() {
  return <ToothRenderer number={83} geometry={tooth83Geometry} />;
}
