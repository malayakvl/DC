import AuthenticatedLayout from '../../Layouts/AuthenticatedLayout';
import { Head } from '@inertiajs/react';
import Form from './Partials/Form';

export default function Create({
  clinicData,
  statusData,
  customerData,
  producerData,
  storeData,
  formData,
  currencyData,
  unitsData,
  taxData,
}: {
  clinicData: any;
  statusData: any;
  customerData: any;
  producerData: any;
  storeData: any;
  formData: any;
  currencyData: any;
  unitsData: any;
  taxData: any;
}) {
  return (
    <AuthenticatedLayout header={<Head title="Invoice" />}>
      <Head title="Invoice" />
      <div className="py-0">
        <div>
          <div className="p-4 sm:p-4 mb-8 content-data bg-content">
            <Form
              clinicData={clinicData}
              statusData={statusData}
              customerData={customerData}
              producerData={producerData}
              storeData={storeData}
              formData={formData}
              currencyData={currencyData}
              unitsData={unitsData}
              taxData={taxData}
            />
          </div>
        </div>
      </div>
    </AuthenticatedLayout>
  );
}
