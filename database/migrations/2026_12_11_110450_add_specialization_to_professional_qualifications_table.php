<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('core.professional_qualifications', function (Blueprint $table) {
            $table->string('specialization', 255)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('core.professional_qualifications', function (Blueprint $table) {
            $table->dropColumn('specialization');
        });
    }
};