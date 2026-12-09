import React from 'react';
import ToothRenderer from './shared/components/ToothRenderer';
import { tooth13Geometry } from './shared/geometry/tooth13';

export default function Tooth23New() {
  return <ToothRenderer number={23} geometry={tooth13Geometry} mirrored />;
}
