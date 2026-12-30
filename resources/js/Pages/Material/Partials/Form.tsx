import { useForm } from '@inertiajs/react';
import React, { useEffect, useState } from 'react';
import { appLangSelector } from '@/Redux/Layout/selectors';
import Lang from 'lang.js';
import lngMaterial from '../../../Lang/Material/translation';
import InputText from '../../../Components/Form/InputText';
import InputTreeSelect from '../../../Components/Form/InputTreeSelect';
import { emptyProducersAutocompleteAction, findProducersAction } from '@/Redux/Clinic';
import { useSelector } from 'react-redux';
import { useAppDispatch } from '@/hooks';
import { userSearchResultsSelector } from '@/Redux/Clinic/selectors';
import { categoryPercentSelector, sizeSearchResultsSelector } from '@/Redux/Material/selectors';
import {
  emptySizeAction,
  findSizeAction,
  findPercentAction,
  setPercentAction,
} from '@/Redux/Material';
import InputSelect from '../../../Components/Form/InputSelect';
import StickyFormFooter from '../../../Components/Common/StickyFormFooter';
import FormHeader from '../../../Components/Common/FormHeader';
import MaterialKitItems, { type KitItem } from './MaterialKitItems';
import MaterialAccounting, { type MaterialType } from './MaterialAccounting';

