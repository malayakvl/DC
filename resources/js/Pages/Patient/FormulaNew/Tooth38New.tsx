import React from 'react';
import ToothRenderer from './shared/components/ToothRenderer';
import { tooth48Geometry } from './shared/geometry/tooth48';

export default function Tooth38New() {
  return <ToothRenderer number={38} geometry={tooth48Geometry} mirrored />;
}
