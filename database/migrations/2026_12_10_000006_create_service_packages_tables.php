<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('service_packages')) {
            Schema::create('service_packages', function (Blueprint $table) {
                $table->id();
                $table->string('name', 120);
                $table->string('category', 60)->default('General');
                $table->string('description', 255)->nullable();
                $table->string('labour_description', 150)->nullable();
                $table->decimal('labour_charge', 10, 2)->default(0);
                $table->boolean('is_active')->default(true);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('service_package_items')) {
            Schema::create('service_package_items', function (Blueprint $table) {
                $table->id();
                $table->foreignId('service_package_id')->constrained('service_packages')->cascadeOnDelete();
                $table->foreignId('spare_part_id')->constrained('spare_parts')->cascadeOnDelete();
                $table->unsignedInteger('quantity')->default(1);
                $table->timestamps();

                $table->unique(['service_package_id', 'spare_part_id']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('service_package_items');
        Schema::dropIfExists('service_packages');
    }
};
