import React from 'react';
import ToothRenderer from './shared/components/ToothRenderer';
import { tooth48Geometry } from './shared/geometry/tooth48';

export default function Tooth48New() {
  return <ToothRenderer number={48} geometry={tooth48Geometry} />;
}
