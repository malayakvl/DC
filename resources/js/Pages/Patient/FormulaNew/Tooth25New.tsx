import React from 'react';
import ToothRenderer from './shared/components/ToothRenderer';
import { tooth15Geometry } from './shared/geometry/tooth15';

export default function Tooth25New() {
  return <ToothRenderer number={25} geometry={tooth15Geometry} mirrored />;
}
