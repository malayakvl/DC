<?php

namespace App\Providers;

use Illuminate\Support\Facades\Vite;
use Illuminate\Support\ServiceProvider;
use App\Models\ProfessionalEducation;
use Illuminate\Database\Eloquent\Relations\Relation;
use App\Models\ProfessionalQualification;
use App\Models\ProfessionalCertificate;
use App\Models\ProfessionalDocument;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Vite::prefetch(concurrency: 3);
        Relation::morphMap([
            'education' => ProfessionalEducation::class,
            'qualification' => ProfessionalQualification::class,
            'certificate' => ProfessionalCertificate::class,
            'document' => ProfessionalDocument::class,
        ]);
    }

    protected function registerUserAccessToGates()
    {
        try {
            foreach (Permission::pluck('title') as $permission) {
                Gate::define($permission, function ($user) use ($permission) {
                    return $user->roles()->whereHas('permissions', function ($q) use ($permission) {
                            $q->where('title', $permission);
                        })->count() > 0;
                });
            }
        } catch (\Exception $e) {
            info('registerUserAccessToGates: Database not found or not yet migrated. Ignoring user permissions while booting app.');
        }
    }
}
