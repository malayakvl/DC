import React from 'react';
import ToothRenderer from './shared/components/ToothRenderer';
import { tooth51Geometry } from './shared/geometry/tooth51';
export default function Tooth51() {
  return <ToothRenderer number={51} geometry={tooth51Geometry} />;
}
