<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class ProfessionalAttachment extends Model
{
    protected $table = 'core.professional_attachments';

    protected $fillable = [
        'professional_profile_id',
        'attachable_type',
        'attachable_id',
        'title',
        'original_name',
        'path',
        'disk',
        'mime_type',
        'size',
    ];

    protected $hidden = [
        'path',
        'disk',
    ];

    protected function casts(): array
    {
        return [
            'size' => 'integer',
        ];
    }

    public function professionalProfile(): BelongsTo
    {
        return $this->belongsTo(
            ProfessionalProfile::class,
            'professional_profile_id'
        );
    }

    public function attachable(): MorphTo
    {
        return $this->morphTo();
    }
}