import React from 'react';
import ToothRenderer from './shared/components/ToothRenderer';
import { tooth12Geometry } from './shared/geometry/tooth12';

export default function Tooth12New() {
    return <ToothRenderer number={12} geometry={tooth12Geometry} />;
}
