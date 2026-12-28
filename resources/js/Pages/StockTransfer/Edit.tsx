import React from 'react';
import { Head } from '@inertiajs/react';
import AuthenticatedLayout from '../../Layouts/AuthenticatedLayout';
import Form from './Partials/Form';
import type { TransferProps } from './Partials/model';

export default function Edit(props: TransferProps) {
  return (
    <AuthenticatedLayout header={<Head />}>
      <Head title="Переміщення" />
      <Form {...props} mode="edit" />
    </AuthenticatedLayout>
  );
}
