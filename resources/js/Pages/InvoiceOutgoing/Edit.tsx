import React from 'react';
import { Head } from '@inertiajs/react';
import AuthenticatedLayout from '../../Layouts/AuthenticatedLayout';
import Form from './Partials/Form';
import type { FormProps } from './Partials/model';

export default function Edit(props: FormProps) {
  return (
    <AuthenticatedLayout header={<Head />}>
      <Head title="Видаткова накладна" />
      <Form {...props} mode="edit" />
    </AuthenticatedLayout>
  );
}
