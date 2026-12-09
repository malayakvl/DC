import React from 'react';
import ToothRenderer from './shared/components/ToothRenderer';
import { tooth43Geometry } from './shared/geometry/tooth43';

export default function Tooth43New() {
  return <ToothRenderer number={43} geometry={tooth43Geometry} />;
}
