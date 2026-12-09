import React from 'react';
import ToothRenderer from './shared/components/ToothRenderer';
import { tooth14Geometry } from './shared/geometry/tooth14';
export default function Tooth14New() {
    return <ToothRenderer number={14} geometry={tooth14Geometry} />;
}
