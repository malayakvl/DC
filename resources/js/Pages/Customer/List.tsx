import AuthenticatedLayout from '../../Layouts/AuthenticatedLayout';
import { Head } from '@inertiajs/react';
import React from 'react';
import { useSelector } from 'react-redux';
import { appLangSelector } from '@/Redux/Layout/selectors';
import Lang from 'lang.js';
import DataTable from '../../Components/Table/DataTable';
import { PaginationType } from '@/Constants';
import lngCustomer from '../../Lang/Customer/translation';
import ListHeader from '../../Components/Common/ListHeader';
import {
  GraduationCap,
  CassetteTapeIcon,
  Edit3Icon,
  TrashOffIcon,
  Settings2,
  EyeIcon,
} from 'lucide-react';
import RowActionMenu, { RowActionItem } from '@/Pages/Patient/Partials/RowActionMenu';

export default function List({ customerData }: { customerData: any }) {
  const appLang = useSelector(appLangSelector);
  const msg = new Lang({
    messages: lngCustomer,
    locale: appLang,
  });

  const getRowActions = (item: any): RowActionItem[] => [
    {
      key: 'edit',
      label: msg.get('customer.edit'),
      href: `/customer/edit/${item.id}`,
      icon: <Edit3Icon className="w-4 h-4" />,
    },
    {
      key: 'view',
      label: msg.get('customer.view'),
      href: `/customer/view/${item.id}`,
      icon: <EyeIcon className="w-4 h-4" />,
    },
    {
      key: 'attach',
      label: msg.get('customer.attach'),
      href: `/customer/assign/${item.id}`,
      icon: <CassetteTapeIcon className="w-4 h-4" />,
    },
    {
      key: 'qualification',
      label: 'Освіта та кваліфікація',
      href: `/customer/${item.id}/qualification`,
      icon: <GraduationCap className="w-4 h-4" />,
    },
    {
      key: 'salary-settings',
      label: 'Налаштування оплати праці',
      href: '/salary/settings',
      icon: <Settings2 className="w-4 h-4" />,
    },
    {
      key: 'delete',
      label: msg.get('customer.delete'),
      href: `/customer/delete/${item.id}`,
      icon: <TrashOffIcon className="w-4 h-4" />,
    },
  ];

  return (
    <AuthenticatedLayout header={<Head title="Customers" />}>
      <Head title="Customers" />
      <div className="py-0">
        <div>
          <div className="p-4 sm:p-4 mb-8 content-data bg-content">
            <ListHeader
              title={msg.get('customer.title.list')}
              count={customerData?.length || 0}
              totalLabel={msg.get('customer.title.total')}
              description={msg.get('customer.title.description')}
              createHref="customer/create"
              createLabel={msg.get('customer.title.create')}
              isCreateDisabled={false}
              onCreateClick={null}
            />
            <section className="table-card">
              <DataTable paginationType={PaginationType.CUSTOMERS}>
                {customerData?.map((item: any) => (
                  <tr
                    className="hover:bg-surface-container-low/40 transition-colors group"
                    key={item.id}
                  >
                    <td className="py-3 pl-6 pr-3" style={{ width: '100px' }}>
                      <div className="flex items-center gap-space-md justify-center">
                        <div className="relative shrink-0">
                          <img
                            src={
                              item.avatar ? `/storage/users/${item.avatar}` : '/images/no-photo.png'
                            }
                            width={40}
                            height={40}
                            className="w-15 h-15 rounded object-cover shadow-sm"
                            alt={`${item.first_name} ${item.last_name}`}
                            onError={(e) => {
                              e.currentTarget.src = '/images/no-image.png';
                            }}
                          />
                        </div>
                      </div>
                    </td>
                    <td>{item.first_name}</td>
                    <td>{item.last_name}</td>
                    <td>{item.phone}</td>
                    <td>{item.inn}</td>
                    <td className="list-actn-cell">
                      <RowActionMenu items={getRowActions(item)} />
                      {/*<Link*/}
                      {/*  className="actn-btns"*/}
                      {/*  title={msg.get('customer.edit')}*/}
                      {/*  href={`customer/edit/${item.id}`}*/}
                      {/*>*/}
                      {/*  <Edit3Icon className="list-actn-icon" />*/}
                      {/*</Link>*/}
                      {/*<Link*/}
                      {/*  className="actn-btns"*/}
                      {/*  title={msg.get('customer.attach')}*/}
                      {/*  href={`customer/assign/${item.id}`}*/}
                      {/*>*/}
                      {/*  <CassetteTapeIcon className="list-actn-icon" />*/}
                      {/*</Link>*/}
                      {/*<Link*/}
                      {/*  className="actn-btns"*/}
                      {/*  title={msg.get('customer.salary')}*/}
                      {/*  href={`customer/calculate-salary/${item.id}`}*/}
                      {/*>*/}
                      {/*  <Wallet size={18} className="list-actn-icon" />*/}
                      {/*</Link>*/}
                      {/*<Link*/}
                      {/*  className="actn-btns delete"*/}
                      {/*  title={msg.get('customer.delete')}*/}
                      {/*  href={`customer/delete/${item.id}`}*/}
                      {/*>*/}
                      {/*  <TrashOffIcon className="list-actn-icon" />*/}
                      {/*</Link>*/}
                    </td>
                  </tr>
                ))}
              </DataTable>
            </section>
          </div>
        </div>
      </div>
    </AuthenticatedLayout>
  );
}
