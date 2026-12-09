import React from 'react';
import ToothRenderer from './shared/components/ToothRenderer';
import { tooth52Geometry } from './shared/geometry/tooth52';

export default function Tooth62New() {
    return <ToothRenderer number={62} geometry={tooth52Geometry} mirrored />;
}
