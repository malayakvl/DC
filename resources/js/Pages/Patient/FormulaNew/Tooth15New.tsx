import React from 'react';
import ToothRenderer from './shared/components/ToothRenderer';
import { tooth15Geometry } from './shared/geometry/tooth15';
export default function Tooth15New() { return <ToothRenderer number={15} geometry={tooth15Geometry} />; }
