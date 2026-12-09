import React from 'react';
import ToothRenderer from './shared/components/ToothRenderer';
import { tooth42Geometry } from './shared/geometry/tooth42';

export default function Tooth32New() {
  return <ToothRenderer number={32} geometry={tooth42Geometry} mirrored />;
}
