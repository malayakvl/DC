import React from 'react';
import ToothRenderer from './shared/components/ToothRenderer';
import { tooth41Geometry } from './shared/geometry/tooth41';

export default function Tooth31New() {
  return <ToothRenderer number={31} geometry={tooth41Geometry} mirrored />;
}
