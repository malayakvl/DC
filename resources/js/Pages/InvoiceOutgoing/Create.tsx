import React from 'react';
import { Head } from '@inertiajs/react';
import AuthenticatedLayout from '../../Layouts/AuthenticatedLayout';
import Form from './Partials/Form';
import type { FormProps } from './Partials/model';

export default function Create(props: FormProps) {
  return (
    <AuthenticatedLayout header={<Head />}>
      <Head title="Створення видаткової накладної" />
      <Form {...props} mode="create" />
    </AuthenticatedLayout>
  );
}
