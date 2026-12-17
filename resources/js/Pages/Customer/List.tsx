import AuthenticatedLayout from '../../Layouts/AuthenticatedLayout';
import { Head } from '@inertiajs/react';
import React, { useState } from 'react';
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
  Users,
  MailPlus,
} from 'lucide-react';

import RowActionMenu, { RowActionItem } from '@/Pages/Patient/Partials/RowActionMenu';

import ClinicInvitations from './Components/ClinicInvitations';

type TabType = 'employees' | 'invitations';

interface Props {
  customerData: any;
  canInvite?: boolean;
}

export default function List({ customerData, canInvite = false }: Props) {
  const appLang = useSelector(appLangSelector);

  const [activeTab, setActiveTab] = useState<TabType>('employees');

  const msg = new Lang({
    messages: lngCustomer,
    locale: appLang,
  });

  const tabs = [
    {
      key: 'employees' as const,
      label: msg.get('customer.tab_emploee'),
      icon: Users,
    },
    {
      key: 'invitations' as const,
      label: msg.get('customer.tab_invite'),
      icon: MailPlus,
    },
  ];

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
      label: msg.get('customer.personal_information'),
      href: `/customer/view-professional-profile/${item.id}`,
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
        <div className="p-4 sm:p-4 mb-8 content-data bg-content">
          {/* Заголовок сторінки */}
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

          {/* Tabs */}
          <div
            className="mb-6 flex items-center gap-6
                          overflow-x-auto border-b
                          border-slate-200"
          >
            {tabs.map((tab) => {
              const Icon = tab.icon;
              const isActive = activeTab === tab.key;

              return (
                <button
                  key={tab.key}
                  type="button"
                  aria-pressed={isActive}
                  onClick={() => setActiveTab(tab.key)}
                  className={`
                    relative flex shrink-0 items-center
                    gap-2 whitespace-nowrap px-1 py-3
                    text-sm font-medium transition-colors
                    border-b-2
                    ${
                      isActive
                        ? 'border-teal-600 text-teal-600'
                        : 'border-transparent text-slate-500 hover:text-teal-600'
                    }
                  `}
                >
                  <Icon size={18} />
                  {tab.label}
                </button>
              );
            })}
          </div>

          {/* Співробітники */}
          {activeTab === 'employees' && (
            <section className="table-card">
              <DataTable paginationType={PaginationType.CUSTOMERS}>
                {customerData?.map((item: any) => (
                  <tr
                    className="hover:bg-surface-container-low/40
                               transition-colors group"
                    key={item.id}
                  >
                    <td className="py-3 pl-6 pr-3" style={{ width: '100px' }}>
                      <div
                        className="flex items-center
                                      gap-space-md justify-center"
                      >
                        <div className="relative shrink-0">
                          <img
                            src={
                              item.avatar ? `/storage/users/${item.avatar}` : '/images/no-photo.png'
                            }
                            width={40}
                            height={40}
                            className="w-15 h-15 rounded
                                       object-cover shadow-sm"
                            alt={`${item.first_name} ${item.last_name}`}
                            onError={(event) => {
                              event.currentTarget.src = '/images/no-image.png';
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
                    </td>
                  </tr>
                ))}
              </DataTable>
            </section>
          )}

          {/* Запрошення */}
          {activeTab === 'invitations' && <ClinicInvitations canInvite={canInvite} msg={msg} />}
        </div>
      </div>
    </AuthenticatedLayout>
  );
}
