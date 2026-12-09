import React from 'react';
import ToothRenderer from './shared/components/ToothRenderer';
import { tooth45Geometry } from './shared/geometry/tooth45';

export default function Tooth45New() {
  return <ToothRenderer number={45} geometry={tooth45Geometry} />;
}
