<?php

namespace App\Http\Requests\Material;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;
use App\Models\Material;

class MaterialSaveRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Preserve the existing update endpoint permission.
        return $this->user()?->canClinic('store-edit') ?? false;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'is_instrument' => $this->input('is_instrument', false),
            'is_kit' => $this->input('is_kit', false),
            'is_retail' => $this->input('is_retail', false),
        ]);
    }

    public function rules(): array
    {
        $isInstrument = $this->boolean('is_instrument');
        $isKit = $this->boolean('is_kit');

        return [
            'id' => [
                'nullable',
                'integer',
                Rule::exists('materials', 'id'),
            ],

            'name' => [
                'required',
                'string',
                'max:255',
            ],

            'category_id' => [
                'required',
                'integer',
                Rule::exists('material_categories', 'id'),
            ],

            'producer' => [
                'required',
                'string',
                'max:255',
            ],

            'articul' => [
                'nullable',
                'string',
                'max:255',
            ],

            'unit_id' => [
                'required',
                'integer',
                Rule::exists('units', 'id'),
            ],

            'weight' => [
                Rule::requiredIf(!$isKit),
                'nullable',
                'numeric',
                'gt:0',
            ],

            'weightunit_id' => [
                Rule::requiredIf(!$isKit),
                'nullable',
                'integer',
                Rule::exists('units', 'id'),
            ],

            'price' => [
                'required',
                'numeric',
                'min:0',
            ],

            'retail_price' => [
                'required',
                'numeric',
                'min:0',
            ],

            'percent' => [
                'nullable',
                'numeric',
                'min:0',
            ],

            'price_per_unit' => [
                'nullable',
                'numeric',
                'min:0',
            ],

            'is_instrument' => [
                'required',
                'boolean',
            ],

            'is_kit' => [
                'required',
                'boolean',
            ],

            'is_retail' => [
                'required',
                'boolean',
            ],

            'expected_uses' => [
                Rule::requiredIf($isInstrument),
                Rule::prohibitedIf(!$isInstrument),
                'nullable',
                'integer',
                'min:1',
                'max:2147483647',
            ],

            'kit_items' => $isKit
                ? ['required', 'array', 'min:1']
                : ['nullable', 'array', 'max:0'],

            'kit_items.*' => ['required', 'array:client_id,material_id,name,articul,is_instrument,unit_id,quantity,expected_uses'],
            'kit_items.*.client_id' => ['nullable', 'string', 'max:255'],
            'kit_items.*.material_id' => ['nullable', 'integer', Rule::exists('materials', 'id')],
            'kit_items.*.name' => ['required', 'string', 'max:255'],
            'kit_items.*.articul' => ['nullable', 'string', 'max:255'],
            'kit_items.*.is_instrument' => ['required', 'boolean'],
            'kit_items.*.unit_id' => ['required', 'integer', Rule::exists('units', 'id')],
            'kit_items.*.expected_uses' => ['nullable', 'integer', 'min:1', 'max:2147483647'],

            'kit_items.*.quantity' => [
                'required',
                'numeric',
                'gt:0',
                'decimal:0,4',
                'max:99999999.9999',
            ],

            'file' => [
                'nullable',
                'image',
                'mimes:jpg,jpeg,png,webp',
                'max:5120',
            ],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator) {

                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                $isInstrument = $this->boolean('is_instrument');
                $isKit = $this->boolean('is_kit');
                $isRetail = $this->boolean('is_retail');

                if ($isInstrument && $isKit) {
                    $validator->errors()->add(
                        'is_kit',
                        'Матеріал не може одночасно бути інструментом та комплектом.'
                    );

                    return;
                }

                if ($isRetail && ($isInstrument || $isKit)) {
                    $validator->errors()->add(
                        'is_retail',
                        'Роздрібний товар не може бути інструментом або комплектом.'
                    );

                    return;
                }

                if (!$isKit) {
                    return;
                }

                $materialId = (int) $this->input('id');
                $items = $this->input('kit_items', []);

                $ids = collect($items)->pluck('material_id')->filter()->unique()->values();
                $materials = Material::query()->whereIn('id', $ids)->get()->keyBy('id');
                $seen = [];

                foreach ($items as $index => $item) {
                    $prefix = "kit_items.$index";
                    $itemId = (int) ($item['material_id'] ?? 0);
                    $instrument = filter_var($item['is_instrument'], FILTER_VALIDATE_BOOLEAN);

                    if ($itemId > 0) {
                        if (isset($seen[$itemId])) {
                            $validator->errors()->add(
                                "$prefix.material_id",
                                'Матеріал вже є у комплекті.'
                            );
                        }

                        $seen[$itemId] = true;

                        if ($itemId === $materialId) {
                            $validator->errors()->add(
                                "$prefix.material_id",
                                'Комплект не може містити сам себе.'
                            );
                        }

                        $material = $materials->get($itemId);

                        if (!$material || $material->is_kit) {
                            $validator->errors()->add(
                                "$prefix.material_id",
                                'Матеріал не знайдено або він є комплектом.'
                            );
                        }

                        if ($material && (bool) $material->is_instrument !== $instrument) {
                            $validator->errors()->add(
                                "$prefix.is_instrument",
                                'Тип існуючого матеріалу не можна змінювати у складі комплекту.'
                            );
                        }

                        if ($material && $material->is_retail) {
                            $validator->errors()->add(
                                "$prefix.material_id",
                                'Роздрібний товар не може входити до складу комплекту.'
                            );
                        }
                    }

                    if ($instrument) {
                        if (empty($item['expected_uses'])) {
                            $validator->errors()->add("$prefix.expected_uses", 'Вкажіть ресурс використання.');
                        }
                        if (floor((float) $item['quantity']) !== (float) $item['quantity']) {
                            $validator->errors()->add("$prefix.quantity", 'Кількість інструментів повинна бути цілим числом.');
                        }
                    } elseif (isset($item['expected_uses']) && $item['expected_uses'] !== '') {
                        $validator->errors()->add("$prefix.expected_uses", 'Ресурс доступний лише для інструментів.');
                    }
                }
            },
        ];
    }
}
