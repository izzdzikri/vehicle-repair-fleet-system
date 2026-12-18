<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement("ALTER TABLE job_cards MODIFY COLUMN current_stage ENUM('received', 'diagnosing', 'awaiting_approval', 'waiting_parts', 'repairing', 'quality_check', 'completed') NOT NULL DEFAULT 'received'");

        Schema::table('job_cards', function (Blueprint $table) {
            $table->enum('quote_status', ['draft', 'sent', 'approved', 'rejected'])->nullable()->after('total_cost');
            $table->timestamp('quote_sent_at')->nullable()->after('quote_status');
            $table->timestamp('quote_responded_at')->nullable()->after('quote_sent_at');
            $table->string('quote_approved_by', 100)->nullable()->after('quote_responded_at');
            $table->text('quote_customer_note')->nullable()->after('quote_approved_by');
        });
    }

    public function down(): void
    {
        DB::table('job_cards')
            ->where('current_stage', 'awaiting_approval')
            ->update(['current_stage' => 'diagnosing']);

        DB::statement("ALTER TABLE job_cards MODIFY COLUMN current_stage ENUM('received', 'diagnosing', 'waiting_parts', 'repairing', 'quality_check', 'completed') NOT NULL DEFAULT 'received'");

        Schema::table('job_cards', function (Blueprint $table) {
            $table->dropColumn([
                'quote_status',
                'quote_sent_at',
                'quote_responded_at',
                'quote_approved_by',
                'quote_customer_note',
            ]);
        });
    }
};
