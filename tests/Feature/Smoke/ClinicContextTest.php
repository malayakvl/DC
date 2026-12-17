<?php

namespace Tests\Feature\Smoke;

use App\Http\Middleware\SetClinicSchema;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Tests\Support\ClinicTestCase;

class ClinicContextTest extends ClinicTestCase
{
    public function test_clinic_context_is_initialized(): void
    {
        $this->createClinicContext([
            'invoice-incoming-create',
        ]);

        Route::middleware([
            'web',
            'auth',
            SetClinicSchema::class,
        ])->get('/__test/clinic-context', function () {
            return response()->json([
                'user_id' => auth()->id(),
                'clinic_id' => session('clinic_id'),
                'filial_id' => session('filial_id'),
                'schema' => DB::selectOne(
                    'SELECT current_schema() AS name'
                )->name,
                'can_create' => auth()->user()->canClinic(
                    'invoice-incoming-create'
                ),
                'can_edit' => auth()->user()->canClinic(
                    'invoice-incoming-edit'
                ),
            ]);
        });

        $this->getJson('/__test/clinic-context')
            ->assertOk()
            ->assertJson([
                'user_id' => $this->clinicUser->id,
                'clinic_id' => $this->clinicId,
                'filial_id' => $this->filialId,
                'schema' => $this->clinicSchema(),
                'can_create' => true,
                'can_edit' => false,
            ]);
    }
}