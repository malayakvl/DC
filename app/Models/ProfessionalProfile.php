<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ProfessionalProfile extends Model
{
    protected $table = 'core.professional_profiles';

    protected $fillable = [
        'user_id',
        'middle_name',
        'birth_date',
        'avatar',
        'phone',
        'country',
        'region',
        'city',
        'career_start_date',
        'bio',
    ];

    protected function casts(): array
    {
        return [
            'birth_date' => 'date',
            'career_start_date' => 'date',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function educations(): HasMany
    {
        return $this->hasMany(
            ProfessionalEducation::class,
            'professional_profile_id'
        );
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(
            ProfessionalAttachment::class,
            'professional_profile_id'
        );
    }

    public function qualifications(): HasMany
    {
        return $this->hasMany(
            ProfessionalQualification::class,
            'professional_profile_id'
        );
    }

    public function certificates(): HasMany
    {
        return $this->hasMany(
            ProfessionalCertificate::class,
            'professional_profile_id'
        );
    }

    public function documents(): HasMany
    {
        return $this->hasMany(
            ProfessionalDocument::class,
            'professional_profile_id'
        );
    }
}