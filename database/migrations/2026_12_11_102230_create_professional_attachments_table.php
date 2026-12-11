<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('core.professional_attachments', function (Blueprint $table) {
            $table->id();

            $table->unsignedBigInteger('professional_profile_id');

            $table->string('attachable_type', 100);
            $table->unsignedBigInteger('attachable_id');

            $table->string('title', 255)->nullable();
            $table->string('original_name', 255);
            $table->string('path', 500);
            $table->string('disk', 50)->default('local');
            $table->string('mime_type', 100);
            $table->unsignedBigInteger('size');

            $table->timestamps();

            $table->foreign(
                'professional_profile_id',
                'professional_attachments_profile_fk'
            )
                ->references('id')
                ->on('core.professional_profiles')
                ->cascadeOnDelete();

            $table->index(
                'professional_profile_id',
                'professional_attachments_profile_idx'
            );

            $table->index(
                ['attachable_type', 'attachable_id'],
                'professional_attachments_attachable_idx'
            );

            $table->unique(
                ['disk', 'path'],
                'professional_attachments_storage_unique'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('core.professional_attachments');
    }
};