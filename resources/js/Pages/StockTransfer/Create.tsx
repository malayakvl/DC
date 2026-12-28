import React from 'react';
import { Head } from '@inertiajs/react';
import AuthenticatedLayout from '../../Layouts/AuthenticatedLayout';
import Form from './Partials/Form';
import type { TransferProps } from './Partials/model';

export default function Create(props: TransferProps) {
  return (
    <AuthenticatedLayout header={<Head />}>
      <Head title="Створення переміщення" />
      <Form {...props} mode="create" />
    </AuthenticatedLayout>
  );
}
