<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('core.professional_educations', function (Blueprint $table) {
            $table->id();

            $table->unsignedBigInteger('professional_profile_id');

            $table->string('institution', 255);
            $table->string('education_level', 100)->nullable();
            $table->string('speciality', 255)->nullable();
            $table->string('qualification', 255)->nullable();

            $table->smallInteger('start_year')->nullable();
            $table->smallInteger('graduation_year')->nullable();

            $table->string('diploma_number', 100)->nullable();
            $table->date('issued_at')->nullable();

            $table->text('notes')->nullable();

            $table->timestamps();

            $table->foreign(
                'professional_profile_id',
                'professional_educations_profile_fk'
            )
                ->references('id')
                ->on('core.professional_profiles')
                ->cascadeOnDelete();

            $table->index(
                'professional_profile_id',
                'professional_educations_profile_idx'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('core.professional_educations');
    }
};