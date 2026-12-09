import React from 'react';
import ToothRenderer from './shared/components/ToothRenderer';
import { tooth16Geometry } from './shared/geometry/tooth16';

export default function Tooth16New() {
  return <ToothRenderer number={16} geometry={tooth16Geometry} />;
}
