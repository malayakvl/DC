import React from 'react';
import ToothRenderer from './shared/components/ToothRenderer';
import { tooth52Geometry } from './shared/geometry/tooth52';
export default function Tooth52() {
  return <ToothRenderer number={52} geometry={tooth52Geometry} />;
}
