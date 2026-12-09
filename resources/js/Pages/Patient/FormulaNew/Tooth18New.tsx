import React from 'react';
import ToothRenderer from './shared/components/ToothRenderer';
import { tooth18Geometry } from './shared/geometry/tooth18';
export default function Tooth18New() { return <ToothRenderer number={18} geometry={tooth18Geometry} />; }
