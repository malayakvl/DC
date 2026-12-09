import React from 'react';
import ToothRenderer from './shared/components/ToothRenderer';
import { tooth84Geometry } from './shared/geometry/tooth84';

export default function Tooth74() {
  return <ToothRenderer number={74} geometry={tooth84Geometry} mirrored />;
}
