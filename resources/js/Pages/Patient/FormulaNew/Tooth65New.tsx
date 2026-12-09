import React from 'react';
import ToothRenderer from './shared/components/ToothRenderer';
import { tooth55Geometry } from './shared/geometry/tooth55';

export default function Tooth65New() {
    return <ToothRenderer number={65} geometry={tooth55Geometry} mirrored />;
}
