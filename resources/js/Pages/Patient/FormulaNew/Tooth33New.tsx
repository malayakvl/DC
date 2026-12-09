import React from 'react';
import ToothRenderer from './shared/components/ToothRenderer';
import { tooth43Geometry } from './shared/geometry/tooth43';

export default function Tooth33New() {
  return <ToothRenderer number={33} geometry={tooth43Geometry} mirrored />;
}
