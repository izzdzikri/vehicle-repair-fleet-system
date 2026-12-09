<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('job_cards', function (Blueprint $table) {
            $table->string('bay_number', 40)->nullable()->after('odometer_in');
            $table->index(['bay_number', 'current_stage'], 'idx_job_cards_bay_stage');
        });
    }

    public function down(): void
    {
        Schema::table('job_cards', function (Blueprint $table) {
            $table->dropIndex('idx_job_cards_bay_stage');
            $table->dropColumn('bay_number');
        });
    }
};
