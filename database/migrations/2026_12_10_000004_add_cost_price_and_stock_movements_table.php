<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('spare_parts', 'cost_price')) {
            Schema::table('spare_parts', function (Blueprint $table) {
                $table->decimal('cost_price', 10, 2)->default(0)->after('unit_price');
            });
        }

        if (! Schema::hasTable('stock_movements')) {
            Schema::create('stock_movements', function (Blueprint $table) {
                $table->id();
                $table->foreignId('spare_part_id')->constrained('spare_parts')->cascadeOnDelete();
                $table->string('type', 40);
                $table->integer('quantity_change');
                $table->integer('stock_before');
                $table->integer('stock_after');
                $table->decimal('unit_cost', 10, 2)->nullable();
                $table->string('reference_type', 60)->nullable();
                $table->unsignedBigInteger('reference_id')->nullable();
                $table->string('reason', 255)->nullable();
                $table->foreignId('performed_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();

                $table->index(['spare_part_id', 'created_at']);
                $table->index(['type', 'created_at']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_movements');

        if (Schema::hasColumn('spare_parts', 'cost_price')) {
            Schema::table('spare_parts', function (Blueprint $table) {
                $table->dropColumn('cost_price');
            });
        }
    }
};
