import React from 'react';
import ToothRenderer from './shared/components/ToothRenderer';
import { tooth46Geometry } from './shared/geometry/tooth46';

export default function Tooth36New() {
  return <ToothRenderer number={36} geometry={tooth46Geometry} mirrored />;
}
