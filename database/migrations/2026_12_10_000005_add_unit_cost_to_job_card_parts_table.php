<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('job_card_parts', 'unit_cost')) {
            Schema::table('job_card_parts', function (Blueprint $table) {
                $table->decimal('unit_cost', 10, 2)->nullable()->after('unit_price');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('job_card_parts', 'unit_cost')) {
            Schema::table('job_card_parts', function (Blueprint $table) {
                $table->dropColumn('unit_cost');
            });
        }
    }
};
