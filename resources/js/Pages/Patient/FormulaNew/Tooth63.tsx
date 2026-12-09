import React from 'react';
import ToothRenderer from './shared/components/ToothRenderer';
import { tooth53Geometry } from './shared/geometry/tooth53';

export default function Tooth63() {
    return <ToothRenderer number={63} geometry={tooth53Geometry} mirrored />;
}
