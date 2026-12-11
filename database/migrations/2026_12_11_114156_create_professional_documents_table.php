<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('core.professional_documents', function (Blueprint $table) {
            $table->id();

            $table->unsignedBigInteger('professional_profile_id');

            $table->string('document_type', 50);
            $table->string('title', 255);

            $table->string('document_number', 100)->nullable();
            $table->string('issued_by', 255)->nullable();

            $table->date('issued_at')->nullable();
            $table->date('valid_until')->nullable();

            $table->text('notes')->nullable();

            $table->timestamps();

            $table->foreign(
                'professional_profile_id',
                'professional_documents_profile_fk'
            )
                ->references('id')
                ->on('core.professional_profiles')
                ->cascadeOnDelete();

            $table->index(
                ['professional_profile_id', 'document_type'],
                'professional_documents_profile_type_idx'
            );

            $table->index(
                'valid_until',
                'professional_documents_valid_until_idx'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('core.professional_documents');
    }
};