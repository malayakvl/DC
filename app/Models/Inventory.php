<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Inventory extends Model
{
    protected $table = 'inventories';

    public const STATUS_DRAFT = 'draft';
    public const STATUS_POSTED = 'posted';

    public const TYPE_FULL = 'full';
    public const TYPE_PARTIAL = 'partial';

    protected $attributes = [
        'status' => self::STATUS_DRAFT,
    ];

    protected $fillable = [
        'filial_id',
        'store_id',
        'document_number',
        'document_date',
        'inventory_type',
        'comment',
    ];

    protected $casts = [
        'filial_id' => 'integer',
        'store_id' => 'integer',
        'created_by' => 'integer',
        'posted_by' => 'integer',

        'document_date' => 'datetime',
        'snapshot_at' => 'datetime',
        'posted_at' => 'datetime',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    public function items(): HasMany
    {
        return $this->hasMany(
            InventoryItem::class,
            'inventory_id'
        );
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(
            Store::class,
            'store_id'
        );
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(
            User::class,
            'created_by'
        );
    }

    public function postedBy(): BelongsTo
    {
        return $this->belongsTo(
            User::class,
            'posted_by'
        );
    }

    public function isDraft(): bool
    {
        return $this->status === self::STATUS_DRAFT;
    }

    public function isPosted(): bool
    {
        return $this->status === self::STATUS_POSTED;
    }

    public function isFull(): bool
    {
        return $this->inventory_type === self::TYPE_FULL;
    }

    public function isPartial(): bool
    {
        return $this->inventory_type === self::TYPE_PARTIAL;
    }
}