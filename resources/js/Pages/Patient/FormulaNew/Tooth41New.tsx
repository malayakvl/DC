import React from 'react';
import ToothRenderer from './shared/components/ToothRenderer';
import { tooth41Geometry } from './shared/geometry/tooth41';

export default function Tooth41New() {
  return <ToothRenderer number={41} geometry={tooth41Geometry} />;
}
