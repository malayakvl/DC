import React from 'react';
import ToothRenderer from './shared/components/ToothRenderer';
import { tooth51Geometry } from './shared/geometry/tooth51';

export default function Tooth61New() {
    return <ToothRenderer number={61} geometry={tooth51Geometry} mirrored />;
}
