<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('core.clinic_invitations', function (Blueprint $table) {
            $table->id();

            $table->unsignedBigInteger('clinic_id');
            $table->unsignedBigInteger('invited_by');
            $table->unsignedBigInteger('user_id')->nullable();

            $table->string('email', 255);
            $table->string('token', 64)->unique();

            $table->string('status', 20)->default('pending');
            $table->text('message')->nullable();

            $table->timestamp('expires_at');
            $table->timestamp('accepted_at')->nullable();
            $table->timestamp('rejected_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();

            $table->timestamps();

            $table->foreign('clinic_id')
                ->references('id')
                ->on('core.clinics')
                ->cascadeOnDelete();

            $table->foreign('invited_by')
                ->references('id')
                ->on('core.users')
                ->restrictOnDelete();

            $table->foreign('user_id')
                ->references('id')
                ->on('core.users')
                ->nullOnDelete();

            $table->index(['clinic_id', 'status']);
            $table->index(['email', 'status']);
            $table->index(['user_id', 'status']);
            $table->index(['status', 'expires_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('core.clinic_invitations');
    }
};