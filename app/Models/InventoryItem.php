<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InventoryItem extends Model
{
    protected $table = 'inventory_items';

    public const INSTRUMENT_NEW = 'new';
    public const INSTRUMENT_KNOWN = 'known';
    public const INSTRUMENT_UNKNOWN = 'unknown';

    protected $fillable = [
        'material_id',
        'batch_id',
        'producer_id',
        'expiry_date',

        'actual_qty',
        'actual_fact_qty',

        'price_per_unit',

        'instrument_state',
        'uses_total',
        'uses_left',

        'comment',
    ];

    protected $casts = [
        'inventory_id' => 'integer',
        'material_id' => 'integer',
        'batch_id' => 'integer',
        'producer_id' => 'integer',

        'accounting_qty' => 'decimal:4',
        'accounting_fact_qty' => 'decimal:4',
        'accounting_uses_left' => 'decimal:4',
        'accounting_cost_left' => 'decimal:2',

        'actual_qty' => 'decimal:4',
        'actual_fact_qty' => 'decimal:4',

        'price_per_unit' => 'decimal:8',
        'cost_amount' => 'decimal:2',

        'uses_total' => 'decimal:4',
        'uses_left' => 'decimal:4',

        'expiry_date' => 'date',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    public function inventory(): BelongsTo
    {
        return $this->belongsTo(
            Inventory::class,
            'inventory_id'
        );
    }

    public function material(): BelongsTo
    {
        return $this->belongsTo(
            Material::class,
            'material_id'
        );
    }

    public function batch(): BelongsTo
    {
        return $this->belongsTo(
            StoreBatches::class,
            'batch_id'
        );
    }

    public function isCounted(): bool
    {
        return $this->actual_qty !== null
            && $this->actual_fact_qty !== null;
    }

    public function isNewBatch(): bool
    {
        return $this->batch_id === null;
    }

    public function hasUnknownInstrumentHistory(): bool
    {
        return $this->instrument_state
            === self::INSTRUMENT_UNKNOWN;
    }
}