<?php

namespace App\Services;

use App\Models\Material;
use App\Models\Producer;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class MaterialService
{
    private function initializeKitComponentPrices(Material $kit): void
    {
        DB::update(
            <<<'SQL'
        WITH components AS (
            SELECT
                m.id,
                m.weight,
                m.price,
                m.is_instrument,
                m.weightunit_id,
                ki.quantity,
                COALESCE(m.percent, mc.percent, 0)::numeric AS markup
            FROM material_kit_items ki
            JOIN materials m
                ON m.id = ki.material_id
            LEFT JOIN material_categories mc
                ON mc.id = m.category_id
            WHERE ki.kit_id = ?
        ),
        summary AS (
            SELECT
                SUM(quantity) AS total_quantity,
                COUNT(DISTINCT weightunit_id) AS unit_count,
                COUNT(DISTINCT is_instrument) AS type_count,
                BOOL_AND(
                    weightunit_id IS NOT NULL
                    AND weight IS NOT NULL
                    AND weight > 0
                    AND quantity > 0
                ) AS valid
            FROM components
        ),
        calculated AS (
            SELECT
                c.id,
                c.markup,
                c.weight,
                ROUND(
                    CAST(? AS numeric)
                    / NULLIF(s.total_quantity, 0)
                    * c.weight,
                    2
                ) AS new_price
            FROM components c
            CROSS JOIN summary s
            WHERE s.unit_count = 1
              AND s.type_count = 1
              AND s.valid
              AND COALESCE(c.price, 0) = 0
        ),
        priced AS (
            SELECT
                id,
                weight,
                new_price,
                ROUND(
                    new_price * (1 + markup / 100),
                    2
                ) AS new_retail_price
            FROM calculated
        )
        UPDATE materials m
        SET
            price = p.new_price,
            retail_price = p.new_retail_price,
            price_per_unit = ROUND(
                p.new_retail_price / NULLIF(p.weight, 0),
                8
            ),
            updated_at = NOW()
        FROM priced p
        WHERE m.id = p.id
          AND COALESCE(m.price, 0) = 0
        SQL,
            [
                $kit->id,
                $kit->price,
            ]
        );
    }

    /** Call within the current clinic schema. No stock movements are created. */
    public function save(array $data): Material
    {
        return DB::transaction(function () use ($data) {
            // Serialize catalog writes, including lookup/create by article.
            DB::statement('LOCK TABLE producers, materials, material_kit_items IN SHARE ROW EXCLUSIVE MODE');

            $material = !empty($data['id'])
                ? Material::query()->findOrFail($data['id'])
                : new Material();

            $producerName = trim($data['producer']);
            $producers = Producer::query()->whereRaw('LOWER(name) = LOWER(?)', [$producerName])->get();
            if ($producers->count() > 1) {
                $this->fail('producer', 'Знайдено кілька виробників з однаковою назвою.');
            }
            $producer = $producers->first();
            if (!$producer) {
                $producer = new Producer();
                $producer->name = $producerName;
                $producer->save();
            }

            $kit = (bool) $data['is_kit'];
            $instrument = (bool) $data['is_instrument'];
            $retail = (bool) ($data['is_retail'] ?? false);
            $attributes = [
                'name' => trim($data['name']),
                'articul' => $this->article($data['articul'] ?? null),
                'category_id' => $data['category_id'],
                'producer_id' => $producer->id,
                'unit_id' => $data['unit_id'],
                'weight' => $kit ? null : $data['weight'],
                'weightunit_id' => $kit ? null : $data['weightunit_id'],
                'price' => $data['price'],
                'retail_price' => $data['retail_price'],
                'percent' => $data['percent'] ?? null,
                'price_per_unit' => $kit ? 0 : ($data['price_per_unit'] ?? 0),
                'is_kit' => $kit,
                'is_instrument' => $instrument,
                'is_retail' => $retail,
                'expected_uses' => $instrument ? $data['expected_uses'] : null,
            ];

            if ($material->exists) {
                $used = DB::table('store_batches')
                    ->where('material_id', $material->id)
                    ->exists();

                $linked = DB::table('material_kit_items')
                    ->where('material_id', $material->id)
                    ->exists();

                foreach ([
                             'is_kit',
                             'is_instrument',
                             'is_retail',
                             'unit_id',
                             'weightunit_id',
                             'weight',
                             'expected_uses',
                         ] as $field) {
                    if (($used || $linked) && $material->{$field} != $attributes[$field]) {
                        $this->fail(
                            $field,
                            'Не можна змінити облікові характеристики матеріалу з історією надходжень або у складі комплекту.'
                        );
                    }
                }
            }

            // Explicit whitelist above; does not depend on mass-assignment configuration.
            $material->forceFill($attributes)->save();
            $links = [];
            if ($kit) {
                foreach ($data['kit_items'] as $index => $item) {
                    $child = $this->resolveComponent($material, $item, $index);
                    if (isset($links[$child->id])) {
                        $this->fail("kit_items.$index.name", 'Матеріал вже є у комплекті.');
                    }
                    $links[$child->id] = $item['quantity'];
                }
            }

            $query = DB::table('material_kit_items')->where('kit_id', $material->id);
            if ($links) {
                $query->whereNotIn('material_id', array_keys($links));
            }
            $query->delete();
            foreach ($links as $id => $quantity) {
                DB::table('material_kit_items')->upsert([
                    ['kit_id' => $material->id, 'material_id' => $id, 'quantity' => $quantity,
                     'created_at' => now(), 'updated_at' => now()],
                ], ['kit_id', 'material_id'], ['quantity', 'updated_at']);
            }
            if ($kit) {
                $this->initializeKitComponentPrices($material);
            }

            return $material->refresh();
        });
    }

    private function resolveComponent(Material $kit, array $item, int|string $index): Material
    {
        $prefix = "kit_items.$index";
        $article = $this->article($item['articul'] ?? null);
        $instrument = (bool) $item['is_instrument'];
        $resource = $instrument ? (int) $item['expected_uses'] : null;
        $child = null;
        if (!empty($item['material_id'])) {
            $child = Material::query()->findOrFail($item['material_id']);
        } elseif ($article !== null) {
            $matches = Material::query()->where('producer_id', $kit->producer_id)
                ->whereRaw('LOWER(TRIM(articul)) = LOWER(?)', [$article])->get();
            if ($matches->count() > 1) {
                $this->fail("$prefix.articul", 'Знайдено кілька матеріалів з таким артикулом.');
            }
            $child = $matches->first();
        }
        if ($child) {
            if ($child->id == $kit->id || $child->is_kit) {
                $this->fail("$prefix.name", 'Комплект не може містити себе або інший комплект.');
            }
            if ($child->is_retail) {
                $this->fail(
                    "$prefix.name",
                    'Роздрібний товар не може входити до складу комплекту.'
                );
            }
            if ((bool) $child->is_instrument !== $instrument
                || (int) $child->weightunit_id !== (int) $item['unit_id']
                || ($instrument && (int) $child->expected_uses !== $resource)
                || (int) $child->producer_id !== (int) $kit->producer_id
                || mb_strtolower(trim($child->name)) !== mb_strtolower(trim($item['name']))
                || mb_strtolower($this->article($child->articul) ?? '') !== mb_strtolower($article ?? '')) {
                $this->fail("$prefix.name", 'Характеристики існуючого матеріалу відрізняються. Перевірте його картку.');
            }
            return $child;
        }
        $child = new Material();
        $child->forceFill([
            'name' => trim($item['name']), 'articul' => $article,
            'producer_id' => $kit->producer_id, 'category_id' => $kit->category_id,
            'unit_id' => $item['unit_id'], 'weightunit_id' => $item['unit_id'], 'weight' => 1,
            'is_kit' => false, 'is_instrument' => $instrument, 'expected_uses' => $resource,
            'is_retail' => false,
            'price' => 0, 'retail_price' => 0, 'price_per_unit' => 0, 'percent' => null,
        ])->save();
        return $child;
    }

    private function article(?string $value): ?string
    {
        $value = trim($value ?? '');
        return $value === '' ? null : $value;
    }

    private function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
