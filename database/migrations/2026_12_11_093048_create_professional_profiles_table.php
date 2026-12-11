<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('core.professional_profiles', function (Blueprint $table) {
            $table->id();

            $table->unsignedBigInteger('user_id')->unique();

            $table->string('middle_name', 100)->nullable();
            $table->date('birth_date')->nullable();
            $table->string('avatar', 255)->nullable();

            $table->string('phone', 30)->nullable();

            $table->string('country', 100)->nullable();
            $table->string('region', 100)->nullable();
            $table->string('city', 100)->nullable();

            $table->date('career_start_date')->nullable();
            $table->text('bio')->nullable();

            $table->timestamps();

            $table->foreign('user_id')
                ->references('id')
                ->on('core.users')
                ->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('core.professional_profiles');
    }
};