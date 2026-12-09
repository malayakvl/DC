import React from 'react';
import ToothRenderer from './shared/components/ToothRenderer';
import { tooth16Geometry } from './shared/geometry/tooth16';

export default function Tooth26New() {
  return <ToothRenderer number={26} geometry={tooth16Geometry} mirrored />;
}
