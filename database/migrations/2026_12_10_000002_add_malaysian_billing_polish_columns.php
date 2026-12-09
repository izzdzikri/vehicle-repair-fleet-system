<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement("ALTER TABLE payments MODIFY COLUMN method ENUM('cash', 'duitnow_qr', 'bank_transfer', 'card', 'ewallet', 'online') NOT NULL DEFAULT 'cash'");
        DB::statement("ALTER TABLE invoices MODIFY COLUMN status ENUM('unpaid', 'partial', 'paid', 'void') NOT NULL DEFAULT 'unpaid'");

        Schema::table('invoices', function (Blueprint $table) {
            $table->index('job_card_id', 'invoices_job_card_id_idx');
            $table->dropUnique('invoices_job_card_id_unique');
            $table->decimal('discount_amount', 10, 2)->default(0)->after('subtotal');
            $table->string('discount_reason', 150)->nullable()->after('discount_amount');
            $table->unsignedInteger('next_service_km')->nullable()->after('due_date');
            $table->date('next_service_date')->nullable()->after('next_service_km');
            $table->string('void_reason', 255)->nullable()->after('notes');
            $table->timestamp('voided_at')->nullable()->after('void_reason');
            $table->foreignId('voided_by')->nullable()->after('voided_at')->constrained('users')->nullOnDelete();
        });

        Schema::table('job_cards', function (Blueprint $table) {
            $table->unsignedInteger('odometer_in')->nullable()->after('diagnosis');
        });
    }

    public function down(): void
    {
        Schema::table('job_cards', function (Blueprint $table) {
            $table->dropColumn('odometer_in');
        });

        // Keep at most one invoice per job card before restoring unique constraint
        DB::table('invoices')->where('status', 'void')->delete();

        Schema::table('invoices', function (Blueprint $table) {
            $table->dropForeign(['voided_by']);
            $table->dropColumn([
                'discount_amount',
                'discount_reason',
                'next_service_km',
                'next_service_date',
                'void_reason',
                'voided_at',
                'voided_by',
            ]);
            $table->unique('job_card_id', 'invoices_job_card_id_unique');
            $table->dropIndex('invoices_job_card_id_idx');
        });

        DB::table('payments')
            ->whereIn('method', ['duitnow_qr', 'ewallet'])
            ->update(['method' => 'online']);

        DB::statement("ALTER TABLE invoices MODIFY COLUMN status ENUM('unpaid', 'partial', 'paid') NOT NULL DEFAULT 'unpaid'");
        DB::statement("ALTER TABLE payments MODIFY COLUMN method ENUM('cash', 'bank_transfer', 'card', 'online') NOT NULL DEFAULT 'cash'");
    }
};
