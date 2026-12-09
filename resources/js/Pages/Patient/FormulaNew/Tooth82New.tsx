import React from 'react';
import ToothRenderer from './shared/components/ToothRenderer';
import { tooth82Geometry } from './shared/geometry/tooth82';

export default function Tooth82() {
  return <ToothRenderer number={82} geometry={tooth82Geometry} />;
}
