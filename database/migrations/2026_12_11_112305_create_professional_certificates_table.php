<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('core.professional_certificates', function (Blueprint $table) {
            $table->id();

            $table->unsignedBigInteger('professional_profile_id');

            $table->string('title', 255);
            $table->string('event_type', 50)->nullable();
            $table->string('organizer', 255)->nullable();

            $table->string('certificate_number', 100)->nullable();

            $table->date('start_date')->nullable();
            $table->date('end_date')->nullable();

            $table->date('issued_at')->nullable();
            $table->date('valid_until')->nullable();

            $table->decimal('bpr_points', 8, 2)->nullable();
            $table->decimal('duration_hours', 8, 2)->nullable();

            $table->text('notes')->nullable();

            $table->timestamps();

            $table->foreign(
                'professional_profile_id',
                'professional_certificates_profile_fk'
            )
                ->references('id')
                ->on('core.professional_profiles')
                ->cascadeOnDelete();

            $table->index(
                ['professional_profile_id', 'end_date'],
                'professional_certificates_profile_date_idx'
            );

            $table->index(
                'valid_until',
                'professional_certificates_valid_until_idx'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('core.professional_certificates');
    }
};