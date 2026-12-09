import React from 'react';
import ToothRenderer from './shared/components/ToothRenderer';
import { tooth83Geometry } from './shared/geometry/tooth83';

export default function Tooth73() {
  return <ToothRenderer number={73} geometry={tooth83Geometry} mirrored />;
}
