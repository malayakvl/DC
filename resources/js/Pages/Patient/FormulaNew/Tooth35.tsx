import React from 'react';
import ToothRenderer from './shared/components/ToothRenderer';
import { tooth45Geometry } from './shared/geometry/tooth45';

export default function Tooth35() {
  return <ToothRenderer number={35} geometry={tooth45Geometry} mirrored />;
}