export default function Form({
  clinicData,
  formData,
  categoryData,
  unitsData,
  photoPath = null,
  currency,
}: {
  clinicData: any;
  formData: any;
  categoryData: any;
  unitsData: any;
  photoPath: any;
  currency: any;
}) {
  const appLang = useSelector(appLangSelector);
  const msg = new Lang({
    messages: lngMaterial,
    locale: appLang,
  });
  const dispatch = useAppDispatch();
  const [selectedFile, setSelectedFile] = useState<File | undefined>();
  const [preview, setPreview] = useState(photoPath ? photoPath : '/images/no-image.png');
  const { data, setData, processing, post, recentlySuccessful, progress, errors } = useForm({
    name: formData.name || '',
    price: formData.price || '',
    retail_price: formData.retail_price || '',
    clinic_id: clinicData.id,
    category_id: formData.category_id || '',
    unit: formData.unit || '',
    unit_id: formData.unit_id || '',
    weightunit_id: formData.weightunit_id || '',
    weight: formData.weight || '',
    producer: formData.producer || '',
    percent: formData.percent || '',
    price_per_unit: formData.price_per_unit || '',
    articul: formData.articul || '',
    is_instrument: [true, 1, '1', 'true'].includes(formData.is_instrument),
    is_kit: [true, 1, '1', 'true'].includes(formData.is_kit),
    is_retail: [true, 1, '1', 'true'].includes(formData.is_retail),
    expected_uses: formData.expected_uses ?? '',
    kit_items: (formData.kit_items ?? []).map((item: any, index: number): KitItem => ({
      client_id: `existing-${item.material_id ?? index}-${index}`,
      material_id: item.material_id,
      name: item.name ?? item.material?.name ?? '',
      articul: item.articul ?? item.material?.articul ?? '',
      is_instrument: [true, 1, '1', 'true'].includes(
        item.is_instrument ?? item.material?.is_instrument
      ),
      unit_id: item.unit_id ?? item.material?.weightunit_id ?? '',
      quantity: item.quantity ?? 1,
      expected_uses: item.expected_uses ?? item.material?.expected_uses ?? '',
    })) as KitItem[],
    file: null as File | null,
  });
  const materialType: MaterialType = data.is_kit
    ? 'kit'
    : data.is_instrument
      ? 'instrument'
      : data.is_retail
        ? 'retail'
        : 'material';

  const handleMaterialTypeChange = (type: MaterialType) => {
    setData({
      ...data,
      is_instrument: type === 'instrument',
      is_kit: type === 'kit',
      is_retail: type === 'retail',
      expected_uses: type === 'instrument' ? data.expected_uses : '',
      kit_items: type === 'kit' ? data.kit_items : [],
    });
  };

  const [, setHideFields] = useState(false);
  const serchResults = useSelector(userSearchResultsSelector);
  const searchSizeResults = useSelector(sizeSearchResultsSelector);
  const categoryPercent = useSelector(categoryPercentSelector);

  useEffect(() => {
    if (!selectedFile) {
      setPreview(photoPath ? photoPath : '/images/no-image.png');
      return;
    }

    const objectUrl = URL.createObjectURL(selectedFile);
    setPreview(objectUrl);

    return () => URL.revokeObjectURL(objectUrl);
  }, [selectedFile, photoPath]);

  useEffect(() => {
    if (categoryPercent) {
      dispatch(setPercentAction(parseFloat(categoryPercent).toFixed(2)));
    }
  }, [categoryPercent]);

  const handleChange = (e: React.ChangeEvent<HTMLInputElement | HTMLSelectElement>) => {
    const key = e.target.id;
    const value = e.target.type === 'checkbox' ? e.target.checked : e.target.value;
    setData(key as any, value);
  };

  useEffect(() => {
    if (data.price && categoryPercent) {
      const _pRice = parseFloat(data.price as string);
      const percent = 1 + parseFloat(categoryPercent) / 100;
      const retailValue = (_pRice * percent).toFixed(2);

      setData((prev) => ({
        ...prev,
        retail_price: retailValue,
        price_per_unit: calcPricePerUnit(retailValue, prev.weight),
      }));
    } else {
      const _cat = categoryData.find((_d: any) => _d.id == data.category_id);
      if (_cat) dispatch(setPercentAction(parseFloat(_cat.percent).toFixed(2)));
    }
  }, [data.price]);

  const handleChangePrice = (e: React.ChangeEvent<HTMLInputElement>) => {
    const value = e.target.value;
    const percent = categoryPercent ? 1 + parseFloat(categoryPercent) / 100 : 1;
    const retail = value ? (parseFloat(value) * percent).toFixed(2) : '';

    setData((prev) => ({
      ...prev,
      price: value,
      retail_price: retail,
      price_per_unit: calcPricePerUnit(retail, prev.weight),
    }));
  };

  const handleChangeRetailPrice = (e: React.ChangeEvent<HTMLInputElement>) => {
    const value = e.target.value;

    setData((prev) => ({
      ...prev,
      retail_price: value,
      price_per_unit: calcPricePerUnit(value, prev.weight),
    }));

    if (data.price) {
      const priceVal = parseFloat(data.price as string);
      if (priceVal > 0) {
        const percent = ((parseFloat(value) - priceVal) / priceVal) * 100;
        dispatch(setPercentAction(percent.toFixed(2)));
      }
    }
  };

  const handleChangeSize = (e: React.ChangeEvent<HTMLInputElement>) => {
    const value = e.target.value;

    if (value.length >= 1) {
      dispatch(findSizeAction(value));
    } else {
      dispatch(emptySizeAction());
      setHideFields(false);
    }

    setData((prev) => ({
      ...prev,
      weight: value,
      price_per_unit: calcPricePerUnit(prev.retail_price, value),
    }));
  };

  const handleChangeSelect = (e: React.ChangeEvent<HTMLSelectElement>) => {
    const key = e.target.id;
    const value = e.target.value;

    if (key === 'unit_id') {
      const unit = unitsData.find((u: any) => u.id == value);
      setData((prev) => ({
        ...prev,
        unit_id: value,
        weight: unit?.unit_qty ?? prev.weight,
        price_per_unit: calcPricePerUnit(prev.retail_price, unit?.unit_qty ?? prev.weight),
      }));
      return;
    }

    if (key === 'category_id') {
      dispatch(findPercentAction(value));
    }

    setData(key as any, value);
  };

  const handleChangeProducer = (e: React.ChangeEvent<HTMLInputElement>) => {
    const key = e.target.id;
    const value = e.target.value;
    if (value.length >= 2) {
      dispatch(findProducersAction(value));
    } else {
      dispatch(emptyProducersAutocompleteAction());
      setHideFields(false);
    }
    setData(key as any, value);
  };

  const calcPricePerUnit = (retailPrice: any, weight: any) => {
    const p = parseFloat(retailPrice);
    const w = parseFloat(weight);

    if (!p || !w || w <= 0) return '';
    return (p / w).toFixed(2);
  };

  const submit = (e: React.FormEvent) => {
    e.preventDefault();
    if (formData.id) {
      post(`/material/update?id=${formData.id}`);
    } else {
      post('/material/update');
    }
  };

  const renderSearchProducerResult = () => {
    if (serchResults.length > 0) {
      return (
        <div className="absolute autocomplete z-20 bg-white border border-slate-200 rounded-xl shadow-lg mt-1 w-full max-h-48 overflow-y-auto p-1">
          <ul>
            {serchResults.map((_res: any) => (
              <li
                key={_res.id}
                className="cursor-pointer py-1.5 px-3 hover:bg-slate-100 rounded-lg text-sm text-slate-700"
                onClick={() => {
                  setHideFields(true);
                  dispatch(emptyProducersAutocompleteAction());
                  setData('producer', _res.name);
                }}
              >
                {_res.name}
              </li>
            ))}
          </ul>
        </div>
      );
    }
    return null;
  };

  const renderSearchSizeResult = () => {
    if (searchSizeResults.length > 0) {
      return (
        <div className="absolute autocomplete z-20 bg-white border border-slate-200 rounded-xl shadow-lg mt-1 w-full max-h-48 overflow-y-auto p-1">
          <ul>
            {searchSizeResults.map((_res: any) => (
              <li
                key={_res.id}
                className="cursor-pointer py-1.5 px-3 hover:bg-slate-100 rounded-lg text-sm text-slate-700"
                onClick={() => {
                  setHideFields(true);
                  dispatch(emptySizeAction());
                  setData('weight', _res.name);
                }}
              >
                {_res.name}
              </li>
            ))}
          </ul>
        </div>
      );
    }
    return null;
  };

  return (
    <section>
      <div className="flex flex-col gap-3 mt-2">
        <FormHeader
          title={formData?.id ? msg.get('material.title.edit') : msg.get('material.title.create')}
          description={msg.get('material.title.description')}
          backUrl="/materials"
        />
      </div>
      {/* Основна форма */}
      <div className="flex-1 max-w-[1780px] w-full mx-auto sm:px-6 lg:px-0 py-6 sm:py-8">
        <form onSubmit={submit} id="material-form" className="space-y-4">
          {/* Основні реквізити */}
          <div className="bg-white rounded-2xl border border-slate-200/80 p-4 shadow-xs space-y-3">
            <div className="border-b border-slate-100 pb-1 flex items-center justify-between">
              <h2 className="text-sm font-bold uppercase tracking-wider text-slate-500 mt-1 mb-1 p-0">
                {msg.get('material.main_parameters')}
              </h2>
              <span className="text-xs font-semibold text-rose-500">
                * {msg.get('material.required_fileds')}
              </span>
            </div>

            <div className="flex flex-col sm:flex-row gap-5 items-start">
              <div className="flex flex-col items-center gap-2 shrink-0">
                <label
                  htmlFor="file"
                  className="relative flex h-28 w-28 cursor-pointer items-center justify-center overflow-hidden rounded-xl border border-dashed border-slate-300 bg-slate-50 hover:border-brand-500"
                >
                  {selectedFile || photoPath ? (
                    <img
                      src={preview}
                      alt="Фото матеріалу"
                      className="h-full w-full object-contain"
                    />
                  ) : (
                    <span className="text-center text-xs text-slate-500 px-2">+ Додати фото</span>
                  )}
                </label>
                <input
                  id="file"
                  name="file"
                  type="file"
                  accept="image/jpeg,image/png,image/webp"
                  className="sr-only"
                  onChange={(e) => {
                    const file = e.target.files?.[0];
                    if (!file) return;
                    setSelectedFile(file);
                    setData('file', file);
                  }}
                />
                <span className="text-xs text-slate-500">{msg.get('material.optional')}</span>
                {errors.file && <p className="max-w-36 text-xs text-red-600">{errors.file}</p>}
                {progress && (
                  <progress className="w-28" max={100} value={progress.percentage ?? 0} />
                )}
              </div>
              <div className="grid grid-cols-1 md:grid-cols-2 gap-4 flex-1 min-w-0 w-full">
                <div className="md:col-span-2">
                  <InputTreeSelect
                    name={'category_id'}
                    values={data}
                    options={categoryData}
                    onChange={handleChangeSelect}
                    label={msg.get('material.category')}
                  />
                </div>

                <div className="md:col-span-2">
                  <InputText
                    name={'name'}
                    values={data}
                    onChange={handleChange}
                    label={msg.get('material.name')}
                  />
                </div>

                <div>
                  <InputText
                    name={'articul'}
                    values={data}
                    onChange={handleChange}
                    label={msg.get('material.articul')}
                  />
                </div>

                <div className="relative">
                  <InputText
                    name={'producer'}
                    values={data}
                    onChange={handleChangeProducer}
                    label={msg.get('material.producer')}
                  />
                  {renderSearchProducerResult()}
                </div>
              </div>
            </div>
          </div>
          <MaterialAccounting
            type={materialType}
            onTypeChange={handleMaterialTypeChange}
            errors={errors}
          />
          <div className="bg-white rounded-2xl border border-slate-200/80 p-4 shadow-xs space-y-3">
            <div className="flex justify-content-between mb-4">
              <h2 className="text-sm font-bold uppercase tracking-wider text-slate-500 mt-1 mb-1 p-0 md:w-[80%]">
                {materialType === 'kit'
                  ? msg.get('material.kit_consist')
                  : materialType === 'instrument'
                    ? msg.get('material.itstrument_params')
                    : msg.get('material.units_tip')}
              </h2>
              {materialType === 'kit' && (
                <div className="w-[300px]">
                  <InputSelect
                    translatable={false}
                    name={'unit_id'}
                    values={data}
                    value={data.unit_id}
                    options={unitsData}
                    onChange={handleChangeSelect}
                    required
                    label={msg.get('material.unit_buy')}
                  />
                </div>
              )}
            </div>
            <div
              className={
                materialType === 'kit'
                  ? 'max-w-xs'
                  : materialType === 'instrument'
                    ? 'grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-3'
                    : 'grid grid-cols-1 sm:grid-cols-3 gap-3'
              }
            >
              {materialType === 'retail' && (
                <InputSelect
                  translatable={false}
                  name="unit_id"
                  values={data}
                  value={data.unit_id}
                  options={unitsData}
                  onChange={handleChangeSelect}
                  required
                  label={msg.get('material.unit_buy')}
                />
              )}
              {materialType !== 'kit' && (
                <>
                  <div className="relative">
                    <InputText
                      name={'weight'}
                      values={data}
                      onChange={handleChangeSize}
                      label={msg.get('material.qty_in_pack')}
                    />
                    {renderSearchSizeResult()}
                  </div>

                  <InputSelect
                    translatable={false}
                    name={'weightunit_id'}
                    values={data}
                    value={data.weightunit_id}
                    options={unitsData}
                    onChange={handleChangeSelect}
                    required
                    label={msg.get('material.unit_use')}
                  />
                </>
              )}
              {materialType === 'instrument' && (
                <div>
                  <label htmlFor="expected_uses" className="block text-sm text-slate-700 mb-2">
                    {msg.get('material.resourse_use')}
                  </label>
                  <input
                    id="expected_uses"
                    type="number"
                    min={1}
                    step={1}
                    required
                    value={data.expected_uses}
                    onChange={(e) => setData('expected_uses', e.target.value)}
                    className="w-full rounded-lg border-slate-300 text-sm focus:border-brand-500 focus:ring-brand-500"
                  />
                  {errors.expected_uses && (
                    <p className="text-xs text-red-600">{errors.expected_uses}</p>
                  )}
                </div>
              )}
            </div>
            {materialType === 'kit' && (
              <MaterialKitItems
                items={data.kit_items}
                onChange={(items) => setData('kit_items', items)}
                units={unitsData}
                errors={errors as Record<string, string | undefined>}
              />
            )}
          </div>
          {/* Ціноутворення */}
          <div className="bg-white rounded-2xl border border-slate-200/80 p-4 shadow-xs space-y-3">
            <div className="border-b border-slate-100 pb-3 flex items-center justify-between">
              <h2 className="text-sm font-bold uppercase tracking-wider text-slate-500 mt-1 mb-1 p-0">
                {msg.get('material.price_and_money')}
              </h2>
              <span className="px-2 py-1 text-xs font-semibold bg-emerald-50 text-emerald-700 border border-emerald-200 rounded-lg">
                {msg.get('material.currency')}: {currency}
              </span>
            </div>

            <div className="grid grid-cols-1 md:grid-cols-3 gap-4">
              <div className="relative">
                <InputText
                  name={'price'}
                  values={data}
                  onChange={handleChangePrice}
                  label={msg.get('material.price')}
                />
                <span className="absolute top-0 right-0 text-xs text-brand-600 font-semibold mt-1">
                  {categoryPercent && msg.get('material.percent') + ': ' + categoryPercent + '%'}
                </span>
              </div>

              <InputText
                name={'retail_price'}
                values={data}
                onChange={handleChangeRetailPrice}
                label={msg.get('material.retail_price')}
              />

              <InputText
                name={'price_per_unit'}
                values={data}
                label={msg.get('material.price.per.unit')}
              />
            </div>
          </div>
          {/* Нижня панель дій */}
          {/* Master Action Footer Bar */}
          <StickyFormFooter
            backUrl="/materials"
            backLabel={msg.get('material.back') || 'Повернутись'}
            saveLabel={msg.get('material.save') || 'Зберегти'}
            processingLabel={msg.get('material.saving_process')}
            successMessage={msg.get('material.saved') || 'Збережено успішно!'}
            processing={processing}
            recentlySuccessful={recentlySuccessful}
            onSave={submit}
          />
        </form>
      </div>
    </section>
  );
}
