import React from 'react';
import ToothRenderer from './shared/components/ToothRenderer';
import { tooth47Geometry } from './shared/geometry/tooth47';

export default function Tooth37New() {
  return <ToothRenderer number={37} geometry={tooth47Geometry} mirrored />;
}
