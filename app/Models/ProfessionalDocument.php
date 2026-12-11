<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;

class ProfessionalDocument extends Model
{
    protected $table = 'core.professional_documents';

    protected $fillable = [
        'professional_profile_id',
        'document_type',
        'title',
        'document_number',
        'issued_by',
        'issued_at',
        'valid_until',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'issued_at' => 'date:Y-m-d',
            'valid_until' => 'date:Y-m-d',
        ];
    }

    public function professionalProfile(): BelongsTo
    {
        return $this->belongsTo(
            ProfessionalProfile::class,
            'professional_profile_id'
        );
    }

    public function attachments(): MorphMany
    {
        return $this->morphMany(
            ProfessionalAttachment::class,
            'attachable'
        );
    }
}