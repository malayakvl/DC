import AuthenticatedLayout from '../../Layouts/AuthenticatedLayout';
import { Head } from '@inertiajs/react';
import Form from './Partials/Form';
import type { ComponentProps } from 'react';
export default function Page(props: ComponentProps<typeof Form>) {
  return <AuthenticatedLayout header={<Head title="Act" />}>
    <div className="py-0"><div><div className="p-4 sm:p-4 mb-8 content-data bg-content">
      <Form key={props.formData?.id ?? 'new'} {...props} />
    </div></div></div>
  </AuthenticatedLayout>;
}
