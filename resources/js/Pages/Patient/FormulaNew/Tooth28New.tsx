import React from 'react';
import ToothRenderer from './shared/components/ToothRenderer';
import { tooth18Geometry } from './shared/geometry/tooth18';

export default function Tooth28New() {
  return <ToothRenderer number={28} geometry={tooth18Geometry} mirrored />;
}
