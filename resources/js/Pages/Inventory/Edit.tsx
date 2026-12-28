import React from 'react';
import { Head } from '@inertiajs/react';
import AuthenticatedLayout from '../../Layouts/AuthenticatedLayout';
import Form, { InventoryProps } from './Partials/Form';

export default function Edit(props: InventoryProps) {
  return <AuthenticatedLayout header={<Head />}>
    <Head title="Інвентаризація" />
    <Form {...props} readOnly={false} />
  </AuthenticatedLayout>;
}
