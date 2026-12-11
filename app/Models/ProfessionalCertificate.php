<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;

class ProfessionalCertificate extends Model
{
    protected $table = 'core.professional_certificates';

    protected $fillable = [
        'professional_profile_id',
        'title',
        'event_type',
        'organizer',
        'certificate_number',
        'start_date',
        'end_date',
        'issued_at',
        'valid_until',
        'bpr_points',
        'duration_hours',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'start_date' => 'date:Y-m-d',
            'end_date' => 'date:Y-m-d',
            'issued_at' => 'date:Y-m-d',
            'valid_until' => 'date:Y-m-d',
            'bpr_points' => 'decimal:2',
            'duration_hours' => 'decimal:2',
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