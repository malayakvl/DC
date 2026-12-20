<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StoreMaterialSetting extends Model
{
    protected $table = 'store_material_settings';

    protected $fillable = [
        'store_id',
        'material_id',
        'min_qty',
        'min_fact_qty',
        'min_uses_left',
        'is_monitored',
        'analysis_days',
        'lead_time_days',
        'safety_days',
    ];

    protected function casts(): array
    {
        return [
            'store_id' => 'integer',
            'material_id' => 'integer',

            'min_qty' => 'decimal:4',
            'min_fact_qty' => 'decimal:4',
            'min_uses_left' => 'decimal:4',

            'is_monitored' => 'boolean',

            'analysis_days' => 'integer',
            'lead_time_days' => 'integer',
            'safety_days' => 'integer',
        ];
    }

    protected $attributes = [
        'is_monitored' => true,
        'analysis_days' => 30,
        'lead_time_days' => 7,
        'safety_days' => 3,
    ];

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class, 'store_id');
    }

    public function material(): BelongsTo
    {
        return $this->belongsTo(Material::class, 'material_id');
    }
}
