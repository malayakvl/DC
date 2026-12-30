<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Material extends Model
{
    protected $fillable = [
        'name',
        'category_id',
        'producer_id',
        'unit_id',
        'weight',
        'weightunit_id',
        'price',
        'retail_price',
        'percent',
        'price_per_unit',
        'articul',
        'image',
        'is_instrument',
        'expected_uses',
        'is_kit',
        'is_retail',
    ];

    protected function casts(): array
    {
        return [
            'is_instrument' => 'boolean',
            'is_kit' => 'boolean',
            'is_retail' => 'boolean',
            'expected_uses' => 'integer',
        ];
    }

    public function kitItems(): HasMany
    {
        return $this->hasMany(MaterialKitItem::class, 'kit_id');
    }

    public function usedInKits(): HasMany
    {
        return $this->hasMany(MaterialKitItem::class, 'material_id');
    }
}