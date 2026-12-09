export type Jaw = 'upper' | 'lower';
export type Side = 'vest' | 'oral';
export type Metric = 'gm' | 'ppd';
export type Measurement = number | '';
export type ToothData = Record<string, unknown>;
export type Diagnosis = Record<string, ToothData>;
export type Surface = Record<Metric, Measurement[]>;
