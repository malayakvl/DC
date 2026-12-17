import AuthenticatedLayout from '../../Layouts/AuthenticatedLayout';
import { Head } from '@inertiajs/react';
import Form from './Partials/Form';
import React, { ComponentProps } from 'react';
import { useSelector } from 'react-redux';
import { appLangSelector } from '@/Redux/Layout/selectors';
import Lang from 'lang.js';
import lngAct from '../../Lang/Act/translation';

export default function Page(props: ComponentProps<typeof Form>) {
  const appLang = useSelector(appLangSelector);
  const msg = new Lang({ messages: lngAct, locale: appLang });
  return (
    <AuthenticatedLayout header={<Head title={msg.get('act.title.list')} />}>
      <Head title={msg.get('act.title.list')} />
      <div className="py-0">
        <div>
          <div className="p-4 sm:p-4 mb-8 content-data bg-content">
            <Form key={props.formData?.id ?? 'new'} {...props} />
          </div>
        </div>
      </div>
    </AuthenticatedLayout>
  );
}
