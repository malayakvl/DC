import React from 'react';
import ToothRenderer from './shared/components/ToothRenderer';
import { tooth11Geometry } from './shared/geometry/tooth11';

export default function Tooth11() {
    return <ToothRenderer number={11} geometry={tooth11Geometry} />;
}
