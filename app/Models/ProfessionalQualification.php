<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;

class ProfessionalQualification extends Model
{
    protected $table = 'core.professional_qualifications';

    protected $fillable = [
        'professional_profile_id',
        'speciality',
        'qualification',
        'category',
        'institution',
        'document_number',
        'issued_at',
        'valid_until',
        'notes',
        'specialization',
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