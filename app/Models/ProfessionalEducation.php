<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;

class ProfessionalEducation extends Model
{
    protected $table = 'core.professional_educations';

    protected $fillable = [
        'professional_profile_id',
        'institution',
        'education_level',
        'speciality',
        'qualification',
        'start_year',
        'graduation_year',
        'diploma_number',
        'issued_at',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'start_year' => 'integer',
            'graduation_year' => 'integer',
            'issued_at' => 'date:Y-m-d',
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