import AuthenticatedLayout from '../../Layouts/AuthenticatedLayout';
import { Head } from '@inertiajs/react';
import React from 'react';
import { useSelector } from 'react-redux';
import { appLangSelector } from '@/Redux/Layout/selectors';
import Lang from 'lang.js';
import lngMaterial from '../../Lang/Material/translation';
import DataTable from '../../Components/Table/DataTable';
import { PaginationType } from '@/Constants';
import { Link } from '@inertiajs/react';
import { Filters } from './Partials/Filters';
import ListHeader from '../../Components/Common/ListHeader';
import { Edit3Icon, TrashOffIcon, TrendingUpDownIcon } from 'lucide-react';

export default function List({
  listData,
  categoryData,
  supplierData,
  currency,
}: {
  listData: any;
  categoryData: any;
  supplierData: any;
  currency: any;
}) {
  const appLang = useSelector(appLangSelector);
  const msg = new Lang({
    messages: lngMaterial,
    locale: appLang,
  });
  console.log(listData);

  return (
    <AuthenticatedLayout header={<Head />}>
      <Head title={msg.get('material.title.list')} />
      <div className="py-0">
        <div>
          <div className="p-4 sm:p-4 mb-8 content-data bg-content">
            <ListHeader
              title={msg.get('material.title.list')}
              count={listData?.total || 0}
              totalLabel={msg.get('material.title.total')}
              description={msg.get('material.title.description')}
              createHref="material/create"
              createLabel={msg.get('material.title.create')}
              isCreateDisabled={false}
              onCreateClick={null}
            />
            <section className="table-card">
              <Filters
                categories={categoryData}
                supplierData={supplierData}
                msg={msg}
                totalItems={listData.total}
                filters={{
                  search: '',
                  category_id: null,
                  supplier_id: null,
                }}
              />

              <DataTable paginationType={PaginationType.MATERIALS}>
                {listData.data &&
                  listData.data.map((item: any) => (
                    <tr className="hover:bg-slate-50/80 transition group" key={item.id}>
                      {/* Фото и название */}
                      <td className="py-3.5 px-4 align-middle">
                        <div className="flex items-center gap-3 pl-[10px]">
                          <div className="w-14 h-14 rounded-lg bg-slate-100 border border-slate-200/80 overflow-hidden shrink-0 flex items-center justify-center">
                            <img
                              src={
                                item.image
                                  ? `/storage/materials/${item.id}/${item.image}`
                                  : '/images/no-photo.png'
                              }
                              className="w-full h-full object-cover"
                              alt={item.name}
                              onError={(e) => {
                                e.currentTarget.src = '/images/no-photo.png';
                              }}
                            />
                          </div>
                          <div className="min-w-0 flex-1">
                            <div className="text-sm font-semibold text-slate-900 max-w-[550px]">
                              {item.name}
                            </div>
                            <div className="flex items-center gap-2 mt-0.5 text-xs text-slate-500">
                              {item.producerName && (
                                <span className="font-bold">{item.producerName}</span>
                              )}
                              {item.producerName && item.categoryName && (
                                <span className="text-slate-300">•</span>
                              )}
                              {item.categoryName && (
                                <span className="px-1.5 py-0.5 rounded-md text-[11px] font-semibold bg-slate-100 text-slate-600 border border-slate-200">
                                  {item.categoryName}
                                </span>
                              )}
                              {item.unitName && (
                                <span className="px-1.5 py-0.5 rounded-md text-[11px] font-semibold bg-[#ecfdf5] text-[#17998d] border border-[#a7f3d0]">
                                  {item.unitName}
                                </span>
                              )}
                            </div>
                          </div>
                        </div>
                      </td>

                      {/* Ціна закупівлі */}
                      <td className="py-3.5 px-4 align-middle whitespace-nowrap">
                        <div className="font-mono text-sm text-slate-600 tabular-nums">
                          {item.price} {currency}
                        </div>
                      </td>

                      {/* Роздрібна ціна та відсоток */}
                      <td className="py-3.5 px-4 align-middle whitespace-nowrap">
                        <div className="flex items-center gap-2.5">
                          <span className="font-mono text-sm font-semibold text-slate-900 tabular-nums">
                            {item.retail_price} {currency}
                          </span>
                          {item.percent ? (
                            <span className="inline-flex items-center gap-0.5 px-2 py-0.5 rounded-full text-[11px] font-bold bg-emerald-50 text-emerald-700 border border-emerald-200">
                              <TrendingUpDownIcon className="w-[14px] h-[14px]" />+{item.percent}%
                            </span>
                          ) : null}
                        </div>
                      </td>
                      <td>
                        <div className="text-sm text-slate-600 tabular-nums">
                          {item.weight
                            ? `${parseFloat(item.weight)} ${item.weightUnitName || ''}`
                            : ''}
                        </div>
                      </td>

                      {/* Дії (Редагувати / Видалити) */}
                      <td>
                        <div className="tbl-actions-block">
                          <Link
                            className="actn-btns"
                            title={msg.get('filial.filial.edit') || 'Редагувати'}
                            href={`material/edit/${item.id}`}
                          >
                            <Edit3Icon className="actn-icons" />
                          </Link>
                          <Link
                            className="actn-btns"
                            title={msg.get('filial.filial.delete') || 'Видалити'}
                            href={`material/delete/${item.id}`}
                          >
                            <TrashOffIcon className="actn-icons" />
                          </Link>
                        </div>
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
