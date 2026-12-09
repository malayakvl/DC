import React from 'react';
import ToothRenderer from './shared/components/ToothRenderer';
import { tooth54Geometry } from './shared/geometry/tooth54';

export default function Tooth64New() {
    return <ToothRenderer number={64} geometry={tooth54Geometry} mirrored />;
}
