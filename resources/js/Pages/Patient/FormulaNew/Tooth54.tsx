import React from 'react';
import ToothRenderer from './shared/components/ToothRenderer';
import { tooth54Geometry } from './shared/geometry/tooth54';
export default function Tooth54() {
  return <ToothRenderer number={54} geometry={tooth54Geometry} />;
}
