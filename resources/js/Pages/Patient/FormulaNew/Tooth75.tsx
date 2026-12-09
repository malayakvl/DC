import React from 'react';
import ToothRenderer from './shared/components/ToothRenderer';
import { tooth85Geometry } from './shared/geometry/tooth85';

export default function Tooth75() {
  return <ToothRenderer number={75} geometry={tooth85Geometry} mirrored />;
}
