import React from 'react';
import ToothRenderer from './shared/components/ToothRenderer';
import { tooth17Geometry } from './shared/geometry/tooth17';

export default function Tooth27New() {
  return <ToothRenderer number={27} geometry={tooth17Geometry} mirrored />;
}
